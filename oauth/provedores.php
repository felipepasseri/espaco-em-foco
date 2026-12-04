<?php
/**
 * Login social — provedores OpenID Connect (Google e Microsoft).
 *
 * Fluxo "authorization code" com PKCE (S256), state e nonce. O ID token é recebido direto do
 * endpoint de token do provedor, por HTTPS com certificado verificado e autenticação do
 * client secret; nesse caso o OpenID Connect Core (3.1.3.7, item 6) dispensa a verificação da
 * assinatura. Mesmo assim, todos os claims são conferidos: emissor, audiência, validade,
 * nonce e algoritmo declarado.
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/** Falha esperada do login social; $codigo vira a mensagem da tela de login (lista fechada). */
final class ErroOAuth extends RuntimeException
{
    public function __construct(public readonly string $codigo, string $detalheTecnico = '')
    {
        parent::__construct($detalheTecnico !== '' ? $detalheTecnico : $codigo);
    }
}

/** Quem o provedor confirmou que a pessoa é. */
final class IdentidadeOAuth
{
    public function __construct(
        public readonly string $provedor,
        public readonly string $sujeito,         // id estável da pessoa NESTE app (claim sub)
        public readonly ?string $email,
        public readonly bool $emailConfiavel,    // o provedor garante que o e-mail é dela?
        public readonly string $nome,
        public readonly string $sobrenome,
    ) {
    }

    public function paraArray(): array
    {
        return get_object_vars($this);
    }

    public static function deArray(array $d): self
    {
        return new self(
            (string) $d['provedor'],
            (string) $d['sujeito'],
            isset($d['email']) ? (string) $d['email'] : null,
            (bool) $d['emailConfiavel'],
            (string) $d['nome'],
            (string) $d['sobrenome'],
        );
    }
}

/** POST de formulário com cURL (TLS verificado). Devolve [status HTTP, JSON decodificado ou null]. */
function oauthHttpPost(string $url, array $campos): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($campos),
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    $corpo = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erro = curl_error($ch);
    curl_close($ch);

    if ($corpo === false) {
        throw new ErroOAuth('provedor', 'Falha de conexão com o provedor: ' . $erro);
    }
    $json = json_decode((string) $corpo, true);
    return [$status, is_array($json) ? $json : null];
}

function oauthBase64Url(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function oauthBase64UrlDecodificar(string $txt): string|false
{
    $txt = strtr($txt, '-_', '+/');
    return base64_decode($txt . str_repeat('=', (4 - strlen($txt) % 4) % 4), true);
}

/** Lê o cabeçalho e os claims de um JWT (a origem do token é garantida pelo canal TLS). */
function oauthLerIdToken(string $jwt): array
{
    $partes = explode('.', $jwt);
    if (count($partes) !== 3) {
        throw new ErroOAuth('provedor', 'ID token malformado');
    }
    $cabecalho = json_decode((string) oauthBase64UrlDecodificar($partes[0]), true);
    $claims = json_decode((string) oauthBase64UrlDecodificar($partes[1]), true);
    if (!is_array($cabecalho) || !is_array($claims)) {
        throw new ErroOAuth('provedor', 'ID token ilegível');
    }
    // Nunca aceitar token sem assinatura ("none") nem algoritmo simétrico
    if (($cabecalho['alg'] ?? '') !== 'RS256') {
        throw new ErroOAuth('provedor', 'Algoritmo do ID token não aceito: ' . ($cabecalho['alg'] ?? '?'));
    }
    return $claims;
}

/** Divide "Maria Clara Souza" em nome "Maria" e sobrenome "Clara Souza" (colunas NOT NULL de 150). */
function oauthDividirNome(string $completo): array
{
    $partes = preg_split('/\s+/u', trim($completo), 2) ?: [];
    return [
        mb_substr($partes[0] ?? '', 0, 150),
        mb_substr($partes[1] ?? '', 0, 150),
    ];
}

abstract class ProvedorOAuth
{
    /** @var callable(string, array): array */
    private $http;

    public function __construct(protected readonly array $cfg, ?callable $http = null)
    {
        $this->http = $http ?? 'oauthHttpPost';
    }

    public function chave(): string
    {
        return $this->cfg['provedor'];
    }

    abstract protected function urlAutorizacaoBase(): string;

    abstract protected function urlToken(): string;

    /** Confere emissor e demais regras do provedor e monta a identidade. */
    abstract protected function identidade(array $claims): IdentidadeOAuth;

    protected function parametrosExtras(): array
    {
        return [];
    }

    public function urlAutorizacao(string $state, string $nonce, string $desafioPkce, string $redirectUri): string
    {
        return $this->urlAutorizacaoBase() . '?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $this->cfg['client_id'],
            'redirect_uri' => $redirectUri,
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $desafioPkce,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ] + $this->parametrosExtras(), '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Troca o código pelo ID token e devolve a identidade já validada.
     * $verificadorPkce e $nonce são null no login em janela do Google (Google Identity Services),
     * que não aceita PKCE nem nonce; lá a proteção vem do state ligado à sessão e da entrega do
     * código por postMessage só à origem do site.
     */
    public function trocarCodigo(string $codigo, ?string $verificadorPkce, string $redirectUri, ?string $nonce): IdentidadeOAuth
    {
        $campos = [
            'grant_type' => 'authorization_code',
            'code' => $codigo,
            'redirect_uri' => $redirectUri,
            'client_id' => $this->cfg['client_id'],
            'client_secret' => $this->cfg['client_secret'],
        ];
        if ($verificadorPkce !== null) {
            $campos['code_verifier'] = $verificadorPkce;
        }
        [$status, $resposta] = ($this->http)($this->urlToken(), $campos);
        if ($status !== 200 || !isset($resposta['id_token']) || !is_string($resposta['id_token'])) {
            // Só o código de erro do provedor vai para o log (nunca o client secret nem o token)
            throw new ErroOAuth('provedor', sprintf('Token HTTP %d (%s)', $status, (string) ($resposta['error'] ?? 'sem id_token')));
        }

        $claims = oauthLerIdToken($resposta['id_token']);
        $this->validarClaimsComuns($claims, $nonce);
        return $this->identidade($claims);
    }

    private function validarClaimsComuns(array $c, ?string $nonce): void
    {
        $agora = time();
        $aud = $c['aud'] ?? null;
        $audiencias = is_array($aud) ? $aud : [$aud];
        if (!in_array($this->cfg['client_id'], $audiencias, true)) {
            throw new ErroOAuth('provedor', 'aud diferente do client_id');
        }
        if (count($audiencias) > 1 && ($c['azp'] ?? null) !== $this->cfg['client_id']) {
            throw new ErroOAuth('provedor', 'azp diferente do client_id');
        }
        if (!is_numeric($c['exp'] ?? null) || (int) $c['exp'] < $agora - 60) {
            throw new ErroOAuth('provedor', 'ID token expirado');
        }
        if (is_numeric($c['iat'] ?? null) && (int) $c['iat'] > $agora + 300) {
            throw new ErroOAuth('provedor', 'iat no futuro');
        }
        if ($nonce !== null && (!is_string($c['nonce'] ?? null) || !hash_equals($nonce, $c['nonce']))) {
            throw new ErroOAuth('provedor', 'nonce diferente');
        }
        if (!is_string($c['sub'] ?? null) || $c['sub'] === '' || strlen($c['sub']) > 255) {
            throw new ErroOAuth('provedor', 'sub ausente');
        }
    }

    protected static function emailValido(mixed $email): ?string
    {
        if (!is_string($email)) {
            return null;
        }
        $email = mb_strtolower(trim($email));
        return (strlen($email) <= 150 && filter_var($email, FILTER_VALIDATE_EMAIL)) ? $email : null;
    }

    protected function montarIdentidade(array $c, ?string $email, bool $confiavel, string $nome, string $sobrenome): IdentidadeOAuth
    {
        if ($nome === '') {
            // Sem nome no token: usa a parte do e-mail antes do @ (as colunas não aceitam vazio)
            $nome = $email !== null ? mb_substr(strstr($email, '@', true) ?: 'Explorador', 0, 150) : 'Explorador';
        }
        return new IdentidadeOAuth($this->chave(), $c['sub'], $email, $confiavel && $email !== null, $nome, $sobrenome);
    }
}

final class ProvedorGoogle extends ProvedorOAuth
{
    private const EMISSORES = ['https://accounts.google.com', 'accounts.google.com'];

    protected function urlAutorizacaoBase(): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth';
    }

    protected function urlToken(): string
    {
        return 'https://oauth2.googleapis.com/token';
    }

    protected function identidade(array $c): IdentidadeOAuth
    {
        if (!in_array($c['iss'] ?? null, self::EMISSORES, true)) {
            throw new ErroOAuth('provedor', 'Emissor Google inválido');
        }
        $email = self::emailValido($c['email'] ?? null);
        $verificado = ($c['email_verified'] ?? false) === true || ($c['email_verified'] ?? '') === 'true';

        $nome = mb_substr(trim((string) ($c['given_name'] ?? '')), 0, 150);
        $sobrenome = mb_substr(trim((string) ($c['family_name'] ?? '')), 0, 150);
        if ($nome === '') {
            [$nome, $sobrenome] = oauthDividirNome((string) ($c['name'] ?? ''));
        }
        return $this->montarIdentidade($c, $email, $verificado, $nome, $sobrenome);
    }
}

final class ProvedorMicrosoft extends ProvedorOAuth
{
    protected function urlAutorizacaoBase(): string
    {
        return 'https://login.microsoftonline.com/' . rawurlencode($this->cfg['tenant']) . '/oauth2/v2.0/authorize';
    }

    protected function urlToken(): string
    {
        return 'https://login.microsoftonline.com/' . rawurlencode($this->cfg['tenant']) . '/oauth2/v2.0/token';
    }

    protected function parametrosExtras(): array
    {
        return ['response_mode' => 'query'];
    }

    protected function identidade(array $c): IdentidadeOAuth
    {
        // No endpoint "common" o emissor depende do tenant de quem entrou: confere os dois juntos
        $tid = is_string($c['tid'] ?? null) ? strtolower($c['tid']) : '';
        if (!preg_match('/^[0-9a-f-]{36}$/', $tid) || ($c['iss'] ?? null) !== 'https://login.microsoftonline.com/' . $tid . '/v2.0') {
            throw new ErroOAuth('provedor', 'Emissor Microsoft inválido');
        }
        $tenant = $this->cfg['tenant'];
        if ($tenant === 'consumers' && $tid !== OAUTH_MS_TENANT_CONTAS_PESSOAIS) {
            throw new ErroOAuth('provedor', 'Conta institucional com tenant consumers');
        }
        if ($tenant === 'organizations' && $tid === OAUTH_MS_TENANT_CONTAS_PESSOAIS) {
            throw new ErroOAuth('provedor', 'Conta pessoal com tenant organizations');
        }
        if (preg_match('/^[0-9a-f-]{36}$/', $tenant) && $tid !== $tenant) {
            throw new ErroOAuth('provedor', 'Tenant diferente do configurado');
        }

        // O e-mail só é confiável em conta pessoal (a Microsoft verificou) ou quando o tenant
        // declara ser dono do domínio (claim opcional xms_edov). Em conta de escola/trabalho
        // qualquer administrador do tenant pode escrever qualquer e-mail: por isso ele nunca
        // vincula a uma conta existente (ataque "nOAuth").
        $email = self::emailValido($c['email'] ?? null) ?? self::emailValido($c['preferred_username'] ?? null);
        $confiavel = $tid === OAUTH_MS_TENANT_CONTAS_PESSOAIS
            || ($c['xms_edov'] ?? null) === true || ($c['xms_edov'] ?? null) === 1 || ($c['xms_edov'] ?? null) === '1';

        $nome = mb_substr(trim((string) ($c['given_name'] ?? '')), 0, 150);
        $sobrenome = mb_substr(trim((string) ($c['family_name'] ?? '')), 0, 150);
        if ($nome === '') {
            [$nome, $sobrenome] = oauthDividirNome((string) ($c['name'] ?? ''));
        }
        return $this->montarIdentidade($c, $email, $confiavel, $nome, $sobrenome);
    }
}

/** Fábrica: null se o provedor não existe ou ainda não tem credenciais. */
function oauthCriarProvedor(string $provedor, ?callable $http = null): ?ProvedorOAuth
{
    $cfg = oauthConfigProvedor($provedor);
    if ($cfg === null) {
        return null;
    }
    return $provedor === 'google' ? new ProvedorGoogle($cfg, $http) : new ProvedorMicrosoft($cfg, $http);
}
