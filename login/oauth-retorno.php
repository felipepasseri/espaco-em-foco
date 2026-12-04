<?php
/**
 * Redirect URI do login social por redirecionamento (hoje só a Microsoft; o Google usa a janela,
 * ver api/api-oauth-google.php). Cadastrar EXATAMENTE este endereço no Microsoft Entra:
 *   XAMPP:    http://localhost/espaco-em-foco/login/oauth-retorno.php
 *   Produção: https://espacoemfoco.online/login/oauth-retorno.php (e a versão com www)
 */
declare(strict_types=1);

require_once __DIR__ . '/../caminhos.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../oauth/sessao.php';
require_once __DIR__ . '/../oauth/servico.php';

session_start();
header('Cache-Control: no-store');

function oauthVoltarComErro(string $codigo): never
{
    header('Location: ' . URL_BASE . '/login/login.php?erro_social=' . rawurlencode($codigo));
    exit;
}

// O state vale uma vez só e precisa ter sido criado NESTA sessão (protege contra CSRF de login)
$fluxo = oauthConsumirFluxo((string) ($_GET['state'] ?? ''));
if ($fluxo === null || $fluxo['origem'] === 'janela') {
    oauthVoltarComErro('estado');
}

if (isset($_GET['error'])) {
    // access_denied = a pessoa fechou ou recusou a tela do provedor
    oauthVoltarComErro($_GET['error'] === 'access_denied' ? 'cancelado' : 'provedor');
}

$codigo = (string) ($_GET['code'] ?? '');
$cliente = oauthCriarProvedor($fluxo['provedor']);
if ($codigo === '' || $cliente === null) {
    oauthVoltarComErro($cliente === null ? 'nao_configurado' : 'provedor');
}

try {
    $identidade = $cliente->trocarCodigo($codigo, $fluxo['verificador'], oauthRedirectUri(), $fluxo['nonce']);
    $resultado = (new ServicoOAuth(getDB()))->entrar($identidade, (bool) $fluxo['termos']);
} catch (ErroOAuth $e) {
    error_log('Login social (' . $fluxo['provedor'] . '): ' . $e->getMessage());
    oauthVoltarComErro($e->codigo);
} catch (Throwable $e) {
    error_log('Login social (' . $fluxo['provedor'] . '), erro interno: ' . $e->getMessage());
    oauthVoltarComErro('interno');
}

header('Location: ' . URL_BASE . oauthAplicarResultado($resultado, $identidade));
exit;
