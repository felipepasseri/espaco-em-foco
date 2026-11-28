<?php
/**
 * Prévia pública do perfil de um criador do site (seção "Conheça nossa equipe").
 *
 * Endpoint público (a página inicial é acessível sem login), por isso:
 *  - recebe o ID do MEMBRO da equipe (não um nome de usuário livre): só as contas
 *    listadas em equipe-dados.php podem ser consultadas — sem enumeração de usuários;
 *  - devolve somente dados públicos (nunca e-mail);
 *  - a identificação de administrador vem de userroles (backend).
 *
 * GET ?membro=felipe  ->  { encontrado: bool, perfil?: {...}, logado: bool }
 */

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../userScreen/user-functions.php';
require_once __DIR__ . '/../userScreen/calcularXp.php';

function responderPerfilEquipe(int $status, array $corpo): void
{
    http_response_code($status);
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$membroId = (string) ($_GET['membro'] ?? '');
$equipe = require __DIR__ . '/../equipe-dados.php';
$membro = null;
foreach ($equipe as $m) {
    if ($m['id'] === $membroId) {
        $membro = $m;
        break;
    }
}

$logado = isset($_SESSION['user']);

if (!$membro) {
    responderPerfilEquipe(404, ['encontrado' => false, 'erro' => 'Integrante não encontrado.', 'logado' => $logado]);
}
if (empty($membro['usuario_plataforma'])) {
    responderPerfilEquipe(404, ['encontrado' => false, 'erro' => 'Este integrante ainda não vinculou um perfil.', 'logado' => $logado]);
}

try {
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT u.nome, u.sobrenome, u.nomeDeUsuario, u.fotoPerfil,
               " . sqlEhAdmin('u.email') . " AS is_admin,
               COALESCE(ul.userlevel, 1) AS nivel,
               COALESCE(up.userpoints, 0) AS xp,
               (SELECT COUNT(*) FROM userfollowers WHERE emailFollowed = u.email) AS seguidores,
               (SELECT COUNT(*) FROM postagens_forum pf WHERE pf.nome_usuario_post = u.nomeDeUsuario AND pf.avaliacao_adm = 'Aprovado') AS posts_publicados
        FROM user u
        LEFT JOIN userlevel ul ON ul.emailLevel = u.email
        LEFT JOIN userpoints up ON up.emailPoints = u.email
        WHERE u.nomeDeUsuario = ?
        LIMIT 1
    ");
    $stmt->execute([$membro['usuario_plataforma']]);
    $u = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$u) {
        responderPerfilEquipe(404, ['encontrado' => false, 'erro' => 'Perfil não encontrado na plataforma.', 'logado' => $logado]);
    }

    $camada = getCamadaPorXP($pdo, (int) $u['xp']);
    $foto = !empty($u['fotoPerfil']) ? ltrim($u['fotoPerfil'], '/') : 'img/user-profile-default.jpg';

    header('Cache-Control: public, max-age=60');
    responderPerfilEquipe(200, [
        'encontrado' => true,
        'logado' => $logado,
        'perfil' => [
            'nome' => trim($u['nome'] . ' ' . $u['sobrenome']),
            'nomeDeUsuario' => $u['nomeDeUsuario'],
            'foto' => $foto,
            'is_admin' => (bool) $u['is_admin'],
            'nivel' => (int) $u['nivel'],
            'camada' => $camada['nome_camada'],
            'xp' => (int) $u['xp'],
            'seguidores' => (int) $u['seguidores'],
            'posts_publicados' => (int) $u['posts_publicados'],
            'biografia' => null, // a plataforma ainda não possui campo de biografia
        ],
    ]);
} catch (Throwable $e) {
    error_log('[api-equipe-perfil] ' . $e->getMessage());
    responderPerfilEquipe(500, ['encontrado' => false, 'erro' => 'Não foi possível carregar o perfil agora.', 'logado' => $logado]);
}
