<?php
/**
 * Ícones do Painel Administrativo (SVG com <path>, sem emojis).
 *
 * Os ícones são declarados uma única vez como <symbol> em um sprite inline e
 * referenciados com <use href="#ic-nome">. Assim o PHP e o JavaScript
 * (home-adm.js) usam exatamente o mesmo desenho, sem duplicar os paths.
 */

const ADM_ICONES = [
    'escudo'     => 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z',
    'bandeira'   => 'M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z M4 22v-7',
    'proibido'   => 'M12 2a10 10 0 1 0 0 20a10 10 0 1 0 0-20z M4.9 4.9l14.2 14.2',
    'documento'  => 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z M14 2v6h6 M16 13H8 M16 17H8 M10 9H8',
    'livro'      => 'M4 19.5A2.5 2.5 0 0 1 6.5 17H20 M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z',
    'planeta'    => 'M12 8a4 4 0 1 0 0 8a4 4 0 1 0 0-8z M2 12c0 1.7 4.5 3 10 3s10-1.3 10-3-4.5-3-10-3S2 10.3 2 12z',
    'olho'       => 'M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z M12 9a3 3 0 1 0 0 6a3 3 0 1 0 0-6z',
    'check'      => 'M20 6L9 17l-5-5',
    'x'          => 'M18 6L6 18 M6 6l12 12',
    'lupa'       => 'M11 4a7 7 0 1 0 0 14a7 7 0 1 0 0-14z M21 21l-4.35-4.35',
    'lista'      => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2 M9 3h6v4H9z M9 12h6 M9 16h6',
    'cadeado'    => 'M5 11h14v10H5z M7 11V7a5 5 0 0 1 9.9-1',
    'relogio'    => 'M12 2a10 10 0 1 0 0 20a10 10 0 1 0 0-20z M12 6v6l4 2',
    'email'      => 'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z M22 6l-10 7L2 6',
    'balanca'    => 'M12 3v18 M7 21h10 M5 7h14 M5 7l-3 7a3 3 0 0 0 6 0z M19 7l-3 7a3 3 0 0 0 6 0z',
    'lapis'      => 'M12 20h9 M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z',
    'lixeira'    => 'M3 6h18 M8 6V4h8v2 M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6 M10 11v6 M14 11v6',
    'externo'    => 'M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6 M15 3h6v6 M10 14L21 3',
    'usuario'    => 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2 M12 3a4 4 0 1 0 0 8a4 4 0 1 0 0-8z',
    'calendario' => 'M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z M16 2v4 M8 2v4 M3 10h18',
    'imagem'     => 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z M8.5 7a1.5 1.5 0 1 0 0 3a1.5 1.5 0 1 0 0-3z M21 15l-5-5L5 21',
    'video'      => 'M3 6a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z M17 10l4-3v10l-4-3',
    'pergunta'   => 'M12 2a10 10 0 1 0 0 20a10 10 0 1 0 0-20z M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3 M12 17h.01',
    'brilho'     => 'M12 2l2.4 7.6L22 12l-7.6 2.4L12 22l-2.4-7.6L2 12l7.6-2.4z',
    'alerta'     => 'M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z M12 9v4 M12 17h.01',
    'mais'       => 'M12 5v14 M5 12h14',
    'concluido'  => 'M22 11.1V12a10 10 0 1 1-5.9-9.1 M22 4L12 14l-3-3',
    'estrela'    => 'M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z',
    'seta-esq'   => 'M19 12H5 M12 19l-7-7 7-7',
    'ia'         => 'M9 3v2 M15 3v2 M9 19v2 M15 19v2 M3 9h2 M3 15h2 M19 9h2 M19 15h2 M7 5h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z M9 9h6v6H9z',
    'recarregar' => 'M21 12a9 9 0 1 1-2.6-6.4 M21 3v6h-6',
    'grafico'    => 'M3 3v18h18 M7 15l4-4 3 3 6-6',
    'foguete'    => 'M12 2c3.5 2.5 5 6 5 10v3H7v-3c0-4 1.5-7.500 5-10z M12 8.500a1.500 1.500 0 1 0 0 3a1.500 1.500 0 1 0 0-3z M7 12l-3 4v3l3-2 M17 12l3 4v3l-3-2 M10 18l2 4 2-4',
    'trofeu'     => 'M8 21h8 M12 17v4 M7 4h10v5a5 5 0 0 1-10 0z M7 6H4a3 3 0 0 0 3 4 M17 6h3a3 3 0 0 1-3 4',
];

/** Sprite com todos os ícones; deve ser impresso uma vez, logo após <body>. */
function renderizarSpriteIconesAdm(): string
{
    $symbols = '';
    foreach (ADM_ICONES as $nome => $path) {
        $symbols .= '<symbol id="ic-' . $nome . '" viewBox="0 0 24 24"><path d="' . $path . '"/></symbol>';
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">' . $symbols . '</svg>';
}

/** Referência a um ícone do sprite. */
function admIcone(string $nome, string $classeExtra = ''): string
{
    $nome = isset(ADM_ICONES[$nome]) ? $nome : 'alerta';
    $classe = trim('adm-ic ' . $classeExtra);
    return '<svg class="' . htmlspecialchars($classe) . '" aria-hidden="true" focusable="false"><use href="#ic-' . $nome . '"></use></svg>';
}
