<?php
require_once __DIR__ . '/../caminhos.php';
require_once __DIR__ . '/../oauth/sessao.php';
session_start();
if (isset($_SESSION['user'])) {
  require_once 'verify-user.php';
  $userroles = verificarUsuario($_SESSION['user']);
  if ($userroles['codTypeRoles'] == 0) {
    header("Location: " . URL_BASE . "/userScreen/home-user.php");
  } else if ($userroles['codTypeRoles'] == 1) {
    header('Location: ' . URL_BASE . '/admScreen/home-adm.php');
  }
} else {
  session_destroy();
}

?>

<!doctype html>
<html lang="en">

<head>
    <?= tagUrlBase() ?>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Login</title>
  <link rel="stylesheet" href="<?= URL_BASE ?>/style.css" />
  <script src="<?= URL_BASE ?>/scripts/index.js" type="module" defer></script>
  <?php if (oauthConfigProvedor('google') !== null): ?>
  <!-- Login com Google em janela (Google Identity Services): carregado só quando o Google está configurado -->
  <script src="https://accounts.google.com/gsi/client" async defer></script>
  <?php endif; ?>
  <script src="<?= URL_BASE ?>/login/login.js" defer></script>
  <script src="<?= URL_BASE ?>/scripts/reenviar-email.js" defer></script>
</head>

<body>



  <header id="main-header" class="login-header">
    <?php include __DIR__ . "/../navBar.php"; ?>
  </header>

  <?php include __DIR__ . "/termos.php"; ?>

  <main class="login-main">
    <section id="sign-up" class="sign-up-section">
      <div id="welcome" class="welcome-panel">
        <div class="welcome-content signup-active">
          <h1>Seja bem-vindo!</h1>
          <h4>
            Estamos muito felizes em ter você aqui <span>😊</span><br />
            Para começar, crie sua conta e aproveite tudo o que o nosso site
            tem a oferecer.<br /><br />
            Já faz parte da nossa comunidade? Então é só fazer login e
            continuar de onde parou!
          </h4>
          <a href="#" class="button login-btn login-link">Fazer Login</a>
        </div>

        <div class="welcome-content login-active">
          <h1>Bem-vindo de volta!</h1>
          <h4>
            Que bom ver você novamente por aqui <span>🚀</span><br />
            Faça login para acessar sua conta e continuar explorando nosso
            conteúdo.<br /><br />
            Ainda não faz parte da nossa comunidade? Venha se juntar a nós!
          </h4>
          <a href="#" class="button login-btn signup-link">Criar Conta</a>
        </div>
      </div>

      <div id="sign-up-form" class="signup-form-panel">
        <div class="form-content signup-active">
          <h2>Crie sua Conta</h2>
          <p>Tem uma conta? <a href="#" class="login-link">Faça Login</a></p>
          <?php
          if (isset($_GET['errocad'])) {
            echo "<p style='color:red;'>Já existe um usuário com esse email!</p>";
          }
          ?>
          <form method="POST" action="<?= URL_BASE ?>/login/cadastro02.php" id="form-signup">
            <div class="name-fields">
              <div class="name">
                <input
                  type="text"
                  id="nameSign"
                  name="nameSign"
                  placeholder="Primeiro Nome" />
                <p class="input-empty empty-name">
                  Esse campo não pode estar vazio!
                </p>
              </div>
              <div class="lastName">
                <input
                  type="text"
                  id="lastNameSign"
                  name="lastNameSign"
                  placeholder="Sobrenome" />
                <p class="input-empty empty-lastname">
                  Esse campo não pode estar vazio!
                </p>
              </div>
            </div>
            <input
              type="email"
              id="emailSign"
              name="emailSign"
              placeholder="Digite seu Email" />
            <p class="input-empty empty-email">
              Esse campo não pode estar vazio!
            </p>
            <input
              type="password"
              id="passwordSign"
              name="passwordSign"
              placeholder="Digite sua Senha" />
            <p class="input-empty empty-password">
              Esse campo não pode estar vazio!
            </p>
            <div class="terms">
              <input type="checkbox" id="terms" />
              <label>Eu aceito os <a id="terms-screen-link">Termos e condições</a></label>
            </div>
            <p class="input-empty empty-terms">
              Você precisa aceitar os termos e condições
            </p>
            <div class="buttons-sign">
              <button type="submit" class="button create-account-btn">
                Criar Conta
              </button>
              <div class="divider">
                <hr />
                <span> Ou se registre com </span>
                <hr />
              </div>
              <div class="social-buttons">
                <button type="button" class="button social-btn google-btn" data-oauth="google">
                  <img
                    src="<?= URL_BASE ?>/login/loginImg/google-icon.png"
                    alt="Google"
                    class="icon" />
                  Google
                </button>
                <button type="button" class="button social-btn microsoft-btn" data-oauth="microsoft">
                  <img
                    src="<?= URL_BASE ?>/login/loginImg/microsoft-icon.png"
                    alt="Microsoft"
                    class="icon" />
                  Microsoft
                </button>
              </div>
            </div>
          </form>
        </div>

        <div class="form-content login-active">
          <h2>Faça Login</h2>
          <p>
            Não tem uma conta?
            <a href="#" class="signup-link">Crie uma Conta</a>
          </p>
          <?php
          if (isset($_GET['erro'])) {
            echo "<p style='color:red;'>Email ou senha incorretos!</p>";
          ?>
            <script>
              document.querySelector('.sign-up-section').classList.add('is-login');
            </script>
          <?php
          } elseif (isset($_GET['erro_social']) && ($msgSocial = oauthMensagemErro((string) $_GET['erro_social'])) !== null) {
            // Mensagem da lista fechada de oauthMensagemErro(): nada vindo da URL é impresso
            echo "<p class='erro-social' style='color:#ff6b8a; margin-bottom: 10px;'>" . htmlspecialchars($msgSocial, ENT_QUOTES, 'UTF-8') . "</p>";
          ?>
            <script>
              document.querySelector('.sign-up-section').classList.add('is-login');
            </script>
          <?php
          } elseif (isset($_GET['erro_verif'])) {
            echo "<p style='color:red; font-size:14px; margin-bottom: 10px;'>
                    Você precisa confirmar o seu email antes de acessar! <br> 
                    <a href='#' id='resendLink' style='color:#ff3366; text-decoration:underline;' onclick=\"event.preventDefault(); reenviarEmail({ linkId: 'resendLink', feedbackId: 'resendFeedback', apiPath: '" . URL_BASE . "/api/api-resend-email.php' })\">Não recebeu o email? Clique aqui para reenviar</a>
                    <span id='resendFeedback' style='display:block; margin-top:5px; font-weight:bold;'></span>
                  </p>";
          ?>
            <script>
              document.querySelector('.sign-up-section').classList.add('is-login');
            </script>
          <?php
          }
          ?>
          <form method="POST" action="<?= URL_BASE ?>/login/login02.php" id="form-login">
            <input
              type="email"
              id="emailLogin"
              name="emailLogin"
              placeholder="Digite seu Email" />
            <p class="input-empty empty-email-login">
              Esse campo não pode estar vazio!
            </p>
            <input
              type="password"
              id="passwordLogin"
              name="passwordLogin"
              placeholder="Digite sua Senha" />
            <p class="input-empty empty-password-login">
              Esse campo não pode estar vazio!
            </p>
            <div class="terms">
              <input type="checkbox" id="rememberMe" />
              <label for="rememberMe">Lembrar de mim</label>
            </div>
            <p>
              <a href="<?= URL_BASE ?>/login/mudarsenha.php" class="password-link">Esqueci minha senha</a>
            </p>
            <div class="buttons-sign">
              <button type="submit" class="button login-account-btn">
                Entrar
              </button>
              <div class="divider">
                <hr />
                <span> Ou faça login com </span>
                <hr />
              </div>
              <div class="social-buttons">
                <button type="button" class="button social-btn google-btn" data-oauth="google">
                  <img
                    src="<?= URL_BASE ?>/login/loginImg/google-icon.png"
                    alt="Google"
                    class="icon" />
                  Google
                </button>
                <button type="button" class="button social-btn microsoft-btn" data-oauth="microsoft">
                  <img
                    src="<?= URL_BASE ?>/login/loginImg/microsoft-icon.png"
                    alt="Microsoft"
                    class="icon" />
                  Microsoft
                </button>
              </div>
            </div>
          </form>
        </div>
      </div>
    </section>
  </main>
</body>

</html>