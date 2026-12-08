<?php
require_once __DIR__ . '/../../caminhos.php';
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: " . URL_BASE . "/index.php");
    exit();
}

require_once __DIR__ . '/../../login/verify-user.php';
verificarUsuario($_SESSION['user']);
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../login/senha-regras.php';

/** Volta para o formulário com um código de erro (mensagem amigável exibida pela página). */
function voltarComErro(string $codigo): void
{
    header("Location: " . URL_BASE . "/userScreen/edit-profile/editar-perfil.php?erro=" . urlencode($codigo));
    exit();
}

/**
 * Tabelas que guardam o NOME DE USUÁRIO (e não o e-mail) do autor. Ao trocar o nome,
 * todas são atualizadas na mesma transação para nada ficar órfão (posts, comentários,
 * curtidas, artigos concluídos e denúncias continuam ligados à conta).
 */
const COLUNAS_NOME_USUARIO = [
    ['postagens_forum', 'nome_usuario_post'],
    ['comentarios_post', 'nome_usuario'],
    ['interacao_post', 'nome_usuario'],
    ['artigo_completo', 'nome_usuario_artigo'],
    ['denuncias', 'nome_usuario_denunciante'],
    ['denuncias', 'nome_usuario_alvo'],
];

/** Tamanho máximo: o menor campo que recebe o nome (posts/comentários/curtidas = 30). */
const NOME_USUARIO_MAX = 30;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailAtual = $_SESSION['user'];

    // Dados recebidos
    $novoNome = trim($_POST['nome'] ?? '');
    $novoSobrenome = trim($_POST['sobrenome'] ?? '');
    $novoUsername = trim($_POST['username'] ?? '');
    $novoEmail = trim($_POST['email'] ?? '');
    $senhaAtualDigitada = $_POST['senhaAtual'] ?? '';
    $novaSenha = $_POST['senha'] ?? '';

    // Nome de usuário: obrigatório, sem caracteres de controle e dentro do limite das tabelas
    if ($novoUsername === '' || preg_match('/[\x00-\x1F\x7F]/u', $novoUsername)) {
        voltarComErro('username_vazio');
    }
    if (mb_strlen($novoUsername, 'UTF-8') > NOME_USUARIO_MAX) {
        voltarComErro('username_longo');
    }
    // Nova senha é opcional: vazia mantém a atual
    if (!is_string($novaSenha) || ($novaSenha !== '' && !senhaCumpreRegras($novaSenha))) {
        voltarComErro('senha_fraca');
    }

    try {
        $pdo = getDB();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // 1. VERIFICAÇÃO DE SEGURANÇA (A Senha Atual está certa?)
        $stmtVerifica = $pdo->prepare("SELECT senha, nomeDeUsuario FROM user WHERE email = :email");
        $stmtVerifica->execute(['email' => $emailAtual]);
        $userDB = $stmtVerifica->fetch(PDO::FETCH_ASSOC);

        if (!$userDB || !password_verify($senhaAtualDigitada, $userDB['senha'])) {
            voltarComErro('senha');
        }
        $usernameAntigo = (string) ($userDB['nomeDeUsuario'] ?? '');
        $trocouUsername = $novoUsername !== $usernameAntigo;

        // 2. Verifica se o novo email já existe
        if ($novoEmail !== $emailAtual) {
            $stmtEmail = $pdo->prepare("SELECT email FROM user WHERE email = :email");
            $stmtEmail->execute(['email' => $novoEmail]);
            if ($stmtEmail->rowCount() > 0) {
                voltarComErro('email');
            }
        }

        // 2b. Nome de usuário único (a comparação segue a collation do banco: sem diferenciar maiúsculas)
        if ($trocouUsername) {
            $stmtNome = $pdo->prepare("SELECT 1 FROM user WHERE nomeDeUsuario = :nome AND email <> :email LIMIT 1");
            $stmtNome->execute(['nome' => $novoUsername, 'email' => $emailAtual]);
            if ($stmtNome->fetchColumn()) {
                voltarComErro('username_em_uso');
            }
        }

        // 3. Inicia o pacote de atualização
        $sql = "UPDATE user SET nome = :nome, sobrenome = :sobrenome, nomeDeUsuario = :username, email = :email";
        $params = [
            'nome' => $novoNome,
            'sobrenome' => $novoSobrenome,
            'username' => $novoUsername,
            'email' => $novoEmail,
            'emailAtual' => $emailAtual
        ];

        // Se ele digitou uma nova senha, criptografa e adiciona ao pacote
        if ($novaSenha !== '') {
            $sql .= ", senha = :senha";
            $params['senha'] = password_hash($novaSenha, PASSWORD_DEFAULT);
        }

        // 4. UPLOAD DE IMAGENS (somente imagens de verdade, com extensão permitida)
        $uploadDir = __DIR__ . '/../../img/uploads/banner/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $processarUpload = static function (array $arquivo, string $prefixo) use ($uploadDir) {
            if ($arquivo['error'] !== UPLOAD_ERR_OK) {
                return false;
            }
            $ext = strtolower(pathinfo($arquivo['name'], PATHINFO_EXTENSION));
            $permitidas = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            $info = @getimagesize($arquivo['tmp_name']);
            if (!in_array($ext, $permitidas, true) || $info === false
                || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
                return false;
            }
            $nomeUnico = $prefixo . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            if (move_uploaded_file($arquivo['tmp_name'], $uploadDir . $nomeUnico)) {
                return 'img/uploads/banner/' . $nomeUnico;
            }
            return false;
        };

        if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
            $caminhoFoto = $processarUpload($_FILES['foto'], 'avatar');
            if ($caminhoFoto) {
                $sql .= ", fotoPerfil = :foto";
                $params['foto'] = $caminhoFoto;
            }
        }

        if (isset($_FILES['banner']) && $_FILES['banner']['error'] === UPLOAD_ERR_OK) {
            $caminhoBanner = $processarUpload($_FILES['banner'], 'banner');
            if ($caminhoBanner) {
                $sql .= ", bannerPerfil = :banner";
                $params['banner'] = $caminhoBanner;
            }
        }

        // 5. Executa tudo numa transação: perfil + propagação do nome de usuário
        $pdo->beginTransaction();
        $sql .= " WHERE email = :emailAtual";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        if ($trocouUsername && $usernameAntigo !== '') {
            foreach (COLUNAS_NOME_USUARIO as [$tabela, $coluna]) {
                $pdo->prepare("UPDATE `$tabela` SET `$coluna` = :novo WHERE `$coluna` = :antigo")
                    ->execute(['novo' => $novoUsername, 'antigo' => $usernameAntigo]);
            }
        }
        $pdo->commit();

        // Mantém o usuário logado com o email novo caso ele tenha mudado
        $_SESSION['user'] = $novoEmail;

        header("Location: " . URL_BASE . "/userScreen/home-user.php?status=success");
        exit();
    } catch (PDOException $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // Detalhe técnico só no log; 1062 = valor duplicado em índice único (ex.: o mesmo nome
        // escolhido ao mesmo tempo por outra conta — o índice uk_user_nome_usuario barra)
        error_log('[processa-editar] ' . $e->getMessage());
        voltarComErro((int) ($e->errorInfo[1] ?? 0) === 1062 ? 'username_em_uso' : 'interno');
    }
}
