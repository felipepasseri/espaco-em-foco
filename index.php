<?php
require_once __DIR__ . '/caminhos.php';
require_once __DIR__ . '/sobre-icones.php';
session_start();
if (isset($_SESSION['user'])) {
  require_once 'login/verify-user.php';
  $userroles = verificarUsuario($_SESSION['user']);
  if ($userroles['codTypeRoles'] == 0) {
    header("Location: " . URL_BASE . "/userScreen/home-user.php");
    exit;
  } else if ($userroles['codTypeRoles'] == 1) {
    header('Location: ' . URL_BASE . '/admScreen/home-adm.php');
    exit;
  }
} else {
  session_destroy();
}

?>


<!doctype html>
<html lang="pt-br">

<head>
    <?= tagUrlBase() ?>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <link rel="stylesheet" href="<?= URL_BASE ?>/style.css" />
  <script src="<?= URL_BASE ?>/scripts/selo-admin.js" defer></script>
  <script src="<?= URL_BASE ?>/scripts/index.js" type="module" defer></script>
  <script src="<?= URL_BASE ?>/scripts/apiCards.js" defer></script>
  <title>Espaço em Foco</title>
</head>

<body>
  <header id="main-header">
    <?php include __DIR__ . "/navBar.php"; ?>
  </header>

  <main>
    <section class="hero" id="inicio">
      <div id="hero-img">
        <h1>Espaço em Foco</h1>
        <h3>Explorando o Universo</h3>
        <a href="" class="button">Aprenda Agora</a>
      </div>
    </section>
    <section class="topics" id="topicos">
      <h1>Descubra os mistérios do nosso universo</h1>
      <ul class="topic-card-menu">
        <li class="pesquisa">
          <input
            type="text"
            name="pesquisa"
            id="pesquisa"
            placeholder="Pesquisar..." />
        </li>
        <li class="topic-option active">
          <button data-tipo="planets" class="planets-button">
            <span>🪐 Planetas</span>
          </button>
        </li>
        <li class="topic-option">
          <button data-tipo="stars" class="stars-button">
            <span>⭐ Estrelas</span>
          </button>
        </li>
        <li class="topic-option">
          <button data-tipo="galaxies"><span>🚀 Galáxias</span></button>
        </li>
        <li class="topic-option">
          <button data-tipo="cosmology"><span>💥 Cosmologia</span></button>
        </li>
        <li class="topic-option">
          <button data-tipo="others"><span>🔭 Outros</span></button>
        </li>
      </ul>

      <ul class="topics-cards-list planets visible fade-in"></ul>

      <ul class="topics-cards-list stars fade-in"></ul>

      <ul class="topics-cards-list galaxies fade-in"></ul>

      <ul class="topics-cards-list cosmology fade-in"></ul>

      <ul class="topics-cards-list others fade-in"></ul>
    </section>

    <section class="about" id="sobre">
      <div class="content-container fade-in">
        <div class="text-content">
          <h1>Exploração cósmica</h1>
          <p>
            Descubra os segredos mais profundos do cosmos. Desde buracos
            negros até nebulosas distantes, nosso conteúdo leva você a uma
            jornada através das maravilhas do universo.
          </p>
        </div>
        <div class="img-about">
          <?= iconeSobre('exploracao') ?>
        </div>
      </div>

      <div class="content-container fade-in">
        <div class="text-content">
          <h1>Ciência Estelar</h1>
          <p>
            Entenda como nascem, vivem e morrem as estrelas. Aprenda sobre
            supernovas, anãs brancas e os fenômenos mais espetaculares do
            espaço profundo.
          </p>
        </div>
        <div class="img-about">
          <?= iconeSobre('ciencia') ?>
        </div>
      </div>

      <div class="content-container fade-in">
        <div class="text-content">
          <h1>Vida no Universo</h1>
          <p>
            Existe vida além da Terra? Explore as últimas descobertas sobre
            exoplanetas habitáveis, astrobiologia e a busca por inteligência
            extraterrestre.
          </p>
        </div>
        <div class="img-about">
          <?= iconeSobre('vida') ?>
        </div>
      </div>

      <div class="content-container fade-in">
        <div class="text-content">
          <h1>Tecnologia Espacial</h1>
          <p>
            Conheça as missões espaciais mais ambiciosas da humanidade. De
            rovers em Marte a telescópios no espaço profundo, a tecnologia que
            expande nossos horizontes.
          </p>
        </div>
        <div class="img-about">
          <?= iconeSobre('tecnologia') ?>
        </div>
      </div>
    </section>

    <section class="team fade-in" id="equipe">
      <h1>Conheça nossa equipe</h1>
      <h4>Somos alunos da Etec</h4>
      <?php $equipe = require __DIR__ . '/equipe-dados.php'; ?>
      <div id="team-content">
        <?php foreach ($equipe as $membro): ?>
          <div id="<?= htmlspecialchars($membro['id']) ?>">
            <button type="button" class="img team-card <?= htmlspecialchars($membro['id']) ?> fade-in"
              data-membro="<?= htmlspecialchars($membro['id']) ?>"
              aria-haspopup="dialog"
              aria-label="Ver informações sobre <?= htmlspecialchars($membro['nome']) ?>">
              <span class="team-card-dica" aria-hidden="true">
                <svg viewBox="0 0 24 24" focusable="false"><path d="M12 2a10 10 0 1 0 0 20a10 10 0 1 0 0-20z M12 16v-4 M12 8h.01" /></svg>
                Ver detalhes
              </span>
              <h2><?= htmlspecialchars($membro['nome']) ?></h2>
            </button>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- Dados dos integrantes para o modal (fonte: equipe-dados.php) -->
      <script type="application/json" id="equipe-dados"><?= json_encode($equipe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    </section>

    <!-- =========================================
         MODAL REUTILIZÁVEL — INTEGRANTE DA EQUIPE
    ========================================= -->
    <div id="equipe-modal" class="equipe-modal-overlay" hidden>
      <div class="equipe-modal" role="dialog" aria-modal="true" aria-labelledby="equipe-modal-nome">
        <button type="button" class="equipe-modal-fechar" data-fechar-equipe aria-label="Fechar">
          <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M18 6L6 18 M6 6l12 12" /></svg>
        </button>

        <div class="equipe-modal-topo">
          <img id="equipe-modal-foto" class="equipe-modal-foto" src="" alt="" />
          <div class="equipe-modal-identidade">
            <h2 id="equipe-modal-nome"></h2>
            <span id="equipe-modal-cargo" class="equipe-modal-cargo"></span>
          </div>
        </div>

        <div class="equipe-modal-corpo">
          <section class="equipe-secao">
            <h3>Biografia</h3>
            <p id="equipe-modal-bio" class="equipe-texto"></p>
          </section>

          <section class="equipe-secao">
            <h3>Principais contribuições</h3>
            <ul id="equipe-modal-contribuicoes" class="equipe-lista"></ul>
          </section>

          <section class="equipe-secao">
            <h3>Tecnologias e áreas de atuação</h3>
            <div id="equipe-modal-tecnologias" class="equipe-chips"></div>
          </section>

          <section class="equipe-secao">
            <h3>Links</h3>
            <div id="equipe-modal-links" class="equipe-links"></div>
          </section>

          <section class="equipe-secao">
            <h3>Perfil na plataforma</h3>
            <div id="equipe-modal-perfil"></div>
          </section>
        </div>
      </div>
    </div>

    <!-- Cartão flutuante de prévia do perfil (hover no desktop, toque no mobile) -->
    <div id="perfil-preview" class="perfil-preview" role="dialog" aria-label="Prévia do perfil" hidden></div>

    <section class="pre-footer fade-in">
      <div class="pre-footer-img">
        <h1>Você está pronto?</h1>
        <h3>Uma aventura emocionante através do Universo</h3>
        <a class="button" href="#">Aprenda agora</a>
      </div>
    </section>
  </main>


  <?php include_once "footer.php" ?>
</body>

</html>