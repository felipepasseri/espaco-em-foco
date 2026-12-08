<?php
/** Grava a nova senha. Só funciona na sessão que acabou de conferir o código (mudarsenha04.php). */
require_once __DIR__ . '/../caminhos.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/senha-redefinicao.php';
require_once __DIR__ . '/senha-regras.php';
session_start();

if (!senhaPedidoValidado()) {
    unset($_SESSION[SENHA_SESSAO]);
    senhaIrPara('mudarsenha.php?erro=sessao');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    senhaIrPara('mudarsenha05.php');
}

$pedido = senhaPedido();
if (!hash_equals($pedido['csrf'], senhaCampo('csrf'))) {
    senhaIrPara('mudarsenha05.php?erro=interno');
}

// Sem trim: o cadastro e o login também usam a senha exatamente como foi digitada
$senha = senhaCampo('passwordSign');
if (!senhaCumpreRegras($senha)) {
    senhaIrPara('mudarsenha05.php?erro=fraca');
}
if ($senha !== senhaCampo('password2Sign')) {
    senhaIrPara('mudarsenha05.php?erro=diferentes');
}

try {
    senhaTrocar(getDB(), $pedido['email'], $senha);
} catch (Throwable $e) {
    error_log('[senha] ' . $e->getMessage());
    senhaIrPara('mudarsenha05.php?erro=interno');
}

// Entra de novo com a senha nova (vale também para quem chegou aqui já logado)
unset($_SESSION[SENHA_SESSAO], $_SESSION['user'], $_SESSION['email_verificacao']);
session_regenerate_id(true);
senhaIrPara('login.php?senha_alterada=1');
