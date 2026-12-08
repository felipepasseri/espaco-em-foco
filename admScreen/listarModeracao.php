<?php
/**
 * Posts ou artigos de um filtro de moderação, paginados (painel ADM).
 * GET ?tipo=post|artigo&filtro=todos|pendentes|aprovado|...&pagina=N
 * Devolve os cards prontos (HTML escapado em adm-cards.php) e a contagem de todos os filtros.
 */

session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['sucesso' => false, 'erro' => 'Não autenticado.']);
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../login/verify-user.php';

$userroles = verificarUsuario($_SESSION['user']);
if (!$userroles || $userroles['codTypeRoles'] != 1) {
    http_response_code(403);
    echo json_encode(['sucesso' => false, 'erro' => 'Acesso restrito a administradores.']);
    exit;
}

require_once __DIR__ . '/adm-cards.php';

$tipo = filter_input(INPUT_GET, 'tipo');
$filtro = filter_input(INPUT_GET, 'filtro');
$pagina = filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]) ?: 0;
if (!is_string($tipo) || !isset(ADM_FONTES_MODERACAO[$tipo]) || !is_string($filtro) || !isset(ADM_SITUACOES_POR_FILTRO[$filtro])) {
    http_response_code(400);
    echo json_encode(['sucesso' => false, 'erro' => 'Filtro inválido.']);
    exit;
}

try {
    $pdo = getDB();
    $lista = listarModeracao($pdo, $tipo, $filtro, $pagina);
    echo json_encode([
        'sucesso' => true,
        'html' => admCardsModeracao($tipo, $lista['itens']),
        'tem_mais' => $lista['tem_mais'],
        'contagem' => contarFiltrosModeracao($pdo, $tipo),
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    error_log('[listarModeracao] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['sucesso' => false, 'erro' => 'Erro interno ao carregar os conteúdos.']);
}
