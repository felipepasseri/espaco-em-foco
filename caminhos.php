<?php

/**
 * Base das URLs do site — o MESMO código funciona no XAMPP e na HostGator.
 *
 *   XAMPP  (http://localhost/espaco-em-foco/...)  => URL_BASE = '/espaco-em-foco'
 *   HostGator (https://espacoemfoco.online/...)   => URL_BASE = ''
 *   Servidor embutido (php -S, projeto na raiz)   => URL_BASE = ''
 *
 * Como usar:
 *   - HTML no PHP:   href="<?= URL_BASE ?>/userScreen/home-user.php"
 *   - Redirecionar:  header('Location: ' . URL_BASE . '/login/login.php');
 *   - Imagem do banco (salva como "img/..."): urlArquivoPublico($caminho)
 *   - JavaScript: cada página imprime tagUrlBase() no <head>, que define window.URL_BASE;
 *     os scripts usam  fetch(URL_BASE + '/api/...')  e  `${URL_BASE}/...`.
 *   - CSS: url() relativo ao próprio arquivo .css (ex.: url('../img/x.jpg')), sem base.
 *
 * Caminhos de ARQUIVO no disco (require, uploads) continuam com __DIR__ — não use URL_BASE neles.
 */

if (!defined('URL_BASE')) {
    define('URL_BASE', caminhosCalcularBase());
}

/**
 * Descobre em qual pasta da URL o projeto está, comparando o script executado no disco
 * com o caminho pedido na URL. Ex.: disco ".../espaco-em-foco/userScreen/home-user.php" e
 * URL "/espaco-em-foco/userScreen/home-user.php" => base "/espaco-em-foco".
 * Pode ser fixada definindo a constante URL_BASE antes deste arquivo (ex.: no config.php).
 */
function caminhosCalcularBase(): string
{
    $normalizar = static fn(string $c): string => rtrim(str_replace('\\', '/', $c), '/');
    $raiz = realpath(__DIR__);
    $script = $_SERVER['SCRIPT_FILENAME'] ?? '';
    $nome = $_SERVER['SCRIPT_NAME'] ?? '';
    $base = '';

    if ($raiz && $script !== '' && $nome !== '' && ($real = realpath($script))) {
        $raizN = $normalizar($raiz);
        $realN = $normalizar($real);
        if (strncasecmp($realN, $raizN . '/', strlen($raizN) + 1) === 0) {
            $relativo = substr($realN, strlen($raizN)); // ex.: /userScreen/home-user.php
            if (strlen($nome) >= strlen($relativo) && strcasecmp(substr($nome, -strlen($relativo)), $relativo) === 0) {
                $base = substr($nome, 0, strlen($nome) - strlen($relativo));
            }
        }
    } elseif ($raiz && !empty($_SERVER['DOCUMENT_ROOT']) && ($doc = realpath($_SERVER['DOCUMENT_ROOT']))) {
        // Alternativa: pasta do projeto relativa à raiz de documentos do servidor
        $raizN = $normalizar($raiz);
        $docN = $normalizar($doc);
        if (strncasecmp($raizN, $docN, strlen($docN)) === 0) {
            $base = substr($raizN, strlen($docN));
        }
    }

    $base = '/' . trim($base, '/');
    // Só caracteres seguros (o valor é impresso em HTML e JavaScript)
    if ($base === '/' || !preg_match('~^(/[A-Za-z0-9._\-]+)+$~', $base)) {
        return '';
    }
    return $base;
}

/** URL de uma página/arquivo do site a partir da raiz do projeto. Ex.: urlSite('/api/x.php') */
function urlSite(string $caminho): string
{
    return URL_BASE . '/' . ltrim($caminho, '/');
}

/** URL de um CSS ou JS com a data do arquivo (?v=): quando ele muda, o navegador não usa a cópia antiga. */
function urlEstatico(string $caminho): string
{
    $caminho = ltrim($caminho, '/');
    return URL_BASE . '/' . $caminho . '?v=' . (int) @filemtime(__DIR__ . '/' . $caminho);
}

/**
 * URL de uma imagem salva no banco (formato "img/..."), com imagem padrão se estiver vazia.
 * Links externos (http/https) são mantidos.
 */
function urlArquivoPublico(?string $caminhoSalvo, string $padrao = 'img/user-profile-default.jpg'): string
{
    $caminho = trim((string) $caminhoSalvo);
    if ($caminho === '') {
        $caminho = $padrao;
    }
    if (preg_match('~^https?://~i', $caminho)) {
        return $caminho;
    }
    return urlSite($caminho);
}

/** Ícone do site na aba do navegador e na tela inicial do celular. Impresso por tagUrlBase(). */
function tagFavicon(): string
{
    return '<link rel="icon" href="' . urlEstatico('favicon.ico') . '" sizes="32x32">'
        . '<link rel="icon" href="' . urlEstatico('img/favicon/favicon.svg') . '" type="image/svg+xml">'
        . '<link rel="apple-touch-icon" href="' . urlEstatico('img/favicon/apple-touch-icon.png') . '">';
}

/**
 * <script> que expõe a base ao JavaScript (window.URL_BASE), mais o favicon, já que toda página
 * chama esta função. Deve vir no <head>, antes dos scripts.
 */
function tagUrlBase(): string
{
    return '<script>window.URL_BASE = ' . json_encode(URL_BASE, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) . ';</script>' . tagFavicon();
}
