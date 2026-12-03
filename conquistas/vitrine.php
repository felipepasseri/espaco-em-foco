<?php
/**
 * Vitrine de conquistas (prévia das mais recentes + botão "Ver todas"), renderizada no servidor.
 * Usada no home-user (próprio usuário) e no perfil público. O modal completo é montado por
 * scripts/conquistas.js a partir de api/api-conquistas.php.
 */
require_once __DIR__ . '/servico.php';

/**
 * @param array  $catalogo   resultado de ServicoConquistas::catalogoDoUsuario()
 * @param string $nomeUsuario nome público do dono das conquistas (para o modal)
 * @param bool   $proprio     true no home-user (textos na 2ª pessoa e progresso no modal)
 */
function conquistasVitrineHtml(array $catalogo, string $nomeUsuario, bool $proprio, int $limite = 6): string
{
    $esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $desbloqueadas = array_values(array_filter($catalogo['conquistas'], static fn($c) => $c['desbloqueada']));
    $recentes = array_slice($desbloqueadas, 0, $limite);

    $html = '<section class="cq-vitrine glass-card" aria-labelledby="cq-vitrine-titulo">'
        . '<div class="cq-vitrine-cabecalho">'
        . '<div><h2 id="cq-vitrine-titulo" class="section-title cq-vitrine-titulo">Conquistas</h2>'
        . '<span class="cq-vitrine-contagem">' . (int) $catalogo['desbloqueadas'] . ' de ' . (int) $catalogo['total'] . ' desbloqueadas</span></div>'
        . '<button type="button" class="button cq-btn-ver-todas" data-conquistas-abrir'
        . ($proprio ? '' : ' data-usuario="' . $esc($nomeUsuario) . '"') . '>Ver todas</button>'
        . '</div>';

    if (!$recentes) {
        $html .= '<p class="cq-vitrine-vazia">' . ($proprio
                ? 'Você ainda não desbloqueou conquistas. Responda um quiz ou participe da comunidade para começar!'
                : 'Este explorador ainda não desbloqueou conquistas.') . '</p>';
    } else {
        $html .= '<ul class="cq-vitrine-lista">';
        foreach ($recentes as $c) {
            $html .= '<li class="cq-medalha cq-cat-' . $esc($c['categoria']) . '" tabindex="0" data-conquistas-abrir'
                . ($proprio ? '' : ' data-usuario="' . $esc($nomeUsuario) . '"')
                . ' title="' . $esc($c['nome'] . ' — ' . $c['descricao']) . '">'
                . '<span class="cq-medalha-icone">' . $c['icone_svg'] . '</span>'
                . '<span class="cq-medalha-nome">' . $esc($c['nome']) . '</span>'
                . '<span class="cq-medalha-data">' . $esc($c['data_desbloqueio']) . '</span>'
                . '</li>';
        }
        $html .= '</ul>';
    }
    return $html . '</section>';
}
