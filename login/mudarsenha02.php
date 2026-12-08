<?php
/** Recebe o e-mail (ou o pedido de outro código) e envia o código de redefinição de senha. */
require_once __DIR__ . '/../caminhos.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/senha-redefinicao.php';
session_start();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    senhaIrPara('mudarsenha.php');
}

$email = trim(senhaCampo('emailSign'));
if (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    senhaIrPara('mudarsenha.php?erro=email');
}

// Pedir de novo para o mesmo e-mail mantém a chave da sessão: se o novo envio for recusado pelo
// limite, o código anterior continua valendo
$anterior = senhaPedido();
$mesmo = $anterior !== null && strcasecmp($anterior['email'], $email) === 0;
$chave = $mesmo ? $anterior['chave'] : bin2hex(random_bytes(32));

// Intervalo conferido na sessão, então vale igual para e-mail com e sem conta
if ($mesmo && time() - ($anterior['pedido_em'] ?? 0) < VERIFICACAO_INTERVALO_MIN_SEG) {
    senhaIrPara('mudarsenha03.php?erro=limite');
}

try {
    $resultado = senhaSolicitarCodigo(getDB(), $email, $chave);
} catch (Throwable $e) {
    error_log('[senha] ' . $e->getMessage());
    senhaIrPara('mudarsenha.php?erro=envio');
}

// O limite por conta segue para a mesma tela do envio: um aviso aqui revelaria que a conta existe
if ($resultado->enviado() || $resultado->status === ResultadoVerificacao::LIMITE) {
    $_SESSION[SENHA_SESSAO] = ['email' => $email, 'chave' => $chave, 'pedido_em' => time()];
    senhaIrPara('mudarsenha03.php' . ($mesmo ? '?reenviado=1' : ''));
}
senhaIrPara('mudarsenha.php?erro=envio');
