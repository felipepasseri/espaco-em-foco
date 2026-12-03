<?php
// api/apiCard.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
require_once __DIR__ . '/../config.php';


try {
    $pdo = getDB();

    $stmt = $pdo->query("SELECT id, tipoTopic, nameTopic, descTopic, imgCard FROM topiccards ORDER BY id");
    $cards = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($cards);
} catch (Exception $e) {
    // Detalhes (usuário do banco, host, SQL) só no log do servidor, nunca para o visitante
    error_log('[apiCard] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Não foi possível carregar os tópicos.']);
}
