<?php
/**
 * Header compartilhado.
 *
 * Contexto opcional definido pela página ANTES do include:
 *   $navBarContexto = 'admin';  // painel administrativo: apenas logo + botão Admin (+ avatar/sair)
 * Qualquer outro valor (ou ausência) mantém o header padrão.
 */
$navBarContexto = $navBarContexto ?? 'padrao';
$navIsContextoAdmin = ($navBarContexto === 'admin');

// Base das URLs: '' em produção (raiz do domínio) e '/espaco-em-foco' no XAMPP.
// Se não for possível determinar com segurança, mantém '' (comportamento anterior).
$navBase = '';
$navDocRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
$navProjRoot = realpath(__DIR__);
if ($navDocRoot && $navProjRoot && stripos($navProjRoot, $navDocRoot) === 0) {
    $navBase = rtrim(str_replace('\\', '/', substr($navProjRoot, strlen($navDocRoot))), '/');
}

// 1. Defina um valor padrão caso o usuário não esteja logado
$userProfilePhoto = 'img/user-profile-default.jpg';
$userRole = null;
$navIsAdmin = false;

require_once __DIR__ . "/config.php";
$pdo = getDB();
if (isset($_SESSION['user'])) {
    $sql = "SELECT user.nomeDeUsuario, user.fotoPerfil, userroles.codTypeRoles, roletypes.descTypes
            FROM `user`
            INNER JOIN userroles ON userroles.emailRoles = user.email
            LEFT JOIN roletypes ON roletypes.codTypes = userroles.codTypeRoles
            WHERE user.email = :email;";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['email' => $_SESSION['user']]);
    $userRole = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($userRole && !empty($userRole['fotoPerfil'])) {
        $userProfilePhoto = $userRole['fotoPerfil'];
    }

    // Verificação de banimento/perfil centralizada (mesma regra das demais telas)
    require_once __DIR__ . '/login/verify-user.php';
    $navRoles = verificarUsuario($_SESSION['user']);
    $navIsAdmin = $navRoles && (int) $navRoles['codTypeRoles'] === 1;
}

$navLogado = isset($_SESSION['user']) && $userRole;
$navFoto = $navBase . '/' . ltrim($userProfilePhoto, '/');
?>
<nav class="<?= $navIsContextoAdmin ? 'nav-contexto-admin' : '' ?>">
    <ul id="logo-container">
        <div id="logo"></div>
        <h1>Espaço em Foco</h1>
    </ul>
    <?php if (!$navIsContextoAdmin) { ?>
        <ul id="main-nav-container">
            <?php if ($navLogado) { ?>
                <li><a id="nav-inicio">Início</a></li>
                <li><a id="nav-missoes">Missões</a></li>
                <li><a id="nav-topicos">Tópicos</a></li>
                <li><a href="<?= $navBase ?>/userScreen/community.php">Comunidade</a></li>
            <?php } else { ?>
                <li>Início</li>
                <li>Tópicos</li>
                <li>Sobre</li>
                <li>Equipe</li>
            <?php } ?>
            <?php if (isset($_SESSION['user'])) { ?>
                <li class="mobile-profile-container">
                    <a href="<?= $navBase ?>/userScreen/edit-profile/editar-perfil.php" class="mobile-profile-link">Editar Perfil</a>
                    <a href="<?= $navBase ?>/logoff.php" class="mobile-profile-link">Sair</a>
                </li>
            <?php } else { ?>
                <li class="mobile-login-link"><a href="<?= $navBase ?>/login/login.php" class="button"><span>Login</span></a></li>
            <?php } ?>
        </ul>
    <?php } ?>
    <ul id="login-container" class="<?= $navIsAdmin ? 'com-admin' : '' ?>">
        <?php if (!isset($_SESSION['user'])) { ?>
            <li>
                <a href="<?= $navBase ?>/login/login.php" class="button"><span>Login</span></a>
            </li>
        <?php } else { ?>
            <?php if ($navIsAdmin) { ?>
                <li>
                    <a href="<?= $navBase ?>/admScreen/home-adm.php" class="button" title="Painel administrativo"><span>Admin</span></a>
                </li>
            <?php } ?>
            <div class="profile-dropdown">
                <div id="login-icon" style="background: url('<?= htmlspecialchars($navFoto, ENT_QUOTES) ?>') center center / cover no-repeat; cursor: pointer;" onclick="toggleProfileDropdown(event)"></div>
                <div id="profile-dropdown-content" class="dropdown-content">
                    <?php if ($navIsAdmin && $navIsContextoAdmin) { ?>
                        <a href="<?= $navBase ?>/userScreen/home-user.php">Ver como usuário</a>
                    <?php } ?>
                    <a href="<?= $navBase ?>/userScreen/edit-profile/editar-perfil.php">Editar Perfil</a>
                    <a href="<?= $navBase ?>/logoff.php">Sair</a>
                </div>
            </div>
        <?php } ?>
    </ul>
    <?php if (!$navIsContextoAdmin) { ?>
        <div id="hamburger-btn" class="hamburger-icon">
            <span class="bar"></span>
            <span class="bar"></span>
            <span class="bar"></span>
        </div>
    <?php } ?>
</nav>
