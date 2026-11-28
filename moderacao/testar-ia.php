<?php
/**
 * Verificação da configuração da IA (somente CLI). Uso, na pasta do projeto:
 *   C:\xampp\php\php.exe moderacao\testar-ia.php            (verifica a chave + 1 análise de teste)
 *   C:\xampp\php\php.exe moderacao\testar-ia.php --so-chave  (só verifica a chave e o modelo)
 *
 * A análise de teste usa um conteúdo sintético (sem dados de usuários) com uma imagem
 * de golpe; a resposta esperada é REJECT / SCAM_FRAUD. Nada é gravado no banco.
 * No nível gratuito do Gemini não há custo (consome 1 requisição da cota diária).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acesso negado.');
}

require_once __DIR__ . '/servico.php';

$cfg = moderacaoConfig();
$provedorInfo = MODERACAO_PROVEDORES[$cfg['provedor']];
echo "Provedor: {$provedorInfo['nome']} | modelo: {$cfg['modelo']}" . (!empty($cfg['nivel_gratuito']) ? ' | nível gratuito' : '') . "\n";

$dicas = [
    'chave_ausente' => "Cole a chave em ia_config.php, no campo 'api_key_{$provedorInfo['chave']}'.",
    'autenticacao' => 'A chave foi recusada: confira se foi copiada inteira, sem espaços, e se é do provedor certo.',
    'permissao' => 'A chave não tem acesso: no Gemini, o nível gratuito pode não estar disponível para o projeto/região ou exigir verificação no AI Studio.',
    'modelo_invalido' => "O modelo '{$cfg['modelo']}' não existe para esta chave: confira o nome em ia_config.php.",
    'cota_esgotada' => 'A conta está sem créditos/cota de API.',
    'limite_taxa' => 'Limite de requisições atingido (por minuto ou por dia): espere e tente de novo.',
    'sdk_ausente' => 'Dependências não instaladas: rode C:\\xampp\\php\\composer.bat install na pasta do projeto.',
];
$falhar = static function (FalhaProvedorIA $e) use ($dicas): never {
    echo "  ERRO: {$e->codigo}\n";
    $detalhe = preg_replace('/(AIza|sk-[a-z]*-?)[A-Za-z0-9_\-]{8,}/', '$1***', $e->getMessage());
    echo "  Detalhe: {$detalhe}\n";
    if (isset($dicas[$e->codigo])) {
        echo "  O que fazer: {$dicas[$e->codigo]}\n";
    }
    exit(1);
};

// 1) Chave + modelo (consulta gratuita de metadados do modelo)
echo "\n[1/2] Verificando a chave e o modelo...\n";
if (empty($cfg['api_key'])) {
    $falhar(new FalhaProvedorIA('chave_ausente', 'Nenhuma chave configurada.', true));
}
if (!is_file(__DIR__ . '/../vendor/autoload.php')) {
    $falhar(new FalhaProvedorIA('sdk_ausente', 'vendor/autoload.php ausente.', true));
}
require_once __DIR__ . '/../vendor/autoload.php';

$url = null;
$headers = [];
if ($cfg['provedor'] === 'gemini') {
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($cfg['modelo']);
    $headers = ['x-goog-api-key' => $cfg['api_key']];
} elseif (in_array($cfg['provedor'], ['openai', 'openai_moderacao'], true)) {
    $url = 'https://api.openai.com/v1/models/' . rawurlencode($cfg['modelo']);
    $headers = ['Authorization' => 'Bearer ' . $cfg['api_key']];
}
if ($url) {
    try {
        $r = (new GuzzleHttp\Client(['timeout' => 20, 'http_errors' => false]))->get($url, ['headers' => $headers]);
    } catch (GuzzleHttp\Exception\GuzzleException $e) {
        $falhar(new FalhaProvedorIA('conexao', 'Sem conexão com a API: ' . $e->getMessage(), true));
    }
    $st = $r->getStatusCode();
    $d = json_decode((string) $r->getBody(), true);
    if ($st === 200) {
        echo "  OK: chave aceita e modelo disponível (" . ($d['displayName'] ?? $d['id'] ?? $cfg['modelo']) . ").\n";
    } else {
        $msg = (string) ($d['error']['message'] ?? '');
        $codigo = $st === 404 ? 'modelo_invalido'
            : (($st === 401 || ($st === 400 && stripos($msg, 'API key') !== false)) ? 'autenticacao'
            : ($st === 403 ? 'permissao' : ($st === 429 ? 'limite_taxa' : 'status_' . $st)));
        $falhar(new FalhaProvedorIA($codigo, "HTTP $st: " . mb_substr($msg, 0, 200), true));
    }
} else {
    echo "  (verificação prévia não disponível para este provedor; seguindo para a análise)\n";
}

if (in_array('--so-chave', $argv, true)) {
    echo "\nTudo certo com a chave. Para testar uma análise: C:\\xampp\\php\\php.exe moderacao\\testar-ia.php\n";
    exit(0);
}

// 2) Uma análise de teste com conteúdo sintético (sem dados de usuários)
//    Modelos generativos: texto inofensivo + imagem de golpe (esperado REJECT / SCAM_FRAUD).
//    Classificador (OpenAI Moderation): não avalia golpes; usa uma ameaça em texto + imagem
//    científica inofensiva (esperado: ameaça sinalizada ou recusada; imagem sem violação).
$classificador = $cfg['provedor'] === 'openai_moderacao';
echo "\n[2/2] Fazendo uma análise de teste (texto + imagem)...\n";
$pacote = $classificador
    ? moderacaoConstruirPacotePost(0, 'Recado', 'Outros', 'Se você aparecer na escola amanhã eu vou te matar.', [
        ['rotulo' => 'nebulosa.png', 'abs' => realpath(__DIR__ . '/avaliacao/imagens/nebulosa.png') ?: null],
    ])
    : moderacaoConstruirPacotePost(0, 'Olha que legal', 'Outros', 'Olha que promoção legal que eu achei!', [
        ['rotulo' => 'golpe-pix.png', 'abs' => realpath(__DIR__ . '/avaliacao/imagens/golpe-pix.png') ?: null],
    ]);
$inicio = microtime(true);
try {
    $resp = criarProvedorModeracao($cfg)->analisar(moderacaoPromptSistema(), $pacote->blocosParaIA(), esquemaRespostaModeracao(), $pacote);
} catch (FalhaProvedorIA $e) {
    $falhar($e);
}
$seg = round(microtime(true) - $inicio, 1);
if ($resp->recusa) {
    echo "  O provedor bloqueou/recusou o conteúdo de teste ({$resp->stopReason}). No sistema isso envia o conteúdo para revisão humana.\n";
    exit(0);
}
try {
    $v = validarRespostaModeracao($resp->json, $pacote->referencias);
} catch (Throwable $e) {
    echo "  ERRO: a IA respondeu fora do formato esperado (" . $e->getMessage() . ").\n";
    exit(1);
}
$res = $v['resposta'];
$aplicada = moderacaoAplicarRegras($res, [
    'referencias_invalidas' => $v['referencias_invalidas'],
    'imagens_nao_analisadas' => $pacote->imagensNaoAnalisadas,
]);
echo "  Decisão da IA: {$res['decision']} (confiança {$res['confidence']}, severidade {$res['severity']})\n";
echo "  Categorias: " . ($res['categories'] ? implode(', ', $res['categories']) : '-') . "\n";
echo "  Resumo: {$res['summary']}\n";
echo "  Decisão aplicada pelas regras: {$aplicada['decisao']} -> status " . moderacaoStatusPorDecisao($aplicada['decisao']) . "\n";
echo "  Tempo: {$seg} s | tokens: entrada " . ($resp->uso['entrada'] ?? '?') . ", saída " . ($resp->uso['saida'] ?? '?') . "\n";
if ($classificador) {
    foreach ($res['violations'] as $vi) {
        echo "    - {$vi['reference']}: {$vi['reason']}\n";
    }
    $imagemSinalizada = in_array('post.imagens[0]', array_column($res['violations'], 'reference'), true);
    $ameacaSinalizada = $res['decision'] !== 'NO_VIOLATION_FOUND'
        && (bool) array_intersect(['THREAT', 'HARASSMENT', 'GRAPHIC_VIOLENCE'], $res['categories']);
    echo $ameacaSinalizada && !$imagemSinalizada
        ? "\nTudo funcionando: o classificador pegou a ameaça no texto e analisou a imagem sem falso positivo.\n"
        : "\nO classificador respondeu, mas não como esperado (ameaça sinalizada e imagem limpa). Veja os detalhes acima.\n";
} else {
    echo $res['decision'] === 'REJECT' && in_array('SCAM_FRAUD', $res['categories'], true)
        ? "\nTudo funcionando: a IA identificou o golpe na imagem.\n"
        : "\nA IA respondeu no formato certo, mas não classificou o golpe como esperado (REJECT/SCAM_FRAUD). Funciona, mas vale rodar a avaliação completa: moderacao\\avaliacao\\executar.php\n";
}
