<?php
/**
 * Métricas de qualidade e custo da pré-moderação (painel ADM e CLI).
 *
 * Definições (decisão APLICADA da IA x decisão final do administrador):
 *  - falso positivo: IA recusou (REJECT) e o administrador aprovou (reversão);
 *  - violação não identificada: IA não viu violação (NO_VIOLATION_FOUND) e o
 *    administrador recusou;
 *  - concordância: IA REJECT + ADM REPROVADO, ou IA NO_VIOLATION_FOUND + ADM APROVADO
 *    (FLAG_FOR_REVIEW não entra: é, por definição, "decida você").
 */

function metricasModeracao(PDO $pdo, int $dias = 30): array
{
    $dias = max(1, min(365, $dias));

    $analises = $pdo->query("
        SELECT COUNT(*) AS total,
               SUM(resultado = 'CONCLUIDA') AS concluidas,
               SUM(resultado = 'ERRO') AS erros,
               SUM(resultado = 'RECUSA_MODELO') AS recusas_modelo,
               SUM(resultado = 'CONCLUIDA' AND decisao_aplicada = 'REJECT') AS recusas_auto,
               SUM(resultado = 'CONCLUIDA' AND decisao_aplicada = 'FLAG_FOR_REVIEW') AS sinalizados,
               SUM(resultado = 'CONCLUIDA' AND decisao_aplicada = 'NO_VIOLATION_FOUND') AS sem_violacao,
               SUM(resultado = 'CONCLUIDA' AND decisao_modelo <> decisao_aplicada) AS ajustadas_regra,
               ROUND(AVG(CASE WHEN resultado = 'CONCLUIDA' THEN duracao_ms END)) AS duracao_media_ms,
               COALESCE(SUM(custo_estimado_usd), 0) AS custo_usd,
               COALESCE(SUM(tokens_entrada), 0) AS tokens_entrada,
               COALESCE(SUM(tokens_saida), 0) AS tokens_saida,
               COALESCE(SUM(tokens_cache_leitura), 0) AS tokens_cache_leitura
        FROM moderacao_analise_ia
        WHERE created_at >= NOW() - INTERVAL {$dias} DAY
    ")->fetch(PDO::FETCH_ASSOC);

    $decisoes = $pdo->query("
        SELECT COUNT(*) AS total,
               SUM(decisao_ia IS NOT NULL) AS com_parecer_ia,
               SUM(reverteu_ia = 1) AS falsos_positivos,
               SUM(decisao_ia = 'NO_VIOLATION_FOUND' AND decisao = 'REPROVADO') AS violacoes_nao_identificadas,
               SUM((decisao_ia = 'REJECT' AND decisao = 'REPROVADO') OR (decisao_ia = 'NO_VIOLATION_FOUND' AND decisao = 'APROVADO')) AS concordancias,
               SUM(decisao_ia IN ('REJECT', 'NO_VIOLATION_FOUND')) AS comparaveis,
               SUM(decisao_ia = 'FLAG_FOR_REVIEW' AND decisao = 'REPROVADO') AS sinalizados_recusados,
               SUM(decisao_ia = 'FLAG_FOR_REVIEW' AND decisao = 'APROVADO') AS sinalizados_aprovados
        FROM moderacao_decisao_adm
        WHERE created_at >= NOW() - INTERVAL {$dias} DAY
    ")->fetch(PDO::FETCH_ASSOC);

    // Categorias envolvidas em falsos positivos (onde a IA mais erra)
    $categoriasErro = [];
    $stmt = $pdo->query("
        SELECT a.categorias FROM moderacao_decisao_adm d
        JOIN moderacao_analise_ia a ON a.id = d.id_analise_ia
        WHERE d.reverteu_ia = 1 AND d.created_at >= NOW() - INTERVAL {$dias} DAY
    ");
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $json) {
        foreach ((json_decode((string) $json, true) ?: []) as $c) {
            $categoriasErro[$c] = ($categoriasErro[$c] ?? 0) + 1;
        }
    }
    arsort($categoriasErro);

    $porVersao = $pdo->query("
        SELECT versao_prompt, modelo, COUNT(*) AS analises,
               SUM(decisao_aplicada = 'REJECT') AS recusas, SUM(resultado = 'ERRO') AS erros
        FROM moderacao_analise_ia
        WHERE created_at >= NOW() - INTERVAL {$dias} DAY
        GROUP BY versao_prompt, modelo ORDER BY analises DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $fila = $pdo->query("SELECT status, COUNT(*) AS total FROM moderacao_conteudo GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);

    $concluidas = (int) $analises['concluidas'];
    $comparaveis = (int) $decisoes['comparaveis'];

    return [
        'periodo_dias' => $dias,
        'analises' => array_map(static fn($v) => $v === null ? 0 : $v + 0, $analises),
        'decisoes' => array_map(static fn($v) => $v === null ? 0 : (int) $v, $decisoes),
        'taxa_recusa_auto' => $concluidas ? round(100 * $analises['recusas_auto'] / $concluidas, 1) : null,
        'taxa_concordancia' => $comparaveis ? round(100 * $decisoes['concordancias'] / $comparaveis, 1) : null,
        'categorias_falso_positivo' => $categoriasErro,
        'por_versao' => $porVersao,
        'fila' => $fila,
    ];
}
