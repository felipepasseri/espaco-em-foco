<?php
/** Confere o código de redefinição de senha. */
require_once __DIR__ . '/../caminhos.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/senha-redefinicao.php';
session_start();

$pedido = senhaPedido();
if ($pedido === null) {
    senhaIrPara('mudarsenha.php?erro=sessao');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    senhaIrPara('mudarsenha03.php');
}

$codigo = preg_replace('/\D/', '', senhaCampo('codeSign')); // aceita "1234 5678"
if (strlen($codigo) !== 8) {
    senhaIrPara('mudarsenha03.php?erro=codigo');
}

try {
    $conta = senhaConferirCodigo(getDB(), $pedido['email'], $pedido['chave'], $codigo);
} catch (Throwable $e) {
    error_log('[senha] ' . $e->getMessage());
    senhaIrPara('mudarsenha03.php?erro=interno');
}
if ($conta === null) {
    senhaIrPara('mudarsenha03.php?erro=codigo');
}

session_regenerate_id(true);
$_SESSION[SENHA_SESSAO] = [
    'email' => $conta,
    'chave' => $pedido['chave'],
    'validado_ate' => time() + SENHA_TROCA_VALIDADE_MIN * 60,
    'csrf' => bin2hex(random_bytes(32)),
];
senhaIrPara('mudarsenha05.php');
