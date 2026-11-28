<?php
/**
 * Reenvio do e-mail de verificação.
 * Contrato JSON: { success: bool, message: string, retry_after?: int (segundos) }
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

function responderReenvio(int $status, array $corpo): void
{
    http_response_code($status);
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE);
    exit();
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responderReenvio(405, ['success' => false, 'message' => 'Método não permitido.']);
}

// Fluxo de cadastro (email_verificacao) ou usuário logado ainda não verificado
$email = $_SESSION['email_verificacao'] ?? $_SESSION['user'] ?? null;
if (!$email) {
    responderReenvio(401, ['success' => false, 'message' => 'Sessão expirada. Faça login novamente para reenviar o e-mail.']);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../login/enviar_email.php';

try {
    $pdo = getDB();

    $stmt = $pdo->prepare("SELECT email_verified FROM user WHERE email = ?");
    $stmt->execute([$email]);
    $verificado = $stmt->fetchColumn();

    if ($verificado === false) {
        responderReenvio(404, ['success' => false, 'message' => 'Conta não encontrada.']);
    }
    if ((int) $verificado === 1) {
        responderReenvio(409, ['success' => false, 'message' => 'Este e-mail já foi verificado! Você já pode fazer login.']);
    }

    $resultado = enviarEmailConfirmacao($pdo, $email);

    switch ($resultado->status) {
        case ResultadoVerificacao::ENVIADO:
            responderReenvio(200, [
                'success' => true,
                'message' => 'E-mail reenviado! Verifique sua caixa de entrada e também a pasta de spam.',
                'retry_after' => VERIFICACAO_INTERVALO_MIN_SEG,
            ]);
            // no break (responderReenvio encerra)
        case ResultadoVerificacao::LIMITE:
            header('Retry-After: ' . $resultado->aguardarSegundos);
            responderReenvio(429, [
                'success' => false,
                'message' => 'Você já solicitou um e-mail há pouco tempo. Aguarde para tentar novamente.',
                'retry_after' => $resultado->aguardarSegundos,
            ]);
            // no break
        case ResultadoVerificacao::FALHA_ENVIO:
            responderReenvio(503, [
                'success' => false,
                'message' => 'Não conseguimos enviar o e-mail agora. Tente novamente em alguns minutos.',
            ]);
            // no break
        default:
            responderReenvio(500, ['success' => false, 'message' => 'Erro interno ao reenviar o e-mail.']);
    }
} catch (Throwable $e) {
    error_log('[api-resend-email] ' . $e->getMessage());
    responderReenvio(500, ['success' => false, 'message' => 'Erro interno ao reenviar o e-mail.']);
}
