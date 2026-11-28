<?php
/**
 * Registro de denúncias (posts e perfis).
 * Contrato JSON mantido: { success: bool, error?: string, message?: string }
 * Regras de negócio em /denuncia-regras.php.
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

function responderDenuncia(int $status, array $corpo): void
{
    http_response_code($status);
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE);
    exit();
}

if (!isset($_SESSION['user'])) {
    responderDenuncia(401, ['success' => false, 'error' => 'Sua sessão expirou. Faça login novamente.']);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responderDenuncia(405, ['success' => false, 'error' => 'Método não permitido.']);
}

require_once __DIR__ . '/../login/verify-user.php';
verificarUsuario($_SESSION['user']); // usuários banidos recebem 403 JSON aqui

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../denuncia-regras.php';

try {
    $dados = validarEntradaDenuncia($_POST);
    $idDenuncia = registrarDenuncia(getDB(), $_SESSION['user'], $dados);

    responderDenuncia(201, [
        'success' => true,
        'id' => $idDenuncia,
        'message' => 'Denúncia enviada com sucesso! Ela será analisada por um administrador.',
    ]);
} catch (DenunciaException $e) {
    responderDenuncia($e->getStatusHttp(), ['success' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    // Detalhes técnicos apenas no log do servidor
    error_log('[api-report] ' . get_class($e) . ': ' . $e->getMessage());
    responderDenuncia(500, ['success' => false, 'error' => 'Não foi possível registrar a denúncia agora. Tente novamente em instantes.']);
}
