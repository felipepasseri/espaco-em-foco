<?php
/**
 * Regras da edição de tópicos (tabela `topiccards`), usadas por editaCard.php e editaCard2.php.
 *
 * O nome da tabela é SEMPRE minúsculo: no Linux (HostGator) o MySQL diferencia maiúsculas de
 * minúsculas nos nomes de tabela; no Windows (XAMPP), não.
 */
require_once __DIR__ . '/../caminhos.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../login/verify-user.php';

// Chaves = valores gravados em topiccards.tipoTopic (as abas das homes usam estes valores)
const TOPICO_TIPOS = [
    'planets'   => ['🪐', 'Planetas'],
    'stars'     => ['⭐', 'Estrelas'],
    'galaxies'  => ['🚀', 'Galáxias'],
    'cosmology' => ['💥', 'Cosmologia'],
    'others'    => ['🔭', 'Outros'],
];
const TOPICO_TITULO_MAX = 30;     // topiccards.nameTopic VARCHAR(30)
const TOPICO_DESCRICAO_MAX = 200; // topiccards.descTopic VARCHAR(200)
const TOPICO_IMAGEM_MAX_BYTES = 5 * 1024 * 1024;
const TOPICO_IMAGEM_MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

/** Erro de validação: a mensagem pode ser mostrada ao administrador. */
class TopicoException extends RuntimeException
{
}

/** Inicia a sessão e só deixa passar administradores. */
function topicoExigirAdmin(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (!isset($_SESSION['user'])) {
        header('Location: ' . URL_BASE . '/index.php');
        exit;
    }
    $papel = verificarUsuario($_SESSION['user']);
    if (!$papel || (int) $papel['codTypeRoles'] !== 1) {
        header('Location: ' . URL_BASE . '/userScreen/home-user.php');
        exit;
    }
}

function topicoBuscar(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT id, tipoTopic, imgCard, nameTopic, descTopic FROM topiccards WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** @return array{title:string, description:string, type:string} */
function topicoLerFormulario(array $post): array
{
    $texto = static fn($v): string => is_string($v) ? trim(str_replace("\r\n", "\n", $v)) : '';
    return [
        'title' => $texto($post['title'] ?? ''),
        'description' => $texto($post['description'] ?? ''),
        'type' => $texto($post['type'] ?? ''),
    ];
}

function topicoValidar(array $d): void
{
    if ($d['title'] === '' || mb_strlen($d['title'], 'UTF-8') > TOPICO_TITULO_MAX) {
        throw new TopicoException('Informe um título de até ' . TOPICO_TITULO_MAX . ' caracteres.');
    }
    if ($d['description'] === '' || mb_strlen($d['description'], 'UTF-8') > TOPICO_DESCRICAO_MAX) {
        throw new TopicoException('Informe uma descrição de até ' . TOPICO_DESCRICAO_MAX . ' caracteres.');
    }
    if (!isset(TOPICO_TIPOS[$d['type']])) {
        throw new TopicoException('Escolha uma categoria válida.');
    }
}

/**
 * Valida e salva a imagem enviada. O formato vem do conteúdo do arquivo, nunca do nome.
 * @return string|null caminho para o banco ("img/..."), ou null se nenhuma imagem foi enviada
 */
function topicoSalvarImagem(?array $arquivo): ?string
{
    $erro = $arquivo['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($erro === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($erro === UPLOAD_ERR_INI_SIZE || $erro === UPLOAD_ERR_FORM_SIZE || ($arquivo['size'] ?? 0) > TOPICO_IMAGEM_MAX_BYTES) {
        throw new TopicoException('A imagem deve ter no máximo 5 MB.');
    }
    if ($erro !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'])) {
        throw new TopicoException('Não foi possível receber a imagem. Tente novamente.');
    }
    $info = @getimagesize($arquivo['tmp_name']);
    $ext = $info ? (TOPICO_IMAGEM_MIMES[$info['mime']] ?? null) : null;
    if (!$ext) {
        throw new TopicoException('Envie uma imagem JPG, PNG, WebP ou GIF.');
    }
    $relativo = 'img/' . uniqid() . '_' . time() . '.' . $ext;
    if (!move_uploaded_file($arquivo['tmp_name'], __DIR__ . '/../' . $relativo)) {
        throw new RuntimeException('move_uploaded_file falhou');
    }
    return $relativo;
}

/** Apaga uma imagem de img/ que nenhum tópico usa mais. */
function topicoApagarImagemSemUso(PDO $pdo, string $relativo): void
{
    if (!preg_match('~^img/[A-Za-z0-9_\-]+\.[A-Za-z0-9]+$~', $relativo)) {
        return;
    }
    $st = $pdo->prepare('SELECT COUNT(*) FROM topiccards WHERE imgCard = ?');
    $st->execute([$relativo]);
    $caminho = __DIR__ . '/../' . $relativo;
    if ((int) $st->fetchColumn() === 0 && is_file($caminho)) {
        @unlink($caminho);
    }
}
