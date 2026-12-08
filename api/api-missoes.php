<?php
/**
 * Missões do usuário logado. SOMENTE LEITURA: não existe endpoint que altere progresso; ele muda apenas
 * quando o backend confirma uma atividade (gamificacao/eventos.php).
 *
 * GET               missões em vigor, progresso, prazos e XP (gera as do período, se ainda não existirem)
 * GET ?historico=1  missões encerradas das últimas semanas
 */
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$responder = static function (int $status, array $corpo): void {
    http_response_code($status);
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE);
    exit;
};

if (!isset($_SESSION['user'])) {
    $responder(401, ['success' => false, 'error' => 'Não autenticado']);
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    $responder(405, ['success' => false, 'error' => 'Método não permitido.']);
}

require_once __DIR__ . '/../login/verify-user.php';
verificarUsuario($_SESSION['user']);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../missoes/servico.php';

$email = $_SESSION['user'];
session_write_close(); // não segura as outras requisições da página

try {
    $servico = ServicoMissoes::com(getDB());
    if (isset($_GET['historico'])) {
        $responder(200, ['success' => true, 'historico' => $servico->historico($email)]);
    }
    $responder(200, ['success' => true, 'missoes' => $servico->painelUsuario($email)]);
} catch (Throwable $e) {
    error_log('[api-missoes] ' . $e->getMessage());
    $responder(500, ['success' => false, 'error' => 'Não foi possível carregar as missões.']);
}
