<?php
/**
 * Criação de post do fórum.
 * O post nasce "Em Analise" (não publicado), entra na fila da pré-moderação por IA
 * e, depois da análise, aguarda a decisão de um administrador.
 * Contrato JSON mantido: { success, postId?, error?, message? }
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

function responderPost(int $status, array $corpo): void
{
    http_response_code($status);
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE);
    exit();
}

if (!isset($_SESSION['user'])) {
    responderPost(401, ['success' => false, 'error' => 'Não autenticado']);
}

require_once __DIR__ . '/../login/verify-user.php';
verificarUsuario($_SESSION['user']);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../moderacao/disparo.php';

const POST_MAX_IMAGENS = 5;
const POST_TOPICOS = ['Planetas', 'Estrelas', 'Galáxias', 'Cosmologia', 'Outros'];

$email = $_SESSION['user'];
$pdo = null;

try {
    $pdo = getDB();

    $stmtMe = $pdo->prepare("SELECT nomeDeUsuario FROM user WHERE email = :email");
    $stmtMe->execute(['email' => $email]);
    $myUsername = $stmtMe->fetchColumn();
    if (!$myUsername) {
        responderPost(404, ['success' => false, 'error' => 'Usuário não encontrado']);
    }

    $topic = $_POST['topic'] ?? null;
    $titulo = trim($_POST['titulo'] ?? '');
    $conteudo = $_POST['conteudo'] ?? '';

    if (!$topic || $titulo === '' || trim(strip_tags($conteudo)) === '') {
        responderPost(400, ['success' => false, 'error' => 'Todos os campos são obrigatórios']);
    }
    if (!in_array($topic, POST_TOPICOS, true)) {
        responderPost(400, ['success' => false, 'error' => 'Tópico inválido']);
    }
    if (mb_strlen($titulo) > 30 || mb_strlen($conteudo) > 3000) {
        responderPost(400, ['success' => false, 'error' => 'Título ou conteúdo acima do tamanho permitido']);
    }

    // Validação das imagens ANTES de gravar qualquer coisa (conteúdo real, não extensão)
    $imagensValidas = [];
    if (isset($_FILES['imagens']) && is_array($_FILES['imagens']['name'])) {
        $files = $_FILES['imagens'];
        $total = count(array_filter($files['error'], static fn($e) => $e !== UPLOAD_ERR_NO_FILE));
        if ($total > POST_MAX_IMAGENS) {
            responderPost(400, ['success' => false, 'error' => 'Envie no máximo ' . POST_MAX_IMAGENS . ' imagens.']);
        }
        $extensoes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        foreach ($files['name'] as $i => $nome) {
            if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($files['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($files['tmp_name'][$i])) {
                responderPost(400, ['success' => false, 'error' => 'Falha no envio da imagem "' . mb_substr((string) $nome, 0, 60) . '".']);
            }
            $v = moderacaoValidarArquivoImagem($files['tmp_name'][$i]);
            if (!$v['ok']) {
                responderPost(400, ['success' => false, 'error' => 'Imagem "' . mb_substr((string) $nome, 0, 60) . '" recusada: ' . $v['motivo'] . ' (JPG, PNG, GIF ou WEBP de até 5 MB).']);
            }
            $imagensValidas[] = ['tmp' => $files['tmp_name'][$i], 'ext' => $extensoes[$v['mime']]];
        }
    }

    $pdo->beginTransaction();

    $stmtPost = $pdo->prepare("
        INSERT INTO postagens_forum (nome_usuario_post, topic_post, titulo_post, desc_post, likes_post, deslikes_post, reposts)
        VALUES (:username, :topic, :titulo, :conteudo, 0, 0, 0)
    ");
    $stmtPost->execute([
        'username' => $myUsername,
        'topic' => $topic,
        'titulo' => $titulo,
        'conteudo' => $conteudo,
    ]);
    $postId = (int) $pdo->lastInsertId();

    if ($imagensValidas) {
        $uploadDir = __DIR__ . '/../img/uploads/forum/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $stmtImg = $pdo->prepare("INSERT INTO imgs_post (id_post, img_caminho) VALUES (:postId, :caminho)");
        foreach ($imagensValidas as $img) {
            $randomName = uniqid('', true) . '_' . bin2hex(random_bytes(4)) . '.' . $img['ext'];
            if (!move_uploaded_file($img['tmp'], $uploadDir . $randomName)) {
                throw new RuntimeException('Falha ao salvar imagem.');
            }
            $stmtImg->execute(['postId' => $postId, 'caminho' => 'img/uploads/forum/' . $randomName]);
        }
    }

    // Entra na fila da pré-moderação na MESMA transação: nunca existe post sem moderação
    (new ServicoModeracao($pdo))->enfileirarNovo('post', $postId);

    $pdo->commit();

    // Responde já e analisa com a IA em seguida (o usuário não espera a análise)
    responderJsonEModerar(200, [
        'success' => true,
        'postId' => $postId,
        'message' => 'Postagem enviada! Ela passará por uma verificação automática e depois pela revisão de um administrador antes de ser publicada.',
    ], 'post', $postId);
} catch (Throwable $e) {
    if ($pdo && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[api-create-post] ' . $e->getMessage());
    responderPost(500, ['success' => false, 'error' => 'Erro interno ao salvar a postagem.']);
}
