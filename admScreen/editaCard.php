<?php
/** Tela de edição de um tópico, com prévia do card como aparece no site. Salva em editaCard2.php. */
require_once __DIR__ . '/topico-regras.php';
topicoExigirAdmin();
require_once __DIR__ . '/adm-icones.php';

$voltar = URL_BASE . '/admScreen/home-adm.php#tab-topicos';
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$card = $id ? topicoBuscar(getDB(), $id) : null;
if (!$card) {
    header('Location: ' . $voltar);
    exit;
}

$_SESSION['csrf_topico'] = $_SESSION['csrf_topico'] ?? bin2hex(random_bytes(32));

$aviso = $_SESSION['topico_aviso'] ?? null;
unset($_SESSION['topico_aviso']);
if ($aviso && $aviso['id'] !== $id) {
    $aviso = null;
}
// Depois de um erro, mantém o que o administrador digitou
$form = $aviso['dados'] ?? ['title' => $card['nameTopic'], 'description' => $card['descTopic'], 'type' => $card['tipoTopic']];
if ($form['type'] === 'other') {
    $form['type'] = 'others'; // valor gravado por uma versão antiga do formulário
}

$esc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$imagem = urlArquivoPublico($card['imgCard']);
?>
<!DOCTYPE html>
<html lang="pt-br">

<head>
    <?= tagUrlBase() ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= URL_BASE ?>/style.css" />
    <link rel="stylesheet" href="<?= URL_BASE ?>/admScreen/styleadm.css" />
    <link rel="stylesheet" href="<?= URL_BASE ?>/admScreen/editar-topico.css" />
    <script src="<?= URL_BASE ?>/scripts/editar-topico.js" defer></script>
    <title>Editar tópico: <?= $esc($card['nameTopic']) ?> - Espaço em Foco</title>
</head>

<body>
    <?= renderizarSpriteIconesAdm() ?>
    <header id="main-header">
        <?php
        $navBarContexto = 'admin';
        include __DIR__ . '/../navBar.php';
        ?>
    </header>

    <main class="edt-pagina">
        <a href="<?= $voltar ?>" class="edt-voltar"><?= admIcone('seta-esq') ?> Voltar aos tópicos</a>
        <h1 class="edt-titulo">Editar tópico</h1>
        <p class="edt-subtitulo">As mudanças aparecem na prévia e só valem no site depois de salvar.</p>

        <?php if ($aviso): ?>
            <div class="edt-aviso is-<?= $aviso['tipo'] === 'sucesso' ? 'sucesso' : 'erro' ?>" role="<?= $aviso['tipo'] === 'sucesso' ? 'status' : 'alert' ?>">
                <?= admIcone($aviso['tipo'] === 'sucesso' ? 'concluido' : 'alerta') ?>
                <span><?= $esc($aviso['texto']) ?></span>
            </div>
        <?php endif; ?>

        <div class="edt-grade">
            <form id="edt-form" class="edt-painel" method="POST" enctype="multipart/form-data"
                action="<?= URL_BASE ?>/admScreen/editaCard2.php?id=<?= $id ?>"
                data-alterado="<?= !empty($aviso['dados']) ? '1' : '0' ?>">
                <input type="hidden" name="csrf" value="<?= $esc($_SESSION['csrf_topico']) ?>">

                <div class="edt-campo">
                    <div class="edt-rotulo">
                        <label for="title">Título</label>
                        <span class="edt-contador" data-contador="title"></span>
                    </div>
                    <input type="text" id="title" name="title" class="adm-input" maxlength="<?= TOPICO_TITULO_MAX ?>" value="<?= $esc($form['title']) ?>" required>
                </div>

                <div class="edt-campo">
                    <div class="edt-rotulo">
                        <label for="description">Descrição</label>
                        <span class="edt-contador" data-contador="description"></span>
                    </div>
                    <textarea id="description" name="description" class="adm-textarea" rows="4" maxlength="<?= TOPICO_DESCRICAO_MAX ?>" required><?= $esc($form['description']) ?></textarea>
                </div>

                <fieldset class="edt-campo">
                    <legend class="edt-rotulo">Categoria</legend>
                    <div class="edt-tipos">
                        <?php foreach (TOPICO_TIPOS as $valor => [$emoji, $nome]): ?>
                            <label class="edt-tipo">
                                <input type="radio" name="type" value="<?= $valor ?>" <?= $form['type'] === $valor ? 'checked' : '' ?> required>
                                <span><span aria-hidden="true"><?= $emoji ?></span> <?= $nome ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <div class="edt-campo">
                    <div class="edt-rotulo"><label for="image">Imagem</label></div>
                    <div class="edt-soltar" id="edt-soltar">
                        <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp,image/gif" aria-describedby="edt-imagem-ajuda edt-imagem-erro">
                        <span class="edt-soltar-icone"><?= admIcone('imagem') ?></span>
                        <strong id="edt-imagem-nome">Trocar imagem</strong>
                        <small id="edt-imagem-ajuda">Clique ou arraste um arquivo. JPG, PNG, WebP ou GIF, até 5 MB.</small>
                    </div>
                    <p class="edt-imagem-erro" id="edt-imagem-erro" role="alert"></p>
                    <button type="button" class="btn-adm-ghost" id="edt-imagem-desfazer" hidden><?= admIcone('x') ?> Manter a imagem atual</button>
                </div>

                <div class="edt-acoes">
                    <a href="<?= $voltar ?>" class="btn-adm-ghost" id="edt-cancelar">Cancelar</a>
                    <button type="submit" class="btn-adm-primary" id="edt-salvar"><?= admIcone('check') ?> Salvar alterações</button>
                </div>
            </form>

            <aside class="edt-previa" aria-label="Prévia do card">
                <h2>Prévia no site</h2>
                <div class="edt-card">
                    <img id="edt-previa-img" src="<?= $esc($imagem) ?>" alt="">
                    <div class="edt-card-texto">
                        <h3 id="edt-previa-titulo"><?= $esc($form['title']) ?></h3>
                        <p id="edt-previa-desc"><?= $esc($form['description']) ?></p>
                        <span class="button" aria-hidden="true">Aprenda Agora</span>
                    </div>
                </div>
                <a class="edt-ver" href="<?= URL_BASE ?>/userScreen/topic-screen/topic.php?id=<?= $id ?>" target="_blank" rel="noopener"><?= admIcone('externo') ?> Abrir o tópico no site</a>
            </aside>
        </div>
    </main>
</body>

</html>
