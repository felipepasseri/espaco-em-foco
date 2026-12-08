<?php
/**
 * Regras das missões diárias, semanais e especiais.
 *
 * - Renovação SOB DEMANDA (sem cron): o primeiro acesso ou atividade de um período gera as missões dele.
 *   A chave única de missoes_periodos garante um só conjunto, mesmo com acessos simultâneos.
 * - Missões iguais para todos, progresso individual: a linha de missoes_usuario só nasce quando o
 *   usuário progride. Nada é criado por usuário na renovação.
 * - Progresso RECALCULADO a partir das atividades registradas (gamificacao_eventos), nunca somado.
 * - Conclusão, XP e bônus na mesma transação, com a linha do usuário travada: cada missão e cada bônus
 *   são pagos uma única vez.
 *
 * As atividades chegam por registrarEventoGamificacao() (gamificacao/eventos.php).
 */
require_once __DIR__ . '/../caminhos.php';
require_once __DIR__ . '/periodos.php';
require_once __DIR__ . '/metricas.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/repositorio.php';
require_once __DIR__ . '/gerador.php';
require_once __DIR__ . '/../gamificacao/xp.php';
require_once __DIR__ . '/../conquistas/icones.php';

final class ServicoMissoes
{
    private const DIAS_HISTORICO = 28;
    private const LIMITE_HISTORICO = 120;

    private ?array $cfg = null;

    public function __construct(private RepositorioMissoes $repo)
    {
    }

    public static function com(PDO $pdo): self
    {
        return new self(new RepositorioMissoes($pdo));
    }

    public function repositorio(): RepositorioMissoes
    {
        return $this->repo;
    }

    public function config(): array
    {
        return $this->cfg ??= missoesInterpretarConfig($this->repo->config());
    }

    /* ------------------------- Renovação sob demanda ------------------------- */

    /**
     * Garante as missões do dia e da semana. Custa duas buscas por chave única quando já existem.
     * Não pode ser chamada dentro de uma transação.
     *
     * @return array{diaria: ?array, semanal: ?array} linhas de missoes_periodos
     */
    public function garantirPeriodos(DateTimeImmutable $agora): array
    {
        $periodos = [];
        foreach (array_keys(MISSOES_PERIODICIDADES) as $tipo) {
            ['inicio' => $inicio, 'fim' => $fim] = missoesPeriodo($tipo, $agora);
            $periodos[$tipo] = $this->repo->periodo($tipo, $inicio) ?? $this->gerarPeriodo($tipo, $inicio, $fim, $agora);
        }
        return $periodos;
    }

    private function gerarPeriodo(string $tipo, DateTimeImmutable $inicio, DateTimeImmutable $fim, DateTimeImmutable $agora): ?array
    {
        $pdo = $this->repo->pdo();
        for ($tentativa = 1; ; $tentativa++) {
            $pdo->beginTransaction();
            try {
                $cfg = $this->config();
                $idPeriodo = $this->repo->reservarPeriodo($tipo, $inicio, $fim, $cfg['bonus'][$tipo], $agora);
                if ($idPeriodo !== null) {
                    $gerador = new GeradorMissoes($this->repo->conteudoDisponivel(), $cfg);
                    $missoes = $gerador->gerar($tipo, $this->repo->modelos($tipo, true), $this->repo->usadosRecentemente($tipo, $inicio), missoesDiasRestantes($agora, $fim));
                    if (!$missoes) {
                        // Nenhum modelo ativo ou viável: não grava o período, para tentar de novo quando houver
                        $pdo->rollBack();
                        return null;
                    }
                    foreach ($missoes as $m) {
                        $this->repo->inserirMissao($m + [
                            'id_periodo' => $idPeriodo,
                            'data_inicio' => $inicio->format(MISSOES_FORMATO_DATA),
                            'data_expiracao' => $fim->format(MISSOES_FORMATO_DATA),
                        ]);
                    }
                    $this->repo->definirQuantidade($idPeriodo, count($missoes));
                }
                $pdo->commit();
                return $this->repo->periodo($tipo, $inicio);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (!self::ehConflito($e) || $tentativa >= 3) {
                    throw $e;
                }
                // Outra requisição estava gerando o mesmo período
                if ($p = $this->repo->periodo($tipo, $inicio)) {
                    return $p;
                }
            }
        }
    }

    /** Deadlock ou espera longa demais por uma trava: vale tentar de novo. */
    public static function ehConflito(Throwable $e): bool
    {
        return $e instanceof PDOException && in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true);
    }

    /* ------------------------- Atividades, progresso e recompensas ------------------------- */

    /**
     * Contabiliza atividades válidas do usuário e paga o que foi concluído. Tudo ou nada.
     *
     * Cada atividade: tipo, chave, referencia, id_topico?, alvo?, valor?
     *   chaves[]  no lugar de chave: usa a primeira ainda livre (limite por dia, por exemplo)
     *   guarda    se esta já tiver sido registrada antes, as seguintes são ignoradas
     *
     * @return array{concluidas: array, bonus: array, xp: int, upou_de_nivel: bool, novo_nivel: int, progrediu: bool}
     */
    public function processar(string $email, array $atividades, DateTimeImmutable $agora): array
    {
        $r = ['concluidas' => [], 'bonus' => [], 'xp' => 0, 'upou_de_nivel' => false, 'novo_nivel' => 0, 'progrediu' => false];
        if (!$atividades) {
            return $r;
        }
        $periodos = $this->garantirPeriodos($agora);
        $pdo = $this->repo->pdo();
        $pdo->beginTransaction();
        try {
            if ($this->repo->travarUsuario($email)) {
                $ocorridos = $this->registrarAtividades($email, $atividades, $agora);
                if ($ocorridos) {
                    $this->atualizarMissoes($email, $ocorridos, $periodos, $agora, $r);
                }
            }
            if ($r['xp'] > 0) {
                $r = array_merge($r, array_intersect_key(concederXp($pdo, $email, $r['xp']), ['upou_de_nivel' => 1, 'novo_nivel' => 1]));
            }
            $pdo->commit();
            return $r;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @return string[] tipos de atividade que eram realmente novos */
    private function registrarAtividades(string $email, array $atividades, DateTimeImmutable $agora): array
    {
        $ocorridos = [];
        foreach ($atividades as $a) {
            $nova = false;
            foreach ($a['chaves'] ?? [$a['chave']] as $chave) {
                if ($nova = $this->repo->registrarEvento($email, ['chave' => $chave] + $a, $agora)) {
                    break;
                }
            }
            if ($nova) {
                $ocorridos[$a['tipo']] = true;
            } elseif (!empty($a['guarda'])) {
                break;
            }
        }
        return array_keys($ocorridos);
    }

    private function atualizarMissoes(string $email, array $ocorridos, array $periodos, DateTimeImmutable $agora, array &$r): void
    {
        $vigentes = $this->repo->vigentes($email, $agora, $this->config()['especiais_ativas']);
        $pendentes = array_values(array_filter($vigentes, static fn($m) => !$m['concluida'] && missoesMetrica($m['tipo_objetivo']) !== null));
        $eventos = null; // carregados uma vez, só se alguma missão precisar

        // Diárias primeiro: concluí-las pode fazer avançar as semanais. Nada volta a disparar uma diária.
        foreach (['diaria', 'semanal', 'especial'] as $tipo) {
            $concluiu = false;
            foreach ($pendentes as $m) {
                if ($m['tipo'] !== $tipo || !array_intersect(missoesMetrica($m['tipo_objetivo'])['eventos'], $ocorridos)) {
                    continue;
                }
                if (in_array($m['tipo_objetivo'], MISSOES_METRICAS_INTERNAS, true)) {
                    $valor = $this->repo->valorInterno($m['tipo_objetivo'], $email, $m['data_inicio'], $m['data_expiracao']);
                } else {
                    $eventos ??= $this->repo->eventosDesde($email, min(array_column($pendentes, 'data_inicio')));
                    $doPeriodo = array_filter($eventos, static fn($e) => $e['ocorrido_em'] >= $m['data_inicio'] && $e['ocorrido_em'] < $m['data_expiracao']);
                    $valor = missoesCalcularValor($m['tipo_objetivo'], $doPeriodo, $m['id_topico'] ?? null);
                }
                $valor = min($valor, $m['objetivo']);
                if ($valor <= $m['progresso']) {
                    continue;
                }
                $this->repo->gravarProgresso($email, $m['id_missao'], $valor, $agora);
                $r['progrediu'] = true;
                if ($valor >= $m['objetivo'] && $this->repo->concluir($email, $m['id_missao'], $m['recompensa_xp'], $agora)) {
                    $concluiu = true;
                    $r['xp'] += $m['recompensa_xp'];
                    $r['concluidas'][] = self::avisoMissao(['xp_recebido' => $m['recompensa_xp']] + $m);
                }
            }
            if (!$concluiu || $tipo === 'especial') {
                continue;
            }
            if ($tipo === 'diaria') {
                $ocorridos[] = MISSOES_EVENTO_DIARIA_CONCLUIDA;
            }
            if ($this->pagarBonus($email, $tipo, $periodos[$tipo], $agora, $r) && $tipo === 'diaria') {
                $ocorridos[] = MISSOES_EVENTO_BONUS_DIARIO;
            }
        }
    }

    /** Bônus por concluir todas as missões do período. */
    private function pagarBonus(string $email, string $tipo, ?array $periodo, DateTimeImmutable $agora, array &$r): bool
    {
        if (!$periodo) {
            return false;
        }
        $idPeriodo = (int) $periodo['id_periodo'];
        $exigidas = (int) $periodo['quantidade_missoes'];
        if ($exigidas < 1 || $this->repo->contarConcluidasNoPeriodo($email, $idPeriodo) < $exigidas) {
            return false;
        }
        $anterior = missoesData($periodo['data_inicio'])->modify($tipo === 'diaria' ? '-1 day' : '-7 days');
        $sequencia = $this->repo->sequenciaNoPeriodo($email, $tipo, $anterior) + 1;
        $xp = (int) $periodo['recompensa_bonus'];
        if (!$this->repo->concederBonus($email, $idPeriodo, $xp, $sequencia, $agora)) {
            return false;
        }
        $r['xp'] += $xp;
        $r['bonus'][] = self::avisoBonus(['id_periodo' => $idPeriodo, 'tipo_periodo' => $tipo, 'xp_recebido' => $xp, 'sequencia' => $sequencia]);
        return true;
    }

    /* ------------------------- Avisos ------------------------- */

    private static function avisoMissao(array $m): array
    {
        return [
            'id' => (int) $m['id_missao'],
            'tipo' => $m['tipo'],
            'nome' => $m['nome'],
            'descricao' => $m['descricao'],
            'xp' => (int) $m['xp_recebido'],
            'icone_svg' => conquistaIconeSvg($m['icone']),
        ];
    }

    private static function avisoBonus(array $b): array
    {
        return [
            'id' => (int) $b['id_periodo'],
            'tipo' => $b['tipo_periodo'],
            'xp' => (int) $b['xp_recebido'],
            'sequencia' => (int) $b['sequencia'],
            'icone_svg' => conquistaIconeSvg('trofeu'),
        ];
    }

    /** Conclusões que o usuário ainda não viu. */
    public function avisosPendentes(string $email): array
    {
        return [
            'concluidas' => array_map([self::class, 'avisoMissao'], $this->repo->missoesNaoAvisadas($email)),
            'bonus' => array_map([self::class, 'avisoBonus'], $this->repo->bonusNaoAvisados($email)),
        ];
    }

    public function marcarAvisos(string $email, array $idsMissoes, array $idsPeriodos): int
    {
        $ids = static fn(array $l): array => array_values(array_unique(array_filter(array_map(static fn($v) => is_scalar($v) ? (int) $v : 0, $l), static fn($v) => $v > 0)));
        return $this->repo->marcarAvisados($email, $ids($idsMissoes), $ids($idsPeriodos), missoesAgora());
    }

    /* ------------------------- Tela do usuário ------------------------- */

    /** Tudo o que a tela mostra: missões em vigor, progresso, prazos (epoch) e XP. */
    public function painelUsuario(string $email): array
    {
        $agora = missoesAgora();
        $periodos = $this->garantirPeriodos($agora);
        $cfg = $this->config();
        $bonus = $this->repo->bonusRecebidos($email, array_map('intval', array_column(array_filter($periodos), 'id_periodo')));
        $vigentes = $this->repo->vigentes($email, $agora, $cfg['especiais_ativas']);

        $precisaArtigo = array_filter($vigentes, static fn($m) => !$m['concluida'] && !isset($m['id_topico']) && (missoesMetrica($m['tipo_objetivo'])['destino'] ?? '') === 'quiz');
        $artigo = $precisaArtigo ? $this->repo->artigoSugerido($email) : null;

        $dados = ['agora' => $agora->getTimestamp(), 'especiais' => []];
        foreach (array_keys(MISSOES_PERIODICIDADES) as $tipo) {
            $p = $periodos[$tipo];
            $dados[$tipo] = [
                'expira' => missoesPeriodo($tipo, $agora)['fim']->getTimestamp(),
                'total' => 0,
                'concluidas' => 0,
                'xp_ganho' => 0,
                'xp_disponivel' => 0,
                'bonus' => ['xp' => (int) ($p['recompensa_bonus'] ?? 0), 'recebido' => $p !== null && isset($bonus[$p['id_periodo']])],
                'missoes' => [],
            ];
            if ($p !== null) {
                $xp = (int) $p['recompensa_bonus'];
                $dados[$tipo][$dados[$tipo]['bonus']['recebido'] ? 'xp_ganho' : 'xp_disponivel'] += $xp;
            }
        }
        foreach ($vigentes as $m) {
            $item = $this->itemUsuario($m, $agora, $artigo);
            if ($m['tipo'] === 'especial') {
                $dados['especiais'][] = $item;
                continue;
            }
            $g = &$dados[$m['tipo']];
            $g['missoes'][] = $item;
            $g['total']++;
            $g['concluidas'] += $m['concluida'] ? 1 : 0;
            $g['xp_ganho'] += $m['xp_recebido'];
            $g['xp_disponivel'] += $m['concluida'] ? 0 : $m['recompensa_xp'];
            unset($g);
        }
        // Pendentes antes das concluídas
        $ordenar = static function (array &$lista): void {
            usort($lista, static fn($a, $b) => ($a['status'] === 'concluida') <=> ($b['status'] === 'concluida') ?: $a['id'] <=> $b['id']);
        };
        $ordenar($dados['diaria']['missoes']);
        $ordenar($dados['semanal']['missoes']);
        $ordenar($dados['especiais']);

        $total = $dados['diaria']['total'] + $dados['semanal']['total'];
        $concluidas = $dados['diaria']['concluidas'] + $dados['semanal']['concluidas'];
        $progresso = array_sum(array_column(array_merge($dados['diaria']['missoes'], $dados['semanal']['missoes']), 'percentual'));
        $dados['resumo'] = [
            'total' => $total,
            'concluidas' => $concluidas,
            'percentual' => $total > 0 ? (int) floor($progresso / $total) : 0,
            'xp_hoje' => $this->repo->xpDesde($email, missoesPeriodo('diaria', $agora)['inicio']),
            'xp_semana' => $this->repo->xpDesde($email, missoesPeriodo('semanal', $agora)['inicio']),
            'xp_disponivel' => $dados['diaria']['xp_disponivel'] + $dados['semanal']['xp_disponivel']
                + array_sum(array_map(static fn($e) => $e['status'] === 'concluida' ? 0 : $e['xp'], $dados['especiais'])),
        ];
        return $dados;
    }

    private function itemUsuario(array $m, DateTimeImmutable $agora, ?int $artigoSugerido): array
    {
        $metrica = missoesMetrica($m['tipo_objetivo']);
        $progresso = $m['concluida'] ? $m['objetivo'] : min($m['progresso'], $m['objetivo']);
        $fim = missoesData($m['data_expiracao']);
        $status = match (true) {
            $m['concluida'] => 'concluida',
            $fim <= $agora => 'expirada',
            $progresso > 0 => 'andamento',
            default => 'nova',
        };
        $item = [
            'id' => $m['id_missao'],
            'tipo' => $m['tipo'],
            'nome' => $m['nome'],
            'descricao' => $m['descricao'],
            'dificuldade' => $m['dificuldade'],
            'dificuldade_rotulo' => MISSOES_DIFICULDADES[$m['dificuldade']] ?? $m['dificuldade'],
            'categoria_rotulo' => MISSOES_CATEGORIAS[$m['categoria']] ?? $m['categoria'],
            'xp' => $m['concluida'] ? $m['xp_recebido'] : $m['recompensa_xp'],
            'progresso' => $progresso,
            'objetivo' => $m['objetivo'],
            'unidade' => $metrica['unidade'] ?? ['', ''],
            'percentual' => $m['objetivo'] > 0 ? (int) floor($progresso * 100 / $m['objetivo']) : 0,
            'status' => $status,
            'icone_svg' => conquistaIconeSvg($m['icone']),
            'inicio' => missoesData($m['data_inicio'])->getTimestamp(),
            'expira' => $fim->getTimestamp(),
        ];
        if ($status === 'nova' || $status === 'andamento') {
            $item['link'] = self::link($metrica['destino'] ?? '', $m['id_topico'] ?? null, $artigoSugerido);
        }
        return $item;
    }

    /** Para onde o botão do card leva. '#...' = seção da própria tela de usuário. */
    private static function link(string $destino, ?int $idTopico, ?int $artigoSugerido): string
    {
        if ($idTopico !== null) {
            return URL_BASE . '/userScreen/topic-screen/topic.php?id=' . $idTopico;
        }
        return match ($destino) {
            'quiz' => $artigoSugerido !== null ? URL_BASE . '/userScreen/article-screen/artigo.php?id=' . $artigoSugerido : '#topicos',
            'comunidade' => URL_BASE . '/userScreen/community.php',
            'diarias' => '#missoes-diarias',
            default => '#topicos',
        };
    }

    /** Missões encerradas das últimas semanas, com o resultado do usuário. */
    public function historico(string $email): array
    {
        $agora = missoesAgora();
        $linhas = $this->repo->encerradas($email, $agora, $agora->modify('-' . self::DIAS_HISTORICO . ' days'), self::LIMITE_HISTORICO);
        return array_map(function (array $m) use ($agora): array {
            $item = $this->itemUsuario($m, $agora, null);
            $inicio = missoesData($m['data_inicio']);
            $ultimoDia = missoesData($m['data_expiracao'])->modify('-1 second');
            $item['periodo'] = $inicio->format('Y-m-d') === $ultimoDia->format('Y-m-d')
                ? $inicio->format('d/m/Y')
                : $inicio->format('d/m') . ' a ' . $ultimoDia->format('d/m/Y');
            return $item;
        }, $linhas);
    }
}
