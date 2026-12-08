<?php
require_once __DIR__ . '/../../caminhos.php';
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: " . URL_BASE . "/index.php");
    exit();
}

require_once __DIR__ . '/../../login/verify-user.php';
$userroles = verificarUsuario($_SESSION['user']);
require_once __DIR__ . '/../../config.php';
require_once '../user-functions.php';
require_once __DIR__ . '/../../login/senha-regras.php';

$pdo = getDB();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

try {
    $userData = getUserData($pdo, $_SESSION['user']);
    $fotoAtual = urlArquivoPublico($userData['fotoPerfil'] ?? '');
    $bannerAtual = urlArquivoPublico($userData['bannerPerfil'] ?? '', 'userScreen/banner-exemplo.jpg');
} catch (PDOException $e) {
    die("Erro ao carregar dados: " . $e->getMessage());
}
?>
<!doctype html>
<html lang="pt-br">

<head>
    <?= tagUrlBase() ?>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Editar Perfil - Espaço em Foco</title>
    <link rel="stylesheet" href="<?= URL_BASE ?>/style.css" />
    <link rel="stylesheet" href="<?= URL_BASE ?>/userScreen/edit-profile/editar-perfil.css" />
    <script src="<?= URL_BASE ?>/scripts/index.js" type="module" defer></script>
    <script src="<?= URL_BASE ?>/userScreen/edit-profile/editar-perfil.js" defer></script>
    <?= senhaForcaScript() ?>

</head>

<body>
    <header id="main-header">
        <?php include __DIR__ . "/../../navBar.php"; ?>
    </header>

    <main class="edit-profile-main fade-in animate">
        <div class="edit-container glass-card">
            <div class="edit-header">
                <a href="<?= URL_BASE ?>/userScreen/home-user.php" class="back-link">← Voltar ao Perfil</a>
                <h2>Configurações da Conta</h2>

                <?php if (isset($_GET['erro']) && $_GET['erro'] == 'senha'): ?>
                    <div class="alert-error">A senha atual está incorreta.</div>
                <?php elseif (isset($_GET['erro']) && $_GET['erro'] == 'email'): ?>
                    <div class="alert-error">Este e-mail já está em uso por outra conta.</div>
                <?php elseif (isset($_GET['erro']) && $_GET['erro'] == 'username_em_uso'): ?>
                    <div class="alert-error">Este nome de usuário já está em uso por outra conta.</div>
                <?php elseif (isset($_GET['erro']) && $_GET['erro'] == 'username_vazio'): ?>
                    <div class="alert-error">Informe um nome de usuário válido.</div>
                <?php elseif (isset($_GET['erro']) && $_GET['erro'] == 'username_longo'): ?>
                    <div class="alert-error">O nome de usuário deve ter no máximo 30 caracteres.</div>
                <?php elseif (isset($_GET['erro']) && $_GET['erro'] == 'senha_fraca'): ?>
                    <div class="alert-error"><?= SENHA_REGRAS_ERRO ?></div>
                <?php elseif (isset($_GET['erro']) && $_GET['erro'] == 'interno'): ?>
                    <div class="alert-error">Não foi possível salvar as alterações. Tente novamente.</div>
                <?php endif; ?>
            </div>

            <form action="<?= URL_BASE ?>/userScreen/edit-profile/processa-editar.php" method="POST" enctype="multipart/form-data" class="edit-form">

                <div class="images-section">
                    <div class="banner-upload">
                        <img id="banner-preview" src="<?= htmlspecialchars($bannerAtual) ?>" alt="Banner Atual">
                        <div class="upload-overlay">
                            <label for="banner-input" class="upload-btn">Alterar Banner</label>
                            <input type="file" id="banner-input" name="banner" accept="image/png, image/jpeg" hidden>
                        </div>
                    </div>

                    <div class="avatar-upload">
                        <img id="avatar-preview" src="<?= htmlspecialchars($fotoAtual) ?>" alt="Foto de Perfil Atual">
                        <div class="upload-overlay">
                            <label for="avatar-input" class="upload-btn avatar-btn">📷</label>
                            <input type="file" id="avatar-input" name="foto" accept="image/png, image/jpeg" hidden>
                        </div>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="input-group">
                        <label for="nome">Nome</label>
                        <input type="text" id="nome" name="nome" value="<?= htmlspecialchars($userData['nome']) ?>" required>
                    </div>

                    <div class="input-group">
                        <label for="sobrenome">Sobrenome</label>
                        <input type="text" id="sobrenome" name="sobrenome" value="<?= htmlspecialchars($userData['sobrenome']) ?>" required>
                    </div>

                    <div class="input-group">
                        <label for="username">Nome de Usuário</label>
                        <input type="text" id="username" name="username" value="<?= htmlspecialchars($userData['nomeDeUsuario'] ?? '') ?>" maxlength="30" required>
                    </div>

                    <div class="input-group">
                        <label for="email">E-mail</label>
                        <input type="email" id="email" name="email" value="<?= htmlspecialchars($_SESSION['user']) ?>" required>
                    </div>

                    <div class="input-group full-width security-header">
                        <h3>Segurança</h3>
                    </div>

                    <div class="input-group">
                        <label for="senhaAtual">Senha Atual <span class="required">*</span></label>
                        <input type="password" id="senhaAtual" name="senhaAtual" required placeholder="Digite para autorizar as mudanças">
                        <a href="<?= URL_BASE ?>/login/mudarsenha.php" class="forgot-pwd-link">Esqueci minha senha</a>
                    </div>

                    <div class="input-group">
                        <label for="senha">Nova Senha <span class="optional">(Deixe em branco para manter)</span></label>
                        <input type="password" id="senha" name="senha" placeholder="Digite apenas se quiser alterar" autocomplete="new-password">
                        <?= senhaForcaHtml('senha', true) ?>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="<?= URL_BASE ?>/userScreen/home-user.php" class="btn-cancelar">Cancelar</a>
                    <button type="submit" class="btn-salvar">Salvar Alterações</button>
                </div>
            </form>
        </div>
    </main>

    <?php include_once "../../footer.php" ?>

  <script src="<?= URL_BASE ?>/scripts/conquistas.js" defer></script>
  <script src="<?= URL_BASE ?>/scripts/conquistas-notificacao.js" defer></script>
</body>

</html>