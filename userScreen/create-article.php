<?php
require_once __DIR__ . '/../caminhos.php';
session_start();
if (!isset($_SESSION['user'])) {
  header("Location: " . URL_BASE . "/index.php");
  exit();
}
require_once __DIR__ . '/../login/verify-user.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../artigos/config.php';

// Administradores também acessam a área comum (ver home-user.php)
$userroles = verificarUsuario($_SESSION['user']);

try {
    $pdo = getDB();
    $stmt = $pdo->query("SELECT id, nameTopic FROM topiccards ORDER BY nameTopic ASC");
    $topics = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $topics = [];
}

?>
<!doctype html>
<html lang="pt-br">

<head>
    <?= tagUrlBase() ?>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Criar Novo Artigo - Espaço em Foco</title>
  <meta name="description" content="Crie um novo artigo educativo para a comunidade Espaço em Foco" />
  <link rel="stylesheet" href="<?= urlEstatico('style.css') ?>" />
  <link rel="stylesheet" href="<?= urlEstatico('css/create-article.css') ?>" />
  <script src="<?= urlEstatico('scripts/create-article.js') ?>" defer></script>
</head>

<body>
  <header id="main-header">
    <?php include __DIR__ . "/../navBar.php"; ?>
  </header>

  <main class="create-article-main">

    <a href="<?= URL_BASE ?>/userScreen/community.php" class="create-back-btn">← Voltar para o Fórum</a>

    <div class="create-article-container">
      <h1 class="create-article-title">Novo Artigo Educativo</h1>

      <form id="create-article-form" class="create-article-form">
        
        <!-- ==============================
             SEÇÃO DO ARTIGO
        =============================== -->
        <div class="form-section">
            <h2 class="section-title">1. Dados do Artigo</h2>
            
            <div class="form-group">
                <label class="form-label" for="article-title">Nome do Artigo</label>
                <input type="text" id="article-title" class="form-input" placeholder="Digite o título do artigo..." required minlength="<?= ARTIGO_TITULO_MIN ?>" maxlength="<?= ARTIGO_TITULO_MAX ?>" />
            </div>

            <div class="form-group">
                <label class="form-label" for="article-topic">Tópico</label>
                <select id="article-topic" class="form-select" required>
                    <option value="">Selecione um tópico</option>
                    <?php foreach ($topics as $topic): ?>
                        <option value="<?= $topic['id'] ?>"><?= htmlspecialchars($topic['nameTopic']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <span class="form-label" id="article-content-label">Conteúdo (<?= ARTIGO_TEXTO_MIN ?> a <?= ARTIGO_TEXTO_MAX ?> caracteres)</span>
                <p class="editor-ajuda">Formate o texto pela barra e insira imagens ou vídeos em qualquer ponto: coloque o cursor onde a mídia deve aparecer e clique em <strong>Imagem</strong> ou <strong>Vídeo</strong>. Use só mídias suas ou sem direitos autorais e informe o crédito na legenda.</p>

                <div class="artigo-editor-wrap">
                    <div class="editor-toolbar artigo-toolbar" id="article-toolbar" role="toolbar" aria-label="Formatação do artigo" aria-controls="article-editor">
                        <button type="button" class="toolbar-btn" data-command="bold" title="Negrito (Ctrl+B)" aria-label="Negrito"><b>B</b></button>
                        <button type="button" class="toolbar-btn" data-command="italic" title="Itálico (Ctrl+I)" aria-label="Itálico"><i>I</i></button>
                        <button type="button" class="toolbar-btn" data-command="underline" title="Sublinhado (Ctrl+U)" aria-label="Sublinhado"><u>U</u></button>
                        <button type="button" class="toolbar-btn" data-command="strikeThrough" title="Tachado" aria-label="Tachado"><s>S</s></button>
                        <span class="toolbar-separator" aria-hidden="true"></span>
                        <button type="button" class="toolbar-btn" data-block="h2" title="Título de seção" aria-label="Título de seção">H2</button>
                        <button type="button" class="toolbar-btn" data-block="h3" title="Subtítulo" aria-label="Subtítulo">H3</button>
                        <button type="button" class="toolbar-btn" data-block="p" title="Texto normal" aria-label="Texto normal">¶</button>
                        <button type="button" class="toolbar-btn" data-block="blockquote" title="Citação / destaque" aria-label="Citação">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 7h4v4c0 3-2 5-4 5 M14 7h4v4c0 3-2 5-4 5"/></svg>
                        </button>
                        <span class="toolbar-separator" aria-hidden="true"></span>
                        <button type="button" class="toolbar-btn" data-command="insertUnorderedList" title="Lista" aria-label="Lista com marcadores">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 6h12 M9 12h12 M9 18h12 M4 6h.01 M4 12h.01 M4 18h.01"/></svg>
                        </button>
                        <button type="button" class="toolbar-btn" data-command="insertOrderedList" title="Lista numerada" aria-label="Lista numerada">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M10 6h11 M10 12h11 M10 18h11 M4 4v4 M3 18h3l-3 3h3 M3 12c0-1 1-1.5 1.5-1.5S6 11 6 12c0 1-3 2-3 3h3"/></svg>
                        </button>
                        <span class="toolbar-separator" aria-hidden="true"></span>
                        <button type="button" class="toolbar-btn" data-acao="link" title="Inserir link" aria-label="Inserir link">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7 M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg>
                        </button>
                        <button type="button" class="toolbar-btn" data-command="removeFormat" title="Limpar formatação" aria-label="Limpar formatação">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7V5h12v2 M10 5l-3 14 M5 19h6 M15 14l6 6 M21 14l-6 6"/></svg>
                        </button>
                        <span class="toolbar-separator" aria-hidden="true"></span>
                        <button type="button" class="toolbar-btn toolbar-btn-midia" data-acao="imagem" title="Inserir imagem no ponto do cursor" aria-label="Inserir imagem">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z M8.5 7a1.5 1.5 0 1 0 0 3a1.5 1.5 0 1 0 0-3z M21 15l-5-5L5 21"/></svg>
                            <span>Imagem</span>
                        </button>
                        <button type="button" class="toolbar-btn toolbar-btn-midia" data-acao="video" title="Inserir vídeo no ponto do cursor" aria-label="Inserir vídeo">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z M17 10l4-3v10l-4-3"/></svg>
                            <span>Vídeo</span>
                        </button>
                    </div>

                    <div id="article-editor" class="post-editor artigo-editor" contenteditable="true" role="textbox" aria-multiline="true"
                         aria-labelledby="article-content-label" spellcheck="true"
                         data-placeholder="Escreva o conteúdo do seu artigo aqui..."
                         data-texto-min="<?= ARTIGO_TEXTO_MIN ?>" data-texto-max="<?= ARTIGO_TEXTO_MAX ?>"
                         data-imagens-max="<?= ARTIGO_IMAGENS_MAX ?>" data-videos-max="<?= ARTIGO_VIDEOS_MAX ?>"
                         data-imagem-max-mb="<?= ARTIGO_IMAGEM_MAX_BYTES / 1048576 ?>" data-video-max-mb="<?= ARTIGO_VIDEO_MAX_BYTES / 1048576 ?>"
                         data-legenda-max="<?= ARTIGO_LEGENDA_MAX ?>"></div>
                </div>

                <input type="file" id="article-file-imagem" accept="image/jpeg,image/png,image/gif,image/webp" hidden />
                <input type="file" id="article-file-video" accept="video/mp4,video/webm" hidden />

                <div class="char-counter"><span id="char-count">0</span> / <?= ARTIGO_TEXTO_MAX ?> · <span id="midia-count">0 imagens · 0 vídeos</span></div>
                <p class="editor-limites">Imagens: JPG, PNG, GIF ou WEBP até <?= ARTIGO_IMAGEM_MAX_BYTES / 1048576 ?> MB (máx. <?= ARTIGO_IMAGENS_MAX ?>). Vídeos: MP4 ou WEBM até <?= ARTIGO_VIDEO_MAX_BYTES / 1048576 ?> MB (máx. <?= ARTIGO_VIDEOS_MAX ?>).</p>
            </div>
        </div>

        <!-- ==============================
             SEÇÃO DE PERGUNTAS (QUIZ)
        =============================== -->
        <div class="form-section">
            <h2 class="section-title">2. Perguntas de Fixação</h2>
            <p class="section-desc">Crie perguntas para testar o conhecimento do leitor após a leitura do artigo.</p>
            
            <div id="questions-container" class="questions-container">
                <!-- Perguntas geradas dinamicamente via JS -->
            </div>

            <button type="button" class="btn-add-question" id="btn-add-question">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                Nova Pergunta
            </button>
        </div>

        <!-- ==============================
             SUBMIT
        =============================== -->
        <button type="submit" class="submit-article-btn" id="submit-article-btn">
          Salvar Artigo
        </button>
        <p class="submit-note">O artigo e o quiz serão analisados pela nossa equipe antes da publicação.</p>

      </form>
    </div>

  </main>

  <?php include_once "../footer.php" ?>
  <script src="<?= urlEstatico('scripts/conquistas.js') ?>" defer></script>
  <script src="<?= urlEstatico('scripts/conquistas-notificacao.js') ?>" defer></script>
</body>

</html>
