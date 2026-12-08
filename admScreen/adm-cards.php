<?php
/**
 * Cards de posts e artigos do painel ADM, usados na carga da página (home-adm.php) e nas buscas por
 * filtro (listarModeracao.php). Somente apresentação: todo texto vindo do banco é escapado.
 */

require_once __DIR__ . '/adm-consultas.php';
require_once __DIR__ . '/adm-icones.php';
require_once __DIR__ . '/adm-moderacao-view.php';

function admEsc($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function admData(?string $data, string $formato = 'd/m/Y \à\s H:i'): ?string
{
    if (empty($data) || strpos($data, '0000-00-00') === 0) {
        return null;
    }
    $ts = strtotime($data);
    return $ts ? date($formato, $ts) : null;
}

/**
 * Miniaturas das imagens de um post (máx. $max visíveis + contador).
 * $sinalizadas: índices das imagens apontadas pela IA (destacadas).
 */
function admGaleria(array $imagens, int $max = 3, array $sinalizadas = []): string
{
    if (empty($imagens)) {
        return '';
    }
    $total = count($imagens);
    $html = '<div class="adm-galeria" data-qtd="' . min($total, $max) . '">';
    foreach (array_slice($imagens, 0, $max) as $i => $img) {
        $restantes = ($i === $max - 1 && $total > $max) ? $total - $max : 0;
        $marcada = isset($sinalizadas[$i]);
        $html .= '<figure class="adm-galeria-item' . ($marcada ? ' is-sinalizada' : '') . '"' . ($marcada ? ' title="Imagem sinalizada pela IA"' : '') . '>'
            . '<img src="' . admEsc(urlImagemAdm($img)) . '" alt="Imagem anexada ' . ($i + 1) . '" loading="lazy" />'
            . ($marcada ? '<span class="adm-galeria-flag">' . admIcone('alerta') . ' IA</span>' : '')
            . ($restantes > 0 ? '<span class="adm-galeria-mais">+' . $restantes . '</span>' : '')
            . '</figure>';
    }
    return $html . '</div>';
}

/** Grade com a primeira página de "Todos", mais o estado vazio e o botão de carregar mais. */
function admListaModeracao(PDO $pdo, string $tipo): string
{
    $lista = listarModeracao($pdo, $tipo, 'todos');
    return '<div class="adm-cards-grid" data-moderacao-lista="' . admEsc($tipo) . '" aria-live="polite">' . admCardsModeracao($tipo, $lista['itens']) . '</div>'
        . '<p class="adm-filtro-vazio adm-meta-suave" data-moderacao-vazio="' . admEsc($tipo) . '"' . ($lista['itens'] ? ' hidden' : '') . '>Nenhum conteúdo nesta categoria.</p>'
        . '<button type="button" class="btn-adm-outline adm-carregar-mais" data-moderacao-mais="' . admEsc($tipo) . '"' . ($lista['tem_mais'] ? '' : ' hidden') . '>Carregar mais</button>';
}

function admCardsModeracao(string $tipo, array $itens): string
{
    return implode('', array_map($tipo === 'post' ? 'admCardPost' : 'admCardArtigo', $itens));
}

function admCardPost(array $post): string
{
    ob_start();
    ?>
        <?php
            $nomeAutor = trim(($post['nome'] ?? '') . ' ' . ($post['sobrenome'] ?? ''));
            $imagensUrl = array_map('urlImagemAdm', $post['imagens']);
            $dataPost = admData($post['created_at']);
        ?>
        <article class="adm-item-card glass-card adm-post-card"
            data-status="<?= admEsc($post['mod_filtro']) ?>"
            data-id="<?= (int) $post['id'] ?>"
            data-titulo="<?= admEsc($post['titulo_post']) ?>"
            data-autor="<?= admEsc($post['nome_usuario_post']) ?>"
            data-topico="<?= admEsc($post['topic_post']) ?>"
            data-data="<?= admEsc($dataPost ?? '') ?>"
            data-status-label="<?= admEsc(ADM_FILTROS_MODERACAO[$post['mod_filtro']] ?? '') ?>"
            data-publicado="<?= $post['mod_status'] === 'APROVADO' ? '1' : '0' ?>"
            data-imagens="<?= admEsc(json_encode($imagensUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>">
            <div class="adm-card-header">
                <div class="adm-ban-user-header">
                    <img src="<?= admEsc(urlImagemAdm($post['fotoPerfil'])) ?>" alt="" class="adm-mini-avatar" loading="lazy" />
                    <div class="adm-pessoa-info">
                        <strong class="adm-info-user">@<?= admEsc($post['nome_usuario_post']) ?></strong>
                        <?php if ($nomeAutor !== ''): ?>
                            <span class="adm-user-email"><?= admEsc($nomeAutor) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?= admBadgeModeracao($post) ?>
            </div>

            <div class="adm-card-body">
                <div class="adm-meta-row">
                    <span class="adm-post-topic-tag"><?= admIcone('planeta') ?> <?= admEsc($post['topic_post']) ?></span>
                    <span class="adm-meta-line"><?= admIcone('calendario') ?> <?= $dataPost ?? 'Data não registrada' ?></span>
                </div>
                <h3 class="adm-post-title adm-texto-quebravel"><?= admEsc($post['titulo_post']) ?></h3>
                <div class="adm-rich-box"><div class="adm-rich-content adm-clamp adm-clamp-5 js-conteudo-post"><?= sanitizarHtmlPost($post['desc_post']) ?></div></div>
                <?php if (!empty($post['imagens'])): ?>
                    <?= admGaleria($post['imagens'], 3, $post['ia_imagens_sinalizadas']) ?>
                <?php else: ?>
                    <span class="adm-meta-line adm-meta-suave"><?= admIcone('imagem') ?> Sem imagens anexadas</span>
                <?php endif; ?>
                <div class="js-bloco-moderacao"><?= admBlocoModeracao($post) ?></div>
            </div>

            <div class="adm-card-footer">
                <button class="btn-adm-ghost btn-ver-conteudo-post" data-id="<?= (int) $post['id'] ?>">
                    <?= admIcone('olho') ?> Ver Completo
                </button>
                <?php if ($post['mod_status'] === 'APROVADO'): ?>
                    <a class="btn-adm-outline" href="<?= URL_BASE ?>/userScreen/post.php?id=<?= (int) $post['id'] ?>" target="_blank" rel="noopener">
                        <?= admIcone('externo') ?> Abrir publicação
                    </a>
                <?php endif; ?>
                <?= admAcoesModeracao($post, 'post', (int) $post['id'], $post['titulo_post']) ?>
            </div>
        </article>
    <?php
    return ob_get_clean();
}

function admCardArtigo(array $art): string
{
    ob_start();
    ?>
        <?php
            $nomeTopico = $art['nome_topico'] ?: 'Tópico #' . (int) $art['id_topic'];
            $totalPerguntas = (int) $art['total_perguntas'];
        ?>
        <article class="adm-item-card glass-card adm-art-card" data-status="<?= admEsc($art['mod_filtro']) ?>">
            <?php if (!empty($art['img_topico'])): ?>
                <div class="adm-art-capa" style="background-image: url('<?= admEsc(urlImagemAdm($art['img_topico'])) ?>');" role="img" aria-label="Imagem do tópico <?= admEsc($nomeTopico) ?>"></div>
            <?php endif; ?>

            <div class="adm-card-header">
                <span class="adm-post-topic-tag"><?= admIcone('livro') ?> <?= admEsc($nomeTopico) ?></span>
                <?= admBadgeModeracao($art) ?>
            </div>

            <div class="adm-card-body">
                <div class="adm-meta-row">
                    <span class="adm-meta-line"><?= admIcone('usuario') ?> <?= !empty($art['autor_usuario']) ? '@' . admEsc($art['autor_usuario']) : 'Autor não registrado' ?></span>
                    <span class="adm-meta-line"><?= admIcone('calendario') ?> <?= admData($art['created_at']) ?? 'Data não registrada' ?></span>
                </div>
                <h3 class="adm-post-title adm-texto-quebravel"><?= admEsc($art['titulo']) ?></h3>
                <div class="adm-post-preview"><p class="adm-texto-quebravel adm-clamp adm-clamp-4"><?= admEsc($art['conteudo_texto']) ?></p></div>
                <div class="adm-chips">
                    <span class="adm-chip"><?= admIcone('pergunta') ?> <?= $totalPerguntas ?> <?= $totalPerguntas === 1 ? 'pergunta' : 'perguntas' ?></span>
                    <span class="adm-chip"><?= admIcone('estrela') ?> <?= (int) $art['xp_total'] ?> XP no quiz</span>
                    <?php if ((int) $art['total_imagens'] > 0): ?>
                        <span class="adm-chip"><?= admIcone('imagem') ?> <?= (int) $art['total_imagens'] ?> <?= (int) $art['total_imagens'] === 1 ? 'imagem' : 'imagens' ?></span>
                    <?php endif; ?>
                    <?php if ((int) $art['total_videos'] > 0): ?>
                        <span class="adm-chip adm-chip-video"><?= admIcone('video') ?> <?= (int) $art['total_videos'] ?> <?= (int) $art['total_videos'] === 1 ? 'vídeo' : 'vídeos' ?> (assista antes de aprovar)</span>
                    <?php endif; ?>
                </div>
                <?= admBlocoModeracao($art) ?>
            </div>

            <div class="adm-card-footer">
                <button class="btn-adm-ghost btn-ver-conteudo-artigo" data-id="<?= (int) $art['id'] ?>">
                    <?= admIcone('olho') ?> Ver Detalhes
                </button>
                <?= admAcoesModeracao($art, 'artigo', (int) $art['id'], $art['titulo']) ?>
            </div>
        </article>
    <?php
    return ob_get_clean();
}
