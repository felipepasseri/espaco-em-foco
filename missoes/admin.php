<?php
/**
 * Gestão das missões pelo painel: modelos, missões geradas, especiais e configurações.
 * A permissão é verificada em api/api-missoes-admin.php.
 *
 * Objetivos só podem usar as métricas de missoes/metricas.php: nada digitado no painel é executado.
 * Nada é excluído. Alterar modelos ou configurações só vale a partir do próximo período.
 * Erros de validação: DomainException com a mensagem para o administrador e o código HTTP.
 */
require_once __DIR__ . '/servico.php';

final class ServicoMissoesAdmin
{
    private const MAX_OBJETIVO = 1000;
    private const MAX_XP = 2000;
    private const MAX_QTD = ['diaria' => 6, 'semanal' => 10];
    private const PLURAL = ['diaria' => 'diárias', 'semanal' => 'semanais'];
    private const MAX_DIAS_ESPECIAL = 90;
    private const PERIODOS_POR_PAGINA = ['diaria' => 7, 'semanal' => 4];

    private RepositorioMissoes $repo;
    private ?GeradorMissoes $gerador = null;

    public function __construct(private ServicoMissoes $servico)
    {
        $this->repo = $servico->repositorio();
    }

    public static function com(PDO $pdo): self
    {
        return new self(ServicoMissoes::com($pdo));
    }

    /* ------------------------- Leitura ------------------------- */

    public function painel(): array
    {
        $metricas = [];
        foreach (missoesMetricas() as $chave => $m) {
            $metricas[] = ['chave' => $chave, 'rotulo' => $m['rotulo'], 'descricao' => $m['descricao'],
                'periodicidades' => $m['periodicidades'], 'topico' => $m['topico']];
        }
        return [
            'modelos' => array_map(fn($m) => $this->formatarModelo($m), $this->repo->modelos()),
            'especiais' => $this->especiais(),
            'config' => $this->configParaFormulario(),
            'metricas' => $metricas,
            'categorias' => MISSOES_CATEGORIAS,
            'dificuldades' => MISSOES_DIFICULDADES,
            'periodicidades' => MISSOES_PERIODICIDADES,
            'topicos' => $this->repo->topicos(),
            'icones' => conquistaIconesLista(),
        ];
    }

    private function gerador(): GeradorMissoes
    {
        return $this->gerador ??= new GeradorMissoes($this->repo->conteudoDisponivel(), $this->servico->config());
    }

    private function formatarModelo(array $m): array
    {
        $metrica = missoesMetrica($m['tipo_objetivo']);
        return [
            'id' => $m['id_modelo'],
            'nome' => $m['nome'],
            'descricao' => $m['descricao'],
            'tipo_objetivo' => $m['tipo_objetivo'],
            'objetivo_rotulo' => $metrica['rotulo'] ?? $m['tipo_objetivo'],
            'periodicidade' => $m['periodicidade'],
            'periodicidade_rotulo' => MISSOES_PERIODICIDADES[$m['periodicidade']] ?? '',
            'categoria' => $m['categoria'],
            'categoria_rotulo' => MISSOES_CATEGORIAS[$m['categoria']] ?? $m['categoria'],
            'dificuldade' => $m['dificuldade'],
            'dificuldade_rotulo' => MISSOES_DIFICULDADES[$m['dificuldade']] ?? '',
            'objetivos' => implode(', ', $m['objetivos']),
            'xp_base' => $m['xp_base'],
            'xp_por_unidade' => $m['xp_por_unidade'],
            'utilizar_topico' => $m['utilizar_topico'],
            'icone' => $m['icone'],
            'icone_svg' => conquistaIconeSvg($m['icone']),
            'intervalo_minimo' => $m['intervalo_minimo'],
            'ativo' => $m['ativo'],
            'exemplos' => $metrica ? $this->gerador()->exemplos($m) : [],
        ];
    }

    /**
     * Missões geradas de um tipo, agrupadas por período (o mais recente primeiro).
     * As estatísticas são só das missões desta página.
     */
    public function geradas(string $tipo, int $pagina): array
    {
        if (!isset(MISSOES_PERIODICIDADES[$tipo])) {
            throw new DomainException('Tipo de missão inválido.', 422);
        }
        $agora = missoesAgora();
        $this->servico->garantirPeriodos($agora);
        $porPagina = self::PERIODOS_POR_PAGINA[$tipo];
        $periodos = $this->repo->periodosComBonus($tipo, $porPagina + 1, $pagina * $porPagina);
        $temMais = count($periodos) > $porPagina;
        $periodos = array_slice($periodos, 0, $porPagina);

        $missoes = $this->repo->missoesDosPeriodos(array_column($periodos, 'id_periodo'));
        $estatisticas = $this->repo->estatisticas(array_column($missoes, 'id_missao'));
        $lista = [];
        foreach ($periodos as $p) {
            $doPeriodo = array_values(array_filter($missoes, static fn($m) => $m['id_periodo'] === (int) $p['id_periodo']));
            $lista[] = [
                'id' => (int) $p['id_periodo'],
                'inicio' => self::dataCurta($p['data_inicio']),
                'fim' => self::dataCurta($p['data_expiracao']),
                'atual' => missoesData($p['data_expiracao']) > $agora,
                'bonus_xp' => (int) $p['recompensa_bonus'],
                'bonus_ganhadores' => (int) $p['ganhadores'],
                'missoes' => array_map(fn($m) => $this->formatarMissao($m, $estatisticas), $doPeriodo),
            ];
        }
        return ['periodos' => $lista, 'tem_mais' => $temMais];
    }

    private function especiais(): array
    {
        $missoes = $this->repo->especiais(60);
        $estatisticas = $this->repo->estatisticas(array_column($missoes, 'id_missao'));
        $agora = missoesAgora();
        return array_map(function (array $m) use ($estatisticas, $agora): array {
            $inicio = missoesData($m['data_inicio']);
            $fim = missoesData($m['data_expiracao']);
            return $this->formatarMissao($m, $estatisticas) + [
                'id_topico' => $m['id_topico'] ?? null,
                'icone' => $m['icone'],
                'inicio_campo' => $inicio->format('Y-m-d\TH:i'),
                'fim_campo' => $fim->format('Y-m-d\TH:i'),
                'ativo' => $m['ativo'],
                'situacao' => match (true) {
                    $fim <= $agora => 'encerrada',
                    !$m['ativo'] => 'desativada',
                    $inicio > $agora => 'agendada',
                    default => 'em_andamento',
                },
            ];
        }, $missoes);
    }

    private function formatarMissao(array $m, array $estatisticas): array
    {
        $e = $estatisticas[$m['id_missao']] ?? ['iniciaram' => 0, 'concluiram' => 0];
        return [
            'id' => $m['id_missao'],
            'nome' => $m['nome'],
            'descricao' => $m['descricao'],
            'tipo_objetivo' => $m['tipo_objetivo'],
            'objetivo_rotulo' => missoesMetrica($m['tipo_objetivo'])['rotulo'] ?? $m['tipo_objetivo'],
            'objetivo' => $m['objetivo'],
            'xp' => $m['recompensa_xp'],
            'dificuldade' => $m['dificuldade'],
            'dificuldade_rotulo' => MISSOES_DIFICULDADES[$m['dificuldade']] ?? '',
            'categoria' => $m['categoria'],
            'categoria_rotulo' => MISSOES_CATEGORIAS[$m['categoria']] ?? $m['categoria'],
            'icone_svg' => conquistaIconeSvg($m['icone']),
            'inicio' => self::dataCurta($m['data_inicio']),
            'fim' => self::dataCurta($m['data_expiracao']),
            'iniciaram' => $e['iniciaram'],
            'concluiram' => $e['concluiram'],
            'taxa' => $e['iniciaram'] > 0 ? (int) round($e['concluiram'] * 100 / $e['iniciaram']) : null,
        ];
    }

    private static function dataCurta(string $data): string
    {
        return missoesData($data)->format('d/m/Y H:i');
    }

    /* ------------------------- Modelos ------------------------- */

    public function salvarModelo(array $e, ?int $id): void
    {
        $atual = $id !== null ? $this->repo->modelo($id) : null;
        if ($id !== null && !$atual) {
            throw new DomainException('Modelo não encontrado.', 404);
        }
        $d = $this->validarModelo($e);
        if ($this->repo->nomeModeloEmUso($d['nome'], $d['periodicidade'], $id)) {
            throw new DomainException('Já existe um modelo com esse nome nessa periodicidade.', 409);
        }
        if ($atual && (!$d['ativo'] || $d['periodicidade'] !== $atual['periodicidade'])) {
            $this->exigirModelosSuficientes($atual);
        }
        $this->repo->salvarModelo($d, $id);
    }

    public function definirModeloAtivo(int $id, bool $ativo): void
    {
        $modelo = $this->repo->modelo($id);
        if (!$modelo) {
            throw new DomainException('Modelo não encontrado.', 404);
        }
        if (!$ativo) {
            $this->exigirModelosSuficientes($modelo);
        }
        $this->repo->definirModeloAtivo($id, $ativo);
    }

    /** Tirar um modelo da geração não pode deixar menos modelos do que missões por período. */
    private function exigirModelosSuficientes(array $modelo): void
    {
        $tipo = $modelo['periodicidade'];
        if ($modelo['ativo'] && count($this->repo->modelos($tipo, true)) <= $this->servico->config()['qtd'][$tipo]) {
            throw new DomainException('Não é possível: sobrariam menos modelos ativos do que missões ' . self::PLURAL[$tipo] . ' por período.', 409);
        }
    }

    /** Exemplos para o formulário, antes de salvar. */
    public function previa(array $e): array
    {
        return $this->gerador()->exemplos($this->validarModelo($e) + ['id_modelo' => 0]);
    }

    private function validarModelo(array $e): array
    {
        $d = $this->validarComuns($e);
        $d['periodicidade'] = is_string($e['periodicidade'] ?? null) ? $e['periodicidade'] : '';
        if (!isset(MISSOES_PERIODICIDADES[$d['periodicidade']])) {
            throw new DomainException('Escolha a periodicidade.', 422);
        }
        $metrica = missoesMetrica($d['tipo_objetivo']);
        if (!in_array($d['periodicidade'], $metrica['periodicidades'], true)) {
            throw new DomainException('Esse objetivo não funciona em missões ' . self::PLURAL[$d['periodicidade']] . '.', 422);
        }

        $d['utilizar_topico'] = filter_var($e['utilizar_topico'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $temMarcador = str_contains($d['descricao'], '{topico}');
        if ($d['utilizar_topico'] && !$metrica['topico']) {
            throw new DomainException('Esse objetivo não pode ser restrito a um tópico.', 422);
        }
        if ($d['utilizar_topico'] !== $temMarcador) {
            throw new DomainException($temMarcador
                ? 'A descrição usa {topico}: marque a opção de sortear um tópico.'
                : 'Inclua {topico} na descrição para mostrar o tópico sorteado.', 422);
        }
        $sobras = preg_replace('/\{(quantidade|topico|[^{}|]+\|[^{}|]+)\}/u', '', $d['descricao']);
        if (preg_match('/[{}]/', (string) $sobras)) {
            throw new DomainException('Na descrição, use só {quantidade}, {topico} e {singular|plural}.', 422);
        }

        $objetivos = [];
        foreach (preg_split('/[\s,;]+/', is_scalar($e['objetivos'] ?? null) ? (string) $e['objetivos'] : '', -1, PREG_SPLIT_NO_EMPTY) as $o) {
            $objetivos[] = self::inteiro($o, 1, self::MAX_OBJETIVO, 'Os valores do objetivo devem ser números inteiros de 1 a ' . self::MAX_OBJETIVO . ', separados por vírgula.');
        }
        $objetivos = array_values(array_unique($objetivos));
        sort($objetivos);
        if (!$objetivos || count($objetivos) > 12) {
            throw new DomainException('Informe de 1 a 12 valores possíveis para o objetivo.', 422);
        }
        $d['objetivos'] = $objetivos;
        $d['objetivos_possiveis'] = implode(',', $objetivos);
        $d['xp_base'] = self::inteiro($e['xp_base'] ?? null, 0, self::MAX_XP, 'XP base: um número de 0 a ' . self::MAX_XP . '.');
        $d['xp_por_unidade'] = self::inteiro($e['xp_por_unidade'] ?? null, 0, self::MAX_XP, 'XP por unidade: um número de 0 a ' . self::MAX_XP . '.');
        $d['intervalo_minimo'] = self::inteiro($e['intervalo_minimo'] ?? null, 0, 10, 'Intervalo mínimo: um número de 0 a 10.');
        return $d;
    }

    /** Campos que modelos e missões especiais têm em comum. */
    private function validarComuns(array $e): array
    {
        $campo = static fn(string $c): string => is_scalar($e[$c] ?? null) ? (string) $e[$c] : '';
        $texto = static fn(string $c): string => trim(preg_replace(['/[\x00-\x1F\x7F]/u', '/\s+/u'], ' ', $campo($c)) ?? '');
        $d = [
            'nome' => $texto('nome'),
            'descricao' => $texto('descricao'),
            'tipo_objetivo' => $campo('tipo_objetivo'),
            'categoria' => $campo('categoria'),
            'dificuldade' => $campo('dificuldade'),
            'icone' => $campo('icone'),
            'ativo' => filter_var($e['ativo'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ];
        if (mb_strlen($d['nome']) < 3 || mb_strlen($d['nome']) > 80) {
            throw new DomainException('O nome deve ter entre 3 e 80 caracteres.', 422);
        }
        if (mb_strlen($d['descricao']) < 5 || mb_strlen($d['descricao']) > 255) {
            throw new DomainException('A descrição deve ter entre 5 e 255 caracteres.', 422);
        }
        if (missoesMetrica($d['tipo_objetivo']) === null) {
            throw new DomainException('Escolha um tipo de objetivo da lista.', 422);
        }
        if (!isset(MISSOES_CATEGORIAS[$d['categoria']])) {
            throw new DomainException('Escolha a categoria.', 422);
        }
        if (!isset(MISSOES_DIFICULDADES[$d['dificuldade']])) {
            throw new DomainException('Escolha a dificuldade.', 422);
        }
        if (!conquistaIconeExiste($d['icone'])) {
            throw new DomainException('Escolha um ícone da biblioteca.', 422);
        }
        return $d;
    }

    private static function inteiro($v, int $min, int $max, string $erro): int
    {
        $n = is_int($v) || is_string($v)
            ? filter_var(trim((string) $v), FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]])
            : false;
        if ($n === false) {
            throw new DomainException($erro, 422);
        }
        return $n;
    }

    /* ------------------------- Missões especiais ------------------------- */

    public function salvarEspecial(array $e, ?int $id): void
    {
        $agora = missoesAgora();
        $atual = $id !== null ? $this->repo->missaoEspecial($id) : null;
        if ($id !== null && !$atual) {
            throw new DomainException('Missão especial não encontrada.', 404);
        }
        if ($atual && missoesData($atual['data_expiracao']) <= $agora) {
            throw new DomainException('Essa missão já foi encerrada e fica só no histórico.', 409);
        }

        $d = $this->validarComuns($e) + ['tipo' => 'especial'];
        $d['objetivo'] = self::inteiro($e['objetivo'] ?? null, 1, self::MAX_OBJETIVO, 'Objetivo: um número de 1 a ' . self::MAX_OBJETIVO . '.');
        $d['recompensa_xp'] = self::inteiro($e['xp'] ?? null, 1, self::MAX_XP, 'Recompensa: um número de 1 a ' . self::MAX_XP . ' XP.');
        $d['id_topico'] = null;
        $nomeTopico = null;
        if (($e['id_topico'] ?? '') !== '') {
            $d['id_topico'] = self::inteiro($e['id_topico'], 1, PHP_INT_MAX, 'Tópico inválido.');
            $nomeTopico = array_column($this->repo->topicos(), 'nome', 'id')[$d['id_topico']] ?? null;
            if ($nomeTopico === null) {
                throw new DomainException('Tópico não encontrado.', 422);
            }
            if (!missoesMetrica($d['tipo_objetivo'])['topico']) {
                throw new DomainException('Esse objetivo não pode ser restrito a um tópico.', 422);
            }
        }
        $d['descricao'] = mb_substr(missoesDescricao($d['descricao'], $d['objetivo'], $nomeTopico), 0, 255);

        $inicio = self::dataDoFormulario($e['inicio'] ?? null, 'Informe a data de início.');
        $fim = self::dataDoFormulario($e['fim'] ?? null, 'Informe a data de encerramento.');
        if ($atual && missoesData($atual['data_inicio']) <= $agora) {
            $inicio = missoesData($atual['data_inicio']); // já começou: o início não muda mais
        } elseif ($inicio < $agora) {
            $inicio = $agora; // não conta atividades anteriores à criação
        }
        if ($fim <= $inicio) {
            throw new DomainException('O encerramento deve ser depois do início e no futuro.', 422);
        }
        if ($inicio->modify('+' . self::MAX_DIAS_ESPECIAL . ' days') < $fim) {
            throw new DomainException('Uma missão especial pode durar até ' . self::MAX_DIAS_ESPECIAL . ' dias.', 422);
        }
        if ($d['objetivo'] > $this->capacidade($d, $inicio, $fim)) {
            throw new DomainException('Esse objetivo é alto demais para o conteúdo do site ou para a duração da missão. Reduza o valor.', 422);
        }
        $d['data_inicio'] = $inicio->format(MISSOES_FORMATO_DATA);
        $d['data_expiracao'] = $fim->format(MISSOES_FORMATO_DATA);

        if ($id === null) {
            $this->repo->inserirMissao($d);
            return;
        }
        // Depois que alguém progrediu, só mudam textos, ícone, encerramento e situação
        if ($this->repo->alguemIniciou($id)) {
            foreach (['tipo_objetivo', 'objetivo', 'recompensa_xp', 'id_topico'] as $campo) {
                if (($atual[$campo] ?? null) !== $d[$campo]) {
                    throw new DomainException('Usuários já progrediram nesta missão: objetivo, tópico e recompensa não podem mais ser alterados.', 409);
                }
            }
        }
        $this->repo->atualizarEspecial($id, $d);
    }

    private function capacidade(array $d, DateTimeImmutable $inicio, DateTimeImmutable $fim): int
    {
        // Dias tocados pela missão: do dia do início ao dia do último instante
        $dias = (int) $inicio->setTime(0, 0)->diff($fim->modify('-1 second')->setTime(0, 0))->days + 1;
        return missoesCapacidade($d['tipo_objetivo'], $this->repo->conteudoDisponivel()
            + ['dias_restantes' => $dias, 'qtd_diaria' => $this->servico->config()['qtd']['diaria']], $d['id_topico']);
    }

    private static function dataDoFormulario($v, string $erro): DateTimeImmutable
    {
        $v = is_string($v) ? substr($v, 0, 16) : '';
        $data = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $v, new DateTimeZone(MISSOES_FUSO));
        if (!$data || $data->format('Y-m-d\TH:i') !== $v) {
            throw new DomainException($erro, 422);
        }
        return $data;
    }

    public function definirEspecialAtiva(int $id, bool $ativo): void
    {
        if (!$this->repo->missaoEspecial($id)) {
            throw new DomainException('Missão especial não encontrada.', 404);
        }
        $this->repo->definirEspecialAtiva($id, $ativo);
    }

    /* ------------------------- Configurações ------------------------- */

    private function configParaFormulario(): array
    {
        $c = $this->servico->config();
        $form = ['especiais_ativas' => $c['especiais_ativas']];
        foreach (array_keys(MISSOES_PERIODICIDADES) as $tipo) {
            $form[$tipo] = ['qtd' => $c['qtd'][$tipo], 'bonus' => $c['bonus'][$tipo], 'distribuicao' => $c['distribuicao'][$tipo],
                'limites' => $c['limites'][$tipo], 'qtd_maxima' => self::MAX_QTD[$tipo]];
        }
        return $form;
    }

    public function salvarConfig(array $e): void
    {
        $valores = ['especiais_ativas' => filter_var($e['especiais_ativas'] ?? false, FILTER_VALIDATE_BOOLEAN) ? '1' : '0'];
        foreach (self::PLURAL as $tipo => $nome) {
            $g = is_array($e[$tipo] ?? null) ? $e[$tipo] : [];
            $qtd = self::inteiro($g['qtd'] ?? null, 1, self::MAX_QTD[$tipo], "Quantidade de missões $nome: de 1 a " . self::MAX_QTD[$tipo] . '.');
            $ativos = count($this->repo->modelos($tipo, true));
            if ($qtd > $ativos) {
                throw new DomainException("Há só $ativos modelo(s) ativo(s) para missões $nome. Ative outros antes de aumentar a quantidade.", 422);
            }
            $valores["qtd_$tipo"] = (string) $qtd;
            $valores["bonus_$tipo"] = (string) self::inteiro($g['bonus'] ?? null, 0, self::MAX_XP, "Bônus das missões $nome: de 0 a " . self::MAX_XP . ' XP.');
            $pesos = [];
            foreach (MISSOES_DIFICULDADES as $dif => $rotulo) {
                $pesos[] = self::inteiro($g['distribuicao'][$dif] ?? null, 0, 10, "Distribuição das missões $nome: números de 0 a 10.");
                $erro = "Recompensa das missões $nome ($rotulo): de 0 a " . self::MAX_XP . ' XP.';
                $min = self::inteiro($g['limites'][$dif][0] ?? null, 0, self::MAX_XP, $erro);
                $max = self::inteiro($g['limites'][$dif][1] ?? null, 0, self::MAX_XP, $erro);
                if ($min > $max) {
                    throw new DomainException("Recompensa das missões $nome ($rotulo): o mínimo não pode passar do máximo.", 422);
                }
                $valores["xp_{$tipo}_{$dif}"] = "$min,$max";
            }
            if (array_sum($pesos) === 0) {
                throw new DomainException("Distribuição das missões $nome: ao menos uma dificuldade precisa ser maior que zero.", 422);
            }
            $valores["dist_$tipo"] = implode(',', $pesos);
        }
        $this->repo->salvarConfig($valores);
    }
}
