<?php
/**
 * Login social (Google e Microsoft) — configuração.
 *
 * Credenciais (client ID e client secret) ficam SÓ no oauth_config.php da raiz (não versionado,
 * bloqueado na web) ou em variáveis de ambiente, que têm prioridade:
 *   OAUTH_GOOGLE_CLIENT_ID, OAUTH_GOOGLE_CLIENT_SECRET,
 *   OAUTH_MICROSOFT_CLIENT_ID, OAUTH_MICROSOFT_CLIENT_SECRET, OAUTH_MICROSOFT_TENANT.
 * Modelo: oauth_config.exemplo.php. Sem client ID/secret, o botão do provedor mostra
 * "ainda não disponível" e nada é enviado a ninguém.
 */
declare(strict_types=1);

require_once __DIR__ . '/../caminhos.php';

/** Tenant fixo das contas pessoais da Microsoft (Outlook, Hotmail, Live). */
const OAUTH_MS_TENANT_CONTAS_PESSOAIS = '9188040d-6c67-4c5b-b112-36a304b66dad';

/** Validade de um login iniciado (do clique no botão até a volta do provedor). */
const OAUTH_FLUXO_VALIDADE_SEG = 600;

/** Validade de um cadastro social à espera do aceite dos Termos (etapa "Seu Perfil"). */
const OAUTH_PENDENTE_VALIDADE_SEG = 900;

/** Caminho de retorno (redirect URI) cadastrado no Google Cloud e no Microsoft Entra. */
const OAUTH_CAMINHO_RETORNO = '/login/oauth-retorno.php';

/** Hosts de produção aceitos para montar o redirect URI (os dois precisam estar cadastrados). */
const OAUTH_HOSTS_PRODUCAO = ['espacoemfoco.online', 'www.espacoemfoco.online'];

/**
 * Modo de cada provedor:
 *  - 'janela': login numa janela do próprio provedor (Google Identity Services, modo popup). O código
 *    volta ao site por postMessage e é enviado por POST a api/api-oauth-google.php. Necessário para o
 *    Google porque o retorno por redirecionamento traz `iss=https://accounts.google.com` na URL, e o
 *    ModSecurity da HostGator recusa (406) qualquer parâmetro cujo valor comece com "https://".
 *  - 'redirecionamento': login/oauth-iniciar.php -> provedor -> login/oauth-retorno.php (PKCE + nonce).
 */
const OAUTH_PROVEDORES = [
    'google' => [
        'nome' => 'Google',
        'env' => 'GOOGLE',
        'modo' => 'janela',
    ],
    'microsoft' => [
        'nome' => 'Microsoft',
        'env' => 'MICROSOFT',
        'modo' => 'redirecionamento',
    ],
];

/** redirect_uri usado na troca do código no login em janela do Google (valor fixo do Google). */
const OAUTH_REDIRECT_JANELA = 'postmessage';

/** Lê o oauth_config.php uma vez (array vazio se não existir). */
function oauthArquivoConfig(): array
{
    static $dados = null;
    if ($dados === null) {
        $arquivo = __DIR__ . '/../oauth_config.php';
        $lido = is_file($arquivo) ? require $arquivo : [];
        $dados = is_array($lido) ? $lido : [];
    }
    return $dados;
}

/**
 * Configuração de um provedor, ou null se ele não existe ou não tem credenciais.
 * Retorno: ['provedor', 'nome', 'client_id', 'client_secret', 'tenant' (só Microsoft)].
 */
function oauthConfigProvedor(string $provedor): ?array
{
    if (!isset(OAUTH_PROVEDORES[$provedor])) {
        return null;
    }
    $arquivo = oauthArquivoConfig()[$provedor] ?? [];
    $env = OAUTH_PROVEDORES[$provedor]['env'];
    $ler = static function (string $campo) use ($arquivo, $env): string {
        $valor = getenv('OAUTH_' . $env . '_' . strtoupper($campo));
        if ($valor === false || $valor === '') {
            $valor = $arquivo[$campo] ?? '';
        }
        return trim((string) $valor);
    };

    $cfg = [
        'provedor' => $provedor,
        'nome' => OAUTH_PROVEDORES[$provedor]['nome'],
        'client_id' => $ler('client_id'),
        'client_secret' => $ler('client_secret'),
    ];
    if ($cfg['client_id'] === '' || $cfg['client_secret'] === '') {
        return null;
    }

    if ($provedor === 'microsoft') {
        // common = contas pessoais + escola/trabalho (decisão do responsável, 03/12/2026)
        $tenant = strtolower($ler('tenant') ?: 'common');
        $cfg['tenant'] = preg_match('/^[a-z0-9][a-z0-9.-]{0,99}$/', $tenant) ? $tenant : 'common';
    }
    return $cfg;
}

/**
 * Redirect URI exato enviado ao provedor (precisa ser idêntico ao cadastrado no console dele).
 * Pode ser fixado com 'redirect_uri' no oauth_config.php. Senão: localhost usa o próprio host +
 * URL_BASE (XAMPP); em produção, o host pedido se estiver na lista (com ou sem www, para o
 * cookie de sessão voltar no mesmo host) e, fora dela, o domínio principal.
 */
function oauthRedirectUri(): string
{
    $fixo = trim((string) (getenv('OAUTH_REDIRECT_URI') ?: (oauthArquivoConfig()['redirect_uri'] ?? '')));
    if ($fixo !== '') {
        return $fixo;
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (preg_match('/^(localhost|127\.0\.0\.1)(:\d{1,5})?$/', $host)) {
        return 'http://' . $host . URL_BASE . OAUTH_CAMINHO_RETORNO;
    }
    $hostProducao = in_array($host, OAUTH_HOSTS_PRODUCAO, true) ? $host : OAUTH_HOSTS_PRODUCAO[0];
    return 'https://' . $hostProducao . OAUTH_CAMINHO_RETORNO;
}
