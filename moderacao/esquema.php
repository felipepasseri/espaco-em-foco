<?php
/**
 * Contrato de saída estruturada da IA (JSON Schema enviado em output_config.format)
 * e validação rigorosa no backend. A saída estruturada reduz erros de formato,
 * mas o backend NUNCA confia nela sem validar.
 */

require_once __DIR__ . '/politica.php';

class RespostaIAInvalidaException extends RuntimeException
{
}

const MODERACAO_MAX_VIOLACOES = 20;
const MODERACAO_MAX_RAZAO = 500;
const MODERACAO_MAX_RESUMO = 1000;
const MODERACAO_MAX_REFERENCIA = 120;

function esquemaRespostaModeracao(): array
{
    $categorias = array_keys(MODERACAO_CATEGORIAS);
    return [
        'type' => 'object',
        'properties' => [
            'decision' => ['type' => 'string', 'enum' => MODERACAO_DECISOES],
            'confidence' => ['type' => 'string', 'enum' => MODERACAO_CONFIANCAS],
            'severity' => ['type' => 'string', 'enum' => MODERACAO_SEVERIDADES],
            'categories' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => $categorias]],
            'violations' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'source' => ['type' => 'string', 'enum' => MODERACAO_FONTES],
                        'reference' => ['type' => 'string'],
                        'category' => ['type' => 'string', 'enum' => $categorias],
                        'reason' => ['type' => 'string'],
                    ],
                    'required' => ['source', 'reference', 'category', 'reason'],
                    'additionalProperties' => false,
                ],
            ],
            'summary' => ['type' => 'string'],
        ],
        'required' => ['decision', 'confidence', 'severity', 'categories', 'violations', 'summary'],
        'additionalProperties' => false,
    ];
}

function moderacaoTextoLimitado($valor, int $max): string
{
    $s = trim(preg_replace('/\s+/u', ' ', (string) $valor));
    return mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1) . '…' : $s;
}

/**
 * Valida e normaliza a resposta do modelo.
 *
 * Erros estruturais (tipo, campo ausente/extra, valor fora do enum) => exceção
 * (a análise é registrada como ERRO e tentada de novo). Inconsistências semânticas
 * (referência inexistente) são devolvidas para que as regras de negócio rebaixem
 * a decisão para revisão humana.
 *
 * @param mixed    $dados               JSON decodificado (array associativo)
 * @param string[] $referenciasValidas  referências existentes no conteúdo enviado
 * @return array{resposta: array, referencias_invalidas: string[]}
 */
function validarRespostaModeracao($dados, array $referenciasValidas): array
{
    if (!is_array($dados)) {
        throw new RespostaIAInvalidaException('Resposta não é um objeto JSON.');
    }

    $esperados = ['decision', 'confidence', 'severity', 'categories', 'violations', 'summary'];
    $faltando = array_diff($esperados, array_keys($dados));
    $extras = array_diff(array_keys($dados), $esperados);
    if ($faltando) {
        throw new RespostaIAInvalidaException('Campos ausentes: ' . implode(', ', $faltando));
    }
    if ($extras) {
        throw new RespostaIAInvalidaException('Campos não previstos: ' . implode(', ', $extras));
    }

    foreach (['decision' => MODERACAO_DECISOES, 'confidence' => MODERACAO_CONFIANCAS, 'severity' => MODERACAO_SEVERIDADES] as $campo => $enum) {
        if (!is_string($dados[$campo]) || !in_array($dados[$campo], $enum, true)) {
            throw new RespostaIAInvalidaException("Valor inválido em {$campo}.");
        }
    }
    if (!is_array($dados['categories']) || !is_array($dados['violations']) || !is_string($dados['summary'])) {
        throw new RespostaIAInvalidaException('Tipos inválidos em categories/violations/summary.');
    }
    if (count($dados['violations']) > MODERACAO_MAX_VIOLACOES) {
        throw new RespostaIAInvalidaException('Quantidade excessiva de violações.');
    }

    $categorias = [];
    foreach ($dados['categories'] as $c) {
        if (!is_string($c) || !isset(MODERACAO_CATEGORIAS[$c])) {
            throw new RespostaIAInvalidaException('Categoria desconhecida.');
        }
        $categorias[$c] = true;
    }

    $mapaRefs = array_fill_keys($referenciasValidas, true);
    $violacoes = [];
    $refsInvalidas = [];
    foreach ($dados['violations'] as $v) {
        if (!is_array($v) || array_diff(['source', 'reference', 'category', 'reason'], array_keys($v)) || array_diff(array_keys($v), ['source', 'reference', 'category', 'reason'])) {
            throw new RespostaIAInvalidaException('Violação com estrutura inválida.');
        }
        if (!is_string($v['source']) || !in_array($v['source'], MODERACAO_FONTES, true)) {
            throw new RespostaIAInvalidaException('Fonte de violação inválida.');
        }
        if (!is_string($v['category']) || !isset(MODERACAO_CATEGORIAS[$v['category']])) {
            throw new RespostaIAInvalidaException('Categoria de violação inválida.');
        }
        if (!is_string($v['reference']) || !is_string($v['reason'])) {
            throw new RespostaIAInvalidaException('Referência/razão inválidas.');
        }
        $ref = moderacaoTextoLimitado($v['reference'], MODERACAO_MAX_REFERENCIA);
        if (!isset($mapaRefs[$ref])) {
            $refsInvalidas[] = $ref;
        }
        $categorias[$v['category']] = true; // categorias = união com as das violações
        $violacoes[] = [
            'source' => $v['source'],
            'reference' => $ref,
            'category' => $v['category'],
            'reason' => moderacaoTextoLimitado($v['reason'], MODERACAO_MAX_RAZAO),
        ];
    }

    return [
        'resposta' => [
            'decision' => $dados['decision'],
            'confidence' => $dados['confidence'],
            'severity' => $dados['severity'],
            'categories' => array_keys($categorias),
            'violations' => $violacoes,
            'summary' => moderacaoTextoLimitado($dados['summary'], MODERACAO_MAX_RESUMO),
        ],
        'referencias_invalidas' => array_values(array_unique($refsInvalidas)),
    ];
}
