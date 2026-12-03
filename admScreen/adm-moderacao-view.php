<?php
/**
 * Componentes de apresentação da pré-moderação no painel ADM (posts e artigos).
 * Somente formatação: as regras estão em moderacao/regras.php e no ServicoModeracao.
 * Todo texto vindo do banco/IA é escapado.
 */

require_once __DIR__ . '/../moderacao/politica.php';
require_once __DIR__ . '/../moderacao/regras.php';
require_once __DIR__ . '/adm-icones.php';

const ADM_FILTROS_MODERACAO = [
    'aguardando' => 'Aguardando IA',
    'sem_violacao' => 'Sem violações',
    'suspeito' => 'Suspeitos',
    'recusado_ia' => 'Recusados pela IA',
    'erro' => 'Falha na análise',
    'aprovado' => 'Aprovados',
    'recusado_adm' => 'Recusados pela ADM',
];

/**
 * Situações que NÃO aparecem em "Todos": conteúdos sinalizados pela IA ainda sem decisão
 * administrativa ficam só nas próprias categorias ("Suspeitos" e "Recusados pela IA").
 * Depois que um administrador decide, o status muda e o item passa a aparecer em "Todos".
 */
const ADM_FILTROS_FORA_DE_TODOS = ['suspeito', 'recusado_ia'];

/** O conteúdo aparece na categoria "Todos"? */
function admModeracaoVisivelEmTodos(array $l): bool
{
    return !in_array($l['mod_filtro'] ?? '', ADM_FILTROS_FORA_DE_TODOS, true);
}

const ADM_ROTULOS_DECISAO_IA = ['REJECT' => 'Recusar', 'FLAG_FOR_REVIEW' => 'Suspeito — revisar', 'NO_VIOLATION_FOUND' => 'Sem violações'];
const ADM_ROTULOS_NIVEL = ['NONE' => 'Nenhuma', 'LOW' => 'Baixa', 'MEDIUM' => 'Média', 'HIGH' => 'Alta', 'CRITICAL' => 'Crítica'];
const ADM_ROTULOS_FONTE = ['TEXT' => 'Texto', 'IMAGE' => 'Imagem', 'TEXT_IMAGE_COMBINATION' => 'Texto + imagem', 'QUIZ' => 'Quiz'];

function admModEsc($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function admModData(?string $data): ?string
{
    if (empty($data)) {
        return null;
    }
    $ts = strtotime($data);
    return $ts ? date('d/m/Y \à\s H:i', $ts) : null;
}

/** Pílulas de filtro com contagem por situação de moderação. */
function admPillsModeracao(string $grupo, array $itens): string
{
    $contagem = array_count_values(array_column($itens, 'mod_filtro'));
    $totalTodos = count(array_filter($itens, 'admModeracaoVisivelEmTodos'));
    $html = '<div class="adm-filter-pills" data-filter-group="' . admModEsc($grupo) . '" data-excluir-todos="' . admModEsc(implode(',', ADM_FILTROS_FORA_DE_TODOS)) . '">'
        . '<button class="filter-pill active" data-filter="all">Todos (' . $totalTodos . ')</button>';
    foreach (ADM_FILTROS_MODERACAO as $chave => $rotulo) {
        $n = $contagem[$chave] ?? 0;
        $html .= '<button class="filter-pill' . ($n === 0 ? ' is-vazio' : '') . '" data-filter="' . $chave . '">'
            . admModEsc($rotulo) . ' (' . $n . ')</button>';
    }
    return $html . '</div>';
}

/** Selo de status de moderação para o cabeçalho do card. */
function admBadgeModeracao(array $l): string
{
    $rotulo = ADM_FILTROS_MODERACAO[$l['mod_filtro']] ?? moderacaoRotuloStatusAdm($l['mod_status']);
    return '<span class="adm-status-badge status-mod status-mod-' . admModEsc($l['mod_filtro']) . '">' . admModEsc($rotulo) . '</span>';
}

/** Bloco com o parecer da IA e a decisão humana. */
function admBlocoModeracao(array $l): string
{
    $html = '<div class="adm-ia-bloco adm-ia-' . admModEsc($l['mod_filtro']) . '">';
    $html .= '<div class="adm-ia-topo"><span class="adm-ia-titulo">' . admIcone('ia') . ' Pré-moderação por IA</span>';
    if (!empty($l['ia_data'])) {
        $html .= '<span class="adm-ia-data">' . admModEsc(admModData($l['ia_data'])) . '</span>';
    }
    $html .= '</div>';

    $temParecer = in_array($l['ia_resultado'] ?? null, ['CONCLUIDA', 'RECUSA_MODELO'], true);

    if ($l['mod_status'] === 'AGUARDANDO_IA') {
        $html .= '<p class="adm-ia-info">' . admIcone('relogio') . ' Aguardando a análise automática.</p>';
    } elseif ($l['mod_status'] === 'ERRO_ANALISE') {
        $html .= '<p class="adm-ia-info adm-ia-falha">' . admIcone('alerta') . ' ' . admModEsc(moderacaoMensagemErroAdm($l['mod_erro']) ?: 'Falha na análise automática.') . '</p>';
        $tent = (int) $l['mod_tentativas'];
        $info = $tent >= 255 ? 'Sem novas tentativas automáticas.' : "Tentativas: {$tent}.";
        if (!empty($l['mod_proxima']) && $tent < 255) {
            $info .= ' Próxima: ' . admModData($l['mod_proxima']) . '.';
        }
        $html .= '<span class="adm-ia-sub">' . admModEsc($info) . ' O conteúdo continua sem publicação até a decisão de um administrador.</span>';
    } elseif (!$temParecer) {
        $html .= '<p class="adm-ia-info">' . admIcone('ia') . ' Sem parecer da IA (conteúdo anterior à pré-moderação).</p>';
    }

    if ($temParecer) {
        if ($l['ia_resultado'] === 'RECUSA_MODELO') {
            $html .= '<p class="adm-ia-info adm-ia-falha">' . admIcone('alerta') . ' O modelo se recusou a analisar este conteúdo — revisão humana necessária.</p>';
        } else {
            $html .= '<div class="adm-ia-metricas">'
                . '<span><em>Decisão</em><strong>' . admModEsc(ADM_ROTULOS_DECISAO_IA[$l['ia_decisao']] ?? $l['ia_decisao']) . '</strong></span>'
                . '<span><em>Confiança</em><strong>' . admModEsc(ADM_ROTULOS_NIVEL[$l['ia_confianca']] ?? '—') . '</strong></span>'
                . '<span><em>Gravidade</em><strong>' . admModEsc(ADM_ROTULOS_NIVEL[$l['ia_severidade']] ?? '—') . '</strong></span>'
                . '</div>';

            if (!empty($l['ia_motivo_ajuste'])) {
                $html .= '<p class="adm-ia-ajuste">' . admIcone('alerta') . ' IA sugeriu "' . admModEsc(ADM_ROTULOS_DECISAO_IA[$l['ia_decisao_modelo']] ?? $l['ia_decisao_modelo'])
                    . '". ' . admModEsc($l['ia_motivo_ajuste']) . '</p>';
            }
            if ($l['ia_categorias']) {
                $html .= '<div class="adm-chips">';
                foreach ($l['ia_categorias'] as $c) {
                    $html .= '<span class="adm-chip adm-chip-violacao">' . admModEsc(moderacaoRotuloCategoria($c)) . '</span>';
                }
                $html .= '</div>';
            }
            if (!empty($l['ia_resumo'])) {
                $html .= '<p class="adm-ia-resumo adm-texto-quebravel">' . admModEsc($l['ia_resumo']) . '</p>';
            }
            if ($l['ia_violacoes']) {
                $html .= '<details class="adm-ia-detalhes"><summary>Elementos sinalizados (' . count($l['ia_violacoes']) . ')</summary><ul>';
                foreach ($l['ia_violacoes'] as $v) {
                    $html .= '<li><span class="adm-ia-ref">' . admModEsc(ADM_ROTULOS_FONTE[$v['source']] ?? $v['source']) . ' · ' . admModEsc($v['reference'])
                        . '</span><strong>' . admModEsc(moderacaoRotuloCategoria($v['category'])) . '</strong> '
                        . '<span class="adm-texto-quebravel">' . admModEsc($v['reason']) . '</span></li>';
                }
                $html .= '</ul></details>';
            }
        }
        $html .= '<span class="adm-ia-sub">Modelo ' . admModEsc($l['ia_modelo']) . ' · prompt ' . admModEsc($l['ia_versao']) . '</span>';
    }

    if (!empty($l['adm_decisao'])) {
        $aprovado = $l['adm_decisao'] === 'APROVADO';
        $html .= '<div class="adm-ia-adm ' . ($aprovado ? 'is-aprovado' : 'is-recusado') . '">'
            . '<strong>' . admIcone($aprovado ? 'check' : 'x') . ' ' . ($aprovado ? 'Aprovado' : 'Recusado') . ' pela administração</strong>'
            . (!empty($l['adm_reverteu']) ? ' <span class="adm-ia-revertido">reverteu a IA</span>' : '')
            . '<span class="adm-ia-sub">' . admModEsc($l['adm_email']) . ' · ' . admModEsc(admModData($l['adm_data'])) . '</span>'
            . (!empty($l['adm_justificativa']) ? '<p class="adm-texto-quebravel">"' . admModEsc($l['adm_justificativa']) . '"</p>' : '')
            . '</div>';
    }

    return $html . '</div>';
}

/** Botões de ação conforme o status de moderação. */
function admAcoesModeracao(array $l, string $tipo, int $id, string $titulo): string
{
    $html = '';
    $status = $l['mod_status'];
    $dados = ' data-tipo="' . $tipo . '" data-id="' . $id . '" data-status="' . admModEsc($status) . '" data-titulo="' . admModEsc($titulo) . '"';

    if (in_array($status, MODERACAO_STATUS_DECIDIVEIS, true)) {
        $revertendo = $status === 'REPROVADO_IA';
        $html .= '<button type="button" class="btn-adm-success btn-decisao-moderacao" data-acao="aprovar"' . $dados . '>'
            . admIcone('check') . ($revertendo ? ' Reverter e aprovar' : ' Aprovar') . '</button>';
        $html .= '<button type="button" class="btn-adm-danger btn-decisao-moderacao" data-acao="reprovar"' . $dados . '>'
            . admIcone('x') . ($revertendo ? ' Confirmar recusa' : ' Reprovar') . '</button>';
    }
    if (in_array($status, ['ERRO_ANALISE', 'AGUARDANDO_IA'], true)) {
        $html .= '<button type="button" class="btn-adm-ghost btn-reanalisar-moderacao"' . $dados . '>' . admIcone('recarregar') . ' Reanalisar com IA</button>';
    }
    return $html;
}
