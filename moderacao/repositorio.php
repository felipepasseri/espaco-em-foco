<?php
/**
 * Persistência da moderação.
 *
 * - moderacao_conteudo:     estado atual (fonte da verdade do fluxo de moderação)
 * - moderacao_analise_ia:   histórico append-only das análises da IA (auditoria)
 * - moderacao_decisao_adm:  histórico append-only das decisões humanas
 * - avaliacao_adm (postagens_forum / artigo): flag de PUBLICAÇÃO já usada em todo o
 *   site ('Aprovado' = publicado). É sempre atualizada na mesma transação que o
 *   status de moderação, para que as consultas existentes continuem corretas.
 */

require_once __DIR__ . '/politica.php';
require_once __DIR__ . '/regras.php';

final class RepositorioModeracao
{
    private PDO $pdo;

    private const TABELAS = [
        'post' => 'postagens_forum',
        'artigo' => 'artigo',
    ];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    private static function tabela(string $tipo): string
    {
        if (!isset(self::TABELAS[$tipo])) {
            throw new InvalidArgumentException('Tipo de conteúdo inválido.');
        }
        return self::TABELAS[$tipo];
    }

    /** Atualiza a flag de publicação conforme o status de moderação. */
    private function sincronizarPublicacao(string $tipo, int $id, string $status): void
    {
        $valor = MODERACAO_STATUS[$status]['publicacao'] ?? 'Em Analise';
        $tabela = self::tabela($tipo);
        $this->pdo->prepare("UPDATE {$tabela} SET avaliacao_adm = ? WHERE id = ?")->execute([$valor, $id]);
    }

    private function executarEmTransacao(callable $fn)
    {
        $propria = !$this->pdo->inTransaction();
        if ($propria) {
            $this->pdo->beginTransaction();
        }
        try {
            $r = $fn();
            if ($propria) {
                $this->pdo->commit();
            }
            return $r;
        } catch (Throwable $e) {
            if ($propria && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function estado(string $tipo, int $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM moderacao_conteudo WHERE tipo_conteudo = ? AND id_conteudo = ?");
        $stmt->execute([$tipo, $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Garante o registro de moderação de um conteúdo legado (sem linha ainda),
     * derivando o status da flag de publicação.
     */
    public function garantirRegistro(string $tipo, int $id): void
    {
        $tabela = self::tabela($tipo);
        $this->pdo->prepare("
            INSERT IGNORE INTO moderacao_conteudo (tipo_conteudo, id_conteudo, status, decidido_por)
            SELECT ?, id,
                   CASE avaliacao_adm WHEN 'Aprovado' THEN 'APROVADO' WHEN 'Reprovado' THEN 'REPROVADO_ADM' ELSE 'AGUARDANDO_IA' END,
                   CASE WHEN avaliacao_adm IN ('Aprovado','Reprovado') THEN 'adm' ELSE NULL END
            FROM {$tabela} WHERE id = ?
        ")->execute([$tipo, $id]);
    }

    /** Conteúdo novo entra na fila da IA (deve rodar na mesma transação da criação). */
    public function enfileirarNovo(string $tipo, int $id): void
    {
        self::tabela($tipo);
        $this->pdo->prepare("
            INSERT INTO moderacao_conteudo (tipo_conteudo, id_conteudo, status)
            VALUES (?, ?, 'AGUARDANDO_IA')
            ON DUPLICATE KEY UPDATE status = 'AGUARDANDO_IA', tentativas_ia = 0, proxima_tentativa_em = NULL,
                                    processando_ate = NULL, ultimo_erro = NULL, decidido_por = NULL
        ")->execute([$tipo, $id]);
        $this->sincronizarPublicacao($tipo, $id, 'AGUARDANDO_IA');
    }

    /**
     * Volta o conteúdo para a fila da IA — usado em edição de conteúdo e em
     * reanálise solicitada pelo administrador. Conteúdo editado deixa de estar
     * publicado até ser moderado de novo.
     */
    public function reenfileirar(string $tipo, int $id): void
    {
        $this->executarEmTransacao(function () use ($tipo, $id) {
            $this->garantirRegistro($tipo, $id);
            $this->pdo->prepare("
                UPDATE moderacao_conteudo
                SET status = 'AGUARDANDO_IA', tentativas_ia = 0, proxima_tentativa_em = NULL,
                    processando_ate = NULL, ultimo_erro = NULL, decidido_por = NULL
                WHERE tipo_conteudo = ? AND id_conteudo = ?
            ")->execute([$tipo, $id]);
            $this->sincronizarPublicacao($tipo, $id, 'AGUARDANDO_IA');
        });
    }

    /**
     * Reivindica o conteúdo para análise (trava com prazo de expiração), evitando
     * que o disparo pós-envio e o cron analisem o mesmo conteúdo ao mesmo tempo.
     */
    public function reivindicar(string $tipo, int $id, int $segundosTrava, bool $ignorarAgenda): bool
    {
        $sql = "
            UPDATE moderacao_conteudo
            SET processando_ate = NOW() + INTERVAL ? SECOND
            WHERE tipo_conteudo = ? AND id_conteudo = ?
              AND status IN ('AGUARDANDO_IA', 'ERRO_ANALISE')
              AND (processando_ate IS NULL OR processando_ate < NOW())
        ";
        if (!$ignorarAgenda) {
            $sql .= " AND (proxima_tentativa_em IS NULL OR proxima_tentativa_em <= NOW())";
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$segundosTrava, $tipo, $id]);
        return $stmt->rowCount() === 1;
    }

    public function liberarTrava(string $tipo, int $id, ?string $proximaTentativa = null): void
    {
        $this->pdo->prepare("
            UPDATE moderacao_conteudo SET processando_ate = NULL, proxima_tentativa_em = COALESCE(?, proxima_tentativa_em)
            WHERE tipo_conteudo = ? AND id_conteudo = ?
        ")->execute([$proximaTentativa, $tipo, $id]);
    }

    /** Itens prontos para análise automática. */
    public function listarFila(int $limite, int $maxTentativas): array
    {
        $stmt = $this->pdo->prepare("
            SELECT tipo_conteudo, id_conteudo FROM moderacao_conteudo
            WHERE status IN ('AGUARDANDO_IA', 'ERRO_ANALISE')
              AND tentativas_ia < ?
              AND (proxima_tentativa_em IS NULL OR proxima_tentativa_em <= NOW())
              AND (processando_ate IS NULL OR processando_ate < NOW())
            ORDER BY created_at ASC
            LIMIT " . max(1, (int) $limite)
        );
        $stmt->execute([$maxTentativas]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Quantidade de chamadas reais à API hoje (controle de custo). */
    public function chamadasApiHoje(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM moderacao_analise_ia WHERE chamou_api = 1 AND created_at >= CURDATE()")->fetchColumn();
    }

    /** Análise concluída do MESMO conteúdo, prompt e modelo — evita análise duplicada. */
    public function analiseReutilizavel(string $hash, string $versaoPrompt, string $modelo): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM moderacao_analise_ia
            WHERE hash_conteudo = ? AND versao_prompt = ? AND modelo = ? AND resultado = 'CONCLUIDA'
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute([$hash, $versaoPrompt, $modelo]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function analisePorId(?int $id): ?array
    {
        if (!$id) {
            return null;
        }
        $stmt = $this->pdo->prepare("SELECT * FROM moderacao_analise_ia WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function registrarAnalise(array $a): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO moderacao_analise_ia
                (tipo_conteudo, id_conteudo, hash_conteudo, resultado, chamou_api, decisao_modelo, decisao_aplicada,
                 confianca, severidade, categorias, violacoes, resumo, motivo_ajuste, modelo, modelo_resposta,
                 versao_prompt, tokens_entrada, tokens_saida, tokens_cache_leitura, tokens_cache_escrita,
                 custo_estimado_usd, duracao_ms, erro_codigo, erro_detalhe, id_requisicao)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $a['tipo'], $a['id'], $a['hash'], $a['resultado'], !empty($a['chamou_api']) ? 1 : 0,
            $a['decisao_modelo'] ?? null, $a['decisao_aplicada'] ?? null,
            $a['confianca'] ?? null, $a['severidade'] ?? null,
            isset($a['categorias']) ? json_encode($a['categorias'], JSON_UNESCAPED_UNICODE) : null,
            isset($a['violacoes']) ? json_encode($a['violacoes'], JSON_UNESCAPED_UNICODE) : null,
            $a['resumo'] ?? null, $a['motivo_ajuste'] ?? null,
            $a['modelo'] ?? null, $a['modelo_resposta'] ?? null, $a['versao_prompt'],
            $a['uso']['entrada'] ?? null, $a['uso']['saida'] ?? null,
            $a['uso']['cache_leitura'] ?? null, $a['uso']['cache_escrita'] ?? null,
            $a['custo'] ?? null, $a['duracao_ms'] ?? null,
            $a['erro_codigo'] ?? null,
            isset($a['erro_detalhe']) ? mb_substr((string) $a['erro_detalhe'], 0, 500) : null,
            $a['id_requisicao'] ?? null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Grava o resultado da IA. Só altera o status se o conteúdo ainda estiver
     * aguardando a IA — nunca sobrescreve uma decisão humana tomada no meio tempo.
     */
    public function aplicarResultadoIA(string $tipo, int $id, string $novoStatus, int $idAnalise, string $hash): bool
    {
        return $this->executarEmTransacao(function () use ($tipo, $id, $novoStatus, $idAnalise, $hash) {
            $stmt = $this->pdo->prepare("
                UPDATE moderacao_conteudo
                SET status = ?, id_analise_atual = ?, hash_conteudo = ?,
                    decidido_por = ?, processando_ate = NULL, proxima_tentativa_em = NULL, ultimo_erro = NULL
                WHERE tipo_conteudo = ? AND id_conteudo = ? AND status IN ('AGUARDANDO_IA', 'ERRO_ANALISE')
            ");
            $stmt->execute([$novoStatus, $idAnalise, $hash, $novoStatus === 'REPROVADO_IA' ? 'ia' : null, $tipo, $id]);
            if ($stmt->rowCount() !== 1) {
                return false;
            }
            $this->sincronizarPublicacao($tipo, $id, $novoStatus);
            return true;
        });
    }

    /** Falha na análise: status ERRO_ANALISE (continua sem publicação) e agenda nova tentativa. */
    public function registrarErroIA(string $tipo, int $id, string $codigo, ?int $esperaMin, ?int $idAnalise, bool $semNovaTentativa = false): void
    {
        $this->executarEmTransacao(function () use ($tipo, $id, $codigo, $esperaMin, $idAnalise, $semNovaTentativa) {
            // Falha não recuperável: tentativas = 255 tira o item da fila automática
            // (o administrador decide ou solicita reanálise manualmente).
            $tentativas = $semNovaTentativa ? '255' : 'LEAST(tentativas_ia + 1, 254)';
            $stmt = $this->pdo->prepare("
                UPDATE moderacao_conteudo
                SET status = 'ERRO_ANALISE', ultimo_erro = ?, tentativas_ia = {$tentativas},
                    id_analise_atual = COALESCE(?, id_analise_atual),
                    proxima_tentativa_em = " . ($esperaMin === null ? "NULL" : "NOW() + INTERVAL " . (int) $esperaMin . " MINUTE") . ",
                    processando_ate = NULL
                WHERE tipo_conteudo = ? AND id_conteudo = ? AND status IN ('AGUARDANDO_IA', 'ERRO_ANALISE')
            ");
            $stmt->execute([$codigo, $idAnalise, $tipo, $id]);
            if ($stmt->rowCount() === 1) {
                $this->sincronizarPublicacao($tipo, $id, 'ERRO_ANALISE');
            }
        });
    }

    /**
     * Decisão humana (append-only + estado atual + publicação), em transação com
     * bloqueio da linha para evitar decisões concorrentes.
     * @return array estado anterior e id da decisão
     */
    public function registrarDecisaoAdm(string $tipo, int $id, string $decisao, ?string $justificativa, string $adminEmail, callable $validar): array
    {
        return $this->executarEmTransacao(function () use ($tipo, $id, $decisao, $justificativa, $adminEmail, $validar) {
            $this->garantirRegistro($tipo, $id);
            $stmt = $this->pdo->prepare("SELECT * FROM moderacao_conteudo WHERE tipo_conteudo = ? AND id_conteudo = ? FOR UPDATE");
            $stmt->execute([$tipo, $id]);
            $atual = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$atual) {
                throw new DomainException('Conteúdo não encontrado.', 404);
            }
            $validar($atual); // regras de negócio (lança DomainException)

            $analise = $this->analisePorId($atual['id_analise_atual'] ? (int) $atual['id_analise_atual'] : null);
            $decisaoIa = ($analise && $analise['resultado'] !== 'ERRO') ? $analise['decisao_aplicada'] : null;
            $reverteu = ($atual['status'] === 'REPROVADO_IA' && $decisao === 'APROVADO') ? 1 : 0;

            $this->pdo->prepare("
                INSERT INTO moderacao_decisao_adm
                    (tipo_conteudo, id_conteudo, decisao, status_anterior, id_analise_ia, decisao_ia, reverteu_ia, justificativa, admin_email)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([$tipo, $id, $decisao, $atual['status'], $analise['id'] ?? null, $decisaoIa, $reverteu, $justificativa, $adminEmail]);
            $idDecisao = (int) $this->pdo->lastInsertId();

            $novoStatus = $decisao === 'APROVADO' ? 'APROVADO' : 'REPROVADO_ADM';
            $this->pdo->prepare("
                UPDATE moderacao_conteudo
                SET status = ?, decidido_por = 'adm', id_decisao_atual = ?, processando_ate = NULL, proxima_tentativa_em = NULL
                WHERE id = ?
            ")->execute([$novoStatus, $idDecisao, $atual['id']]);
            $this->sincronizarPublicacao($tipo, $id, $novoStatus);

            return ['status_anterior' => $atual['status'], 'id_decisao' => $idDecisao, 'reverteu_ia' => (bool) $reverteu, 'novo_status' => $novoStatus];
        });
    }

    /** Hash atual do conteúdo já calculado por quem chama (conteudo.php). */
    public function conteudoExiste(string $tipo, int $id): bool
    {
        $tabela = self::tabela($tipo);
        $stmt = $this->pdo->prepare("SELECT 1 FROM {$tabela} WHERE id = ?");
        $stmt->execute([$id]);
        return (bool) $stmt->fetchColumn();
    }
}
