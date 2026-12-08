<?php
/**
 * Acesso a dados das missões (somente SQL; as regras ficam em ServicoMissoes e GeradorMissoes).
 * Datas sempre vindas do PHP em horário de Brasília; nunca NOW().
 */
require_once __DIR__ . '/periodos.php';

final class RepositorioMissoes
{
    private const COLUNAS_MODELO = ['nome', 'descricao', 'tipo_objetivo', 'periodicidade', 'categoria', 'dificuldade', 'objetivos_possiveis',
        'xp_base', 'xp_por_unidade', 'utilizar_topico', 'icone', 'intervalo_minimo', 'ativo'];

    public function __construct(private PDO $pdo)
    {
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    private function consultar(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function executar(string $sql, array $params = []): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    private static function marcas(array $lista): string
    {
        return implode(',', array_fill(0, count($lista), '?'));
    }

    /* ------------------------- Configurações ------------------------- */

    public function config(): array
    {
        return array_column($this->consultar('SELECT chave, valor FROM missoes_config'), 'valor', 'chave');
    }

    public function salvarConfig(array $valores): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO missoes_config (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = ?');
        $this->pdo->beginTransaction();
        try {
            foreach ($valores as $chave => $valor) {
                $stmt->execute([$chave, $valor, $valor]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /* ------------------------- Modelos ------------------------- */

    private static function normalizarModelo(array $l): array
    {
        foreach (['id_modelo', 'xp_base', 'xp_por_unidade', 'intervalo_minimo'] as $k) {
            $l[$k] = (int) $l[$k];
        }
        $l['utilizar_topico'] = (bool) $l['utilizar_topico'];
        $l['ativo'] = (bool) $l['ativo'];
        $l['objetivos'] = array_values(array_filter(array_map('intval', explode(',', $l['objetivos_possiveis'])), static fn($v) => $v > 0));
        return $l;
    }

    public function modelos(?string $periodicidade = null, bool $somenteAtivos = false): array
    {
        $onde = [];
        $params = [];
        if ($periodicidade !== null) {
            $onde[] = 'periodicidade = ?';
            $params[] = $periodicidade;
        }
        if ($somenteAtivos) {
            $onde[] = 'ativo = 1';
        }
        return array_map([self::class, 'normalizarModelo'], $this->consultar(
            'SELECT id_modelo, ' . implode(', ', self::COLUNAS_MODELO) . ' FROM missoes_modelos' . ($onde ? ' WHERE ' . implode(' AND ', $onde) : '')
            . " ORDER BY periodicidade, FIELD(categoria, 'aprendizagem', 'desempenho', 'exploracao', 'participacao', 'dedicacao'), dificuldade, nome",
            $params
        ));
    }

    public function modelo(int $id): ?array
    {
        $l = $this->consultar('SELECT id_modelo, ' . implode(', ', self::COLUNAS_MODELO) . ' FROM missoes_modelos WHERE id_modelo = ?', [$id]);
        return $l ? self::normalizarModelo($l[0]) : null;
    }

    public function nomeModeloEmUso(string $nome, string $periodicidade, ?int $excetoId): bool
    {
        return (bool) $this->consultar('SELECT 1 FROM missoes_modelos WHERE nome = ? AND periodicidade = ? AND id_modelo <> ? LIMIT 1', [$nome, $periodicidade, $excetoId ?? 0]);
    }

    public function salvarModelo(array $d, ?int $id): int
    {
        $valores = array_map(static fn($c) => is_bool($d[$c]) ? (int) $d[$c] : $d[$c], self::COLUNAS_MODELO);
        if ($id === null) {
            $this->executar('INSERT INTO missoes_modelos (codigo, ' . implode(', ', self::COLUNAS_MODELO) . ') VALUES (?, ' . self::marcas(self::COLUNAS_MODELO) . ')',
                array_merge(['adm_' . bin2hex(random_bytes(6))], $valores));
            return (int) $this->pdo->lastInsertId();
        }
        $this->executar('UPDATE missoes_modelos SET ' . implode(' = ?, ', self::COLUNAS_MODELO) . ' = ? WHERE id_modelo = ?', array_merge($valores, [$id]));
        return $id;
    }

    public function definirModeloAtivo(int $id, bool $ativo): void
    {
        $this->executar('UPDATE missoes_modelos SET ativo = ? WHERE id_modelo = ?', [$ativo ? 1 : 0, $id]);
    }

    /* ------------------------- Períodos e geração ------------------------- */

    /** Período já gerado (ou null). Busca pela chave única: barata o bastante para rodar a cada acesso. */
    public function periodo(string $tipo, DateTimeImmutable $inicio): ?array
    {
        $l = $this->consultar('SELECT id_periodo, tipo_periodo, data_inicio, data_expiracao, quantidade_missoes, recompensa_bonus
            FROM missoes_periodos WHERE tipo_periodo = ? AND data_inicio = ?', [$tipo, $inicio->format(MISSOES_FORMATO_DATA)]);
        return $l[0] ?? null;
    }

    /** Reserva o período. null = outra requisição já o reservou (a chave única faz esta esperar por aquela). */
    public function reservarPeriodo(string $tipo, DateTimeImmutable $inicio, DateTimeImmutable $fim, int $bonus, DateTimeImmutable $agora): ?int
    {
        $n = $this->executar('INSERT IGNORE INTO missoes_periodos (tipo_periodo, data_inicio, data_expiracao, quantidade_missoes, recompensa_bonus, data_geracao) VALUES (?, ?, ?, 0, ?, ?)',
            [$tipo, $inicio->format(MISSOES_FORMATO_DATA), $fim->format(MISSOES_FORMATO_DATA), $bonus, $agora->format(MISSOES_FORMATO_DATA)]);
        return $n > 0 ? (int) $this->pdo->lastInsertId() : null;
    }

    public function definirQuantidade(int $idPeriodo, int $quantidade): void
    {
        $this->executar('UPDATE missoes_periodos SET quantidade_missoes = ? WHERE id_periodo = ?', [$quantidade, $idPeriodo]);
    }

    public function inserirMissao(array $m): int
    {
        $this->executar('INSERT INTO missoes (tipo, id_periodo, id_modelo, nome, descricao, tipo_objetivo, objetivo, recompensa_xp, dificuldade, categoria, id_topico, icone, data_inicio, data_expiracao, ativo)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$m['tipo'], $m['id_periodo'] ?? null, $m['id_modelo'] ?? null, $m['nome'], $m['descricao'], $m['tipo_objetivo'], $m['objetivo'], $m['recompensa_xp'],
                $m['dificuldade'], $m['categoria'], $m['id_topico'], $m['icone'], $m['data_inicio'], $m['data_expiracao'], ($m['ativo'] ?? true) ? 1 : 0]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Modelos e tópicos usados nos últimos períodos, para evitar repetição.
     * @return array{modelos: array<int,int>, topicos: array<int,int>} id => há quantos períodos (1 = o anterior)
     */
    public function usadosRecentemente(string $tipo, DateTimeImmutable $antesDe, int $periodos = 10): array
    {
        $ids = array_column($this->consultar('SELECT id_periodo FROM missoes_periodos WHERE tipo_periodo = ? AND data_inicio < ? ORDER BY data_inicio DESC LIMIT ' . $periodos,
            [$tipo, $antesDe->format(MISSOES_FORMATO_DATA)]), 'id_periodo');
        $r = ['modelos' => [], 'topicos' => []];
        if (!$ids) {
            return $r;
        }
        $distancia = array_flip(array_map('intval', $ids));
        foreach ($this->consultar('SELECT id_periodo, id_modelo, id_topico FROM missoes WHERE id_periodo IN (' . self::marcas($ids) . ')', $ids) as $l) {
            $d = $distancia[(int) $l['id_periodo']] + 1;
            foreach (['modelos' => 'id_modelo', 'topicos' => 'id_topico'] as $grupo => $campo) {
                if ($l[$campo] !== null) {
                    $r[$grupo][(int) $l[$campo]] = min($d, $r[$grupo][(int) $l[$campo]] ?? $d);
                }
            }
        }
        return $r;
    }

    /** Conteúdo publicado do site: base para só gerar objetivos possíveis. Roda apenas na geração. */
    public function conteudoDisponivel(): array
    {
        $topicos = [];
        $total = ['artigos' => 0, 'artigos_completos' => 0, 'perguntas' => 0, 'dificeis' => 0];
        $linhas = $this->consultar("SELECT t.id, t.nameTopic, t.tipoTopic, COUNT(*) AS artigos, SUM(q.n >= 2) AS artigos_completos, SUM(q.n) AS perguntas, SUM(q.dificeis) AS dificeis
            FROM topiccards t
            JOIN artigo a ON a.id_topic = t.id AND a.avaliacao_adm = 'Aprovado'
            JOIN (SELECT id_artigo, COUNT(*) AS n, SUM(dificuldade = 'dificil') AS dificeis FROM quiz_pergunta GROUP BY id_artigo) q ON q.id_artigo = a.id
            GROUP BY t.id, t.nameTopic, t.tipoTopic");
        foreach ($linhas as $l) {
            $t = ['nome' => $l['nameTopic'], 'area' => $l['tipoTopic']];
            foreach (array_keys($total) as $k) {
                $t[$k] = (int) $l[$k];
                $total[$k] += $t[$k];
            }
            $topicos[(int) $l['id']] = $t;
        }
        // Ninguém progride com as próprias publicações: conta o que sobra até para o autor que mais publicou.
        $porAutor = array_map('intval', array_column($this->consultar("SELECT COUNT(*) AS n FROM postagens_forum WHERE avaliacao_adm = 'Aprovado' GROUP BY nome_usuario_post"), 'n'));
        return [
            'topicos' => $topicos,
            'total' => $total,
            'autores' => count($porAutor),
            'posts_de_outros' => $porAutor ? array_sum($porAutor) - max($porAutor) : 0,
        ];
    }

    public function topicos(): array
    {
        return array_map(static fn($l) => ['id' => (int) $l['id'], 'nome' => $l['nameTopic']],
            $this->consultar('SELECT id, nameTopic FROM topiccards ORDER BY nameTopic'));
    }

    /* ------------------------- Missões e progresso ------------------------- */

    private static function normalizarMissao(array $l): array
    {
        foreach (['id_missao', 'id_periodo', 'id_modelo', 'objetivo', 'recompensa_xp', 'id_topico', 'progresso', 'xp_recebido'] as $k) {
            if (isset($l[$k])) {
                $l[$k] = (int) $l[$k];
            }
        }
        foreach (['ativo', 'concluida'] as $k) {
            if (array_key_exists($k, $l)) {
                $l[$k] = (bool) $l[$k];
            }
        }
        return $l;
    }

    private const SELECT_COM_PROGRESSO = 'SELECT m.*, COALESCE(mu.progresso, 0) AS progresso, COALESCE(mu.concluida, 0) AS concluida,
            COALESCE(mu.xp_recebido, 0) AS xp_recebido, mu.data_conclusao
        FROM missoes m
        LEFT JOIN missoes_usuario mu ON mu.id_missao = m.id_missao AND mu.email_usuario = ? ';

    /** Missões em vigor com o progresso do usuário (sem linha de progresso = zero). Uma consulta. */
    public function vigentes(string $email, DateTimeImmutable $agora, bool $comEspeciais): array
    {
        $t = $agora->format(MISSOES_FORMATO_DATA);
        return array_map([self::class, 'normalizarMissao'], $this->consultar(self::SELECT_COM_PROGRESSO
            . 'WHERE m.data_expiracao > ? AND m.data_inicio <= ? AND m.ativo = 1' . ($comEspeciais ? '' : " AND m.tipo <> 'especial'")
            . ' ORDER BY m.id_missao', [$email, $t, $t]));
    }

    /** Missões já encerradas (histórico do usuário). */
    public function encerradas(string $email, DateTimeImmutable $agora, DateTimeImmutable $desde, int $limite): array
    {
        return array_map([self::class, 'normalizarMissao'], $this->consultar(self::SELECT_COM_PROGRESSO
            . 'WHERE m.data_expiracao > ? AND m.data_expiracao <= ? AND (m.ativo = 1 OR mu.concluida = 1)
            ORDER BY m.data_expiracao DESC, m.tipo, m.id_missao LIMIT ' . $limite,
            [$email, $desde->format(MISSOES_FORMATO_DATA), $agora->format(MISSOES_FORMATO_DATA)]));
    }

    /**
     * Trava o usuário até o fim da transação (linha de userpoints). Duas atividades simultâneas do mesmo
     * usuário passam a ser processadas uma de cada vez, então o bônus do período nunca se perde nem dobra.
     */
    public function travarUsuario(string $email): bool
    {
        $sql = 'SELECT 1 FROM userpoints WHERE emailPoints = ? FOR UPDATE';
        if ($this->consultar($sql, [$email])) {
            return true;
        }
        $this->executar('INSERT IGNORE INTO userpoints (emailPoints, userPoints) VALUES (?, 0)', [$email]);
        return (bool) $this->consultar($sql, [$email]);
    }

    /** Registra uma atividade. false = essa atividade já tinha sido contabilizada. */
    public function registrarEvento(string $email, array $e, DateTimeImmutable $agora): bool
    {
        return $this->executar('INSERT IGNORE INTO gamificacao_eventos (email_usuario, tipo, chave, referencia, id_topico, alvo, valor, ocorrido_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$email, $e['tipo'], $e['chave'], $e['referencia'], $e['id_topico'] ?? null, $e['alvo'] ?? null, $e['valor'] ?? 0, $agora->format(MISSOES_FORMATO_DATA)]) > 0;
    }

    /** Atividades do usuário desde uma data, em ordem de registro. */
    public function eventosDesde(string $email, string $desde): array
    {
        return $this->consultar('SELECT e.tipo, e.referencia, e.id_topico, e.alvo, e.valor, e.ocorrido_em, DATE(e.ocorrido_em) AS dia, t.tipoTopic AS area
            FROM gamificacao_eventos e LEFT JOIN topiccards t ON t.id = e.id_topico
            WHERE e.email_usuario = ? AND e.ocorrido_em >= ? ORDER BY e.id', [$email, $desde]);
    }

    /** Valor das métricas que dependem das próprias missões diárias. */
    public function valorInterno(string $metrica, string $email, string $inicio, string $fim): int
    {
        if ($metrica === 'missoes_diarias') {
            $sql = "SELECT COUNT(*) AS n FROM missoes_usuario mu JOIN missoes m ON m.id_missao = mu.id_missao AND m.tipo = 'diaria'
                WHERE mu.email_usuario = ? AND mu.concluida = 1 AND mu.data_conclusao >= ? AND mu.data_conclusao < ?";
        } else {
            $sql = "SELECT COUNT(*) AS n FROM missoes_bonus mb JOIN missoes_periodos mp ON mp.id_periodo = mb.id_periodo AND mp.tipo_periodo = 'diaria'
                WHERE mb.email_usuario = ? AND mp.data_inicio >= ? AND mp.data_inicio < ?";
        }
        return (int) $this->consultar($sql, [$email, $inicio, $fim])[0]['n'];
    }

    public function gravarProgresso(string $email, int $idMissao, int $progresso, DateTimeImmutable $agora): void
    {
        $t = $agora->format(MISSOES_FORMATO_DATA);
        $this->executar('INSERT INTO missoes_usuario (email_usuario, id_missao, progresso, data_atualizacao) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE progresso = GREATEST(progresso, ?), data_atualizacao = ?', [$email, $idMissao, $progresso, $t, $progresso, $t]);
    }

    /** Conclui a missão. true só na primeira vez: é a condição para pagar o XP. */
    public function concluir(string $email, int $idMissao, int $xp, DateTimeImmutable $agora): bool
    {
        return $this->executar('UPDATE missoes_usuario SET concluida = 1, xp_recebido = ?, data_conclusao = ? WHERE email_usuario = ? AND id_missao = ? AND concluida = 0',
            [$xp, $agora->format(MISSOES_FORMATO_DATA), $email, $idMissao]) === 1;
    }

    public function contarConcluidasNoPeriodo(string $email, int $idPeriodo): int
    {
        return (int) $this->consultar('SELECT COUNT(*) AS n FROM missoes_usuario mu JOIN missoes m ON m.id_missao = mu.id_missao
            WHERE m.id_periodo = ? AND mu.email_usuario = ? AND mu.concluida = 1', [$idPeriodo, $email])[0]['n'];
    }

    /** Sequência que o usuário tinha no período que começa em $inicio (0 = não concluiu aquele período). */
    public function sequenciaNoPeriodo(string $email, string $tipo, DateTimeImmutable $inicio): int
    {
        $l = $this->consultar('SELECT mb.sequencia FROM missoes_periodos mp JOIN missoes_bonus mb ON mb.id_periodo = mp.id_periodo AND mb.email_usuario = ?
            WHERE mp.tipo_periodo = ? AND mp.data_inicio = ?', [$email, $tipo, $inicio->format(MISSOES_FORMATO_DATA)]);
        return (int) ($l[0]['sequencia'] ?? 0);
    }

    /** Concede o bônus do período. true só na primeira vez. */
    public function concederBonus(string $email, int $idPeriodo, int $xp, int $sequencia, DateTimeImmutable $agora): bool
    {
        return $this->executar('INSERT IGNORE INTO missoes_bonus (email_usuario, id_periodo, xp_recebido, sequencia, data_concessao) VALUES (?, ?, ?, ?, ?)',
            [$email, $idPeriodo, $xp, $sequencia, $agora->format(MISSOES_FORMATO_DATA)]) === 1;
    }

    /** Bônus já recebidos pelo usuário nos períodos informados: id_periodo => linha. */
    public function bonusRecebidos(string $email, array $idsPeriodos): array
    {
        if (!$idsPeriodos) {
            return [];
        }
        $l = $this->consultar('SELECT id_periodo, xp_recebido, sequencia FROM missoes_bonus WHERE email_usuario = ? AND id_periodo IN (' . self::marcas($idsPeriodos) . ')',
            array_merge([$email], array_values($idsPeriodos)));
        return array_column($l, null, 'id_periodo');
    }

    /** XP recebido de missões e bônus desde uma data. */
    public function xpDesde(string $email, DateTimeImmutable $desde): int
    {
        $t = $desde->format(MISSOES_FORMATO_DATA);
        return (int) $this->consultar('SELECT (SELECT COALESCE(SUM(xp_recebido), 0) FROM missoes_usuario WHERE email_usuario = ? AND concluida = 1 AND data_conclusao >= ?)
            + (SELECT COALESCE(SUM(xp_recebido), 0) FROM missoes_bonus WHERE email_usuario = ? AND data_concessao >= ?) AS xp', [$email, $t, $email, $t])[0]['xp'];
    }

    /** Um artigo com quiz que o usuário ainda não respondeu (destino do botão das missões de quiz). */
    public function artigoSugerido(string $email): ?int
    {
        $l = $this->consultar("SELECT a.id FROM artigo a
            WHERE a.avaliacao_adm = 'Aprovado'
              AND (SELECT COUNT(*) FROM quiz_pergunta q WHERE q.id_artigo = a.id) >= 2
              AND NOT EXISTS (SELECT 1 FROM usuario_progresso up WHERE up.id_artigo = a.id AND up.email_usuario = ?)
            ORDER BY a.id DESC LIMIT 1", [$email]);
        return $l ? (int) $l[0]['id'] : null;
    }

    /* ------------------------- Avisos de conclusão ------------------------- */

    public function missoesNaoAvisadas(string $email): array
    {
        return array_map([self::class, 'normalizarMissao'], $this->consultar('SELECT m.*, mu.progresso, mu.concluida, mu.xp_recebido, mu.data_conclusao
            FROM missoes_usuario mu JOIN missoes m ON m.id_missao = mu.id_missao
            WHERE mu.email_usuario = ? AND mu.concluida = 1 AND mu.notificada_em IS NULL ORDER BY mu.data_conclusao, mu.id LIMIT 30', [$email]));
    }

    public function bonusNaoAvisados(string $email): array
    {
        return $this->consultar('SELECT mb.id_periodo, mb.xp_recebido, mb.sequencia, mp.tipo_periodo FROM missoes_bonus mb JOIN missoes_periodos mp ON mp.id_periodo = mb.id_periodo
            WHERE mb.email_usuario = ? AND mb.notificado_em IS NULL ORDER BY mb.id LIMIT 30', [$email]);
    }

    /** Marca avisos como vistos (só os do próprio usuário). */
    public function marcarAvisados(string $email, array $idsMissoes, array $idsPeriodos, DateTimeImmutable $agora): int
    {
        $t = $agora->format(MISSOES_FORMATO_DATA);
        $n = 0;
        if ($idsMissoes) {
            $n += $this->executar('UPDATE missoes_usuario SET notificada_em = ? WHERE email_usuario = ? AND notificada_em IS NULL AND concluida = 1 AND id_missao IN (' . self::marcas($idsMissoes) . ')',
                array_merge([$t, $email], $idsMissoes));
        }
        if ($idsPeriodos) {
            $n += $this->executar('UPDATE missoes_bonus SET notificado_em = ? WHERE email_usuario = ? AND notificado_em IS NULL AND id_periodo IN (' . self::marcas($idsPeriodos) . ')',
                array_merge([$t, $email], $idsPeriodos));
        }
        return $n;
    }

    /* ------------------------- Painel administrativo ------------------------- */

    /** Missões dos períodos informados. */
    public function missoesDosPeriodos(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        return array_map([self::class, 'normalizarMissao'],
            $this->consultar('SELECT * FROM missoes WHERE id_periodo IN (' . self::marcas($ids) . ') ORDER BY id_missao', array_values($ids)));
    }

    /** Missões especiais, das mais recentes para as mais antigas. */
    public function especiais(int $limite): array
    {
        return array_map([self::class, 'normalizarMissao'],
            $this->consultar("SELECT * FROM missoes WHERE tipo = 'especial' ORDER BY data_inicio DESC, id_missao DESC LIMIT " . $limite));
    }

    /** Quantos usuários iniciaram e concluíram cada missão (só as da página exibida; uma consulta, por índice). */
    public function estatisticas(array $idsMissoes): array
    {
        if (!$idsMissoes) {
            return [];
        }
        $mapa = [];
        foreach ($this->consultar('SELECT id_missao, COUNT(*) AS iniciaram, SUM(concluida) AS concluiram FROM missoes_usuario WHERE id_missao IN (' . self::marcas($idsMissoes) . ') GROUP BY id_missao', $idsMissoes) as $l) {
            $mapa[(int) $l['id_missao']] = ['iniciaram' => (int) $l['iniciaram'], 'concluiram' => (int) $l['concluiram']];
        }
        return $mapa;
    }

    /** Períodos gerados, do mais recente ao mais antigo, e quantos usuários receberam o bônus de cada um. */
    public function periodosComBonus(string $tipo, int $limite, int $pular): array
    {
        return $this->consultar('SELECT mp.id_periodo, mp.data_inicio, mp.data_expiracao, mp.recompensa_bonus,
                (SELECT COUNT(*) FROM missoes_bonus mb WHERE mb.id_periodo = mp.id_periodo) AS ganhadores
            FROM missoes_periodos mp WHERE mp.tipo_periodo = ? ORDER BY mp.data_inicio DESC LIMIT ' . $limite . ' OFFSET ' . $pular, [$tipo]);
    }

    public function missaoEspecial(int $id): ?array
    {
        $l = $this->consultar("SELECT * FROM missoes WHERE id_missao = ? AND tipo = 'especial'", [$id]);
        return $l ? self::normalizarMissao($l[0]) : null;
    }

    public function alguemIniciou(int $idMissao): bool
    {
        return (bool) $this->consultar('SELECT 1 FROM missoes_usuario WHERE id_missao = ? LIMIT 1', [$idMissao]);
    }

    public function atualizarEspecial(int $id, array $m): void
    {
        $this->executar("UPDATE missoes SET nome = ?, descricao = ?, tipo_objetivo = ?, objetivo = ?, recompensa_xp = ?, dificuldade = ?, categoria = ?, id_topico = ?, icone = ?,
            data_inicio = ?, data_expiracao = ?, ativo = ? WHERE id_missao = ? AND tipo = 'especial'",
            [$m['nome'], $m['descricao'], $m['tipo_objetivo'], $m['objetivo'], $m['recompensa_xp'], $m['dificuldade'], $m['categoria'], $m['id_topico'], $m['icone'],
                $m['data_inicio'], $m['data_expiracao'], $m['ativo'] ? 1 : 0, $id]);
    }

    public function definirEspecialAtiva(int $id, bool $ativo): void
    {
        $this->executar("UPDATE missoes SET ativo = ? WHERE id_missao = ? AND tipo = 'especial'", [$ativo ? 1 : 0, $id]);
    }
}
