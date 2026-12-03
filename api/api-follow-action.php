<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user'])) {
    echo json_encode(['success' => false]);
    exit();
}

require_once __DIR__ . '/../login/verify-user.php';
verificarUsuario($_SESSION['user']);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../userScreen/user-functions.php';
require_once __DIR__ . '/../conquistas/servico.php';

$me = $_SESSION['user'];
$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['success' => false]);
    exit();
}

$action = $data['action'];
$targetUsername = $data['targetUsername'] ?? null;

if (!$targetUsername || !$action) {
    echo json_encode(['success' => false]);
    exit();
}

try {
    $pdo = getDB();

    // Resolve o nomeDeUsuario para email no servidor (nunca expõe o email ao cliente)
    $stmtUser = $pdo->prepare("SELECT email FROM user WHERE nomeDeUsuario = :username");
    $stmtUser->execute(['username' => $targetUsername]);
    $targetEmail = $stmtUser->fetchColumn();

    if (!$targetEmail) {
        echo json_encode(['success' => false, 'error' => 'Usuário não encontrado']);
        exit();
    }

    $conquistasNovas = [];
    if ($action === 'follow') {
        if (strcasecmp($targetEmail, $me) === 0) {
            echo json_encode(['success' => false, 'error' => 'Você não pode seguir a si mesmo.']);
            exit();
        }
        // Só insere se ainda não segue (evita repetição mesmo sem índice único)
        $stmt = $pdo->prepare("INSERT INTO userfollowers (emailFollower, emailFollowed)
            SELECT :me, :target FROM DUAL
            WHERE NOT EXISTS (SELECT 1 FROM userfollowers WHERE emailFollower = :me2 AND emailFollowed = :target2)");
        $stmt->execute(['me' => $me, 'target' => $targetEmail, 'me2' => $me, 'target2' => $targetEmail]);
        if ($stmt->rowCount() > 0) {
            // Conquistas: "seguindo" de quem segue (notificação imediata) e "seguidores" do alvo (ao abrir o site)
            $conquistasNovas = ServicoConquistas::verificarSemFalhar($pdo, $me, ['seguindo']);
            ServicoConquistas::verificarSemFalhar($pdo, $targetEmail, ['seguidores']);
        }
    } elseif ($action === 'unfollow') {
        $stmt = $pdo->prepare("DELETE FROM userfollowers WHERE emailFollower = :me AND emailFollowed = :target");
        $stmt->execute(['me' => $me, 'target' => $targetEmail]);
    } elseif ($action === 'remove_follower') {
        $stmt = $pdo->prepare("DELETE FROM userfollowers WHERE emailFollower = :target AND emailFollowed = :me");
        $stmt->execute(['me' => $me, 'target' => $targetEmail]);
    }

    $newFollowersCount = getFollowersCount($pdo, $me);
    $newFollowingCount = getFollowingCount($pdo, $me);

    echo json_encode([
        'success' => true,
        'newFollowersCount' => $newFollowersCount,
        'newFollowingCount' => $newFollowingCount,
        'conquistas_novas' => $conquistasNovas
    ]);
} catch (PDOException $e) {
    error_log('[api-follow-action] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erro interno ao atualizar o seguimento.']);
}
