<?php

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
    echo json_encode(['sucesso' => false, 'erro' => 'ID da denúncia inválido.']);
    exit;
}

try {
    $denuncia = buscarDenunciaParaAnalise(getDB(), $id);
    if (!$denuncia) {
        http_response_code(404);
        echo json_encode(['sucesso' => false, 'erro' => 'Denúncia não encontrada.']);
        exit;
    }

    echo json_encode(['sucesso' => true, 'denuncia' => $denuncia], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[buscarDenuncia] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['sucesso' => false, 'erro' => 'Erro interno ao carregar a denúncia.']);
}
