<?php
require_once __DIR__ . '/../caminhos.php';
session_start();
if (!isset($_SESSION['user'])) {
  header("Location: " . URL_BASE . "/index.php");
  exit;
}
require_once __DIR__ . '/../login/verify-user.php';
require_once __DIR__ . '/../config.php';
require_once 'user-functions.php';
require_once 'calcularXp.php';
require_once __DIR__ . '/../conquistas/vitrine.php';

// Administradores também podem usar a área comum ("Ver como usuário"),
// mantendo suas permissões; o retorno ao painel fica no botão "Admin" do header.
$userroles = verificarUsuario($_SESSION['user']);

$pdo = getDB();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$artigos = []; // Initialize to prevent fatal error on foreach if try block fails
try {
  $userData = getUserData($pdo, $_SESSION['user']);
  $userpoints = getUserPoints($pdo, $_SESSION['user']);
  $userlevel = getUserLevel($pdo, $_SESSION['user']);
  $userFollowing = getFollowingCount($pdo, $_SESSION['user']);
  $userfollowers = getFollowersCount($pdo, $_SESSION['user']);
  $userCamada = getCamadaPorXP($pdo, $userpoints);
  // XP necessário para o nível ATUAL e para o PRÓXIMO (cumulativo)
  $xpNivelAtual = xpNecessario($userlevel);
  $xpProximoNivel = xpNecessario($userlevel + 1);
  $xpDelta = $xpProximoNivel - $xpNivelAtual;
  $xpProgresso = $userpoints - $xpNivelAtual;
  $porcentagem = $xpDelta > 0 ? ($xpProgresso / $xpDelta) * 100 : 100;
  $porcentagem = max(0, min(100, $porcentagem));
  // =====================================
  // CÁLCULO DA POSIÇÃO NO RANKING
  // =====================================
  $stmtRank = $pdo->prepare("
      SELECT COUNT(*) + 1 
      FROM userpoints up
      WHERE up.userpoints > :myPoints
  ");
  $stmtRank->execute(['myPoints' => $userpoints]);
  $userRank = $stmtRank->fetchColumn();

  // Busca os últimos 6 artigos e faz um JOIN para descobrir se o usuário acertou ou errou
  $stmtArtigos = $pdo->prepare("
      SELECT a.id, a.titulo, 
             COALESCE((SELECT SUM(xp_recompensa) FROM quiz_pergunta WHERE id_artigo = a.id), 0) AS xp_recompensa,
             (SELECT COUNT(*) FROM artigo_completo WHERE id_artigo = a.id AND nome_usuario_artigo = :username) AS is_completo,
             (SELECT COUNT(*) FROM quiz_pergunta WHERE id_artigo = a.id) AS total_perguntas,
             (SELECT COUNT(DISTINCT id_pergunta) FROM usuario_progresso WHERE id_artigo = a.id AND email_usuario = :email AND status = 'aprovado') AS acertos,
             (SELECT COUNT(*) FROM usuario_progresso WHERE id_artigo = a.id AND email_usuario = :email) AS total_tentativas
      FROM artigo a 
      WHERE a.avaliacao_adm = 'Aprovado'
      ORDER BY a.id DESC LIMIT 6
  ");
  $stmtArtigos->execute(['email' => $_SESSION['user'], 'username' => $userData['nomeDeUsuario']]);
  $artigos = $stmtArtigos->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  error_log('[home-user] ' . $e->getMessage());
}

// Conquistas (prévia e contagem). Uma falha aqui não derruba a página.
$catalogoConquistas = null;
try {
  $catalogoConquistas = ServicoConquistas::com($pdo)->catalogoDoUsuario($_SESSION['user'], false);
} catch (Throwable $e) {
  error_log('[home-user] conquistas: ' . $e->getMessage());
}
?>
<!doctype html>
<html lang="en">

<head>
    <?= tagUrlBase() ?>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Home</title>
  <link rel="stylesheet" href="<?= URL_BASE ?>/style.css" />
  <script src="<?= URL_BASE ?>/scripts/index.js" type="module" defer></script>
  <script src="<?= URL_BASE ?>/scripts/apiCards.js" defer></script>
  <script src="<?= URL_BASE ?>/scripts/selo-admin.js" defer></script>
  <script src="<?= URL_BASE ?>/scripts/minhas-publicacoes.js" defer></script>
  <script src="<?= URL_BASE ?>/userScreen/home-user.js" defer></script>
  <script src="<?= URL_BASE ?>/scripts/conquistas.js" defer></script>
  <script src="<?= URL_BASE ?>/scripts/conquistas-notificacao.js" defer></script>
</head>

<body>
  <header id="main-header">
    <?php include __DIR__ . "/../navBar.php"; ?>
  </header>
  <main class="home-user-main">
    <section class="profile-dashboard" id="inicio">
      <div class="user-info">
        <div class="user-banner">
          <img src="<?= URL_BASE ?>/<?= $userData['bannerPerfil'] ?>" alt="Banner do Perfil" class="banner-img" />
        </div>

        <div class="user-profile">
          <div class="profile-avatar">
            <img src="<?= URL_BASE ?>/<?= $userData['fotoPerfil'] ?>" alt="Foto de Perfil" class="avatar-img" />
          </div>
          <div class="profile-details">
            <h1 class="user-name nome-com-selo"><?= htmlspecialchars($userData['nome'] . " " . $userData['sobrenome']) ?><?= ((int) ($userroles['codTypeRoles'] ?? 0) === 1) ? seloAdminHtml('lg') : '' ?></h1>
            <span class="user-handle">@<?= htmlspecialchars($userData['nomeDeUsuario']) ?></span>
          </div>
          <div class="profile-stats">
            <div class="stat-item" id="btn-seguidores" style="cursor: pointer;">
              <span class="stat-count" id="count-seguidores"><?php echo $userfollowers; ?></span>
              <span class="stat-label">Seguidores</span>
            </div>
            <div class="stat-item" id="btn-seguindo" style="cursor: pointer;">
              <span class="stat-count" id="count-seguindo"><?php echo $userFollowing; ?></span>
              <span class="stat-label">Seguindo</span>
            </div>
          </div>
          <div class="profile-actions">
            <a href="<?= URL_BASE ?>/userScreen/edit-profile/editar-perfil.php" class="button btn-edit" style="font-size: 0.9rem;">Editar Perfil</a>
          </div>
        </div>

        <div class="user-status">
          <div class="status-info">
            <span class="level-text">Nível <?php echo $userlevel; ?></span>
            <span class="xp-text"><?php echo formatarXP($userpoints) . " / " . formatarXP($xpProximoNivel);   ?> XP</span>
          </div>
          <div class="progress-bar-container">
            <div class="progress-bar-fill" style="width: <?php echo $porcentagem ?>%"></div>
          </div>
        </div>
      </div>

      <div class="user-extra-stats">
        <div class="extra-stats-grid">

          <div class="extra-card" data-conquistas-abrir role="button" tabindex="0" style="cursor: pointer;" title="Ver todas as conquistas">
            <img src="<?= URL_BASE ?>/userScreen/medalha.png" alt="Medalha" class="extra-icon" />
            <span class="extra-title">Conquistas</span>
            <span class="extra-value" id="user-conquistas-total"><?= $catalogoConquistas ? (int) $catalogoConquistas['desbloqueadas'] . ' / ' . (int) $catalogoConquistas['total'] : '—' ?></span>
          </div>

          <div class="extra-card" id="btn-camada" style="cursor: pointer;" title="Abrir Árvore de Camadas">
            <img src="<?= URL_BASE ?>/userScreen/camada.png" alt="Camada" class="extra-icon" />
            <span class="extra-title">Camada</span>
            <span class="extra-value" id="user-current-camada"><?php echo htmlspecialchars($userCamada['nome_camada']); ?></span>
          </div>

          <div class="extra-card" id="btn-ranking" style="cursor: pointer;">
            <img src="<?= URL_BASE ?>/img/rank-icon.png" alt="Ranking" class="extra-icon" />
            <span class="extra-title">Ranking</span>
            <span class="extra-value ranking-destaque">#<?= $userRank ?></span>
          </div>

          <div class="extra-card">
            <img src="<?= URL_BASE ?>/userScreen/estrela.png" alt="Estrela" class="extra-icon" />
            <span class="extra-title">XP Atual</span>
            <span class="extra-value xp-value-small"><?php echo formatarXP($userpoints) . " / " . formatarXP($xpProximoNivel); ?></span>
          </div>

        </div>
      </div>
    </section>

    <?= $catalogoConquistas ? conquistasVitrineHtml($catalogoConquistas, (string) $userData['nomeDeUsuario'], true) : '' ?>

    <section class="dashboard-row-2" id="missoes">
      <div class="missions-container">
        <h2 class="section-title">Missões Espaciais</h2>

        <ul class="topics-cards-list visible fade-in animate missions-list-custom">
          <li class="topic-card" style="background: url(&quot;mercurio.png&quot;) center center / cover no-repeat;">
            <article>
              <header>
                <h3>Lançamento Diario</h3>
              </header>
              <footer>
                <p>Aqui é uma breve descrição descrevendo o desafio diario.</p>
                <a class="button">Iniciar Missão</a>
              </footer>
            </article>
          </li>

          <li class="topic-card" style="background: url(&quot;mercurio.png&quot;) center center / cover no-repeat;">
            <article>
              <header>
                <h3>Lançamento Semanal</h3>
              </header>
              <footer>
                <p>Aqui é uma breve descrição descrevendo o desafio semanal.</p>
                <a class="button">Iniciar Missão</a>
              </footer>
            </article>
          </li>
        </ul>
      </div>

      <div class="articles-container">
        <h2 class="section-title">Artigos</h2>
        <div class="articles-list">

          <?php if (!empty($artigos)): ?>
            <?php foreach ($artigos as $artigo): ?>
              <?php
              $classeStatus = '';
              $textoXp = '+' . htmlspecialchars($artigo['xp_recompensa']) . ' XP';

              $cooldownEnd = false;
              $textoPadrao = '+' . htmlspecialchars($artigo['xp_recompensa']) . ' XP';

              $acertos = (int)$artigo['acertos'];
              $total = (int)$artigo['total_perguntas'];
              $passou = ($total > 0 && $acertos >= ceil($total / 2));

              if ($artigo['is_completo'] > 0) {
                $classeStatus = 'article-aprovado';
                $textoXp = '✔ Concluído';
              } else if ($passou) {
                $classeStatus = 'article-aprovado';
                $textoXp = '✔ ' . $acertos . '/' . $total . ' Acertos';
                $cooldownEnd = false;
              } else {
                $cooldownEnd = getArticleCooldown($pdo, $_SESSION['user'], $artigo['id']);
                if ($cooldownEnd) {
                  $classeStatus = 'article-bloqueado';
                  $textoXp = '⏳ Tente novamente';
                } else if ($artigo['total_tentativas'] > 0) {
                  $classeStatus = 'article-tente-novamente';
                  $textoXp = '+' . htmlspecialchars($artigo['xp_recompensa']) . ' XP';
                } else {
                  // Artigo 100% novo, sem tentativas
                  $classeStatus = ''; // Sem classe, cor normal
                  $textoXp = '+' . htmlspecialchars($artigo['xp_recompensa']) . ' XP';
                }
              }
              ?>
              <a href="<?= URL_BASE ?>/userScreen/article-screen/artigo.php?id=<?= $artigo['id'] ?>" class="article-item <?= $classeStatus ?>" <?= $cooldownEnd ? 'data-cooldown="' . $cooldownEnd . '" data-texto-padrao="' . htmlspecialchars($textoPadrao) . '"' : '' ?>>
                <span class="article-name"><?= htmlspecialchars($artigo['titulo']) ?></span>
                <span class="article-xp"><?= $textoXp ?></span>
              </a>
            <?php endforeach; ?>
          <?php else: ?>
            <p style="text-align: center; color: #a09bba; padding: 30px 0;">Não há artigos para exibir</p>
          <?php endif; ?>

        </div>
      </div>
    </section>

    <!-- =========================================
         MINHAS PUBLICAÇÕES (situação da moderação)
    ========================================= -->
    <section class="minhas-publicacoes" aria-labelledby="mp-titulo">
      <div class="mp-cabecalho">
        <h2 class="section-title" id="mp-titulo">Minhas publicações</h2>
        <div class="mp-abas" role="tablist" aria-label="Tipo de publicação">
          <button type="button" role="tab" class="mp-aba is-ativa" aria-selected="true" data-mp-aba="posts">Posts</button>
          <button type="button" role="tab" class="mp-aba" aria-selected="false" data-mp-aba="artigos">Artigos</button>
        </div>
      </div>
      <div id="mp-conteudo" class="mp-conteudo" aria-live="polite"></div>
    </section>

    <section class="explore-dashboard">
      <h2 class="section-title">Explore mais o nosso universo</h2>

      <ul class="topics-cards-list visible fade-in animate explore-list-custom">
        <li class="topic-card" style="background: url(&quot;mercurio.png&quot;) center center / cover no-repeat;">
          <article>
            <header>
              <h3>Lançamento Semanal</h3>
            </header>
            <footer>
              <p>Aqui é uma breve descrição descrevendo o desafio semanal.</p>
              <a href="#" class="button">Iniciar Missão</a>
            </footer>
          </article>
        </li>

        <li class="topic-card" style="background: url(&quot;mercurio.png&quot;) center center / cover no-repeat;">
          <article>
            <header>
              <h3>Lançamento Semanal</h3>
            </header>
            <footer>
              <p>Aqui é uma breve descrição descrevendo o desafio semanal.</p>
              <a class="button">Iniciar Missão</a>
            </footer>
          </article>
        </li>

        <li class="topic-card" style="background: url(&quot;mercurio.png&quot;) center center / cover no-repeat;">
          <article>
            <header>
              <h3>Lançamento Semanal</h3>
            </header>
            <footer>
              <p>Aqui é uma breve descrição descrevendo o desafio semanal.</p>
              <a class="button">Iniciar Missão</a>
            </footer>
          </article>
        </li>
      </ul>
    </section>

    <section class="topics" id="topicos">
      <h1 class="section-title">Explore por tópicos</h1>
      <ul class="topic-card-menu">
        <li class="pesquisa">
          <input type="text" name="pesquisa" id="pesquisa" placeholder="Pesquisar..." />
        </li>
        <li class="topic-option active">
          <button data-tipo="planets" class="planets-button"><span>🪐 Planetas</span></button>
        </li>
        <li class="topic-option">
          <button data-tipo="stars" class="stars-button"><span>⭐ Estrelas</span></button>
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

    <div id="follow-modal" class="modal-overlay hidden">
      <div class="modal-content glass-card">
        <div class="modal-header">
          <h3 id="modal-title">Seguidores</h3>
          <button id="close-modal" class="close-btn">&times;</button>
        </div>
        <div class="modal-body">
          <ul id="user-list-container" class="user-list">
          </ul>
        </div>
      </div>
    </div>

    <div id="ranking-modal" class="modal-overlay hidden">
      <div class="modal-content glass-card ranking-modal-content">
        <div class="modal-header">
          <h3 id="ranking-modal-title">🏆 Ranking Espacial</h3>
          <button id="close-ranking" class="close-btn">&times;</button>
        </div>

        <div class="ranking-tabs">
          <button class="rank-tab active" data-limit="10">Top 10</button>
          <button class="rank-tab" data-limit="50">Top 50</button>
        </div>

        <div class="modal-body ranking-body">
          <ul id="ranking-list-container" class="user-list">
          </ul>
        </div>

        <div class="ranking-my-position" id="my-ranking-container">
        </div>
      </div>
    </div>

    <!-- =========================================
       MODAL DE JORNADA DAS CAMADAS
    ========================================= -->
    <div id="camadas-modal" class="modal-overlay hidden">
      <div class="modal-content glass-card camadas-modal-content">
        <div class="modal-header camadas-modal-header">
          <div class="camadas-header-title">
            <span class="camadas-header-icon">🌌</span>
            <div>
              <h3 id="camadas-modal-title">Jornada das Camadas</h3>
              <span class="camadas-header-subtitle">Evolução Cósmica e Exploração do Universo</span>
            </div>
          </div>
          <button id="close-camadas" class="close-btn" aria-label="Fechar modal">&times;</button>
        </div>

        <!-- Resumo da Camada Atual e Progresso -->
        <div class="camadas-user-summary" id="camadas-user-summary">
          <div class="summary-left">
            <span class="summary-label">Sua Camada Atual</span>
            <div class="summary-camada-row">
              <span class="summary-camada" id="summary-camada-nome"><?php echo htmlspecialchars($userCamada['nome_camada']); ?></span>
              <span class="summary-badge-current" id="summary-badge-current">Nível <?php echo $userlevel; ?></span>
            </div>
            <span class="summary-xp-info" id="summary-xp-info">XP Total: <?php echo formatarXP($userpoints); ?> XP</span>
          </div>
          <div class="summary-right" id="summary-next-box">
            <div class="summary-next-text" id="summary-next-text">Calculando progresso...</div>
            <div class="summary-next-bar-track">
              <div class="summary-next-bar-fill" id="summary-next-bar-fill" style="width: 0%;"></div>
            </div>
          </div>
        </div>

        <!-- Corpo rolável: Árvore Vertical de Camadas -->
        <div class="modal-body camadas-body" id="camadas-body">
          <div class="camadas-tree-container" id="camadas-tree-container">
            <div class="camadas-loading" style="text-align: center; padding: 30px; color: #a09bba;">
              <span style="display: block; font-size: 24px; margin-bottom: 8px;">⏳</span>
              Mapeando camadas do Universo...
            </div>
          </div>
        </div>

        <div class="camadas-modal-footer">
          <span class="camadas-footer-tip">⚡ As estatísticas representam os exploradores elegíveis com e-mail verificado.</span>
        </div>
      </div>
    </div>

    <div id="user-hover-card" class="hover-card-overlay hidden">

      <div class="hc-header">
        <div class="hc-profile-info">
          <img id="hc-avatar" src="" alt="Avatar">
          <div class="hc-names">
            <span class="nome-com-selo"><span id="hc-username"></span><span id="hc-admin-badge" hidden></span></span>
            <span id="hc-fullname"></span>
          </div>
        </div>
        <button id="hc-follow-btn" class="btn-action hc-btn-fixed">Seguir</button>
      </div>

      <div class="hc-stats">
        <div class="hc-stat-box">
          <span id="hc-level" class="hc-val hc-destaque"></span>
          <span class="hc-label">Nível</span>
        </div>
        <div class="hc-stat-box">
          <span id="hc-xp" class="hc-val hc-destaque"></span>
          <span class="hc-label">XP</span>
        </div>
      </div>

      <div class="hc-stats hc-stats-bottom">
        <div class="hc-stat-box">
          <span id="hc-followers" class="hc-val"></span>
          <span class="hc-label">Seguidores</span>
        </div>
        <div class="hc-stat-box">
          <span id="hc-following" class="hc-val"></span>
          <span class="hc-label">Seguindo</span>
        </div>
      </div>

    </div>
  </main>

  <?php include_once "../footer.php" ?>

  <script>
    // Lógica para contagem regressiva de Cooldown nos artigos
    function updateCooldowns() {
      const articles = document.querySelectorAll('.article-item[data-cooldown]');
      const now = Math.floor(Date.now() / 1000);
      
      articles.forEach(article => {
        const cooldownEnd = parseInt(article.getAttribute('data-cooldown'), 10);
        const xpSpan = article.querySelector('.article-xp');
        
        if (cooldownEnd > now) {
          let diff = cooldownEnd - now;
          let days = Math.floor(diff / 86400);
          diff -= days * 86400;
          let hours = Math.floor(diff / 3600);
          diff -= hours * 3600;
          let mins = Math.floor(diff / 60);
          let secs = diff % 60;
          
          let timeString = '';
          if (days > 0) timeString = `${days}d `;
          else if (hours > 0) timeString = `${hours}h `;
          else if (mins > 0) timeString = `${mins}m ${secs}s`;
          else timeString = `${secs}s`;
          
          xpSpan.textContent = `⏳ Tente em ${timeString}`;
        } else {
          // Cooldown acabou!
          article.classList.remove('article-bloqueado');
          article.classList.add('article-tente-novamente');
          
          const txtPadrao = article.getAttribute('data-texto-padrao');
          xpSpan.textContent = txtPadrao ? txtPadrao : '↻ Tente de Novo';
          
          article.removeAttribute('data-cooldown');
        }
      });
    }

    // Atualiza a cada segundo
    setInterval(updateCooldowns, 1000);
    updateCooldowns();
  </script>
</body>

</html>