<?php
/**
 * Sanitização de conteúdo HTML publicado por usuários (posts do fórum).
 *
 * O editor de posts (contenteditable) grava HTML de formatação simples em
 * `postagens_forum.desc_post` (negrito, itálico, sublinhado, tachado, listas,
 * quebras de linha). Esse HTML NUNCA deve ser impresso cru: qualquer tag ou
 * atributo fora da allow-list abaixo é descartado, preservando apenas o texto.
 *
 * Fronteira de confiança: a sanitização acontece no servidor, no momento da
 * exibição. O JavaScript só recebe HTML já sanitizado.
 */

/** Tags de formatação permitidas (sem nenhum atributo). */
const HTML_POST_TAGS_PERMITIDAS = [
    'b', 'strong', 'i', 'em', 'u', 's', 'strike',
    'ol', 'ul', 'li', 'div', 'p', 'br', 'span',
];

/** Tags cujo conteúdo inteiro deve ser descartado (não apenas a tag). */
const HTML_POST_TAGS_DESCARTAR_CONTEUDO = [
    'script', 'style', 'iframe', 'object', 'embed', 'template',
    'noscript', 'svg', 'math', 'head', 'title', 'textarea', 'select',
];

/**
 * Retorna o HTML do post contendo apenas tags de formatação seguras, sem atributos.
 */
function sanitizarHtmlPost(?string $html): string
{
    $html = (string) $html;
    if (trim($html) === '') {
        return '';
    }

    // Fallback seguro caso a extensão DOM não esteja disponível no servidor.
    if (!class_exists('DOMDocument')) {
        return nl2br(htmlspecialchars(textoPlanoPost($html), ENT_QUOTES, 'UTF-8'));
    }

    $doc = new DOMDocument('1.0', 'UTF-8');
    $usarErrosInternos = libxml_use_internal_errors(true);
    // O prefixo XML força a interpretação em UTF-8; o wrapper isola o fragmento.
    $doc->loadHTML(
        '<?xml encoding="UTF-8"?><div id="raiz-sanitizacao">' . $html . '</div>',
        LIBXML_NONET
    );
    libxml_clear_errors();
    libxml_use_internal_errors($usarErrosInternos);

    $raiz = $doc->getElementById('raiz-sanitizacao');
    if (!$raiz) {
        return nl2br(htmlspecialchars(textoPlanoPost($html), ENT_QUOTES, 'UTF-8'));
    }

    $saida = '';
    foreach ($raiz->childNodes as $filho) {
        $saida .= serializarNoSeguro($filho);
    }
    return $saida;
}

/**
 * Serializa recursivamente um nó DOM, reconstruindo somente as tags permitidas.
 * Texto é sempre escapado; atributos são sempre descartados.
 */
function serializarNoSeguro(DOMNode $no): string
{
    if ($no->nodeType === XML_TEXT_NODE || $no->nodeType === XML_CDATA_SECTION_NODE) {
        return htmlspecialchars($no->nodeValue, ENT_QUOTES, 'UTF-8');
    }

    if ($no->nodeType !== XML_ELEMENT_NODE) {
        return ''; // comentários, instruções de processamento etc.
    }

    $tag = strtolower($no->nodeName);
    if (in_array($tag, HTML_POST_TAGS_DESCARTAR_CONTEUDO, true)) {
        return '';
    }

    $conteudo = '';
    foreach ($no->childNodes as $filho) {
        $conteudo .= serializarNoSeguro($filho);
    }

    if (!in_array($tag, HTML_POST_TAGS_PERMITIDAS, true)) {
        return $conteudo; // remove a tag, preserva o texto interno
    }

    if ($tag === 'br') {
        return '<br>';
    }

    return "<{$tag}>{$conteudo}</{$tag}>";
}

/**
 * Converte o HTML do post em texto puro (para resumos e buscas).
 * O retorno NÃO está escapado: use htmlspecialchars() na impressão.
 */
function textoPlanoPost(?string $html): string
{
    $html = (string) $html;
    // Quebras de bloco viram espaço para não colar palavras ("<li>a</li><li>b</li>" → "a b").
    $html = preg_replace('/<(br|\/div|\/p|\/li)\b[^>]*>/i', ' ', $html);
    $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $texto));
}
