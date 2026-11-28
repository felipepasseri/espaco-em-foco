<?php
/**
 * Regras de negócio da pré-moderação (independentes do provedor de IA e do banco).
 *
 * Princípios definidos no requisito:
 *  - A IA NUNCA aprova nem publica: o melhor resultado possível é "PENDENTE"
 *    (aguardando um administrador).
 *  - A IA só recusa automaticamente violações CLARAS; dúvida, baixa confiança
 *    ou resposta inconsistente => revisão humana (FLAG_FOR_REVIEW).
 *  - Falha da IA nunca resulta em aprovação.
 *
 * A "confidence" do modelo é tratada como um rótulo ordinal autodeclarado, não
 * como probabilidade calibrada: ela apenas restringe quando a recusa automática
 * é permitida.
 */

require_once __DIR__ . '/politica.php';

/** Categorias que, sozinhas, nunca justificam recusa automática. */
const MODERACAO_CATEGORIAS_SEM_RECUSA_AUTOMATICA = ['MODERATION_MANIPULATION', 'OTHER'];

/** Severidades mínimas para recusa automática. */
const MODERACAO_SEVERIDADES_RECUSAVEIS = ['MEDIUM', 'HIGH', 'CRITICAL'];

/**
 * Aplica as regras sobre a resposta JÁ VALIDADA do modelo.
 *
 * @param array $resposta     resposta normalizada (validarRespostaModeracao)
 * @param array $contexto     ['referencias_invalidas' => string[], 'imagens_nao_analisadas' => string[]]
 * @return array{decisao: string, motivo_ajuste: ?string}
 */
function moderacaoAplicarRegras(array $resposta, array $contexto = []): array
{
    $decisao = $resposta['decision'];
    $ajuste = null;

    if ($decisao === 'REJECT') {
        $categoriasRecusaveis = array_diff($resposta['categories'], MODERACAO_CATEGORIAS_SEM_RECUSA_AUTOMATICA);

        if ($resposta['confidence'] !== 'HIGH') {
            $ajuste = 'Recusa com confiança ' . $resposta['confidence'] . ': encaminhada para revisão humana.';
        } elseif (!in_array($resposta['severity'], MODERACAO_SEVERIDADES_RECUSAVEIS, true)) {
            $ajuste = 'Recusa com severidade ' . $resposta['severity'] . ': encaminhada para revisão humana.';
        } elseif (empty($resposta['violations'])) {
            $ajuste = 'Recusa sem evidência detalhada: encaminhada para revisão humana.';
        } elseif (empty($categoriasRecusaveis)) {
            $ajuste = 'Categoria não elegível para recusa automática: encaminhada para revisão humana.';
        } elseif (!empty($contexto['referencias_invalidas'])) {
            $ajuste = 'Recusa com referências inexistentes no conteúdo: encaminhada para revisão humana.';
        }

        if ($ajuste !== null) {
            $decisao = 'FLAG_FOR_REVIEW';
        }
    } elseif ($decisao === 'NO_VIOLATION_FOUND') {
        if (!empty($resposta['violations']) || !empty($resposta['categories']) || $resposta['severity'] !== 'NONE') {
            $decisao = 'FLAG_FOR_REVIEW';
            $ajuste = 'Resposta inconsistente (sem violação, mas com evidências): encaminhada para revisão humana.';
        } elseif (!empty($contexto['imagens_nao_analisadas'])) {
            $decisao = 'FLAG_FOR_REVIEW';
            $ajuste = 'Há imagens que não puderam ser analisadas: encaminhada para revisão humana.';
        }
    }

    return ['decisao' => $decisao, 'motivo_ajuste' => $ajuste];
}

/** Status do conteúdo resultante da decisão APLICADA da IA. */
function moderacaoStatusPorDecisao(string $decisaoAplicada): string
{
    return $decisaoAplicada === 'REJECT' ? 'REPROVADO_IA' : 'PENDENTE';
}

/** Status a partir dos quais um administrador pode decidir. */
const MODERACAO_STATUS_DECIDIVEIS = ['AGUARDANDO_IA', 'PENDENTE', 'ERRO_ANALISE', 'REPROVADO_IA'];

/** Status em que a IA ainda pode gravar seu resultado (nunca sobrescreve decisão humana). */
const MODERACAO_STATUS_ANALISAVEIS = ['AGUARDANDO_IA', 'ERRO_ANALISE'];

/**
 * Justificativa do administrador é obrigatória quando:
 *  - recusa o conteúdo (ela é mostrada ao autor);
 *  - aprova revertendo uma recusa automática da IA (registro de auditoria).
 */
function moderacaoJustificativaObrigatoria(string $statusAtual, string $decisaoAdm): bool
{
    return $decisaoAdm === 'REPROVADO' || ($decisaoAdm === 'APROVADO' && $statusAtual === 'REPROVADO_IA');
}

/** Espera (minutos) antes da N-ésima nova tentativa após falha da IA. */
function moderacaoEsperaTentativaMin(int $tentativas): int
{
    $esperas = [2, 10, 30, 120, 360];
    return $esperas[min(max($tentativas - 1, 0), count($esperas) - 1)];
}
