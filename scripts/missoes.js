/**
 * Missões na tela do usuário: painel "Missões Espaciais" e lista "Suas missões".
 *
 * - Os dados iniciais vêm na própria página (#missoes-dados); depois, só de api/api-missoes.php quando
 *   chega a hora da renovação ou quando a pessoa volta para a aba. Não há verificação periódica.
 * - A contagem regressiva usa o prazo e o relógio do SERVIDOR: aqui só se mede quanto tempo passou.
 * - Todo texto entra por textContent; os SVGs vêm da biblioteca fixa (servidor ou ICONES, só paths).
 */
(function () {
    'use strict';

    const painel = document.getElementById('missoes-painel');
    const lista = document.getElementById('missoes-lista');
    if (!painel || !lista) return;

    const API = `${window.URL_BASE || ''}/api/api-missoes.php`;
    const ATUALIZAR_AO_VOLTAR_MS = 60000;
    const ESPERAS_MS = [3000, 15000, 60000]; // novas tentativas automáticas depois de uma falha na renovação

    // Ícones da interface: 24x24, só path
    const ICONES = {
        relogio: 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm0 2.2a7.8 7.8 0 1 1 0 15.6 7.8 7.8 0 0 1 0-15.6ZM10.9 6.8v5.7l4.1 2.5 1.1-1.8-3-1.8V6.8h-2.2Z',
        check: 'M9.4 18.6 3 12.2l2-2 4.4 4.4L19 5l2 2L9.4 18.6Z',
        bonus: 'M20 7h-2.6a3 3 0 0 0-5.4-2.6A3 3 0 0 0 6.600 7H4a1 1 0 0 0-1 1v4h1v8a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-8h1V8a1 1 0 0 0-1-1Zm-5.300-1.800a1 1 0 0 1 0 1.800H13.200c.2-1 .8-1.800 1.500-1.800ZM8.300 6.100c0-.6.400-.9 1-.9.700 0 1.300.800 1.500 1.800H9.300a1 1 0 0 1-1-.900ZM5 9h6v2H5V9Zm1 4h5v6H6v-6Zm12 6h-5v-6h5v6Zm1-8h-6V9h6v2Z',
        raio: 'M13.500 2 4 13.600h6.300L8.800 22 20 9.600h-7.100L13.500 2Z',
        cadeado: 'M12 2a5 5 0 0 0-5 5v3H6a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V11a1 1 0 0 0-1-1h-1V7a5 5 0 0 0-5-5Zm-2.800 8V7a2.800 2.800 0 0 1 5.600 0v3H9.200Z',
        seta: 'M4 11h11.200l-4.700-4.700L12 4.800 19.200 12 12 19.200l-1.500-1.500 4.700-4.700H4v-2Z',
        sol: 'M12 7a5 5 0 1 0 0 10 5 5 0 0 0 0-10ZM11 1h2v3.500h-2V1Zm0 18.500h2V23h-2v-3.500ZM1 11h3.500v2H1v-2Zm18.500 0H23v2h-3.500v-2ZM4.900 3.500l2.500 2.500L6 7.400 3.500 4.900l1.400-1.400Zm13.100 13.100 2.500 2.500-1.400 1.400-2.500-2.500 1.400-1.400ZM3.500 19.100 6 16.600 7.400 18l-2.500 2.500-1.400-1.400ZM16.600 6l2.500-2.500 1.400 1.400L18 7.400 16.600 6Z',
        orbita: 'M12 8.500a3.500 3.500 0 1 0 0 7 3.500 3.500 0 0 0 0-7ZM12 5C6 5 1 8 1 12s5 7 11 7 11-3 11-7a5 5 0 0 0-1.300-3.200 2.200 2.200 0 1 0-1.700 1.100c.6.700 1 1.400 1 2.100 0 2.700-4 5-9 5s-9-2.300-9-5 4-5 9-5c1.600 0 3 .200 4.300.600l.600-1.900A17 17 0 0 0 12 5Z'
    };
    const STATUS = { nova: 'Não iniciada', andamento: 'Em andamento', concluida: 'Concluída', expirada: 'Expirada' };
    const ABAS = [
        { id: 'diaria', rotulo: 'Diárias', vazio: 'As missões de hoje ainda não estão disponíveis.' },
        { id: 'semanal', rotulo: 'Semanais', vazio: 'As missões da semana ainda não estão disponíveis.' },
        { id: 'especiais', rotulo: 'Especiais', vazio: 'Não há missões especiais no momento.' },
        { id: 'historico', rotulo: 'Histórico', vazio: 'Você ainda não tem missões encerradas.' }
    ];

    let dados = null;
    let recebidoEm = 0;          // Date.now() de quando os dados chegaram
    let abaAtiva = 'diaria';
    let historico = null;        // carregado só quando a aba é aberta
    let buscando = null;
    let falhas = 0;
    let timerRenovacao = null;

    /* ---------- Utilitários ---------- */

    function el(tag, classe, texto) {
        const e = document.createElement(tag);
        if (classe) e.className = classe;
        if (texto !== undefined && texto !== null) e.textContent = texto;
        return e;
    }

    function icone(nome, classe) {
        const NS = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(NS, 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('class', 'ms-icone' + (classe ? ' ' + classe : ''));
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        const path = document.createElementNS(NS, 'path');
        path.setAttribute('d', ICONES[nome]);
        path.setAttribute('fill', 'currentColor');
        svg.appendChild(path);
        return svg;
    }

    /** Elemento com um ícone seguido de texto. */
    function comIcone(tag, classe, nomeIcone, texto) {
        const e = el(tag, classe);
        e.appendChild(icone(nomeIcone));
        e.appendChild(el('span', null, texto));
        return e;
    }

    const numero = (n) => Number(n).toLocaleString('pt-BR');
    const agoraServidor = () => dados.agora + (Date.now() - recebidoEm) / 1000;

    function tempoRestante(segundos) {
        const s = Math.max(0, Math.ceil(segundos));
        const d = Math.floor(s / 86400);
        const h = Math.floor((s % 86400) / 3600);
        const m = Math.floor((s % 3600) / 60);
        const dois = (n) => String(n).padStart(2, '0');
        if (d > 0) return `${d} ${d === 1 ? 'dia' : 'dias'} e ${h} ${h === 1 ? 'hora' : 'horas'}`;
        if (h > 0) return `${dois(h)}h ${dois(m)}min`;
        return `${dois(m)}min ${dois(s % 60)}s`;
    }

    function barra(percentual, rotulo, classe) {
        const b = el('div', 'ms-barra' + (classe ? ' ' + classe : ''));
        b.setAttribute('role', 'progressbar');
        b.setAttribute('aria-valuemin', '0');
        b.setAttribute('aria-valuemax', '100');
        b.setAttribute('aria-valuenow', String(percentual));
        b.setAttribute('aria-label', rotulo);
        const f = el('span', 'ms-barra-fill');
        b.appendChild(f);
        // Cresce do zero depois de entrar na tela
        requestAnimationFrame(() => requestAnimationFrame(() => { f.style.width = `${percentual}%`; }));
        return b;
    }

    /* ---------- Painel "Missões Espaciais" ---------- */

    function anel(percentual) {
        const NS = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(NS, 'svg');
        svg.setAttribute('viewBox', '0 0 120 120');
        svg.setAttribute('class', 'ms-anel-svg');
        svg.setAttribute('aria-hidden', 'true');
        const d = 'M60 8a52 52 0 1 1 0 104a52 52 0 1 1 0-104';
        ['ms-anel-fundo', 'ms-anel-valor'].forEach((classe) => {
            const p = document.createElementNS(NS, 'path');
            p.setAttribute('d', d);
            p.setAttribute('class', classe);
            p.setAttribute('pathLength', '100');
            if (classe === 'ms-anel-valor') {
                p.style.strokeDasharray = '0 100';
                p.style.opacity = percentual > 0 ? '1' : '0';
                requestAnimationFrame(() => requestAnimationFrame(() => { p.style.strokeDasharray = `${percentual} 100`; }));
            }
            svg.appendChild(p);
        });
        return svg;
    }

    function blocoPeriodo(tipo, titulo, nomeIcone) {
        const g = dados[tipo];
        const completo = g.total > 0 && g.concluidas >= g.total;
        const bloco = el('div', 'ms-periodo' + (completo ? ' ms-periodo-completo' : ''));
        const topo = el('div', 'ms-periodo-topo');
        topo.appendChild(comIcone('h3', 'ms-periodo-titulo', nomeIcone, titulo));
        topo.appendChild(el('span', 'ms-periodo-contagem', `${g.concluidas}/${g.total}`));
        bloco.appendChild(topo);
        bloco.appendChild(barra(g.total ? Math.round(g.concluidas * 100 / g.total) : 0, `${titulo}: ${g.concluidas} de ${g.total} concluídas`));

        const prazo = comIcone('p', 'ms-prazo', 'relogio', '');
        const texto = prazo.lastChild;
        texto.append('Renovam em ');
        const tempo = el('strong', 'ms-tempo');
        tempo.dataset.msExpira = g.expira;
        texto.appendChild(tempo);
        bloco.appendChild(prazo);

        if (g.bonus.xp > 0) {
            bloco.appendChild(g.bonus.recebido
                ? comIcone('p', 'ms-bonus ms-bonus-recebido', 'check', `Bônus recebido: +${numero(g.bonus.xp)} XP`)
                : comIcone('p', 'ms-bonus', 'bonus', `Bônus ao concluir todas: +${numero(g.bonus.xp)} XP`));
        }
        return bloco;
    }

    function estatistica(valor, rotulo, classe) {
        const e = el('div', 'ms-estatistica' + (classe ? ' ' + classe : ''));
        e.appendChild(el('strong', null, `${numero(valor)} XP`));
        e.appendChild(el('span', null, rotulo));
        return e;
    }

    function desenharPainel() {
        const r = dados.resumo;
        painel.replaceChildren();

        const geral = el('div', 'ms-geral');
        const a = el('div', 'ms-anel');
        a.setAttribute('role', 'img');
        a.setAttribute('aria-label', `Progresso geral das missões: ${r.percentual}%`);
        a.appendChild(anel(r.percentual));
        const centro = el('div', 'ms-anel-texto');
        centro.appendChild(el('strong', null, `${r.percentual}%`));
        centro.appendChild(el('span', null, `${r.concluidas} de ${r.total}`));
        a.appendChild(centro);
        geral.appendChild(a);
        geral.appendChild(el('p', 'ms-geral-rotulo', 'Progresso geral'));
        painel.appendChild(geral);

        const periodos = el('div', 'ms-periodos');
        periodos.appendChild(blocoPeriodo('diaria', 'Missões diárias', 'sol'));
        periodos.appendChild(blocoPeriodo('semanal', 'Missões semanais', 'orbita'));
        painel.appendChild(periodos);

        const xp = el('div', 'ms-estatisticas');
        xp.appendChild(estatistica(r.xp_hoje, 'ganhos hoje'));
        xp.appendChild(estatistica(r.xp_semana, 'ganhos na semana'));
        xp.appendChild(estatistica(r.xp_disponivel, 'disponíveis', 'ms-estatistica-destaque'));
        painel.appendChild(xp);

        const todas = el('a', 'ms-botao ms-botao-todas');
        todas.href = '#suas-missoes';
        todas.appendChild(el('span', null, 'Ver todas as missões'));
        todas.appendChild(icone('seta'));
        painel.appendChild(todas);
        painel.setAttribute('aria-busy', 'false');
    }

    /* ---------- Cards ---------- */

    function cartao(m) {
        const li = el('li', `ms-card ms-st-${m.status} ms-dif-${m.dificuldade}`);

        const topo = el('div', 'ms-card-topo');
        const medalha = el('span', 'ms-card-icone');
        medalha.innerHTML = m.icone_svg; // biblioteca fixa do servidor (somente paths)
        topo.appendChild(medalha);
        const titulos = el('div', 'ms-card-titulos');
        titulos.appendChild(el('h3', 'ms-card-nome', m.nome));
        const chips = el('div', 'ms-chips');
        chips.appendChild(el('span', 'ms-chip ms-chip-dif', m.dificuldade_rotulo));
        chips.appendChild(el('span', 'ms-chip', m.categoria_rotulo));
        titulos.appendChild(chips);
        topo.appendChild(titulos);
        topo.appendChild(comIcone('span', 'ms-xp', 'raio', `+${numero(m.xp)} XP`));
        li.appendChild(topo);

        li.appendChild(el('p', 'ms-card-descricao', m.descricao));

        const prog = el('div', 'ms-progresso');
        const linha = el('div', 'ms-progresso-linha');
        linha.appendChild(el('span', 'ms-progresso-rotulo', 'Progresso'));
        linha.appendChild(el('strong', null, `${numero(m.progresso)}/${numero(m.objetivo)}`));
        prog.appendChild(linha);
        prog.appendChild(barra(m.percentual, `Progresso: ${m.progresso} de ${m.objetivo}`));
        li.appendChild(prog);

        if (m.tipo === 'especial' && m.status !== 'concluida') {
            const prazo = comIcone('p', 'ms-prazo', 'relogio', '');
            prazo.lastChild.append('Encerra em ');
            const tempo = el('strong', 'ms-tempo');
            tempo.dataset.msExpira = m.expira;
            prazo.lastChild.appendChild(tempo);
            li.appendChild(prazo);
        }

        const rodape = el('div', 'ms-card-rodape');
        if (m.status === 'concluida') {
            rodape.appendChild(comIcone('span', 'ms-status', 'check', 'Concluída'));
            rodape.appendChild(el('span', 'ms-recebida', 'Recompensa recebida'));
        } else {
            const falta = m.objetivo - m.progresso;
            const unidade = m.unidade[falta === 1 ? 0 : 1];
            rodape.appendChild(el('span', 'ms-status', m.status === 'nova' ? STATUS.nova : `${falta === 1 ? 'Falta' : 'Faltam'} ${numero(falta)} ${unidade}`));
            if (m.link) {
                const b = el('a', 'ms-botao');
                b.href = m.link;
                b.appendChild(el('span', null, m.link === '#missoes-diarias' ? 'Ver diárias' : (m.status === 'nova' ? 'Iniciar missão' : 'Continuar')));
                b.appendChild(icone('seta'));
                b.setAttribute('aria-label', `${b.textContent}: ${m.nome}`);
                rodape.appendChild(b);
            }
        }
        li.appendChild(rodape);
        return li;
    }

    function linhaHistorico(m) {
        const li = el('li', `ms-hist ms-st-${m.status} ms-dif-${m.dificuldade}`);
        const medalha = el('span', 'ms-card-icone ms-hist-icone');
        medalha.innerHTML = m.icone_svg;
        li.appendChild(medalha);
        const texto = el('div', 'ms-hist-texto');
        texto.appendChild(el('strong', 'ms-card-nome', m.nome));
        texto.appendChild(el('span', 'ms-hist-descricao', m.descricao));
        const tipo = { diaria: 'Diária', semanal: 'Semanal', especial: 'Especial' }[m.tipo];
        texto.appendChild(el('span', 'ms-hist-periodo', `${tipo}, ${m.periodo}`));
        li.appendChild(texto);
        const fim = el('div', 'ms-hist-fim');
        if (m.status === 'concluida') {
            fim.appendChild(comIcone('span', 'ms-status', 'check', 'Concluída'));
            fim.appendChild(el('span', 'ms-hist-xp', `+${numero(m.xp)} XP`));
        } else {
            fim.appendChild(comIcone('span', 'ms-status', 'cadeado', 'Expirada'));
            fim.appendChild(el('span', 'ms-hist-periodo', `${numero(m.progresso)}/${numero(m.objetivo)}`));
        }
        li.appendChild(fim);
        return li;
    }

    /* ---------- Lista "Suas missões" e abas ---------- */

    const abasEl = document.getElementById('missoes-abas');

    function desenharAbas() {
        const visiveis = ABAS.filter((a) => a.id !== 'especiais' || dados.especiais.length);
        if (!visiveis.some((a) => a.id === abaAtiva)) abaAtiva = 'diaria';
        const focada = abasEl.contains(document.activeElement);
        abasEl.replaceChildren(...visiveis.map((a) => {
            const b = el('button', 'ms-aba' + (a.id === abaAtiva ? ' is-ativa' : ''));
            b.type = 'button';
            b.id = `ms-aba-${a.id}`;
            b.setAttribute('role', 'tab');
            b.setAttribute('aria-selected', String(a.id === abaAtiva));
            b.setAttribute('aria-controls', 'missoes-lista');
            b.tabIndex = a.id === abaAtiva ? 0 : -1;
            b.dataset.msAba = a.id;
            b.appendChild(el('span', null, a.rotulo));
            const pendentes = a.id === 'historico' ? 0 : (a.id === 'especiais' ? dados.especiais : dados[a.id].missoes).filter((m) => m.status !== 'concluida').length;
            if (pendentes) {
                const n = el('span', 'ms-aba-contagem', pendentes);
                n.setAttribute('aria-label', `${pendentes} pendentes`);
                b.appendChild(n);
            }
            return b;
        }));
        lista.setAttribute('aria-labelledby', `ms-aba-${abaAtiva}`);
        if (focada) document.getElementById(`ms-aba-${abaAtiva}`)?.focus();
    }

    function estado(texto, aoTentar) {
        const caixa = el('div', 'ms-estado');
        caixa.appendChild(el('p', null, texto));
        if (aoTentar) {
            const b = el('button', 'ms-botao', 'Tentar de novo');
            b.type = 'button';
            b.addEventListener('click', aoTentar);
            caixa.appendChild(b);
        }
        return caixa;
    }

    function carregando(quantidade) {
        const ul = el('ul', 'ms-grade');
        ul.setAttribute('aria-hidden', 'true');
        for (let i = 0; i < quantidade; i++) ul.appendChild(el('li', 'ms-card ms-esqueleto'));
        return ul;
    }

    function desenharLista() {
        const aba = ABAS.find((a) => a.id === abaAtiva);
        if (abaAtiva === 'historico') {
            desenharHistorico(aba);
            return;
        }
        const missoes = abaAtiva === 'especiais' ? dados.especiais : dados[abaAtiva].missoes;
        if (!missoes.length) {
            lista.replaceChildren(estado(aba.vazio));
            return;
        }
        const ul = el('ul', 'ms-grade');
        missoes.forEach((m) => ul.appendChild(cartao(m)));
        lista.replaceChildren(ul);
    }

    function desenharHistorico(aba) {
        if (historico === null) {
            lista.replaceChildren(carregando(3));
            obter(`${API}?historico=1`).then((d) => {
                historico = d.historico;
                if (abaAtiva === 'historico') desenharHistorico(aba);
            }).catch(() => {
                if (abaAtiva === 'historico') lista.replaceChildren(estado('Não foi possível carregar o histórico.', () => desenharHistorico(aba)));
            });
            return;
        }
        if (!historico.length) {
            lista.replaceChildren(estado(aba.vazio));
            return;
        }
        const ul = el('ul', 'ms-historico');
        historico.forEach((m) => ul.appendChild(linhaHistorico(m)));
        lista.replaceChildren(ul);
    }

    function abrirAba(id, rolar) {
        abaAtiva = id;
        if (dados) {
            desenharAbas();
            desenharLista();
            atualizarTempos();
        }
        if (rolar) document.getElementById('suas-missoes').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    abasEl.addEventListener('click', (e) => {
        const b = e.target.closest('[data-ms-aba]');
        if (b) abrirAba(b.dataset.msAba);
    });
    abasEl.addEventListener('keydown', (e) => {
        const passo = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
        if (!passo) return;
        e.preventDefault();
        const ids = [...abasEl.querySelectorAll('[data-ms-aba]')].map((b) => b.dataset.msAba);
        abrirAba(ids[(ids.indexOf(abaAtiva) + passo + ids.length) % ids.length]);
        document.getElementById(`ms-aba-${abaAtiva}`).focus();
    });
    lista.addEventListener('click', (e) => {
        if (e.target.closest('a[href="#missoes-diarias"]')) {
            e.preventDefault();
            abrirAba('diaria', true);
        }
    });

    /* ---------- Dados e renovação ---------- */

    function obter(url) {
        return fetch(url, { credentials: 'same-origin', cache: 'no-store' })
            .then((r) => r.json().then((d) => {
                if (!r.ok || !d.success) throw new Error(d.error || 'Falha');
                return d;
            }));
    }

    function receber(novos) {
        dados = novos;
        recebidoEm = Date.now();
        historico = null;
        falhas = 0;
        desenharPainel();
        desenharAbas();
        desenharLista();
        atualizarTempos();
        agendarRenovacao();
    }

    function atualizar() {
        if (buscando) return buscando;
        clearTimeout(timerRenovacao);
        painel.setAttribute('aria-busy', 'true');
        buscando = obter(API)
            .then((d) => receber(d.missoes))
            .catch(() => {
                const espera = ESPERAS_MS[falhas++];
                if (espera) timerRenovacao = setTimeout(atualizar, espera);
                if (!dados || vencido()) mostrarErro();
            })
            .finally(() => {
                buscando = null;
                painel.setAttribute('aria-busy', 'false');
            });
        return buscando;
    }

    function mostrarErro() {
        const tentar = () => {
            falhas = 0;
            painel.replaceChildren(estado('Carregando as missões...'));
            lista.replaceChildren(carregando(3));
            atualizar();
        };
        painel.replaceChildren(estado('Não foi possível carregar as missões agora.', tentar));
        lista.replaceChildren(estado('Suas missões aparecem aqui assim que a conexão voltar.'));
        abasEl.replaceChildren();
    }

    const prazos = () => [dados.diaria.expira, dados.semanal.expira,
        ...dados.especiais.filter((m) => m.status !== 'concluida').map((m) => m.expira)];
    const vencido = () => dados !== null && prazos().some((p) => agoraServidor() >= p);

    /** Um único temporizador até a próxima renovação, com alguns segundos sorteados para não chegarem todos juntos. */
    function agendarRenovacao() {
        clearTimeout(timerRenovacao);
        const falta = Math.max(0, (Math.min(...prazos()) - agoraServidor()) * 1000);
        // setTimeout não aceita mais de ~24 dias
        timerRenovacao = setTimeout(() => (vencido() ? atualizar() : agendarRenovacao()), Math.min(falta + 1000 + Math.random() * 4000, 2000000000));
    }

    function atualizarTempos() {
        if (!dados) return;
        const agora = agoraServidor();
        document.querySelectorAll('[data-ms-expira]').forEach((e) => {
            const falta = Number(e.dataset.msExpira) - agora;
            const texto = falta > 0 ? tempoRestante(falta) : 'instantes';
            if (e.textContent !== texto) e.textContent = texto;
        });
    }

    setInterval(() => { if (!document.hidden) atualizarTempos(); }, 1000); // só atualiza o texto na tela

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && dados && (vencido() || Date.now() - recebidoEm > ATUALIZAR_AO_VOLTAR_MS)) atualizar();
    });
    // Voltar pelo histórico do navegador depois de fazer um quiz
    window.addEventListener('pageshow', (e) => { if (e.persisted) atualizar(); });

    /* ---------- Início ---------- */

    let iniciais = null;
    try {
        iniciais = JSON.parse(document.getElementById('missoes-dados')?.textContent || 'null');
    } catch (e) { /* segue para a API */ }
    if (iniciais) {
        receber(iniciais);
    } else {
        atualizar();
    }
})();
