<?php
/**
 * Imagens e vídeos dos artigos: validação pelo CONTEÚDO do arquivo, gravação com nome
 * aleatório em img/uploads/artigos/ e montagem do HTML de exibição.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/html.php';
require_once __DIR__ . '/../caminhos.php';

/** Diretório real das mídias (cria se não existir). */
function artigoDiretorioMidia(): string
{
    $dir = __DIR__ . '/../' . ARTIGO_PASTA_MIDIA;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    return realpath($dir) ?: $dir;
}

/**
 * Confere um arquivo enviado. Nunca confia na extensão nem no tipo informado pelo navegador.
 * @return array{ok: bool, tipo?: string, mime?: string, ext?: string, largura?: ?int, altura?: ?int, tamanho?: int, motivo?: string}
 */
function artigoValidarArquivoMidia(string $caminho): array
{
    if (!is_file($caminho)) {
        return ['ok' => false, 'motivo' => 'arquivo ausente'];
    }
    $tamanho = (int) filesize($caminho);
    if ($tamanho <= 0) {
        return ['ok' => false, 'motivo' => 'arquivo vazio'];
    }
    $mime = class_exists('finfo') ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($caminho) : '';

    if (isset(ARTIGO_IMAGEM_MIMES[$mime])) {
        if ($tamanho > ARTIGO_IMAGEM_MAX_BYTES) {
            return ['ok' => false, 'motivo' => 'imagem acima de ' . (ARTIGO_IMAGEM_MAX_BYTES / 1048576) . ' MB'];
        }
        $dim = @getimagesize($caminho);
        if (!$dim || $dim[0] < 1 || $dim[1] < 1 || $dim[0] > 8000 || $dim[1] > 8000 || ($dim['mime'] ?? '') !== $mime) {
            return ['ok' => false, 'motivo' => 'imagem inválida'];
        }
        return ['ok' => true, 'tipo' => 'imagem', 'mime' => $mime, 'ext' => ARTIGO_IMAGEM_MIMES[$mime],
                'largura' => (int) $dim[0], 'altura' => (int) $dim[1], 'tamanho' => $tamanho];
    }

    $video = artigoDetectarVideo($caminho);
    if ($video !== null) {
        if ($tamanho > ARTIGO_VIDEO_MAX_BYTES) {
            return ['ok' => false, 'motivo' => 'vídeo acima de ' . (ARTIGO_VIDEO_MAX_BYTES / 1048576) . ' MB'];
        }
        return ['ok' => true, 'tipo' => 'video', 'mime' => $video, 'ext' => ARTIGO_VIDEO_MIMES[$video],
                'largura' => null, 'altura' => null, 'tamanho' => $tamanho];
    }

    return ['ok' => false, 'motivo' => 'formato não aceito (imagens JPG, PNG, GIF ou WEBP; vídeos MP4 ou WEBM)'];
}

/** Reconhece MP4/WEBM pela assinatura do arquivo. */
function artigoDetectarVideo(string $caminho): ?string
{
    $fp = @fopen($caminho, 'rb');
    if (!$fp) {
        return null;
    }
    $cabecalho = (string) fread($fp, 64);
    fclose($fp);
    // MP4: caixa "ftyp" nos bytes 4–7, com marca compatível de vídeo
    if (substr($cabecalho, 4, 4) === 'ftyp' && preg_match('/^(isom|iso[2-9]|mp4[12v]|avc1|M4V |dash|mmp4)/', substr($cabecalho, 8, 4))) {
        return 'video/mp4';
    }
    // WEBM: cabeçalho EBML com DocType "webm"
    if (substr($cabecalho, 0, 4) === "\x1A\x45\xDF\xA3" && strpos($cabecalho, 'webm') !== false) {
        return 'video/webm';
    }
    return null;
}

/** Move o upload para a pasta de mídias com nome aleatório. Devolve o caminho relativo (gravado no banco). */
function artigoSalvarMidia(string $tmp, string $ext): string
{
    $nome = uniqid('', true) . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destino = artigoDiretorioMidia() . DIRECTORY_SEPARATOR . $nome;
    $movido = is_uploaded_file($tmp) ? move_uploaded_file($tmp, $destino) : false;
    if (!$movido) {
        throw new RuntimeException('Falha ao gravar a mídia.');
    }
    return ARTIGO_PASTA_MIDIA . '/' . $nome;
}

/** Caminho absoluto de uma mídia gravada, confinado à pasta de mídias (ou null). */
function artigoCaminhoAbsolutoMidia(string $relativo): ?string
{
    $abs = realpath(__DIR__ . '/../' . ltrim($relativo, '/'));
    $dir = artigoDiretorioMidia();
    return ($abs && strpos($abs, $dir . DIRECTORY_SEPARATOR) === 0 && is_file($abs)) ? $abs : null;
}

/** Mídias de um artigo, por id. */
function artigoCarregarMidias(PDO $pdo, int $idArtigo): array
{
    $stmt = $pdo->prepare("SELECT id, tipo, caminho, mime, largura, altura, legenda, ordem FROM artigo_midia WHERE id_artigo = ? ORDER BY ordem, id");
    $stmt->execute([$idArtigo]);
    $midias = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $midias[(int) $m['id']] = $m;
    }
    return $midias;
}

/** HTML final de uma mídia (imagem com legenda ou vídeo com controles). */
function artigoHtmlMidia(array $m): string
{
    $url = htmlspecialchars(urlArquivoPublico($m['caminho'], ''), ENT_QUOTES, 'UTF-8');
    $legenda = trim((string) ($m['legenda'] ?? ''));
    $legendaEsc = htmlspecialchars($legenda, ENT_QUOTES, 'UTF-8');
    $legendaHtml = $legenda !== '' ? "<figcaption>{$legendaEsc}</figcaption>" : '';

    if ($m['tipo'] === 'video') {
        $mime = htmlspecialchars((string) $m['mime'], ENT_QUOTES, 'UTF-8');
        return '<figure class="artigo-midia artigo-midia-video"><video controls preload="metadata" playsinline'
            . ($legenda !== '' ? ' aria-label="' . $legendaEsc . '"' : '')
            . "><source src=\"{$url}\" type=\"{$mime}\">Seu navegador não reproduz este vídeo.</video>{$legendaHtml}</figure>";
    }
    $dim = (!empty($m['largura']) && !empty($m['altura'])) ? ' width="' . (int) $m['largura'] . '" height="' . (int) $m['altura'] . '"' : '';
    return "<figure class=\"artigo-midia artigo-midia-imagem\"><img src=\"{$url}\" alt=\"{$legendaEsc}\" loading=\"lazy\" decoding=\"async\"{$dim}>{$legendaHtml}</figure>";
}

/**
 * HTML seguro do corpo de um artigo (qualquer formato) — use em todas as telas.
 * $midias: resultado de artigoCarregarMidias() (só é usado no formato 'html').
 */
function artigoHtmlExibicao(string $conteudo, string $formato, array $midias): string
{
    if ($formato !== 'html') {
        return HtmlArtigo::renderizarTextoPuro($conteudo);
    }
    return HtmlArtigo::renderizarGravado($conteudo, $midias, 'artigoHtmlMidia');
}

/** Texto puro do corpo de um artigo (qualquer formato) — prévias e moderação. Não escapado. */
function artigoTextoPlano(string $conteudo, string $formato): string
{
    return $formato === 'html' ? HtmlArtigo::textoPlano($conteudo) : trim(preg_replace('/\s+/u', ' ', $conteudo));
}
