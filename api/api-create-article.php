<?php
/**
 * Criação de artigo educativo (multipart/form-data).
 * Campos: topic, titulo, conteudo (HTML do editor), perguntas (JSON), midias[] (arquivos) e
 * midias_ref[] (a referência "mN" de cada arquivo, usada no <figure data-ref="mN"> do texto).
 * O artigo nasce "Em Analise", entra na fila da pré-moderação por IA e aguarda um administrador.
 * Resposta: { success, message? | error? }
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

function responderArtigo(int $status, array $corpo): void
{
    http_response_code($status);
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE);
    exit();
}

if (!isset($_SESSION['user'])) {
    responderArtigo(401, ['success' => false, 'error' => 'Não autenticado']);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responderArtigo(405, ['success' => false, 'error' => 'Método não permitido']);
}

require_once __DIR__ . '/../login/verify-user.php';
verificarUsuario($_SESSION['user']);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../artigos/criacao.php';
require_once __DIR__ . '/../moderacao/disparo.php';

// Corpo maior que o post_max_size do PHP: ele descarta tudo sem avisar
if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    responderArtigo(413, ['success' => false, 'error' => 'O envio passou do limite do servidor (' . ini_get('post_max_size') . ' no total). Use arquivos menores ou menos vídeos.']);
}

try {
    $pdo = getDB();
    $id = (new CriacaoArtigo($pdo))->criar($_SESSION['user'], $_POST, $_FILES['midias'] ?? []);
} catch (ArtigoInvalidoException $e) {
    responderArtigo(in_array($e->getCode(), [400, 413, 422], true) ? $e->getCode() : 400, ['success' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('[api-create-article] ' . $e->getMessage());
    responderArtigo(500, ['success' => false, 'error' => 'Erro interno ao salvar.']);
}

// Responde já e analisa com a IA em seguida (o usuário não espera a análise)
responderJsonEModerar(200, [
    'success' => true,
    'message' => 'Artigo enviado! Ele passará por uma verificação automática e depois pela revisão de um administrador antes de ser publicado.',
], 'artigo', $id);
