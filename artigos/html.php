<?php
/**
 * HTML dos artigos: normalização na entrada, sanitização na exibição e texto puro.
 *
 * O editor (contenteditable) envia HTML. Nada dele é confiável: o documento é
 * RECONSTRUÍDO a partir de uma allow-list, nunca filtrado "por fora".
 *  - Blocos: p, h2, h3, blockquote, ul, ol (li).
 *  - Inline: strong, em, u, s, br e a (só http/https; sempre target=_blank + rel=noopener).
 *  - Mídia: só <figure> no nível de cima, apontando para uma mídia do PRÓPRIO artigo:
 *      entrada   → <figure data-ref="m3"> (arquivo enviado na mesma requisição) + legenda
 *      gravado   → <figure data-midia="42"></figure> (id em artigo_midia; legenda na tabela)
 *    <img>, <video>, <iframe>, atributos, estilos e scripts colados no texto são descartados.
 * A mesma reconstrução roda de novo na exibição (defesa em profundidade).
 */

require_once __DIR__ . '/config.php';

final class HtmlArtigo
{
    private const ALIAS = [
        'b' => 'strong', 'i' => 'em', 'strike' => 's', 'del' => 's',
        'div' => 'p', 'h1' => 'h2', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3',
    ];
    private const BLOCOS = ['p', 'h2', 'h3', 'blockquote'];
    private const LISTAS = ['ul', 'ol'];
    private const INLINE = ['strong', 'em', 'u', 's'];
    /** Tags descartadas com todo o conteúdo. */
    private const DESCARTAR = [
        'script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript', 'svg', 'math',
        'head', 'title', 'textarea', 'select', 'button', 'input', 'form', 'img', 'video',
        'audio', 'source', 'picture', 'canvas', 'link', 'meta', 'base',
    ];

    private string $modo;
    /** @var array<string, bool>|array<int, array> refs aceitas (entrada) ou mídias por id (gravado) */
    private array $midiasValidas;
    /** @var callable|null gera o HTML final de uma mídia gravada */
    private $renderMidia;

    /** @var string[] ordem em que as mídias aparecem */
    private array $ordem = [];
    /** @var array<string, string> legendas por ref (entrada) */
    private array $legendas = [];

    private function __construct(string $modo, array $midiasValidas, ?callable $renderMidia = null)
    {
        $this->modo = $modo;
        $this->midiasValidas = $midiasValidas;
        $this->renderMidia = $renderMidia;
    }

    /**
     * Normaliza o HTML vindo do editor.
     * @param string[] $refsEnviadas refs dos arquivos recebidos (ex.: ['m1', 'm2'])
     * @return array{html: string, refs: string[], legendas: array<string,string>, texto: string}
     *         refs na ordem do texto (cada ref no máximo uma vez; refs sem arquivo são descartadas)
     */
    public static function normalizarEntrada(string $html, array $refsEnviadas): array
    {
        $n = new self('entrada', array_fill_keys($refsEnviadas, true));
        $saida = $n->processar($html);
        return ['html' => $saida, 'refs' => $n->ordem, 'legendas' => $n->legendas, 'texto' => self::textoPlano($saida)];
    }

    /**
     * HTML seguro para exibição de um artigo gravado no formato 'html'.
     * @param array<int, array> $midias mídias DESTE artigo, por id
     * @param callable $render fn(array $midia): string — HTML final da mídia
     */
    public static function renderizarGravado(string $html, array $midias, callable $render): string
    {
        return (new self('gravado', $midias, $render))->processar($html);
    }

    /** Artigo antigo (texto puro): parágrafos por linha em branco, quebras simples viram <br>. */
    public static function renderizarTextoPuro(string $texto): string
    {
        $texto = str_replace(["\r\n", "\r"], "\n", trim($texto));
        if ($texto === '') {
            return '';
        }
        $saida = '';
        foreach (preg_split('/\n\s*\n/u', $texto) as $par) {
            $saida .= '<p>' . nl2br(htmlspecialchars(trim($par), ENT_QUOTES, 'UTF-8'), false) . '</p>';
        }
        return $saida;
    }

    /** Texto puro (sem tags; legendas não entram) — para contagem, prévias e moderação. */
    public static function textoPlano(string $html): string
    {
        $html = preg_replace('/<(br|\/p|\/h2|\/h3|\/li|\/blockquote|\/figure)\b[^>]*>/i', ' ', $html);
        $texto = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $texto));
    }

    private function processar(string $html): string
    {
        if (trim($html) === '' || !class_exists('DOMDocument')) {
            return '';
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $erros = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"?><div id="raiz-artigo">' . $html . '</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($erros);
        $raiz = $doc->getElementById('raiz-artigo');
        if (!$raiz) {
            return '';
        }

        $this->elevarFiguras($raiz);

        $saida = '';
        $paragrafo = '';
        $fecharParagrafo = function () use (&$saida, &$paragrafo): void {
            $conteudo = self::aparar($paragrafo);
            if (!self::vazio($conteudo)) {
                $saida .= '<p>' . $conteudo . '</p>';
            }
            $paragrafo = '';
        };

        foreach (iterator_to_array($raiz->childNodes) as $no) {
            $tag = $no instanceof DOMElement ? $this->tag($no) : null;
            if ($tag === 'figure') {
                $fecharParagrafo();
                $saida .= $this->figura($no);
            } elseif ($tag !== null && (in_array($tag, self::BLOCOS, true) || in_array($tag, self::LISTAS, true) || $tag === 'li')) {
                $fecharParagrafo();
                $saida .= $this->bloco($no, $tag);
            } else {
                $paragrafo .= $this->inline($no, false);
            }
        }
        $fecharParagrafo();
        return $saida;
    }

    /**
     * Figuras aninhadas (ex.: no meio de um parágrafo) sobem para o primeiro nível, dividindo o bloco:
     * "<p>antes<figure/>depois</p>" vira "<p>antes</p><figure/><p>depois</p>".
     */
    private function elevarFiguras(DOMElement $raiz): void
    {
        foreach (iterator_to_array($raiz->getElementsByTagName('figure')) as $figura) {
            if (!$figura->parentNode) {
                continue;
            }
            $resto = null;
            $no = $figura;
            while ($no->parentNode && !$no->parentNode->isSameNode($raiz)) {
                $pai = $no->parentNode;
                $copia = $pai->cloneNode(false);
                if ($resto) {
                    $copia->appendChild($resto);
                }
                while ($no->nextSibling) {
                    $copia->appendChild($no->nextSibling);
                }
                $resto = $copia;
                $no = $pai;
            }
            if (!$no->parentNode || $no->isSameNode($figura)) {
                continue; // já está no primeiro nível
            }
            $raiz->insertBefore($figura, $no->nextSibling);
            if ($resto) {
                $raiz->insertBefore($resto, $figura->nextSibling);
            }
        }
    }

    private function tag(DOMElement $el): string
    {
        $tag = strtolower($el->nodeName);
        return self::ALIAS[$tag] ?? $tag;
    }

    private function bloco(DOMElement $el, string $tag): string
    {
        if (in_array($tag, self::LISTAS, true)) {
            return $this->lista($el, $tag);
        }
        if ($tag === 'li') {
            $tag = 'p';
        }
        $conteudo = self::aparar($this->filhosInline($el, false));
        return self::vazio($conteudo) ? '' : "<{$tag}>{$conteudo}</{$tag}>";
    }

    private function lista(DOMElement $el, string $tag): string
    {
        $itens = '';
        $solto = '';
        foreach ($el->childNodes as $filho) {
            if ($filho instanceof DOMElement && $this->tag($filho) === 'li') {
                $conteudo = self::aparar($this->filhosInline($filho, true));
                if (!self::vazio($conteudo)) {
                    $itens .= "<li>{$conteudo}</li>";
                }
            } else {
                $solto .= $this->inline($filho, true);
            }
        }
        $solto = self::aparar($solto);
        if (!self::vazio($solto)) {
            $itens .= "<li>{$solto}</li>";
        }
        return $itens === '' ? '' : "<{$tag}>{$itens}</{$tag}>";
    }

    private function filhosInline(DOMNode $no, bool $emItem): string
    {
        $saida = '';
        foreach ($no->childNodes as $filho) {
            $saida .= $this->inline($filho, $emItem);
        }
        return $saida;
    }

    private function inline(DOMNode $no, bool $emItem): string
    {
        if ($no->nodeType === XML_TEXT_NODE || $no->nodeType === XML_CDATA_SECTION_NODE) {
            return htmlspecialchars($no->nodeValue, ENT_QUOTES, 'UTF-8');
        }
        if (!$no instanceof DOMElement) {
            return '';
        }
        $tag = $this->tag($no);
        if (in_array($tag, self::DESCARTAR, true) || $tag === 'figure' || $tag === 'figcaption') {
            return '';
        }
        if ($tag === 'br') {
            return '<br>';
        }
        if ($emItem && in_array($tag, self::LISTAS, true)) {
            return $this->lista($no, $tag);
        }
        $conteudo = $this->filhosInline($no, $emItem);
        if (in_array($tag, self::INLINE, true)) {
            return self::vazio($conteudo) ? $conteudo : "<{$tag}>{$conteudo}</{$tag}>";
        }
        if ($tag === 'a') {
            $href = self::linkSeguro($no->getAttribute('href'));
            return ($href === null || self::vazio($conteudo)) ? $conteudo
                : '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer nofollow">' . $conteudo . '</a>';
        }
        if (in_array($tag, self::BLOCOS, true) || in_array($tag, self::LISTAS, true) || $tag === 'li') {
            // bloco dentro de bloco: vira linha do bloco de fora
            $conteudo = self::aparar($conteudo);
            return self::vazio($conteudo) ? '' : $conteudo . '<br>';
        }
        return $conteudo; // span, font etc.: só o texto
    }

    private function figura(DOMElement $el): string
    {
        if ($this->modo === 'entrada') {
            $ref = $el->getAttribute('data-ref');
            if (!preg_match('/^m\d{1,3}$/', $ref) || !isset($this->midiasValidas[$ref]) || in_array($ref, $this->ordem, true)) {
                return '';
            }
            $legenda = '';
            foreach ($el->getElementsByTagName('figcaption') as $fc) {
                foreach (self::DESCARTAR as $descartar) {
                    foreach (iterator_to_array($fc->getElementsByTagName($descartar)) as $lixo) {
                        $lixo->parentNode->removeChild($lixo);
                    }
                }
                $legenda = trim(preg_replace('/\s+/u', ' ', $fc->textContent));
                break;
            }
            $this->ordem[] = $ref;
            $this->legendas[$ref] = mb_substr($legenda, 0, ARTIGO_LEGENDA_MAX);
            return '<figure data-ref="' . $ref . '"></figure>';
        }

        $id = $el->getAttribute('data-midia');
        if (!ctype_digit($id) || !isset($this->midiasValidas[(int) $id]) || in_array($id, $this->ordem, true)) {
            return '';
        }
        $this->ordem[] = $id;
        return ($this->renderMidia)($this->midiasValidas[(int) $id]);
    }

    private static function linkSeguro(string $href): ?string
    {
        $href = trim($href);
        if ($href === '' || strlen($href) > 500 || !filter_var($href, FILTER_VALIDATE_URL)) {
            return null;
        }
        $esquema = strtolower((string) parse_url($href, PHP_URL_SCHEME));
        return in_array($esquema, ['http', 'https'], true) && parse_url($href, PHP_URL_HOST) ? $href : null;
    }

    /** Remove <br> e espaços do começo e do fim. */
    private static function aparar(string $html): string
    {
        return preg_replace('/^(\s|<br>)+|(\s|<br>)+$/u', '', $html);
    }

    private static function vazio(string $html): bool
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\u{00A0}") === '';
    }
}
