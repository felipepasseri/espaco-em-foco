<?php
require_once __DIR__ . '/../caminhos.php';
require_once __DIR__ . '/senha-redefinicao.php';
session_start();

$pedido = senhaPedido();
if ($pedido === null) {
    senhaIrPara('mudarsenha.php');
}
if (senhaPedidoValidado()) {
    senhaIrPara('mudarsenha05.php');
}

$erros = [
    'codigo' => 'Código errado ou vencido. Confira o e-mail mais recente ou peça outro código.',
    'limite' => 'Você pediu um código há pouco tempo. Aguarde um minuto para pedir outro.',
    'interno' => 'Não foi possível conferir o código agora. Tente de novo.',
];
$erro = is_string($_GET['erro'] ?? null) ? ($erros[$_GET['erro']] ?? null) : null;
$emailHtml = htmlspecialchars($pedido['email'], ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="pt-BR">

<head>
    <?= tagUrlBase() ?>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Mudar Senha</title>
  <link rel="stylesheet" href="<?= URL_BASE ?>/style.css" />
  <script src="<?= URL_BASE ?>/scripts/index.js" type="module" defer></script>
  <script src="<?= URL_BASE ?>/login/mudarsenha03.js" defer></script>
</head>

<body>

    <header id="main-header" class="login-header">
        <?php include __DIR__ . "/../navBar.php"; ?>
    </header>
    <main class="login-main">
        <section class="senha-cartao">
            <h1>Digite o código</h1>
            <p class="senha-texto">Se houver uma conta com o e-mail <strong><?= $emailHtml ?></strong>, você vai receber um código de 8 números. Ele vale por <?= SENHA_CODIGO_VALIDADE_MIN ?> minutos. Confira também a caixa de spam.</p>
            <form method="POST" action="<?= URL_BASE ?>/login/mudarsenha04.php">
                <?php if ($erro): ?>
                    <p class="senha-erro" role="alert"><?= $erro ?></p>
                <?php elseif (isset($_GET['reenviado'])): ?>
                    <p class="senha-aviso" role="status">Pedido recebido. Use o código do e-mail mais recente. Se não chegar, aguarde um pouco: há um limite de envios por hora.</p>
                <?php endif; ?>
                <input type="text" id="codeSign" name="codeSign" placeholder="Código" aria-label="Código" inputmode="numeric" autocomplete="one-time-code" maxlength="12" autofocus />
                <p class="senha-erro empty-email">Esse campo não pode estar vazio!</p>
                <button type="submit" class="button submit-code">Continuar</button>
            </form>
            <form method="POST" action="<?= URL_BASE ?>/login/mudarsenha02.php">
                <input type="hidden" name="emailSign" value="<?= $emailHtml ?>" />
                <button type="submit" class="senha-reenviar">Enviar outro código</button>
            </form>
            <a href="<?= URL_BASE ?>/login/mudarsenha.php" class="senha-voltar">Usar outro e-mail</a>
        </section>
    </main>
</body>

</html>
