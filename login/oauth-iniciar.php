<?php
/**
 * Botão "Microsoft" da tela de login e cadastro: guarda state, nonce e PKCE na sessão e manda a
 * pessoa para a tela de login do provedor. (O Google usa a janela: api/api-oauth-google.php.)
 * GET ?provedor=microsoft&origem=login|cadastro[&termos=1]
 */
declare(strict_types=1);

require_once __DIR__ . '/../caminhos.php';
require_once __DIR__ . '/../oauth/sessao.php';

session_start();
header('Cache-Control: no-store');

if (isset($_SESSION['user'])) {
    // Já logado: o login.php decide para onde vai (usuário ou admin)
    header('Location: ' . URL_BASE . '/login/login.php');
    exit;
}

$provedor = (string) ($_GET['provedor'] ?? '');
// Provedores em modo janela (Google) não passam por aqui: o retorno por redirecionamento deles é
// bloqueado pelo ModSecurity da hospedagem (ver OAUTH_PROVEDORES em oauth/config.php)
if (!isset(OAUTH_PROVEDORES[$provedor]) || OAUTH_PROVEDORES[$provedor]['modo'] !== 'redirecionamento') {
    header('Location: ' . URL_BASE . '/login/login.php');
    exit;
}

$cliente = oauthCriarProvedor($provedor);
if ($cliente === null) {
    header('Location: ' . URL_BASE . '/login/login.php?erro_social=nao_configurado');
    exit;
}

// No painel de cadastro o checkbox dos Termos precisa estar marcado (conferido no login.js);
// no painel de login o aceite é pedido depois, na etapa "Seu Perfil", se a conta for nova.
$origem = ($_GET['origem'] ?? '') === 'cadastro' ? 'cadastro' : 'login';
$termosAceitos = $origem === 'cadastro' && ($_GET['termos'] ?? '') === '1';

[$state, $nonce, $desafio] = oauthRegistrarFluxo($provedor, $origem, $termosAceitos);

header('Location: ' . $cliente->urlAutorizacao($state, $nonce, $desafio, oauthRedirectUri()));
exit;
