<?php
/**
 * Login / cadastro com Google em janela (Google Identity Services, modo popup).
 *
 * Por que não o redirecionamento: o retorno do Google traz `iss=https://accounts.google.com` na URL,
 * e o ModSecurity da HostGator recusa (406) qualquer parâmetro cujo valor comece com "https://".
 * Na janela, o Google entrega o código ao site por postMessage, e o login.js o envia aqui por POST,
 * sem nenhum parâmetro com URL.
 *
 *   GET  ?acao=preparar  -> { disponivel, client_id, state }  (state ligado a esta sessão, 10 min)
 *   POST acao=entrar, code, state, origem=login|cadastro, termos=1  (cabeçalho X-Requested-With)
 *        -> { destino }  ou  { erro, mensagem }
 *
 * Proteções: state de uso único da sessão (CSRF de login), cabeçalho X-Requested-With (recomendação
 * do Google para o modo popup; formulários de outros sites não conseguem enviá-lo), troca do código
 * no servidor com o client secret e validação do ID token (aud, azp, exp, iat, iss, sub).
 * Nada de segredo sai daqui: só o client ID, que é público.
 */
declare(strict_types=1);

require_once __DIR__ . '/../caminhos.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../oauth/sessao.php';
require_once __DIR__ . '/../oauth/servico.php';

session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function oauthJanelaResponder(int $status, array $dados): never
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function oauthJanelaErro(string $codigo, int $status = 400): never
{
    oauthJanelaResponder($status, ['erro' => $codigo, 'mensagem' => oauthMensagemErro($codigo) ?? oauthMensagemErro('interno')]);
}

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($metodo === 'GET' && ($_GET['acao'] ?? '') === 'preparar') {
    if (isset($_SESSION['user'])) {
        oauthJanelaResponder(200, ['disponivel' => false, 'logado' => true]);
    }
    $cfg = oauthConfigProvedor('google');
    if ($cfg === null) {
        oauthJanelaResponder(200, ['disponivel' => false]);
    }
    [$state] = oauthRegistrarFluxo('google', 'janela', false);
    oauthJanelaResponder(200, ['disponivel' => true, 'client_id' => $cfg['client_id'], 'state' => $state]);
}

if ($metodo !== 'POST' || ($_POST['acao'] ?? '') !== 'entrar') {
    oauthJanelaResponder(405, ['erro' => 'metodo']);
}
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
    oauthJanelaResponder(403, ['erro' => 'origem']);
}
if (isset($_SESSION['user'])) {
    oauthJanelaResponder(200, ['destino' => URL_BASE . '/login/login.php']);
}

// O state vale uma vez só, precisa ter sido criado NESTA sessão e para a janela do Google
$fluxo = oauthConsumirFluxo((string) ($_POST['state'] ?? ''));
if ($fluxo === null || $fluxo['provedor'] !== 'google' || $fluxo['origem'] !== 'janela') {
    oauthJanelaErro('estado');
}

$codigo = (string) ($_POST['code'] ?? '');
$cliente = oauthCriarProvedor('google');
if ($cliente === null) {
    oauthJanelaErro('nao_configurado');
}
if ($codigo === '' || strlen($codigo) > 512) {
    oauthJanelaErro('provedor');
}

// Mesma regra do redirecionamento: no painel de cadastro os Termos já foram aceitos (conferido no
// login.js); no painel de login, se a conta for nova, o aceite é pedido na etapa "Seu Perfil"
$termosAceitos = ($_POST['origem'] ?? '') === 'cadastro' && ($_POST['termos'] ?? '') === '1';

try {
    $identidade = $cliente->trocarCodigo($codigo, null, OAUTH_REDIRECT_JANELA, null);
    $resultado = (new ServicoOAuth(getDB()))->entrar($identidade, $termosAceitos);
} catch (ErroOAuth $e) {
    error_log('Login social (google, janela): ' . $e->getMessage());
    oauthJanelaErro($e->codigo);
} catch (Throwable $e) {
    error_log('Login social (google, janela), erro interno: ' . $e->getMessage());
    oauthJanelaErro('interno', 500);
}

oauthJanelaResponder(200, ['destino' => URL_BASE . oauthAplicarResultado($resultado, $identidade)]);
