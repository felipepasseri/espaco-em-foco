<?php
/**
 * Ilustrações da seção "Sobre" da página inicial.
 *
 * Quatro SVGs exclusivos do projeto (300×300), com TODAS as formas feitas com <path> e cores da
 * paleta do site (#552be2 → #00e5ff). Gradientes ficam em <defs> com ids prefixados por ícone
 * (cada ícone aparece uma vez na página). As animações são leves, feitas no CSS (css/about.css),
 * e desligadas com prefers-reduced-motion.
 *
 * As funções geométricas (cqCirculo, cqElipse, cqEstrela, cqRaios) vêm da biblioteca de ícones
 * das conquistas e sempre devolvem o atributo "d" de um path.
 */
require_once __DIR__ . '/conquistas/icones.php';

/** Brilho de 4 pontas (estrelinha de fundo). */
function sobreBrilho(float $x, float $y, float $r): string
{
    return cqEstrela($x, $y, $r, $r * 0.28, 4);
}

function iconeSobre(string $chave): string
{
    $c = 'cqCirculo';
    $e = 'cqElipse';
    $p = static fn(string $d, string $atributos) => '<path d="' . $d . '" ' . $atributos . '/>';
    $estrelas = static fn(array $pontos, string $classe = 'sobre-cintilar') =>
        '<path class="' . $classe . '" d="' . implode('', array_map(static fn($s) => sobreBrilho(...$s), $pontos)) . '" fill="#e8e4ff"/>';

    switch ($chave) {
        /* ---------------- Exploração cósmica: foguete com planeta em órbita ---------------- */
        case 'exploracao':
            $rotulo = 'Ilustração de um foguete partindo em direção a um planeta com anéis';
            $defs = '<radialGradient id="sx-planeta" cx="35%" cy="30%" r="75%"><stop offset="0" stop-color="#9b7bff"/><stop offset="0.55" stop-color="#552be2"/><stop offset="1" stop-color="#1b0a5c"/></radialGradient>'
                . '<linearGradient id="sx-corpo" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#b9c2ff"/></linearGradient>'
                . '<linearGradient id="sx-chama" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffe08a"/><stop offset="0.6" stop-color="#ff8a3d"/><stop offset="1" stop-color="#ff3d6e" stop-opacity="0"/></linearGradient>'
                . '<radialGradient id="sx-halo" cx="50%" cy="50%" r="50%"><stop offset="0" stop-color="#00e5ff" stop-opacity="0.28"/><stop offset="1" stop-color="#00e5ff" stop-opacity="0"/></radialGradient>';
            $corpo = $p($c(150, 150, 140), 'fill="url(#sx-halo)"')
                . $estrelas([[40, 60, 6], [250, 40, 5], [262, 230, 7], [60, 250, 4], [120, 30, 3]])
                . $p($e(205, 100, 78, 22, -18), 'fill="none" stroke="#00e5ff" stroke-width="2" stroke-dasharray="6 8" opacity="0.55" class="sobre-orbita"')
                . $p($c(205, 100, 44), 'fill="url(#sx-planeta)"')
                . $p('M163 92C180 84 200 86 214 96S238 108 248 104', 'fill="none" stroke="#c4b5fd" stroke-width="3" stroke-linecap="round" opacity="0.6"')
                . $p($e(205, 100, 66, 13, -18), 'fill="none" stroke="#00e5ff" stroke-width="4" opacity="0.85"')
                // Lua em órbita
                . $p($c(278, 76, 8), 'fill="#8ff3ff" class="sobre-cintilar"')
                // Foguete (inclinado 45°)
                . '<g class="sobre-flutuar"><g transform="rotate(45 110 190)">'
                . $p('M110 112C128 128 136 156 134 196H86C84 156 92 128 110 112Z', 'fill="url(#sx-corpo)"')
                . $p('M110 112C118 119 124 128 128 138H92C96 128 102 119 110 112Z', 'fill="#552be2"')
                . $p($c(110, 160, 11), 'fill="#04001F" stroke="#00e5ff" stroke-width="4"')
                . $p('M86 172L64 204L86 198ZM134 172L156 204L134 198Z', 'fill="#00e5ff"')
                . $p('M98 196H122V204H98Z', 'fill="#552be2"')
                . $p('M96 206C100 230 106 246 110 256C114 246 120 230 124 206Z', 'fill="url(#sx-chama)" class="sobre-chama"')
                . '</g></g>';
            break;

        /* ---------------- Ciência Estelar: estrela com raios e anéis de fusão ---------------- */
        case 'ciencia':
            $rotulo = 'Ilustração de uma estrela brilhante com raios e anéis de fusão nuclear';
            $defs = '<radialGradient id="sc-brilho" cx="50%" cy="50%" r="50%"><stop offset="0" stop-color="#fff3c4" stop-opacity="0.9"/><stop offset="0.35" stop-color="#ffb347" stop-opacity="0.45"/><stop offset="1" stop-color="#552be2" stop-opacity="0"/></radialGradient>'
                . '<radialGradient id="sc-nucleo" cx="40%" cy="35%" r="70%"><stop offset="0" stop-color="#ffffff"/><stop offset="0.45" stop-color="#ffe08a"/><stop offset="1" stop-color="#ff8a3d"/></radialGradient>'
                . '<linearGradient id="sc-anel" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#00e5ff"/><stop offset="1" stop-color="#552be2"/></linearGradient>';
            $corpo = $estrelas([[36, 48, 5], [262, 58, 6], [250, 254, 5], [46, 236, 6], [150, 22, 3]])
                . $p($c(150, 150, 130), 'fill="url(#sc-brilho)" class="sobre-pulsar"')
                . '<g class="sobre-girar-lento">' . $p(cqEstrela(150, 150, 118, 62, 12), 'fill="#ffb347" opacity="0.35"') . '</g>'
                . $p(cqEstrela(150, 150, 96, 58, 8, -67.5), 'fill="#ffd166" opacity="0.55"')
                . '<g class="sobre-girar">' . $p($e(150, 150, 120, 34, -25), 'fill="none" stroke="url(#sc-anel)" stroke-width="4"')
                . $p($c(258.8, 99.3, 6), 'fill="#00e5ff"') . '</g>'
                . '<g class="sobre-girar-reverso">' . $p($e(150, 150, 112, 28, 35), 'fill="none" stroke="#c084fc" stroke-width="3" opacity="0.8"')
                . $p($c(58.3, 85.8, 5), 'fill="#c084fc"') . '</g>'
                . $p($c(150, 150, 50), 'fill="url(#sc-nucleo)"')
                . $p('M128 138A26 26 0 0 1 160 122', 'fill="none" stroke="#ffffff" stroke-width="5" stroke-linecap="round" opacity="0.75"');
            break;

        /* ---------------- Vida no Universo: exoplaneta, folha e zona habitável ---------------- */
        case 'vida':
            $rotulo = 'Ilustração de um exoplaneta com oceanos dentro da zona habitável e uma folha simbolizando a vida';
            $defs = '<radialGradient id="sv-planeta" cx="35%" cy="30%" r="75%"><stop offset="0" stop-color="#8ff3ff"/><stop offset="0.5" stop-color="#1e88e5"/><stop offset="1" stop-color="#0b1a5c"/></radialGradient>'
                . '<linearGradient id="sv-folha" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#a7f3d0"/><stop offset="1" stop-color="#10b981"/></linearGradient>'
                . '<radialGradient id="sv-estrela" cx="50%" cy="50%" r="50%"><stop offset="0" stop-color="#fff3c4"/><stop offset="1" stop-color="#ffb347" stop-opacity="0"/></radialGradient>';
            // Zona habitável: faixa entre dois arcos concêntricos (raios 150 e 190) ao redor da estrela
            // em (40, 260); o planeta fica dentro da faixa.
            $zona = 'M40 70A190 190 0 0 1 230 260L190 260A150 150 0 0 0 40 110Z';
            $corpo = $estrelas([[250, 40, 5], [270, 120, 4], [140, 24, 3], [26, 150, 4]])
                . $p($c(40, 260, 56), 'fill="url(#sv-estrela)"')
                . $p($c(40, 260, 12), 'fill="#ffe08a"')
                . $p($zona, 'fill="#10b981" opacity="0.16"')
                . $p('M40 70A190 190 0 0 1 230 260M40 110A150 150 0 0 1 190 260', 'fill="none" stroke="#34d399" stroke-width="2" stroke-dasharray="5 7" opacity="0.6" class="sobre-orbita"')
                . '<g class="sobre-flutuar">'
                . $p($c(160, 130, 62), 'fill="url(#sv-planeta)"')
                . $p('M118 104C130 96 146 100 150 112C154 124 140 130 128 128C116 126 108 114 118 104ZM170 150C184 140 204 146 206 160C204 176 186 182 172 176C162 170 162 158 170 150ZM176 86C186 82 198 86 200 94C192 100 180 98 176 86Z', 'fill="#34d399" opacity="0.9"')
                . $p($e(160, 130, 86, 16, -14), 'fill="none" stroke="#8ff3ff" stroke-width="3" opacity="0.5"')
                . '</g>'
                // Folha
                . '<g class="sobre-balancar">'
                . $p('M196 252C196 206 230 184 276 182C276 228 246 256 196 252Z', 'fill="url(#sv-folha)"')
                . $p('M200 248C220 228 240 212 268 190M226 228L224 210M244 212L252 200M214 238L204 228', 'fill="none" stroke="#065f46" stroke-width="3" stroke-linecap="round"')
                . '</g>'
                // Molécula
                . $p('M36 58L60 44L82 58M60 44V20', 'fill="none" stroke="#c4b5fd" stroke-width="3" stroke-linecap="round"')
                . $p($c(36, 58, 7) . $c(60, 44, 8) . $c(82, 58, 7) . $c(60, 20, 6), 'fill="#c084fc"');
            break;

        /* ---------------- Tecnologia Espacial: telescópio espacial com painéis ---------------- */
        case 'tecnologia':
            $rotulo = 'Ilustração de um telescópio espacial com painéis solares observando o universo';
            $defs = '<linearGradient id="st-corpo" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#d9dcff"/><stop offset="0.5" stop-color="#ffffff"/><stop offset="1" stop-color="#9aa3e8"/></linearGradient>'
                . '<linearGradient id="st-painel" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#552be2"/><stop offset="1" stop-color="#00b8d4"/></linearGradient>'
                . '<radialGradient id="st-feixe" cx="50%" cy="0%" r="100%"><stop offset="0" stop-color="#00e5ff" stop-opacity="0.35"/><stop offset="1" stop-color="#00e5ff" stop-opacity="0"/></radialGradient>';
            $grade = '';
            foreach ([[22, 118], [214, 118]] as [$x, $y]) {
                for ($i = 1; $i < 4; $i++) {
                    $grade .= 'M' . ($x + $i * 16) . ' ' . $y . 'V' . ($y + 52);
                }
                $grade .= 'M' . $x . ' ' . ($y + 26) . 'H' . ($x + 64);
            }
            $corpo = $estrelas([[40, 40, 6], [262, 36, 5], [248, 250, 6], [50, 262, 4], [150, 276, 3]])
                . $p('M120 70L60 0H240L180 70Z', 'fill="url(#st-feixe)" class="sobre-pulsar"')
                . '<g class="sobre-flutuar">'
                . $p('M22 118H86V170H22ZM214 118H278V170H214Z', 'fill="url(#st-painel)" stroke="#8ff3ff" stroke-width="2"')
                . $p($grade, 'fill="none" stroke="#04001F" stroke-width="2" opacity="0.45"')
                . $p('M86 140H112M188 140H214', 'fill="none" stroke="#c4b5fd" stroke-width="5" stroke-linecap="round"')
                . $p('M112 90H188V214H112Z', 'fill="url(#st-corpo)"')
                . $p('M104 214H196L186 236H114Z', 'fill="#552be2"')
                . $p($e(150, 90, 38, 10), 'fill="#04001F" stroke="#00e5ff" stroke-width="4"')
                . $p('M112 120H188M112 184H188', 'fill="none" stroke="#9aa3e8" stroke-width="2"')
                . $p($c(150, 152, 10), 'fill="#00e5ff" class="sobre-pulsar"')
                . $p('M150 236V258M140 258H160', 'fill="none" stroke="#c4b5fd" stroke-width="4" stroke-linecap="round"')
                . '</g>';
            break;

        default:
            return '';
    }

    return '<svg class="sobre-icone" viewBox="0 0 300 300" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="'
        . htmlspecialchars($rotulo, ENT_QUOTES, 'UTF-8') . '"><defs>' . $defs . '</defs>' . $corpo . '</svg>';
}
