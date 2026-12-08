<?php
/**
 * Acesso a dados das conquistas (somente SQL; regras ficam no ServicoConquistas).
 * Todas as consultas usam prepared statements; nomes de colunas/ordens vêm de listas fixas.
 */
final class RepositorioConquistas
{
    private const CAMPOS = 'c.id_conquista, c.codigo, c.nome, c.descricao, c.icone, c.categoria, c.tipo_objetivo,
        c.valor_necessario, c.id_camada, c.ativo, c.data_criacao, c.data_atualizacao,
        cam.nome_camada, cam.xp_necessario AS xp_camada';

    public function __construct(private PDO $pdo)
    {
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /** Catálogo (com a meta efetiva já resolvida: camada => XP da camada). */
    public function listar(bool $somenteAtivas = false): array
    {
        $sql = 'SELECT ' . self::CAMPOS . ' FROM conquistas c LEFT JOIN camadas cam ON cam.id = c.id_camada'
            . ($somenteAtivas ? ' WHERE c.ativo = 1' : '')
            . " ORDER BY FIELD(c.categoria, 'camadas', 'quiz', 'conteudo', 'comunidade', 'reconhecimento', 'xp', 'missoes'), c.tipo_objetivo,
                 COALESCE(cam.xp_necessario, c.valor_necessario), c.id_conquista";
        return array_map([self::class, 'normalizar'], $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC));
    }

    public function obter(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::CAMPOS . ' FROM conquistas c LEFT JOIN camadas cam ON cam.id = c.id_camada WHERE c.id_conquista = ?');
        $stmt->execute([$id]);
        $linha = $stmt->fetch(PDO::FETCH_ASSOC);
        return $linha ? self::normalizar($linha) : null;
    }

    /** Conquistas ativas de algumas métricas que o usuário AINDA não tem. */
    public function ativasNaoDesbloqueadas(string $email, array $metricas): array
    {
        if (!$metricas) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($metricas), '?'));
        $stmt = $this->pdo->prepare('SELECT ' . self::CAMPOS . "
            FROM conquistas c LEFT JOIN camadas cam ON cam.id = c.id_camada
            WHERE c.ativo = 1 AND c.tipo_objetivo IN ($marcas)
              AND NOT EXISTS (SELECT 1 FROM conquistas_usuario cu WHERE cu.id_conquista = c.id_conquista AND cu.email_usuario = ?)");
        $stmt->execute(array_merge(array_values($metricas), [$email]));
        return array_map([self::class, 'normalizar'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Valor atual de uma métrica para um usuário verificado (null = usuário inexistente/não verificado). */
    public function valorMetrica(string $email, string $metrica): ?int
    {
        $stmt = $this->pdo->prepare('SELECT ' . conquistasMetricaSql($metrica) . ' AS valor FROM user u WHERE u.email = ? AND u.email_verified = 1');
        $stmt->execute([$email]);
        $valor = $stmt->fetchColumn();
        return $valor === false ? null : (int) $valor;
    }

    /** Todas as métricas de um usuário numa única consulta (página de progresso). */
    public function todasMetricas(string $email): ?array
    {
        $colunas = [];
        foreach (array_keys(conquistasMetricasDefinicoes()) as $chave) {
            $colunas[] = conquistasMetricaSql($chave) . ' AS `' . $chave . '`';
        }
        $stmt = $this->pdo->prepare('SELECT ' . implode(', ', $colunas) . ' FROM user u WHERE u.email = ? AND u.email_verified = 1');
        $stmt->execute([$email]);
        $linha = $stmt->fetch(PDO::FETCH_ASSOC);
        return $linha ? array_map('intval', $linha) : null;
    }

    /**
     * Concede (idempotente): o índice único (email, conquista) + INSERT IGNORE impede duplicar,
     * inclusive com duas requisições simultâneas. Devolve os ids efetivamente concedidos agora.
     */
    public function conceder(string $email, array $idsConquistas, bool $retroativa): array
    {
        $novos = [];
        $stmt = $this->pdo->prepare('INSERT IGNORE INTO conquistas_usuario (email_usuario, id_conquista, data_desbloqueio, retroativa) VALUES (?, ?, NOW(), ?)');
        foreach ($idsConquistas as $id) {
            $stmt->execute([$email, (int) $id, $retroativa ? 1 : 0]);
            if ($stmt->rowCount() > 0) {
                $novos[] = (int) $id;
            }
        }
        return $novos;
    }

    /** Concessão em lote para todos os usuários verificados que já cumprem a meta. Devolve quantos receberam. */
    public function concederEmLote(array $conquista): int
    {
        $meta = self::metaEfetiva($conquista);
        if ($meta === null) {
            return 0;
        }
        $stmt = $this->pdo->prepare('INSERT IGNORE INTO conquistas_usuario (email_usuario, id_conquista, data_desbloqueio, retroativa)
            SELECT u.email, ?, NOW(), 1 FROM user u
            WHERE u.email_verified = 1 AND ' . conquistasMetricaSql($conquista['tipo_objetivo']) . ' >= ?');
        $stmt->execute([(int) $conquista['id_conquista'], $meta]);
        return $stmt->rowCount();
    }

    /** Desbloqueios do usuário (id => data), só de conquistas ativas. */
    public function desbloqueios(string $email): array
    {
        $stmt = $this->pdo->prepare('SELECT cu.id_conquista, cu.data_desbloqueio, cu.retroativa FROM conquistas_usuario cu
            JOIN conquistas c ON c.id_conquista = cu.id_conquista AND c.ativo = 1 WHERE cu.email_usuario = ?');
        $stmt->execute([$email]);
        $mapa = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $l) {
            $mapa[(int) $l['id_conquista']] = ['data' => $l['data_desbloqueio'], 'retroativa' => (bool) $l['retroativa']];
        }
        return $mapa;
    }

    public function contarDesbloqueadas(string $email): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM conquistas_usuario cu JOIN conquistas c ON c.id_conquista = cu.id_conquista AND c.ativo = 1 WHERE cu.email_usuario = ?');
        $stmt->execute([$email]);
        return (int) $stmt->fetchColumn();
    }

    public function contarAtivas(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM conquistas WHERE ativo = 1')->fetchColumn();
    }

    /** Desbloqueios ainda não notificados (conquistas ativas), mais antigos primeiro. */
    public function pendentesDeNotificacao(string $email, int $limite = 50): array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::CAMPOS . ', cu.data_desbloqueio, cu.retroativa
            FROM conquistas_usuario cu
            JOIN conquistas c ON c.id_conquista = cu.id_conquista AND c.ativo = 1
            LEFT JOIN camadas cam ON cam.id = c.id_camada
            WHERE cu.email_usuario = ? AND cu.notificada_em IS NULL
            ORDER BY cu.data_desbloqueio, cu.id LIMIT ' . max(1, min(100, $limite)));
        $stmt->execute([$email]);
        return array_map([self::class, 'normalizar'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Marca como vistas (só as do próprio usuário). */
    public function marcarNotificadas(string $email, array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($i) => $i > 0)));
        if (!$ids) {
            return 0;
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare("UPDATE conquistas_usuario SET notificada_em = NOW()
            WHERE email_usuario = ? AND notificada_em IS NULL AND id_conquista IN ($marcas)");
        $stmt->execute(array_merge([$email], $ids));
        return $stmt->rowCount();
    }

    /** Quantos usuários desbloquearam cada conquista (uma consulta agregada). */
    public function contagemDesbloqueios(): array
    {
        $mapa = [];
        foreach ($this->pdo->query('SELECT id_conquista, COUNT(*) AS n FROM conquistas_usuario GROUP BY id_conquista')->fetchAll(PDO::FETCH_ASSOC) as $l) {
            $mapa[(int) $l['id_conquista']] = (int) $l['n'];
        }
        return $mapa;
    }

    public function nomeEmUso(string $nome, ?int $excetoId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM conquistas WHERE nome = ? AND id_conquista <> ? LIMIT 1');
        $stmt->execute([$nome, $excetoId ?? 0]);
        return (bool) $stmt->fetchColumn();
    }

    public function criar(array $d): int
    {
        $this->pdo->prepare('INSERT INTO conquistas (codigo, nome, descricao, icone, categoria, tipo_objetivo, valor_necessario, id_camada, ativo)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$d['codigo'], $d['nome'], $d['descricao'], $d['icone'], $d['categoria'], $d['tipo_objetivo'],
                $d['valor_necessario'], $d['id_camada'], $d['ativo'] ? 1 : 0]);
        return (int) $this->pdo->lastInsertId();
    }

    public function atualizar(int $id, array $d): void
    {
        $this->pdo->prepare('UPDATE conquistas SET nome = ?, descricao = ?, icone = ?, categoria = ?, tipo_objetivo = ?,
            valor_necessario = ?, id_camada = ?, ativo = ? WHERE id_conquista = ?')
            ->execute([$d['nome'], $d['descricao'], $d['icone'], $d['categoria'], $d['tipo_objetivo'],
                $d['valor_necessario'], $d['id_camada'], $d['ativo'] ? 1 : 0, $id]);
    }

    public function definirAtivo(int $id, bool $ativo): void
    {
        $this->pdo->prepare('UPDATE conquistas SET ativo = ? WHERE id_conquista = ?')->execute([$ativo ? 1 : 0, $id]);
    }

    public function camadas(): array
    {
        return $this->pdo->query('SELECT id, nome_camada, xp_necessario FROM camadas ORDER BY xp_necessario, id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function camadaExiste(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM camadas WHERE id = ?');
        $stmt->execute([$id]);
        return (bool) $stmt->fetchColumn();
    }

    /** Meta numérica efetiva: XP da camada para "camada"; senão valor_necessario. */
    public static function metaEfetiva(array $c): ?int
    {
        if ($c['tipo_objetivo'] === 'camada') {
            return $c['xp_camada'] !== null ? (int) $c['xp_camada'] : null;
        }
        return $c['valor_necessario'] !== null ? (int) $c['valor_necessario'] : null;
    }

    private static function normalizar(array $l): array
    {
        foreach (['id_conquista', 'valor_necessario', 'id_camada', 'xp_camada'] as $k) {
            if (array_key_exists($k, $l) && $l[$k] !== null) {
                $l[$k] = (int) $l[$k];
            }
        }
        $l['ativo'] = (bool) ($l['ativo'] ?? false);
        if (isset($l['retroativa'])) {
            $l['retroativa'] = (bool) $l['retroativa'];
        }
        return $l;
    }
}
