<?php
/**
 * Diagnóstico do servidor SMTP (somente administradores).
 *
 * Testa conexão TLS e autenticação SEM enviar mensagens e sem expor credenciais.
 * Útil para comparar o XAMPP com a HostGator: abra
 *   /admScreen/diagnosticoEmail.php            (conexão + autenticação)
 *   /admScreen/diagnosticoEmail.php?auth=0     (apenas conexão)
 * logado como administrador, e confira também os últimos envios registrados.
 */

session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['sucesso' => false, 'erro' => 'Não autenticado.']);
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../login/verify-user.php';
require_once __DIR__ . '/../email.php';

$userroles = verificarUsuario($_SESSION['user']);
if (!$userroles || (int) $userroles['codTypeRoles'] !== 1) {
    http_response_code(403);
    echo json_encode(['sucesso' => false, 'erro' => 'Acesso restrito a administradores.']);
    exit;
}

try {
    $autenticar = ($_GET['auth'] ?? '1') !== '0';
    $smtp = diagnosticarSmtp($autenticar);

    $pdo = getDB();
    $ultimos = $pdo->query("
        SELECT tipo, status, erro_codigo, created_at
        FROM email_envios
        ORDER BY id DESC
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);

    $resumo = $pdo->query("
        SELECT status, COUNT(*) AS total
        FROM email_envios
        WHERE created_at >= NOW() - INTERVAL 24 HOUR
        GROUP BY status
    ")->fetchAll(PDO::FETCH_KEY_PAIR);

    echo json_encode([
        'sucesso' => true,
        'ambiente' => [
            'php' => PHP_VERSION,
            'openssl' => extension_loaded('openssl'),
            'sql_mode' => $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn(),
        ],
        'smtp' => $smtp,
        'envios_24h' => $resumo,
        'ultimos_envios' => $ultimos,
        'observacao' => 'aceito_smtp significa que o servidor SMTP aceitou a mensagem; não confirma a entrega na caixa de entrada.',
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[diagnosticoEmail] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['sucesso' => false, 'erro' => 'Erro interno no diagnóstico.']);
}
