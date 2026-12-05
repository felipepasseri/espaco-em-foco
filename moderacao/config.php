<?php
/**
 * Configuração da pré-moderação por IA.
 *
 * Ordem de precedência: variável de ambiente > ia_config.php (raiz do projeto,
 * NÃO versionado, bloqueado no .htaccess) > padrão abaixo.
 * A chave da API nunca é enviada ao frontend nem gravada em log.
 */

/**
 * Provedores suportados e seus padrões: modelo, variável de ambiente da chave,
 * esforço de raciocínio ('' = padrão do modelo) e limite diário de análises.
 * Padrão (28/11/2026): OpenAI Moderation (omni-moderation-2024-09-26), gratuito.
 * "chave" = sufixo do campo no ia_config.php (api_key_<chave>).
 */
const MODERACAO_PROVEDORES = [
    'openai_moderacao' => ['nome' => 'OpenAI (Moderation)', 'modelo' => 'omni-moderation-2024-09-26', 'env_chave' => 'OPENAI_API_KEY', 'chave' => 'openai', 'esforco' => '', 'limite_diario' => 500, 'gratuito' => true],
    'gemini' => ['nome' => 'Google (Gemini)', 'modelo' => 'gemini-3.5-flash-lite', 'env_chave' => 'GEMINI_API_KEY', 'chave' => 'gemini', 'esforco' => '', 'limite_diario' => 400, 'gratuito' => true],
    'openai' => ['nome' => 'OpenAI', 'modelo' => 'gpt-6.2-astra', 'env_chave' => 'OPENAI_API_KEY', 'chave' => 'openai', 'esforco' => 'medium', 'limite_diario' => 200, 'gratuito' => false],
    'claude' => ['nome' => 'Anthropic (Claude)', 'modelo' => 'claude-opus-5-5', 'env_chave' => 'ANTHROPIC_API_KEY', 'chave' => 'claude', 'esforco' => 'medium', 'limite_diario' => 200, 'gratuito' => false],
];

/**
 * Limiares do classificador de moderação (notas de 0 a 1) — ÚNICO lugar com os valores padrão.
 * Podem ser ajustados no ia_config.php ('limiar_recusa' / 'limiar_sinalizacao') ou por variável
 * de ambiente, sem mexer no código. Regra aplicada (por categoria, sempre a MAIOR nota entre os
 * trechos de texto e imagens, nunca a média):
 *   nota >= limiar de recusa (em categoria que pode recusar) => REPROVADO_IA (recusa automática)
 *   limiar de sinalização <= nota < limiar de recusa        => sinalizado para a revisão humana
 *   nota < limiar de sinalização                            => sem violação (continua PENDENTE)
 * A IA nunca aprova: todo conteúdo não recusado vai para a revisão do administrador.
 */
const MODERACAO_LIMIAR_RECUSA_PADRAO = 0.75;
const MODERACAO_LIMIAR_SINALIZACAO_PADRAO = 0.5;
/** A partir desta nota a sinalização é registrada com confiança MEDIUM (abaixo, LOW). */
const MODERACAO_LIMIAR_CONFIANCA_MEDIA = 0.7;

function moderacaoConfig(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }

    $arquivo = __DIR__ . '/../ia_config.php';
    $local = is_file($arquivo) ? (require $arquivo) : [];
    if (!is_array($local)) {
        $local = [];
    }

    $ler = static function (string $env, string $chave, $padrao) use ($local) {
        $v = getenv($env);
        if ($v !== false && $v !== '') {
            return $v;
        }
        return array_key_exists($chave, $local) ? $local[$chave] : $padrao;
    };

    // Provedor de IA: openai_moderacao (padrão) | gemini | openai | claude
    $provedor = strtolower((string) $ler('MODERACAO_IA_PROVEDOR', 'provedor', 'openai_moderacao'));
    if (!array_key_exists($provedor, MODERACAO_PROVEDORES)) {
        $provedor = 'openai_moderacao';
    }
    $padroes = MODERACAO_PROVEDORES[$provedor];

    $cfg = [
        // Liga/desliga a análise automática (desligada = conteúdo aguarda só revisão humana)
        'habilitada' => filter_var($ler('MODERACAO_IA_HABILITADA', 'habilitada', true), FILTER_VALIDATE_BOOLEAN),
        'provedor' => $provedor,
        // Chave: variável do provedor (GEMINI_API_KEY / OPENAI_API_KEY / ANTHROPIC_API_KEY)
        //        > ia_config.php "api_key_<chave do provedor>" > ia_config.php "api_key"
        'api_key' => $ler($padroes['env_chave'], 'api_key_' . $padroes['chave'], $local['api_key'] ?? null) ?: null,
        'modelo' => (string) $ler('MODERACAO_IA_MODELO', 'modelo', $padroes['modelo']),
        // Esforço de raciocínio ('' = padrão do modelo). Gemini: minimal|low|medium|high;
        // OpenAI: minimal|low|medium|high|xhigh|max; Claude: low|medium|high|xhigh|max.
        'esforco' => (string) $ler('MODERACAO_IA_ESFORCO', 'esforco', $padroes['esforco']),
        'max_tokens' => (int) $ler('MODERACAO_IA_MAX_TOKENS', 'max_tokens', 16000),
        // Timeout por requisição HTTP (segundos) e novas tentativas imediatas em falhas temporárias
        'timeout_seg' => (float) $ler('MODERACAO_IA_TIMEOUT', 'timeout_seg', 90),
        'max_retries_sdk' => (int) $ler('MODERACAO_IA_RETRIES_SDK', 'max_retries_sdk', 2),
        // Tentativas da aplicação após falha (com espera crescente entre elas)
        'max_tentativas' => (int) $ler('MODERACAO_IA_MAX_TENTATIVAS', 'max_tentativas', 5),
        // Controle de custo e frequência
        // No nível gratuito do Gemini o limite real é o do projeto (veja em aistudio.google.com/rate-limit)
        'limite_diario' => (int) $ler('MODERACAO_IA_LIMITE_DIARIO', 'limite_diario', $padroes['limite_diario']),
        'max_por_execucao' => (int) $ler('MODERACAO_IA_MAX_POR_EXECUCAO', 'max_por_execucao', 10),
        // (somente Claude) fallback do servidor da Anthropic quando o modelo recusa a requisição (beta)
        'fallback_recusa' => filter_var($ler('MODERACAO_IA_FALLBACK_RECUSA', 'fallback_recusa', true), FILTER_VALIDATE_BOOLEAN),
        // (somente OpenAI) nível de detalhe das imagens: high lê melhor texto pequeno em imagens (golpes, prints)
        'detalhe_imagem' => (string) $ler('MODERACAO_IA_DETALHE_IMAGEM', 'detalhe_imagem', 'high'),
        // Nível gratuito (ex.: Gemini sem faturamento): custo registrado como US$ 0
        'nivel_gratuito' => filter_var($ler('MODERACAO_IA_NIVEL_GRATUITO', 'nivel_gratuito', $padroes['gratuito']), FILTER_VALIDATE_BOOLEAN),
        // (somente OpenAI Moderation) pontuação 0–1 a partir da qual o classificador:
        //   recusa automaticamente (categorias graves) | sinaliza para revisão humana
        'limiar_recusa' => moderacaoLimiarValido($ler('MODERACAO_IA_LIMIAR_RECUSA', 'limiar_recusa', MODERACAO_LIMIAR_RECUSA_PADRAO), MODERACAO_LIMIAR_RECUSA_PADRAO),
        'limiar_sinalizacao' => moderacaoLimiarValido($ler('MODERACAO_IA_LIMIAR_SINALIZACAO', 'limiar_sinalizacao', MODERACAO_LIMIAR_SINALIZACAO_PADRAO), MODERACAO_LIMIAR_SINALIZACAO_PADRAO),
    ];

    return $cfg;
}

/**
 * Preço por milhão de tokens (USD) para ESTIMATIVA de custo.
 * Claude: tabela de 03/11/2026. OpenAI: anúncio do GPT-6.2 (17/11/2026).
 * Gemini: preços do nível PAGO (página de preços, 28/11/2026); no nível gratuito o custo é 0.
 * Tokens de raciocínio são cobrados como saída e já vêm em output_tokens.
 * OpenAI não cobra escrita de cache à parte (cache automático): cache_escrita = 0.
 */
const MODERACAO_PRECOS_USD_MTOK = [
    'gemini-3.5-flash-lite' => ['entrada' => 0.30, 'saida' => 2.50, 'cache_leitura' => 0.03, 'cache_escrita' => 0.00],
    'gemini-3.8-flash' => ['entrada' => 0.75, 'saida' => 3.75, 'cache_leitura' => 0.075, 'cache_escrita' => 0.00],
    'gpt-6.2-astra' => ['entrada' => 8.00, 'saida' => 40.00, 'cache_leitura' => 0.40, 'cache_escrita' => 0.00],
    'gpt-6.2-sol' => ['entrada' => 2.00, 'saida' => 10.00, 'cache_leitura' => 0.10, 'cache_escrita' => 0.00],
    'claude-opus-5-5' => ['entrada' => 4.00, 'saida' => 20.00, 'cache_leitura' => 0.20, 'cache_escrita' => 5.00],
    'claude-sonnet-5-5' => ['entrada' => 2.00, 'saida' => 10.00, 'cache_leitura' => 0.10, 'cache_escrita' => 2.50],
    'claude-haiku-5-5' => ['entrada' => 0.10, 'saida' => 0.50, 'cache_leitura' => 0.01, 'cache_escrita' => 0.125],
];

function estimarCustoModeracao(?string $modelo, array $uso): ?float
{
    $modelo = (string) $modelo;
    $p = MODERACAO_PRECOS_USD_MTOK[$modelo] ?? null;
    if (!$p) {
        // A API pode devolver o nome com data do snapshot (ex.: gpt-6.2-astra-2026-11-17)
        foreach (MODERACAO_PRECOS_USD_MTOK as $base => $precos) {
            if (strpos($modelo, $base . '-') === 0) {
                $p = $precos;
                break;
            }
        }
    }
    if (!$p) {
        return null;
    }
    $custo = (($uso['entrada'] ?? 0) * $p['entrada']
        + ($uso['saida'] ?? 0) * $p['saida']
        + ($uso['cache_leitura'] ?? 0) * $p['cache_leitura']
        + ($uso['cache_escrita'] ?? 0) * $p['cache_escrita']) / 1000000;
    return round($custo, 6);
}

/** Nota de limiar válida (entre 0,05 e 1); valor inválido volta ao padrão. */
function moderacaoLimiarValido($valor, float $padrao): float
{
    if (!is_numeric($valor)) {
        return $padrao;
    }
    $v = (float) $valor;
    return ($v >= 0.05 && $v <= 1.0) ? $v : $padrao;
}
