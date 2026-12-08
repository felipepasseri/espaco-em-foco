<?php
/**
 * Aba "Missões" do painel ADM (incluída por home-adm.php). Só a estrutura: os dados vêm de
 * api/api-missoes-admin.php, carregados por scripts/missoes-admin.js quando a aba é aberta.
 */
if (!function_exists('admIcone')) {
    http_response_code(404);
    exit;
}
?>
<section id="tab-missoes" class="adm-tab-content">
    <div class="adm-section-header">
        <div>
            <h2 class="adm-section-title">Missões</h2>
            <p class="adm-section-subtitle">As missões são geradas sozinhas a partir dos modelos ativos: as diárias à meia-noite e as semanais na segunda-feira (horário de Brasília).</p>
        </div>
        <div class="cq-adm-acoes">
            <button type="button" class="btn-adm-primary" id="ms-adm-novo-modelo"><?= admIcone('mais') ?> Novo modelo</button>
            <button type="button" class="btn-adm-primary" id="ms-adm-nova-especial" hidden><?= admIcone('mais') ?> Nova missão especial</button>
        </div>
    </div>

    <div class="adm-filter-pills ms-adm-abas" role="tablist" aria-label="Seções de missões">
        <button type="button" class="filter-pill active" role="tab" aria-selected="true" data-ms-secao="modelos">Modelos</button>
        <button type="button" class="filter-pill" role="tab" aria-selected="false" data-ms-secao="geradas">Missões geradas</button>
        <button type="button" class="filter-pill" role="tab" aria-selected="false" data-ms-secao="especiais">Especiais</button>
        <button type="button" class="filter-pill" role="tab" aria-selected="false" data-ms-secao="config">Configurações</button>
    </div>

    <p id="ms-adm-mensagem" class="cq-adm-mensagem" role="status" hidden></p>

    <!-- Modelos -->
    <div data-ms-conteudo="modelos">
        <div class="cq-adm-filtros glass-card">
            <label class="cq-adm-campo">
                <span class="detail-label">Periodicidade</span>
                <select id="ms-adm-filtro-periodicidade" class="adm-input"></select>
            </label>
            <label class="cq-adm-campo">
                <span class="detail-label">Categoria</span>
                <select id="ms-adm-filtro-categoria" class="adm-input"></select>
            </label>
            <label class="cq-adm-campo">
                <span class="detail-label">Dificuldade</span>
                <select id="ms-adm-filtro-dificuldade" class="adm-input"></select>
            </label>
            <label class="cq-adm-campo">
                <span class="detail-label">Situação</span>
                <select id="ms-adm-filtro-situacao" class="adm-input">
                    <option value="">Todas</option>
                    <option value="ativos">Ativos</option>
                    <option value="inativos">Inativos</option>
                </select>
            </label>
            <label class="cq-adm-campo">
                <span class="detail-label">Buscar</span>
                <input type="search" id="ms-adm-busca" class="adm-input" placeholder="Nome do modelo" maxlength="80" />
            </label>
        </div>
        <div id="ms-adm-modelos" class="cq-adm-grade" aria-live="polite"><p class="adm-meta-suave">Carregando modelos...</p></div>
    </div>

    <!-- Missões geradas -->
    <div data-ms-conteudo="geradas" hidden>
        <div class="adm-filter-pills ms-adm-abas" aria-label="Periodicidade">
            <button type="button" class="filter-pill active" data-ms-geradas="diaria">Diárias</button>
            <button type="button" class="filter-pill" data-ms-geradas="semanal">Semanais</button>
        </div>
        <div id="ms-adm-geradas" aria-live="polite"></div>
        <button type="button" class="btn-adm-outline" id="ms-adm-mais" hidden>Ver períodos anteriores</button>
    </div>

    <!-- Especiais -->
    <div data-ms-conteudo="especiais" hidden>
        <p class="adm-section-subtitle ms-adm-nota">Missões com datas próprias, para eventos e campanhas. Elas não entram na geração automática nem contam para os bônus.</p>
        <div id="ms-adm-especiais" class="cq-adm-grade" aria-live="polite"></div>
    </div>

    <!-- Configurações -->
    <div data-ms-conteudo="config" hidden>
        <form id="ms-adm-config" class="ms-adm-config" novalidate>
            <div id="ms-adm-config-campos" class="ms-adm-config-grade"></div>
            <label class="cq-adm-check">
                <input type="checkbox" id="ms-adm-config-especiais" />
                <span>Missões especiais ativadas</span>
            </label>
            <p class="adm-meta-suave">As missões do dia e da semana atuais não mudam: as novas configurações valem a partir do próximo período.</p>
            <p id="ms-adm-config-erro" class="cq-adm-erro" role="alert" hidden></p>
            <div><button type="submit" class="btn-adm-primary" id="ms-adm-config-salvar">Salvar configurações</button></div>
        </form>
    </div>
</section>

<!-- =======================================================
     MODAL: MODELO OU MISSÃO ESPECIAL
======================================================= -->
<div id="modalMissao" class="modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="ms-form-titulo">
    <div class="modal-content glass-card adm-modal-box adm-modal-largo cq-adm-modal">
        <div class="modal-header adm-modal-header">
            <div>
                <h3 id="ms-form-titulo">Novo modelo</h3>
                <span class="adm-modal-subtitle" id="ms-form-subtitulo"></span>
            </div>
            <button type="button" class="close-btn" aria-label="Fechar">&times;</button>
        </div>

        <form id="ms-form" class="modal-body adm-modal-body" novalidate>
            <div class="cq-adm-form-grade">
                <div class="adm-form-group">
                    <label for="ms-form-nome" class="detail-label">Nome</label>
                    <input type="text" id="ms-form-nome" class="adm-input" maxlength="80" />
                </div>
                <div class="adm-form-group" data-ms-so="modelo">
                    <label for="ms-form-periodicidade" class="detail-label">Periodicidade</label>
                    <select id="ms-form-periodicidade" class="adm-input"></select>
                </div>
                <div class="adm-form-group cq-adm-col-inteira">
                    <label for="ms-form-descricao" class="detail-label">Descrição</label>
                    <textarea id="ms-form-descricao" class="adm-textarea" rows="2" maxlength="255"></textarea>
                    <span class="adm-meta-suave" data-ms-so="modelo">Use {quantidade} para o valor sorteado, {topico} para o tópico e {pergunta|perguntas} para singular e plural.</span>
                </div>
                <div class="adm-form-group">
                    <label for="ms-form-objetivo-tipo" class="detail-label">Tipo de objetivo</label>
                    <select id="ms-form-objetivo-tipo" class="adm-input"></select>
                    <span class="adm-meta-suave" id="ms-form-objetivo-ajuda"></span>
                </div>
                <div class="adm-form-group" data-ms-so="modelo">
                    <label for="ms-form-objetivos" class="detail-label">Valores possíveis do objetivo</label>
                    <input type="text" id="ms-form-objetivos" class="adm-input" placeholder="3, 5, 8" maxlength="100" inputmode="numeric" />
                </div>
                <div class="adm-form-group" data-ms-so="especial">
                    <label for="ms-form-objetivo" class="detail-label">Objetivo (quantidade)</label>
                    <input type="number" id="ms-form-objetivo" class="adm-input" min="1" max="1000" step="1" />
                </div>
                <div class="adm-form-group">
                    <label for="ms-form-categoria" class="detail-label">Categoria</label>
                    <select id="ms-form-categoria" class="adm-input"></select>
                </div>
                <div class="adm-form-group">
                    <label for="ms-form-dificuldade" class="detail-label">Dificuldade</label>
                    <select id="ms-form-dificuldade" class="adm-input"></select>
                </div>
                <div class="adm-form-group" data-ms-so="modelo">
                    <label for="ms-form-xp-base" class="detail-label">XP base</label>
                    <input type="number" id="ms-form-xp-base" class="adm-input" min="0" max="2000" step="1" />
                </div>
                <div class="adm-form-group" data-ms-so="modelo">
                    <label for="ms-form-xp-unidade" class="detail-label">XP por unidade do objetivo</label>
                    <input type="number" id="ms-form-xp-unidade" class="adm-input" min="0" max="2000" step="1" />
                    <span class="adm-meta-suave">A recompensa é XP base + XP por unidade × objetivo, dentro dos limites da dificuldade.</span>
                </div>
                <div class="adm-form-group" data-ms-so="modelo">
                    <label for="ms-form-intervalo" class="detail-label">Períodos até poder repetir</label>
                    <input type="number" id="ms-form-intervalo" class="adm-input" min="0" max="10" step="1" />
                </div>
                <div class="adm-form-group" data-ms-so="especial">
                    <label for="ms-form-xp" class="detail-label">Recompensa (XP)</label>
                    <input type="number" id="ms-form-xp" class="adm-input" min="1" max="2000" step="1" />
                </div>
                <div class="adm-form-group" data-ms-so="especial" id="ms-form-grupo-topico">
                    <label for="ms-form-topico" class="detail-label">Tópico (opcional)</label>
                    <select id="ms-form-topico" class="adm-input"></select>
                </div>
                <div class="adm-form-group" data-ms-so="especial">
                    <label for="ms-form-inicio" class="detail-label">Início (horário de Brasília)</label>
                    <input type="datetime-local" id="ms-form-inicio" class="adm-input" />
                </div>
                <div class="adm-form-group" data-ms-so="especial">
                    <label for="ms-form-fim" class="detail-label">Encerramento (horário de Brasília)</label>
                    <input type="datetime-local" id="ms-form-fim" class="adm-input" />
                </div>
                <div class="adm-form-group cq-adm-col-inteira" data-ms-so="modelo" id="ms-form-grupo-sortear">
                    <label class="cq-adm-check">
                        <input type="checkbox" id="ms-form-sortear" />
                        <span>Sortear um tópico do site para cada missão</span>
                    </label>
                </div>
                <div class="adm-form-group cq-adm-col-inteira">
                    <label class="cq-adm-check">
                        <input type="checkbox" id="ms-form-ativo" checked />
                        <span id="ms-form-ativo-rotulo">Ativo</span>
                    </label>
                </div>
                <div class="adm-form-group cq-adm-col-inteira">
                    <span class="detail-label" id="ms-form-icones-rotulo">Ícone</span>
                    <input type="search" id="ms-form-icones-busca" class="adm-input" placeholder="Filtrar ícones" maxlength="40" aria-label="Filtrar ícones" />
                    <div id="ms-form-icones" class="cq-adm-icones" role="radiogroup" aria-labelledby="ms-form-icones-rotulo"></div>
                </div>
                <div class="adm-form-group cq-adm-col-inteira" data-ms-so="modelo">
                    <span class="detail-label">Exemplos de missões deste modelo</span>
                    <ul id="ms-form-exemplos" class="ms-adm-exemplos" aria-live="polite"></ul>
                </div>
            </div>
            <p id="ms-form-erro" class="cq-adm-erro" role="alert" hidden></p>
        </form>

        <div class="adm-modal-footer">
            <button type="button" class="btn-adm-ghost" id="ms-form-cancelar">Cancelar</button>
            <button type="button" class="btn-adm-primary" id="ms-form-salvar">Salvar</button>
        </div>
    </div>
</div>
