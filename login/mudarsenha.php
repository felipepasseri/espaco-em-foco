<?php
require_once __DIR__ . '/../caminhos.php';

$erros = [
    'email' => 'Digite um e-mail válido.',
    'envio' => 'Não conseguimos enviar o e-mail agora. Tente de novo em alguns minutos.',
    'sessao' => 'O tempo para redefinir a senha acabou. Peça um novo código.',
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
  <script src="<?= URL_BASE ?>/login/mudarsenha.js" defer></script>
</head>

<body>
    <header id="main-header" class="login-header">
        <?php include __DIR__ . "/../navBar.php"; ?>
    </header>

    <main class="login-main">
        <section class="senha-cartao">
            <h1>Redefinir senha</h1>
            <p class="senha-texto">Digite o e-mail da sua conta. Vamos enviar um código para você escolher uma nova senha.</p>
            <form method="POST" action="<?= URL_BASE ?>/login/mudarsenha02.php">
                <?php if ($erro): ?>
                    <p class="senha-erro" role="alert"><?= $erro ?></p>
                <?php endif; ?>
                <input type="email" id="emailSign" name="emailSign" placeholder="Digite seu Email" aria-label="E-mail" autocomplete="email" maxlength="150" />
                <p class="senha-erro empty-email">Esse campo não pode estar vazio!</p>
                <button type="submit" class="button submit-email">Enviar código</button>
            </form>
            <a href="<?= URL_BASE ?>/login/login.php" class="senha-voltar">Voltar para o login</a>
        </section>
    </main>
</body>

</html>
