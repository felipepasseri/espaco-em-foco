<?php
/**
 * Detalhes de um artigo para moderação: conteúdo, tópico, imagem do tópico,
 * perguntas do quiz, alternativas e indicação da resposta correta.
 * Carregado sob demanda pelo modal do painel (evita embutir todos os quizzes na página).
 */

session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['sucesso' => false, 'erro' => 'Não autenticado.']);
    exit;
}

require_once '../config.php';
require_once '../login/verify-user.php';
require_once __DIR__ . '/adm-consultas.php';

$userroles = verificarUsuario($_SESSION['user']);
if (!$userroles || $userroles['codTypeRoles'] != 1) {
    http_response_code(403);
    echo json_encode(['sucesso' => false, 'erro' => 'Acesso restrito a administradores.']);
    exit;
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    http_response_code(400);
    echo json_encode(['sucesso' => false, 'erro' => 'ID do artigo inválido.']);
    exit;
}

try {
    $artigo = buscarArtigoComQuiz(getDB(), $id);
    if (!$artigo) {
        http_response_code(404);
        echo json_encode(['sucesso' => false, 'erro' => 'Artigo não encontrado.']);
        exit;
    }

    echo json_encode(['sucesso' => true, 'artigo' => $artigo], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[buscarArtigo] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['sucesso' => false, 'erro' => 'Erro interno ao carregar o artigo.']);
}
