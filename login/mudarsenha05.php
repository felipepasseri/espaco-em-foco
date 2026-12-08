<?php
require_once __DIR__ . '/../caminhos.php';
require_once __DIR__ . '/senha-redefinicao.php';
require_once __DIR__ . '/senha-regras.php';
session_start();

if (!senhaPedidoValidado()) {
    unset($_SESSION[SENHA_SESSAO]);
    senhaIrPara('mudarsenha.php?erro=sessao');
}

$erros = [
    'fraca' => SENHA_REGRAS_ERRO,
    'diferentes' => 'As senhas não coincidem!',
    'interno' => 'Não foi possível trocar a senha. Tente de novo.',
];
$erro = is_string($_GET['erro'] ?? null) ? ($erros[$_GET['erro']] ?? null) : null;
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
  <script src="<?= URL_BASE ?>/login/mudarsenha05.js" defer></script>
  <?= senhaForcaScript() ?>
</head>

<body>

    <header id="main-header" class="login-header">
        <?php include __DIR__ . "/../navBar.php"; ?>
    </header>
    <main class="login-main">
        <section class="senha-cartao">
            <h1>Nova senha</h1>
            <p class="senha-texto">Código confirmado! Agora escolha a sua nova senha.</p>
            <form method="POST" action="<?= URL_BASE ?>/login/mudarsenha06.php">
                <?php if ($erro): ?>
                    <p class="senha-erro" role="alert"><?= $erro ?></p>
                <?php endif; ?>
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(senhaPedido()['csrf'], ENT_QUOTES, 'UTF-8') ?>" />
                <input type="password" id="passwordSign" name="passwordSign" placeholder="Nova Senha" aria-label="Nova senha" autocomplete="new-password" />
                <p class="senha-erro empty-password">Esse campo não pode estar vazio!</p>
                <?= senhaForcaHtml('passwordSign') ?>
                <input type="password" id="password2Sign" name="password2Sign" placeholder="Repita a Nova Senha" aria-label="Repita a nova senha" autocomplete="new-password" />
                <p class="senha-erro empty-password2">Esse campo não pode estar vazio!</p>
                <p class="senha-erro empty-password3">As senhas não coincidem!</p>
                <button type="submit" class="button submit-password">Salvar nova senha</button>
            </form>
            <a href="<?= URL_BASE ?>/login/login.php" class="senha-voltar">Voltar para o login</a>
        </section>
    </main>
</body>

</html>
