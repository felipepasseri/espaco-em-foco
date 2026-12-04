<?php
/*
 * Moldura das páginas legais públicas (termos.php e privacidade.php, na raiz).
 * A página de entrada define, antes de incluir este arquivo:
 *   $legalTitulo    título da página (h1 e <title>);
 *   $legalDescricao texto do <meta name="description">;
 *   $legalConteudo  caminho do arquivo com o texto (legal/*-conteudo.php).
 * As páginas são abertas a todos: visitantes e usuários logados (o header mostra o avatar de quem está logado).
 */
require_once __DIR__ . '/../caminhos.php';
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
?>
<!doctype html>
<html lang="pt-br">

<head>
  <?= tagUrlBase() ?>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="<?= htmlspecialchars($legalDescricao, ENT_QUOTES, 'UTF-8') ?>" />
  <link rel="stylesheet" href="<?= URL_BASE ?>/style.css" />
  <script src="<?= URL_BASE ?>/scripts/selo-admin.js" defer></script>
  <title><?= htmlspecialchars($legalTitulo, ENT_QUOTES, 'UTF-8') ?> | Espaço em Foco</title>
</head>

<body>
  <header id="main-header">
    <?php include __DIR__ . '/../navBar.php'; ?>
  </header>

  <main class="legal-pagina">
    <article class="legal-documento">
      <h1><?= htmlspecialchars($legalTitulo, ENT_QUOTES, 'UTF-8') ?></h1>
      <?php include $legalConteudo; ?>
    </article>
  </main>

  <?php include_once __DIR__ . '/../footer.php'; ?>
</body>

</html>
