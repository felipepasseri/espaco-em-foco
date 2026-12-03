<?php
/**
 * Regras do sistema de conquistas.
 *
 * - Verificação por EVENTO: cada ação confiável do backend (quiz processado, conteúdo aprovado,
 *   comentário, curtida, seguir) chama verificar() só com as métricas afetadas. Nada é verificado
 *   no carregamento das páginas.
 * - Concessão idempotente (índice único + INSERT IGNORE): nunca duplica, nem em requisições simultâneas.
 * - Conquistas nunca são revogadas: editar a meta ou desativar não remove desbloqueios já feitos.
 * - Falhas aqui nunca derrubam a ação principal (use verificarSemFalhar nos ganchos).
 */
require_once __DIR__ . '/metricas.php';
require_once __DIR__ . '/icones.php';
require_once __DIR__ . '/repositorio.php';

final class ServicoConquistas
{
    public function __construct(private RepositorioConquistas $repo)
    {
    }

    public static function com(PDO $pdo): self
    {
        return new self(new RepositorioConquistas($pdo));
    }

    public function repositorio(): RepositorioConquistas
    {
        return $this->repo;
    }

    /**
     * Gancho seguro para as ações do site: verifica e devolve as novas conquistas
     * (formato público) ou [] em caso de erro — o erro vai para o log, a ação principal segue.
     */
    public static function verificarSemFalhar(PDO $pdo, ?string $email, array $metricas): array
    {
        if ($email === null || $email === '') {
            return [];
        }
        try {
            return self::com($pdo)->verificar($email, $metricas);
        } catch (Throwable $e) {
            error_log('[conquistas] falha ao verificar ' . implode(',', $metricas) . ': ' . $e->getMessage());
            return [];
        }
    }

    /** E-mail (uso interno) a partir do nome de usuário público; null se não existir. */
    public static function emailPorNomeUsuario(PDO $pdo, ?string $nome): ?string
    {
        if ($nome === null || $nome === '') {
            return null;
        }
        $stmt = $pdo->prepare('SELECT email FROM user WHERE nomeDeUsuario = ? LIMIT 1');
        $stmt->execute([$nome]);
        $email = $stmt->fetchColumn();
        return $email === false ? null : (string) $email;
    }

    /** Verifica as métricas afetadas por um evento e concede o que foi alcançado. */
    public function verificar(string $email, array $metricas): array
    {
        $metricas = array_values(array_unique(array_filter($metricas, 'conquistasMetricaExiste')));
        // XP e camada usam o mesmo valor: um evento de XP verifica as duas
        if (array_intersect($metricas, ['xp_total', 'camada'])) {
            $metricas = array_values(array_unique(array_merge($metricas, ['xp_total', 'camada'])));
        }
        $candidatas = $this->repo->ativasNaoDesbloqueadas($email, $metricas);
        if (!$candidatas) {
            return [];
        }

        $valores = [];
        $alcancadas = [];
        foreach ($candidatas as $c) {
            $sql = conquistasMetricaSql($c['tipo_objetivo']);
            if (!array_key_exists($sql, $valores)) {
                $valores[$sql] = $this->repo->valorMetrica($email, $c['tipo_objetivo']);
            }
            $meta = RepositorioConquistas::metaEfetiva($c);
            if ($valores[$sql] !== null && $meta !== null && $valores[$sql] >= $meta) {
                $alcancadas[$c['id_conquista']] = $c;
            }
        }
        if (!$alcancadas) {
            return [];
        }

        $novas = $this->repo->conceder($email, array_keys($alcancadas), false);
        $agora = date('Y-m-d H:i:s');
        return array_map(fn($id) => $this->formatar($alcancadas[$id], ['data' => $agora, 'retroativa' => false], null), $novas);
    }

    /**
     * Concede a quem já cumpre os requisitos (todas as conquistas ativas ou só uma).
     * Devolve ['conquistas' => quantas foram verificadas, 'concessoes' => quantos desbloqueios novos].
     */
    public function concederRetroativo(?int $idConquista = null): array
    {
        $lista = $idConquista !== null ? array_filter([$this->repo->obter($idConquista)]) : $this->repo->listar(true);
        $verificadas = 0;
        $concessoes = 0;
        foreach ($lista as $c) {
            if (!$c['ativo']) {
                continue;
            }
            $verificadas++;
            $concessoes += $this->repo->concederEmLote($c);
        }
        return ['conquistas' => $verificadas, 'concessoes' => $concessoes];
    }

    /**
     * Catálogo ativo do ponto de vista de um usuário.
     * $comProgresso só deve ser true para o próprio usuário (os valores das métricas são dele).
     */
    public function catalogoDoUsuario(string $email, bool $comProgresso): array
    {
        $desbloqueios = $this->repo->desbloqueios($email);
        $valores = $comProgresso ? $this->repo->todasMetricas($email) : null;
        $itens = [];
        foreach ($this->repo->listar(true) as $c) {
            $atual = $valores[$c['tipo_objetivo']] ?? null;
            $itens[] = $this->formatar($c, $desbloqueios[$c['id_conquista']] ?? null, $comProgresso ? $atual : null);
        }
        // Desbloqueadas primeiro (mais recentes no topo); depois as bloqueadas na ordem do catálogo
        $ordem = array_keys($itens);
        usort($ordem, static function ($a, $b) use ($itens) {
            $da = $itens[$a]['data_desbloqueio_iso'];
            $db = $itens[$b]['data_desbloqueio_iso'];
            if (($da === null) !== ($db === null)) {
                return $da === null ? 1 : -1;
            }
            return $da !== null && $da !== $db ? strcmp($db, $da) : $a <=> $b;
        });
        $itens = array_map(static fn($i) => $itens[$i], $ordem);
        return [
            'total' => count($itens),
            'desbloqueadas' => count(array_filter($itens, static fn($i) => $i['desbloqueada'])),
            'categorias' => CONQUISTAS_CATEGORIAS,
            'conquistas' => $itens,
        ];
    }

    /** Formato público (nunca inclui e-mails nem SQL; o SVG vem da biblioteca fixa). */
    public function formatar(array $c, ?array $desbloqueio, ?int $valorAtual): array
    {
        $meta = RepositorioConquistas::metaEfetiva($c);
        $item = [
            'id' => $c['id_conquista'],
            'nome' => $c['nome'],
            'descricao' => $c['descricao'],
            'icone' => $c['icone'],
            'icone_svg' => conquistaIconeSvg($c['icone']),
            'categoria' => $c['categoria'],
            'categoria_rotulo' => CONQUISTAS_CATEGORIAS[$c['categoria']] ?? $c['categoria'],
            'objetivo' => conquistasDescreverObjetivo($c['tipo_objetivo'], $c['valor_necessario'], $c['nome_camada'] ?? null, $c['xp_camada'] ?? null),
            'desbloqueada' => $desbloqueio !== null,
            'data_desbloqueio' => $desbloqueio ? date('d/m/Y', strtotime($desbloqueio['data'])) : null,
            'data_desbloqueio_iso' => $desbloqueio ? date('c', strtotime($desbloqueio['data'])) : null,
            'retroativa' => $desbloqueio ? (bool) $desbloqueio['retroativa'] : false,
        ];
        if ($valorAtual !== null && $meta !== null) {
            $atual = $desbloqueio ? max($valorAtual, $meta) : min($valorAtual, $meta);
            $item['progresso'] = [
                'atual' => $atual,
                'meta' => $meta,
                'percentual' => $meta > 0 ? (int) floor(min(100, $atual * 100 / $meta)) : 100,
            ];
        }
        return $item;
    }

    /* ------------------------- Administração ------------------------- */

    /**
     * Valida os dados do formulário do painel. Lança DomainException (código = HTTP) com
     * mensagem para o administrador.
     */
    public function validarDados(array $e, ?int $idAtual): array
    {
        $texto = static function ($v): string {
            $v = trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '');
            return preg_replace('/[\x00-\x1F\x7F]/u', '', $v) ?? '';
        };
        $d = [
            'nome' => $texto($e['nome'] ?? ''),
            'descricao' => $texto($e['descricao'] ?? ''),
            'icone' => (string) ($e['icone'] ?? ''),
            'categoria' => (string) ($e['categoria'] ?? ''),
            'tipo_objetivo' => (string) ($e['tipo_objetivo'] ?? ''),
            'ativo' => filter_var($e['ativo'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'valor_necessario' => null,
            'id_camada' => null,
        ];
        $tam = static fn(string $s) => mb_strlen($s, 'UTF-8');
        if ($tam($d['nome']) < 3 || $tam($d['nome']) > 80) {
            throw new DomainException('O nome deve ter entre 3 e 80 caracteres.', 422);
        }
        if ($this->repo->nomeEmUso($d['nome'], $idAtual)) {
            throw new DomainException('Já existe uma conquista com esse nome.', 409);
        }
        if ($tam($d['descricao']) < 5 || $tam($d['descricao']) > 255) {
            throw new DomainException('A descrição deve ter entre 5 e 255 caracteres.', 422);
        }
        if (!conquistaIconeExiste($d['icone'])) {
            throw new DomainException('Escolha um ícone da biblioteca.', 422);
        }
        if (!isset(CONQUISTAS_CATEGORIAS[$d['categoria']])) {
            throw new DomainException('Categoria inválida.', 422);
        }
        if (!conquistasMetricaExiste($d['tipo_objetivo'])) {
            throw new DomainException('Tipo de objetivo inválido.', 422);
        }
        if ($d['tipo_objetivo'] === 'camada') {
            $camada = filter_var($e['id_camada'] ?? null, FILTER_VALIDATE_INT);
            if ($camada === false || !$this->repo->camadaExiste($camada)) {
                throw new DomainException('Escolha a camada que deve ser alcançada.', 422);
            }
            $d['id_camada'] = $camada;
        } else {
            $valor = filter_var($e['valor_necessario'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000000]]);
            if ($valor === false) {
                throw new DomainException('Informe a meta: um número inteiro maior que zero.', 422);
            }
            $d['valor_necessario'] = $valor;
        }
        return $d;
    }

    /**
     * Cria ou edita e, se a conquista estiver ativa, concede imediatamente a quem já cumpre
     * o requisito. Editar uma meta NUNCA revoga desbloqueios anteriores.
     */
    public function salvar(array $entrada, ?int $id): array
    {
        if ($id !== null && !$this->repo->obter($id)) {
            throw new DomainException('Conquista não encontrada.', 404);
        }
        $dados = $this->validarDados($entrada, $id);
        if ($id === null) {
            $dados['codigo'] = 'adm_' . bin2hex(random_bytes(6));
            $id = $this->repo->criar($dados);
        } else {
            $this->repo->atualizar($id, $dados);
        }
        $retro = $dados['ativo'] ? $this->concederRetroativo($id) : ['conquistas' => 0, 'concessoes' => 0];
        return ['id' => $id, 'concessoes' => $retro['concessoes']];
    }

    public function definirAtivo(int $id, bool $ativo): array
    {
        if (!$this->repo->obter($id)) {
            throw new DomainException('Conquista não encontrada.', 404);
        }
        $this->repo->definirAtivo($id, $ativo);
        $retro = $ativo ? $this->concederRetroativo($id) : ['concessoes' => 0];
        return ['id' => $id, 'ativo' => $ativo, 'concessoes' => $retro['concessoes']];
    }

    /** Dados do painel: catálogo completo com desbloqueios por conquista. */
    public function painel(): array
    {
        $contagem = $this->repo->contagemDesbloqueios();
        $itens = [];
        foreach ($this->repo->listar(false) as $c) {
            $itens[] = [
                'id' => $c['id_conquista'],
                'nome' => $c['nome'],
                'descricao' => $c['descricao'],
                'icone' => $c['icone'],
                'icone_svg' => conquistaIconeSvg($c['icone']),
                'categoria' => $c['categoria'],
                'categoria_rotulo' => CONQUISTAS_CATEGORIAS[$c['categoria']] ?? $c['categoria'],
                'tipo_objetivo' => $c['tipo_objetivo'],
                'valor_necessario' => $c['valor_necessario'],
                'id_camada' => $c['id_camada'],
                'objetivo' => conquistasDescreverObjetivo($c['tipo_objetivo'], $c['valor_necessario'], $c['nome_camada'], $c['xp_camada']),
                'ativo' => $c['ativo'],
                'desbloqueios' => $contagem[$c['id_conquista']] ?? 0,
            ];
        }
        return [
            'conquistas' => $itens,
            'categorias' => CONQUISTAS_CATEGORIAS,
            'metricas' => conquistasMetricasPublicas(),
            'camadas' => array_map(static fn($l) => ['id' => (int) $l['id'], 'nome' => $l['nome_camada'], 'xp' => (int) $l['xp_necessario']], $this->repo->camadas()),
            'icones' => conquistaIconesLista(),
        ];
    }
}
