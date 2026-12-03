<?php
require_once __DIR__ . '/../caminhos.php';
// Busca todos os dados básicos do usuário de uma só vez

function getUserData($pdo, $email)
{
    $stmt = $pdo->prepare('SELECT nome, sobrenome, nomeDeUsuario, fotoPerfil, bannerPerfil FROM user WHERE email = :email;');
    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // Já garante a foto padrão caso venha vazia
    if ($user && empty($user['fotoPerfil'])) {
        $user['fotoPerfil'] = 'img/user-profile-default.jpg'; // mesmo formato salvo no banco (sem barra inicial)
    }

    return $user;
}

// Busca os pontos do usuário
function getUserPoints($pdo, $email)
{
    $stmt = $pdo->prepare('SELECT userpoints FROM userpoints WHERE emailPoints = :email;');
    $stmt->execute(['email' => $email]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result ? $result['userpoints'] : 0;
}

// Busca o nível do usuário
function getUserLevel($pdo, $email)
{
    $stmt = $pdo->prepare('SELECT userlevel FROM userlevel WHERE emailLevel = :email;');
    $stmt->execute(['email' => $email]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result ? $result['userlevel'] : 1; // Retorna nível 1 por padrão
}

// Conta quantas pessoas o usuário segue
function getFollowingCount($pdo, $email)
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM userfollowers WHERE emailFollower = :email;');
    $stmt->execute(['email' => $email]);
    return $stmt->fetchColumn();
}

// Conta quantos seguidores o usuário tem
function getFollowersCount($pdo, $email)
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM userfollowers WHERE emailFollowed = :email;');
    $stmt->execute(['email' => $email]);
    return $stmt->fetchColumn();
}
// Verifica se o artigo está em cooldown para o usuário
function getArticleCooldown($pdo, $email, $id_artigo) {
    // 1. Pega total de perguntas do artigo
    $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM quiz_pergunta WHERE id_artigo = :id");
    $stmtTotal->execute(['id' => $id_artigo]);
    $totalPerguntas = (int)$stmtTotal->fetchColumn();
    if ($totalPerguntas === 0) return false;

    // 2. Busca a última tentativa
    $stmtUltima = $pdo->prepare("
        SELECT data_tentativa 
        FROM usuario_progresso 
        WHERE email_usuario = :email AND id_artigo = :id_artigo 
        ORDER BY data_tentativa DESC 
        LIMIT 1
    ");
    $stmtUltima->execute(['email' => $email, 'id_artigo' => $id_artigo]);
    $ultima = $stmtUltima->fetch(PDO::FETCH_ASSOC);

    if (!$ultima) return false; // Nenhuma tentativa

    $dataTentativa = $ultima['data_tentativa'];

    // 3. Pega acertos na tentativa
    $stmtStats = $pdo->prepare("
        SELECT SUM(CASE WHEN status = 'aprovado' THEN 1 ELSE 0 END) as acertos
        FROM usuario_progresso
        WHERE email_usuario = :email AND id_artigo = :id_artigo AND data_tentativa = :dt
    ");
    $stmtStats->execute(['email' => $email, 'id_artigo' => $id_artigo, 'dt' => $dataTentativa]);
    $stats = $stmtStats->fetch(PDO::FETCH_ASSOC);
    $acertos = (int)$stats['acertos'];

    $tempoPassado = time() - strtotime($dataTentativa);

    if ($acertos >= ceil($totalPerguntas / 2)) {
        // Aprovou mas não 100%. Cooldown = 3 dias (259200 segundos)
        $cooldownLimit = 259200; 
    } else {
        // Reprovou. Cooldown = 10 min (600 segundos)
        $cooldownLimit = 600;
    }

    if ($tempoPassado < $cooldownLimit) {
        return strtotime($dataTentativa) + $cooldownLimit; // Retorna timestamp de quando acaba
    }

    return false; // Cooldown já passou
}


// Busca a camada atual do usuário baseado no XP acumulado
function getCamadaPorXP($pdo, $xpTotal)
{
    $stmt = $pdo->prepare('SELECT id AS id_camada, nome_camada, xp_necessario FROM camadas WHERE xp_necessario <= :xp ORDER BY xp_necessario DESC, id DESC LIMIT 1;');
    $stmt->execute(['xp' => (int) $xpTotal]);
    $camada = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$camada) {
        return ['id_camada' => 1, 'nome_camada' => 'Núcleo', 'xp_necessario' => 0];
    }

    return $camada;
}


/* =========================================================================
   SELO DE ADMINISTRADOR
   A identificação vem SEMPRE do banco (userroles.codTypeRoles = 1). O frontend
   apenas exibe o que o backend informou (campo is_admin / data-admin); nada que
   o cliente envie é usado para decidir quem é administrador.
   O desenho do selo é o mesmo em scripts/selo-admin.js (manter os paths iguais).
   ========================================================================= */

const SELO_ADMIN_PATH_ESCUDO = 'M12 2.5l7.5 3.2v5.6c0 4.6-3.1 8.8-7.5 10.2c-4.4-1.4-7.5-5.6-7.5-10.2V5.7z';
const SELO_ADMIN_PATH_CHECK = 'M8.6 12.2l2.4 2.4l4.6-4.8';

/** Expressão SQL reutilizável: 1 se o e-mail da coluna informada pertence a um administrador. */
function sqlEhAdmin(string $colunaEmail): string
{
    return "EXISTS(SELECT 1 FROM userroles ur_adm WHERE ur_adm.emailRoles = {$colunaEmail} AND ur_adm.codTypeRoles = 1)";
}

function usuarioEhAdmin(PDO $pdo, string $email): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM userroles WHERE emailRoles = ? AND codTypeRoles = 1 LIMIT 1');
    $stmt->execute([$email]);
    return (bool) $stmt->fetchColumn();
}

/**
 * HTML do selo (ícone SVG com path + tooltip "Administrador").
 * Focável para que o tooltip também apareça no toque em dispositivos móveis.
 */
function seloAdminHtml(string $tamanho = 'md'): string
{
    $tamanho = in_array($tamanho, ['sm', 'md', 'lg'], true) ? $tamanho : 'md';
    return '<span class="selo-admin selo-admin-' . $tamanho . '" tabindex="0" role="img" aria-label="Administrador" data-tooltip="Administrador">'
        . '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
        . '<path class="selo-admin-escudo" d="' . SELO_ADMIN_PATH_ESCUDO . '"/>'
        . '<path class="selo-admin-check" d="' . SELO_ADMIN_PATH_CHECK . '"/>'
        . '</svg></span>';
}
