<?php
/**
 * Biblioteca de ícones das conquistas.
 *
 * - Todos os ícones são SVG feitos SOMENTE com <path> (viewBox 0 0 64 64), gerados aqui no servidor.
 * - Uma conquista guarda apenas a CHAVE do ícone; nunca SVG livre vindo do painel ou do usuário.
 * - As cores vêm do CSS (variáveis --cq-cor-base / --cq-cor-destaque), então o mesmo ícone serve para
 *   o estado desbloqueado, bloqueado (cinza) e para cada categoria, sem ids de gradiente repetidos.
 *
 * Camadas de cada ícone:  'b' = preenchimento base | 'a' = preenchimento de destaque | 'l' = traço
 */

/* ---------- Geometria auxiliar (sempre devolve o atributo "d" de um path) ---------- */

function cqN(float $v): string
{
    $s = rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    return $s === '-0' ? '0' : $s;
}

/** Círculo como path (dois arcos). */
function cqCirculo(float $cx, float $cy, float $r): string
{
    return 'M' . cqN($cx - $r) . ' ' . cqN($cy) . 'a' . cqN($r) . ' ' . cqN($r) . ' 0 1 0 ' . cqN(2 * $r) . ' 0'
        . 'a' . cqN($r) . ' ' . cqN($r) . ' 0 1 0 ' . cqN(-2 * $r) . ' 0Z';
}

/** Elipse (opcionalmente girada, em graus) como path. */
function cqElipse(float $cx, float $cy, float $rx, float $ry, float $graus = 0): string
{
    $t = deg2rad($graus);
    $x1 = $cx + $rx * cos($t);
    $y1 = $cy + $rx * sin($t);
    $x2 = $cx - $rx * cos($t);
    $y2 = $cy - $rx * sin($t);
    $arco = 'A' . cqN($rx) . ' ' . cqN($ry) . ' ' . cqN($graus) . ' 1 0 ';
    return 'M' . cqN($x1) . ' ' . cqN($y1) . $arco . cqN($x2) . ' ' . cqN($y2) . $arco . cqN($x1) . ' ' . cqN($y1) . 'Z';
}

/** Estrela de N pontas como path. */
function cqEstrela(float $cx, float $cy, float $rExt, float $rInt, int $pontas = 5, float $giroGraus = -90): string
{
    $d = '';
    for ($i = 0; $i < $pontas * 2; $i++) {
        $r = $i % 2 === 0 ? $rExt : $rInt;
        $a = deg2rad($giroGraus + $i * 180 / $pontas);
        $d .= ($i === 0 ? 'M' : 'L') . cqN($cx + $r * cos($a)) . ' ' . cqN($cy + $r * sin($a));
    }
    return $d . 'Z';
}

/** Raios ao redor de um centro (para traço). */
function cqRaios(float $cx, float $cy, float $rIni, float $rFim, int $qtd, float $giroGraus = 0): string
{
    $d = '';
    for ($i = 0; $i < $qtd; $i++) {
        $a = deg2rad($giroGraus + $i * 360 / $qtd);
        $d .= 'M' . cqN($cx + $rIni * cos($a)) . ' ' . cqN($cy + $rIni * sin($a))
            . 'L' . cqN($cx + $rFim * cos($a)) . ' ' . cqN($cy + $rFim * sin($a));
    }
    return $d;
}

/** Vários círculos pequenos num único path. */
function cqPontos(array $pontos): string
{
    $d = '';
    foreach ($pontos as [$x, $y, $r]) {
        $d .= cqCirculo($x, $y, $r);
    }
    return $d;
}

/* ---------- Catálogo ---------- */

/**
 * Definição dos ícones: chave => [rótulo, [[camada, d], ...]].
 * Montado uma vez por requisição.
 */
function conquistaIconesDefinicoes(): array
{
    static $icones = null;
    if ($icones !== null) {
        return $icones;
    }
    $c = 'cqCirculo';
    $e = 'cqElipse';
    $s = 'cqEstrela';

    $icones = [
        /* ---- Camadas (inspiradas nos ícones das camadas do home) ---- */
        'camada_nucleo' => ['Núcleo', [
            ['l', $c(32, 32, 27)], ['b', $c(32, 32, 21)], ['a', $c(32, 32, 12)], ['b', $c(32, 32, 5)],
        ]],
        'camada_manto' => ['Manto', [
            ['b', $c(32, 32, 26)],
            ['l', 'M12 25C18 18 24 22 30 25S42 22 50 25M10 34C17 28 24 33 31 35S44 31 53 35M14 44C20 39 27 43 32 45S43 41 49 44'],
            ['a', $c(32, 32, 6)],
        ]],
        'camada_crosta' => ['Crosta', [
            ['b', $c(32, 32, 26)],
            ['a', 'M14 22L24 18L30 26L22 32L13 30Z M34 14L46 18L44 28L35 27Z M40 34L52 36L48 47L38 44Z M20 40L30 38L32 50L22 50Z'],
            ['l', 'M30 26L35 27M22 32L20 40M44 28L40 34M30 38L38 44'],
        ]],
        'camada_atmosfera' => ['Atmosfera', [
            ['l', $c(32, 32, 28)], ['l', $c(32, 32, 24)],
            ['b', $c(32, 32, 19)],
            ['a', 'M18 30C22 26 27 27 30 30S38 34 46 30C44 38 38 44 32 45C25 45 20 39 18 30Z'],
        ]],
        'camada_orbita_lunar' => ['Órbita Lunar', [
            ['l', $e(32, 34, 27, 11, -18)],
            ['b', $c(30, 34, 14)],
            ['a', $c(53, 20, 6)],
            ['l', 'M24 30C26 27 30 27 32 30'],
        ]],
        'camada_sistema_solar' => ['Sistema Solar', [
            ['a', $c(32, 32, 8)],
            ['l', $c(32, 32, 16) . $c(32, 32, 26)],
            ['b', $c(48, 32, 4) . $c(13, 21, 5) . $c(44, 54, 3)],
        ]],
        'camada_via_lactea' => ['Via Láctea', [
            ['a', $c(32, 32, 6)],
            ['l', 'M32 26C42 20 54 26 52 38M32 38C22 44 10 38 12 26M38 32C44 42 38 54 26 52M26 32C20 22 26 10 38 12'],
            ['b', cqPontos([[50, 16, 1.6], [14, 48, 1.6], [54, 50, 1.2], [10, 14, 1.2]])],
        ]],
        'camada_aglomerado' => ['Aglomerado Galáctico', [
            ['b', $e(22, 24, 11, 5, -25) . $e(44, 22, 8, 4, 30) . $e(40, 44, 12, 5, -10) . $e(18, 46, 7, 3.5, 40)],
            ['a', cqPontos([[22, 24, 2.4], [44, 22, 1.8], [40, 44, 2.6], [18, 46, 1.6]])],
        ]],
        'camada_teia_cosmica' => ['Teia Cósmica', [
            ['l', 'M10 18L28 12L50 20L44 40L26 48L12 38ZM28 12L32 30L50 20M32 30L44 40M32 30L26 48M32 30L12 38M10 18L32 30'],
            ['a', cqPontos([[10, 18, 3], [28, 12, 3], [50, 20, 3.5], [44, 40, 3], [26, 48, 3.5], [12, 38, 3], [32, 30, 4.5]])],
        ]],
        'camada_universo' => ['Universo Observável', [
            ['l', $c(32, 32, 28)],
            ['b', $c(32, 32, 22)],
            ['a', $s(32, 32, 10, 4, 4) . $s(20, 20, 3.5, 1.4, 4) . $s(44, 44, 3, 1.2, 4) . $s(45, 21, 2.5, 1, 4)],
        ]],

        /* ---- Quiz e conhecimento ---- */
        'sonda' => ['Sonda', [
            ['b', 'M24 30H40V44H24Z'],
            ['a', 'M10 33H22V41H10ZM42 33H54V41H42Z'],
            ['l', 'M22 37H24M40 37H42M32 30V20M32 44V52M28 52H36'],
            ['a', 'M24 20A8 5 0 0 1 40 20Z'],
        ]],
        'livro_estelar' => ['Livro estelar', [
            ['b', 'M8 16C16 13 25 14 31 19V52C25 47 16 46 8 49Z M56 16C48 13 39 14 33 19V52C39 47 48 46 56 49Z'],
            ['a', $s(20, 30, 6, 2.6) . $s(44, 30, 6, 2.6)],
        ]],
        'telescopio' => ['Telescópio', [
            ['b', 'M10 30L44 14L48 23L14 39Z'],
            ['a', 'M44 12L54 8L58 18L48 22Z'],
            ['l', 'M30 30L22 54M30 30L38 54M30 30V54'],
        ]],
        'coroa_estelar' => ['Coroa estelar', [
            ['b', 'M10 46L14 22L24 34L32 16L40 34L50 22L54 46Z'],
            ['a', 'M10 48H54V54H10Z'],
            ['a', $s(32, 9, 5, 2) . $s(14, 17, 3.5, 1.4) . $s(50, 17, 3.5, 1.4)],
        ]],
        'lampada' => ['Lâmpada', [
            ['b', 'M32 8C22 8 15 16 15 25C15 32 19 36 23 40V46H41V40C45 36 49 32 49 25C49 16 42 8 32 8Z'],
            ['a', 'M24 49H40V53H24ZM27 56H37V59H27Z'],
            ['l', 'M27 38L32 28L37 38'],
        ]],
        'estrela' => ['Estrela', [
            ['b', $s(32, 34, 25, 10.5)],
            ['a', $s(32, 34, 10, 4.2)],
        ]],
        'atomo' => ['Átomo', [
            ['l', $e(32, 32, 27, 10, 0) . $e(32, 32, 27, 10, 60) . $e(32, 32, 27, 10, -60)],
            ['a', $c(32, 32, 5)],
            ['b', cqPontos([[59, 32, 2.5], [18.5, 8.6, 2.5], [18.5, 55.4, 2.5]])],
        ]],
        'enciclopedia' => ['Enciclopédia', [
            ['b', 'M10 44H54V54H10ZM14 32H50V42H14Z'],
            ['a', 'M18 20H46V30H18Z'],
            ['l', 'M16 49H48M20 37H44M24 25H40'],
            ['a', $s(32, 10, 5, 2)],
        ]],
        'alvo' => ['Alvo', [
            ['l', $c(30, 34, 24) . $c(30, 34, 16)],
            ['b', $c(30, 34, 8)],
            ['a', 'M30 34L52 12M46 10L54 10L54 18'],
            ['l', 'M30 34L52 12'],
        ]],
        'bandeira' => ['Bandeira', [
            ['l', 'M16 8V58M10 58H26'],
            ['b', 'M16 10H50L43 21L50 32H16Z'],
            ['a', $s(31, 21, 6, 2.5)],
        ]],
        'constelacao' => ['Constelação', [
            ['l', 'M8 44L20 30L32 36L44 16L56 24M32 36L40 52'],
            ['a', $s(8, 44, 4, 1.6, 4) . $s(20, 30, 4.5, 1.8, 4) . $s(32, 36, 5, 2, 4) . $s(44, 16, 5.5, 2.2, 4) . $s(56, 24, 4, 1.6, 4) . $s(40, 52, 4, 1.6, 4)],
        ]],

        /* ---- Conteúdo ---- */
        'antena' => ['Antena', [
            ['l', 'M32 30V56M24 56H40M26 44H38'],
            ['a', $c(32, 26, 5)],
            ['l', 'M22 16A14 14 0 0 0 22 36M42 16A14 14 0 0 1 42 36M15 9A24 24 0 0 0 15 43M49 9A24 24 0 0 1 49 43'],
        ]],
        'satelite' => ['Satélite', [
            ['b', 'M26 26L38 26L38 38L26 38Z'],
            ['a', 'M6 28H20V36H6ZM44 28H58V36H44Z'],
            ['l', 'M20 32H26M38 32H44M32 26V18M28 14H36M32 38V46'],
            ['a', 'M26 46A6 6 0 0 0 38 46Z'],
        ]],
        'radiotelescopio' => ['Radiotelescópio', [
            ['b', 'M8 20C14 36 34 44 48 38Z'],
            ['l', 'M28 32L40 18M40 18V14M28 40L22 56M30 41L40 56M18 56H44'],
            ['a', $c(40, 13, 3)],
        ]],
        'pergaminho' => ['Pergaminho', [
            ['b', 'M16 12H46V48C46 53 50 54 52 54H22C18 54 16 51 16 48Z'],
            ['a', 'M10 12C10 8 14 8 16 8H44C40 8 40 16 44 16H16C14 16 10 16 10 12Z'],
            ['l', 'M22 26H40M22 33H40M22 40H34'],
        ]],
        'microscopio' => ['Microscópio', [
            ['b', 'M26 8H34V14H26ZM24 14H36L34 34H26Z'],
            ['l', 'M30 34V40M18 40C18 30 26 24 36 24M14 56H50M24 56C24 50 30 46 40 46'],
            ['a', 'M22 40H38V46H22Z'],
        ]],
        'observatorio' => ['Observatório', [
            ['b', 'M12 34A20 20 0 0 1 52 34Z'],
            ['a', 'M10 34H54V56H10Z'],
            ['l', 'M30 14L38 34M24 56V44H40V56'],
            ['b', $s(50, 10, 4, 1.6, 4)],
        ]],

        /* ---- Comunidade ---- */
        'balao' => ['Balão de fala', [
            ['b', 'M10 14H54V42H28L16 54V42H10Z'],
            ['a', cqPontos([[22, 28, 3], [32, 28, 3], [42, 28, 3]])],
        ]],
        'baloes' => ['Conversa', [
            ['a', 'M26 8H58V30H52V40L42 30H26Z'],
            ['b', 'M6 22H38V46H22L12 56V46H6Z'],
            ['l', 'M13 31H31M13 38H25'],
        ]],
        'megafone' => ['Megafone', [
            ['b', 'M10 26H20L46 12V52L20 38H10Z'],
            ['a', 'M18 38L24 54H30L26 39Z'],
            ['l', 'M52 24A10 10 0 0 1 52 40M56 18A18 18 0 0 1 56 46'],
        ]],
        'orbita' => ['Órbita', [
            ['l', $e(32, 32, 27, 12, -20)],
            ['b', $c(32, 32, 12)],
            ['a', $c(55, 24, 4.5)],
        ]],
        'sistema' => ['Sistema planetário', [
            ['a', $c(32, 32, 7)],
            ['l', $e(32, 32, 16, 8, 0) . $e(32, 32, 27, 14, 0)],
            ['b', $c(48, 32, 3.5) . $c(10, 26, 4) . $c(40, 45, 3)],
        ]],
        'gravidade' => ['Gravidade', [
            ['l', 'M4 20C20 20 24 44 32 44S44 20 60 20M4 32C18 32 26 50 32 50S46 32 60 32M14 12C22 24 26 40 32 44M50 12C42 24 38 40 32 44'],
            ['a', $c(32, 28, 8)],
        ]],
        'aglomerado' => ['Aglomerado', [
            ['a', $s(32, 30, 8, 3.2, 4)],
            ['b', $s(16, 18, 5, 2, 4) . $s(48, 16, 4.5, 1.8, 4) . $s(50, 42, 5.5, 2.2, 4) . $s(18, 46, 5, 2, 4) . $s(34, 54, 3.5, 1.4, 4) . $s(8, 32, 3, 1.2, 4) . $s(58, 28, 3, 1.2, 4)],
        ]],
        'galaxia' => ['Galáxia', [
            ['a', $c(32, 32, 5)],
            ['l', 'M32 27C40 22 50 28 48 38C46 46 36 48 30 44M32 37C24 42 14 36 16 26C18 18 28 16 34 20'],
            ['b', $e(32, 32, 28, 9, -20)],
        ]],

        /* ---- Reconhecimento ---- */
        'brilho' => ['Brilho', [
            ['b', $s(28, 34, 22, 5, 4)],
            ['a', $s(50, 14, 8, 2, 4) . $s(50, 50, 5, 1.4, 4)],
        ]],
        'estrela_cadente' => ['Estrela cadente', [
            ['l', 'M8 56L34 30M4 44L26 28M20 60L38 40'],
            ['b', $s(42, 22, 17, 7)],
            ['a', $s(42, 22, 6, 2.5)],
        ]],
        'supernova' => ['Supernova', [
            ['b', $s(32, 32, 29, 13, 12)],
            ['a', $s(32, 32, 14, 7, 8, -67.5)],
            ['b', $c(32, 32, 5)],
        ]],
        'quasar' => ['Quasar', [
            ['b', $e(32, 32, 24, 7, 0)],
            ['a', $c(32, 32, 7)],
            ['a', 'M30 25L32 2L34 25ZM30 39L32 62L34 39Z'],
        ]],

        /* ---- Experiência ---- */
        'raio' => ['Raio de energia', [
            ['b', 'M36 4L12 36H28L24 60L52 24H36Z'],
            ['a', 'M36 4L30 26H40L36 4Z'],
        ]],
        'fusao' => ['Fusão nuclear', [
            ['b', $c(23, 32, 12)],
            ['a', $c(41, 32, 12)],
            ['l', cqRaios(32, 32, 20, 28, 8, 22.5)],
        ]],
        'sol' => ['Sol', [
            ['b', $c(32, 32, 15)],
            ['a', $c(32, 32, 8)],
            ['l', cqRaios(32, 32, 20, 29, 12)],
        ]],
        'buraco_negro' => ['Buraco negro', [
            ['a', $e(32, 32, 28, 9, -12)],
            ['b', $c(32, 32, 12)],
            ['l', $c(32, 32, 16)],
        ]],

        /* ---- Extras para novas conquistas ---- */
        'foguete' => ['Foguete', [
            ['b', 'M32 4C42 12 44 26 42 42H22C20 26 22 12 32 4Z'],
            ['a', $c(32, 22, 5) . 'M22 34L12 46L22 44ZM42 34L52 46L42 44Z'],
            ['a', 'M26 44H38L32 60Z'],
        ]],
        'cometa' => ['Cometa', [
            ['a', 'M44 12L8 44L18 46L16 56L50 22Z'],
            ['b', $c(46, 18, 11)],
        ]],
        'lua' => ['Lua', [
            ['b', 'M40 6A26 26 0 1 0 58 42A20 20 0 1 1 40 6Z'],
            ['a', $c(26, 26, 3) . $c(22, 42, 4) . $c(36, 48, 2.5)],
        ]],
        'planeta_aneis' => ['Planeta com anéis', [
            ['b', $c(32, 32, 15)],
            ['a', $e(32, 32, 29, 7, -18)],
            ['b', 'M18.3 26.6A15 15 0 0 1 45.7 26.6L42 28A11 11 0 0 0 22 28Z'],
        ]],
        'trofeu' => ['Troféu', [
            ['b', 'M18 8H46V24C46 34 40 40 32 40S18 34 18 24Z'],
            ['l', 'M18 14H8C8 24 12 28 18 28M46 14H56C56 24 52 28 46 28'],
            ['a', 'M28 40H36V48H28ZM20 50H44V58H20Z'],
            ['a', $s(32, 22, 7, 3)],
        ]],

        /* ---- Missões ---- */
        'bussola' => ['Bússola', [
            ['l', $c(32, 34, 25) . 'M32 9V4M26 4H38'],
            ['b', 'M32 14L39 34L32 54L25 34Z'],
            ['a', 'M32 14L39 34H25Z'],
            ['l', 'M12 34H17M47 34H52'],
        ]],
        'nave' => ['Nave espacial', [
            ['b', 'M32 6C38 14 40 24 40 34L58 48V54L40 48L38 54H26L24 48L6 54V48L24 34C24 24 26 14 32 6Z'],
            ['a', 'M32 16C35 20 36 25 36 30H28C28 25 29 20 32 16ZM28 56H36L32 62Z'],
        ]],
        'mapa_estelar' => ['Mapa estelar', [
            ['b', 'M6 14L22 8L42 14L58 8V50L42 56L22 50L6 56Z'],
            ['l', 'M14 42L26 28L36 34L48 18'],
            ['a', $s(14, 42, 4.5, 1.8, 4) . $s(26, 28, 4, 1.6, 4) . $s(36, 34, 4, 1.6, 4) . $s(48, 18, 6, 2.4, 5)],
        ]],
        'radar' => ['Radar', [
            ['l', $c(32, 32, 27) . $c(32, 32, 17)],
            ['b', 'M32 32L32 5A27 27 0 0 1 55.4 18.5Z'],
            ['a', cqPontos([[32, 32, 4], [44, 42, 3], [18, 24, 2.5]])],
        ]],
        'calendario_lunar' => ['Calendário lunar', [
            ['b', 'M8 14H56V56H8Z'],
            ['a', 'M8 14H56V24H8ZM35 30A10 10 0 1 0 42 46A8 8 0 1 1 35 30Z'],
            ['l', 'M20 8V18M44 8V18'],
        ]],
        'astronauta' => ['Astronauta', [
            ['b', $c(32, 24, 18) . 'M12 58C12 47 20 41 32 41S52 47 52 58Z'],
            ['a', 'M20 24C20 17 25 14 32 14S44 17 44 24S39 33 32 33S20 31 20 24ZM26 48H38V54H26Z'],
            ['l', 'M25 22C26 19 28 18 31 18'],
        ]],
    ];
    return $icones;
}

/** Chaves válidas da biblioteca. */
function conquistaIconesChaves(): array
{
    return array_keys(conquistaIconesDefinicoes());
}

function conquistaIconeExiste(string $chave): bool
{
    return isset(conquistaIconesDefinicoes()[$chave]);
}

/**
 * SVG do ícone (somente paths). Chave desconhecida => ícone padrão (estrela).
 * O rótulo acessível é passado por quem chama (ex.: nome da conquista); vazio = decorativo.
 */
function conquistaIconeSvg(string $chave, string $rotulo = ''): string
{
    $defs = conquistaIconesDefinicoes();
    $icone = $defs[$chave] ?? $defs['estrela'];
    $classes = ['b' => 'cq-base', 'a' => 'cq-destaque', 'l' => 'cq-linha'];
    $html = '';
    foreach ($icone[1] as [$camada, $d]) {
        $html .= '<path class="' . $classes[$camada] . '" d="' . htmlspecialchars($d, ENT_QUOTES, 'UTF-8') . '"/>';
    }
    $acessivel = $rotulo !== ''
        ? ' role="img" aria-label="' . htmlspecialchars($rotulo, ENT_QUOTES, 'UTF-8') . '"'
        : ' aria-hidden="true" focusable="false"';
    return '<svg class="cq-icone" viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg"' . $acessivel . '>' . $html . '</svg>';
}

/** Biblioteca para o seletor do painel: [{chave, rotulo, svg}]. */
function conquistaIconesLista(): array
{
    $lista = [];
    foreach (conquistaIconesDefinicoes() as $chave => [$rotulo]) {
        $lista[] = ['chave' => $chave, 'rotulo' => $rotulo, 'svg' => conquistaIconeSvg($chave)];
    }
    return $lista;
}
