/**
 * Modal "Conquistas" (home do usuário e perfis).
 *
 * Abre com qualquer elemento [data-conquistas-abrir] (opcional data-usuario="<nome>"; sem ele,
 * mostra as do próprio usuário com progresso). Dados de api/api-conquistas.php.
 * Textos (nome, descrição...) entram sempre via textContent; o único HTML inserido é o SVG
 * do ícone, gerado pelo servidor a partir da biblioteca fixa (conquistas/icones.php).
 */
(function () {
    'use strict';

    const API = () => `${window.URL_BASE || ''}/api/api-conquistas.php`;
    const SITUACOES = [['todas', 'Todas'], ['desbloqueadas', 'Desbloqueadas'], ['bloqueadas', 'Bloqueadas']];

    let modal = null;
    let ultimoFoco = null;
    const estado = { dados: null, usuario: '', categoria: 'todas', situacao: 'todas', selecionada: null };

    function el(tag, classe, texto) {
        const e = document.createElement(tag);
        if (classe) e.className = classe;
        if (texto !== undefined && texto !== null) e.textContent = texto;
        return e;
    }

    function criarModal() {
        modal = el('div', 'modal-overlay hidden cq-modal');
        modal.id = 'conquistas-modal';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', 'cq-modal-titulo');
        modal.innerHTML = `
            <div class="modal-content glass-card cq-modal-conteudo">
                <div class="modal-header cq-modal-cabecalho">
                    <div>
                        <h3 id="cq-modal-titulo">Conquistas</h3>
                        <span class="cq-modal-subtitulo"></span>
                    </div>
                    <button type="button" class="close-btn cq-fechar" aria-label="Fechar">&times;</button>
                </div>
                <div class="cq-resumo">
                    <div class="cq-resumo-barra" role="progressbar" aria-valuemin="0" aria-valuemax="100"><div class="cq-resumo-fill"></div></div>
                    <span class="cq-resumo-texto"></span>
                </div>
                <div class="cq-filtros">
                    <div class="cq-chips cq-filtro-situacao" role="group" aria-label="Filtrar por situação"></div>
                    <div class="cq-chips cq-filtro-categoria" role="group" aria-label="Filtrar por categoria"></div>
                </div>
                <div class="modal-body cq-modal-corpo">
                    <p class="cq-carregando">Carregando conquistas...</p>
                    <ul class="cq-grade"></ul>
                    <p class="cq-vazio" hidden>Nenhuma conquista nesta combinação de filtros.</p>
                </div>
                <div class="cq-detalhe" aria-live="polite" hidden></div>
            </div>`;
        document.body.appendChild(modal);

        modal.querySelector('.cq-fechar').addEventListener('click', fechar);
        modal.addEventListener('click', (e) => { if (e.target === modal) fechar(); });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) fechar();
        });
    }

    function abrir(usuario) {
        if (!modal) criarModal();
        ultimoFoco = document.activeElement;
        estado.usuario = usuario || '';
        estado.categoria = 'todas';
        estado.situacao = 'todas';
        estado.selecionada = null;
        estado.dados = null;
        modal.querySelector('.cq-carregando').hidden = false;
        modal.querySelector('.cq-carregando').textContent = 'Carregando conquistas...';
        modal.querySelector('.cq-grade').replaceChildren();
        modal.querySelector('.cq-detalhe').hidden = true;
        modal.classList.remove('hidden');
        modal.querySelector('.cq-fechar').focus();

        const url = API() + (estado.usuario ? `?usuario=${encodeURIComponent(estado.usuario)}` : '');
        fetch(url, { credentials: 'same-origin' })
            .then((r) => r.json())
            .then((dados) => {
                if (!dados || !dados.success || !Array.isArray(dados.conquistas)) {
                    throw new Error((dados && dados.error) || 'Resposta inválida');
                }
                estado.dados = dados;
                modal.querySelector('.cq-carregando').hidden = true;
                renderizar();
            })
            .catch(() => {
                modal.querySelector('.cq-carregando').textContent = 'Não foi possível carregar as conquistas. Tente novamente.';
            });
    }

    function fechar() {
        if (!modal) return;
        modal.classList.add('hidden');
        if (ultimoFoco && typeof ultimoFoco.focus === 'function') ultimoFoco.focus();
    }

    function renderizar() {
        const d = estado.dados;
        const pct = d.total ? Math.round((d.desbloqueadas * 100) / d.total) : 0;
        modal.querySelector('.cq-modal-subtitulo').textContent = d.proprio
            ? 'Suas medalhas da jornada cósmica'
            : `Medalhas de @${estado.usuario}`;
        modal.querySelector('.cq-resumo-fill').style.width = pct + '%';
        modal.querySelector('.cq-resumo-barra').setAttribute('aria-valuenow', String(pct));
        modal.querySelector('.cq-resumo-texto').textContent = `${d.desbloqueadas} de ${d.total} desbloqueadas (${pct}%)`;

        renderizarChips(modal.querySelector('.cq-filtro-situacao'), SITUACOES, 'situacao');
        const categorias = [['todas', 'Todas as categorias']].concat(
            Object.entries(d.categorias || {}).filter(([chave]) => d.conquistas.some((c) => c.categoria === chave))
        );
        renderizarChips(modal.querySelector('.cq-filtro-categoria'), categorias, 'categoria');
        renderizarGrade();
    }

    function renderizarChips(container, opcoes, campo) {
        container.replaceChildren();
        opcoes.forEach(([valor, rotulo]) => {
            const b = el('button', 'cq-chip' + (estado[campo] === valor ? ' ativo' : ''), rotulo);
            b.type = 'button';
            b.setAttribute('aria-pressed', estado[campo] === valor ? 'true' : 'false');
            b.addEventListener('click', () => {
                estado[campo] = valor;
                estado.selecionada = null;
                renderizar();
            });
            container.appendChild(b);
        });
    }

    function filtradas() {
        return estado.dados.conquistas.filter((c) =>
            (estado.categoria === 'todas' || c.categoria === estado.categoria) &&
            (estado.situacao === 'todas' || (estado.situacao === 'desbloqueadas') === c.desbloqueada));
    }

    function renderizarGrade() {
        const grade = modal.querySelector('.cq-grade');
        const lista = filtradas();
        grade.replaceChildren();
        modal.querySelector('.cq-vazio').hidden = lista.length > 0;
        lista.forEach((c) => grade.appendChild(cartao(c)));
        mostrarDetalhe(estado.selecionada && lista.find((c) => c.id === estado.selecionada));
    }

    function cartao(c) {
        const li = el('li', `cq-cartao cq-cat-${c.categoria} ${c.desbloqueada ? 'cq-desbloqueada' : 'cq-bloqueada'}`);
        li.tabIndex = 0;
        li.setAttribute('role', 'button');
        li.setAttribute('aria-label', `${c.nome}: ${c.desbloqueada ? 'desbloqueada em ' + c.data_desbloqueio : 'bloqueada'}. ${c.objetivo}`);
        li.title = `${c.nome} — ${c.descricao}`;

        const icone = el('span', 'cq-cartao-icone');
        icone.innerHTML = c.icone_svg; // SVG da biblioteca do servidor (somente paths)
        if (!c.desbloqueada) icone.appendChild(cadeado());
        li.appendChild(icone);
        li.appendChild(el('span', 'cq-cartao-nome', c.nome));
        li.appendChild(el('span', 'cq-cartao-info', c.desbloqueada ? c.data_desbloqueio : c.categoria_rotulo));

        if (c.progresso && !c.desbloqueada) {
            const barra = el('span', 'cq-cartao-progresso');
            const fill = el('span', 'cq-cartao-progresso-fill');
            fill.style.width = c.progresso.percentual + '%';
            barra.appendChild(fill);
            li.appendChild(barra);
        }

        const selecionar = () => { estado.selecionada = c.id; mostrarDetalhe(c); };
        li.addEventListener('click', selecionar);
        li.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); selecionar(); } });
        return li;
    }

    function cadeado() {
        const ns = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('class', 'cq-cadeado');
        svg.setAttribute('aria-hidden', 'true');
        const p = document.createElementNS(ns, 'path');
        p.setAttribute('d', 'M7 10V7a5 5 0 0 1 10 0v3h1a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1zm2 0h6V7a3 3 0 0 0-6 0z');
        svg.appendChild(p);
        return svg;
    }

    function formatar(n) {
        return Number(n).toLocaleString('pt-BR');
    }

    function mostrarDetalhe(c) {
        const painel = modal.querySelector('.cq-detalhe');
        modal.querySelectorAll('.cq-cartao.selecionada').forEach((x) => x.classList.remove('selecionada'));
        if (!c) { painel.hidden = true; return; }
        const atual = [...modal.querySelectorAll('.cq-cartao')][filtradas().indexOf(c)];
        if (atual) atual.classList.add('selecionada');

        painel.replaceChildren();
        const icone = el('span', `cq-detalhe-icone cq-cat-${c.categoria} ${c.desbloqueada ? 'cq-desbloqueada' : 'cq-bloqueada'}`);
        icone.innerHTML = c.icone_svg;
        const texto = el('div', 'cq-detalhe-texto');
        texto.appendChild(el('strong', 'cq-detalhe-nome', c.nome));
        texto.appendChild(el('p', 'cq-detalhe-descricao', c.descricao));
        texto.appendChild(el('span', 'cq-detalhe-objetivo', 'Objetivo: ' + c.objetivo));
        const situacao = c.desbloqueada
            ? `Desbloqueada em ${c.data_desbloqueio}${c.retroativa ? ' (concedida por progresso anterior)' : ''}`
            : 'Ainda bloqueada';
        texto.appendChild(el('span', 'cq-detalhe-situacao ' + (c.desbloqueada ? 'ok' : ''), situacao));
        if (c.progresso && !c.desbloqueada) {
            const barra = el('div', 'cq-detalhe-progresso');
            const fill = el('div', 'cq-detalhe-progresso-fill');
            fill.style.width = c.progresso.percentual + '%';
            barra.appendChild(fill);
            texto.appendChild(barra);
            texto.appendChild(el('span', 'cq-detalhe-progresso-texto',
                `Progresso: ${formatar(c.progresso.atual)} / ${formatar(c.progresso.meta)} (${c.progresso.percentual}%)`));
        }
        painel.appendChild(icone);
        painel.appendChild(texto);
        painel.hidden = false;
    }

    // Abertura por delegação (funciona também para elementos criados depois)
    function gatilho(e) {
        const alvo = e.target.closest('[data-conquistas-abrir]');
        if (!alvo) return;
        if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
        e.preventDefault();
        abrir(alvo.dataset.usuario || '');
    }
    document.addEventListener('click', gatilho);
    document.addEventListener('keydown', gatilho);

    window.Conquistas = { abrir };
})();
