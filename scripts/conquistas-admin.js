/**
 * Painel ADM — aba "Conquistas": listagem com filtros, criação/edição, ativar/desativar
 * e concessão retroativa. Toda regra e permissão é validada no backend (api-conquistas-admin.php);
 * aqui só há exibição. Textos entram por textContent; SVGs vêm da biblioteca fixa do servidor.
 */
(function () {
    'use strict';

    const secao = document.getElementById('tab-conquistas');
    if (!secao) return;

    const API = `${window.URL_BASE || ''}/api/api-conquistas-admin.php`;
    const $ = (id) => document.getElementById(id);
    const lista = $('cq-adm-lista');
    const mensagem = $('cq-adm-mensagem');
    const modal = $('modalConquista');
    const filtros = { categoria: $('cq-adm-filtro-categoria'), objetivo: $('cq-adm-filtro-objetivo'), situacao: $('cq-adm-filtro-situacao'), busca: $('cq-adm-busca') };
    const form = {
        id: $('cq-form-id'), nome: $('cq-form-nome'), descricao: $('cq-form-descricao'), categoria: $('cq-form-categoria'),
        objetivo: $('cq-form-objetivo'), objetivoAjuda: $('cq-form-objetivo-ajuda'), valor: $('cq-form-valor'),
        grupoValor: $('cq-form-grupo-valor'), camada: $('cq-form-camada'), grupoCamada: $('cq-form-grupo-camada'),
        ativo: $('cq-form-ativo'), icones: $('cq-form-icones'), iconesBusca: $('cq-form-icones-busca'), erro: $('cq-form-erro'),
        titulo: $('cq-form-titulo'), salvar: $('cq-form-salvar')
    };
    const previa = { caixa: $('cq-form-previa'), icone: $('cq-previa-icone'), nome: $('cq-previa-nome'), descricao: $('cq-previa-descricao'), objetivo: $('cq-previa-objetivo') };

    let dados = null;
    let carregado = false;
    let iconeSelecionado = 'estrela';

    function el(tag, classe, texto) {
        const e = document.createElement(tag);
        if (classe) e.className = classe;
        if (texto !== undefined && texto !== null) e.textContent = texto;
        return e;
    }

    function avisar(texto, erro) {
        mensagem.textContent = texto;
        mensagem.classList.toggle('erro', !!erro);
        mensagem.hidden = false;
        clearTimeout(avisar.timer);
        avisar.timer = setTimeout(() => { mensagem.hidden = true; }, 7000);
    }

    function enviar(corpo) {
        return fetch(API, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(corpo)
        }).then((r) => r.json().catch(() => ({ success: false, error: 'Resposta inválida do servidor.' })));
    }

    function carregar() {
        return fetch(API, { credentials: 'same-origin' })
            .then((r) => r.json())
            .then((d) => {
                if (!d || !d.success) throw new Error((d && d.error) || 'Falha ao carregar.');
                dados = d;
                preencherSelects();
                renderizar();
            })
            .catch((e) => {
                lista.replaceChildren(el('p', 'adm-meta-suave', 'Não foi possível carregar as conquistas: ' + e.message));
            });
    }

    function opcoes(select, pares, primeira) {
        const atual = select.value;
        select.replaceChildren();
        if (primeira) select.appendChild(new Option(primeira[1], primeira[0]));
        pares.forEach(([v, r]) => select.appendChild(new Option(r, v)));
        if ([...select.options].some((o) => o.value === atual)) select.value = atual;
    }

    function preencherSelects() {
        const categorias = Object.entries(dados.categorias);
        const metricas = dados.metricas.map((m) => [m.chave, m.rotulo]);
        opcoes(filtros.categoria, categorias, ['', 'Todas']);
        opcoes(filtros.objetivo, metricas, ['', 'Todos']);
        opcoes(form.categoria, categorias);
        opcoes(form.objetivo, metricas);
        opcoes(form.camada, dados.camadas.map((c) => [String(c.id), `${c.nome} (${Number(c.xp).toLocaleString('pt-BR')} XP)`]));
        renderizarIcones();
    }

    function filtradas() {
        const termo = filtros.busca.value.trim().toLowerCase();
        return dados.conquistas.filter((c) =>
            (!filtros.categoria.value || c.categoria === filtros.categoria.value) &&
            (!filtros.objetivo.value || c.tipo_objetivo === filtros.objetivo.value) &&
            (!filtros.situacao.value || (filtros.situacao.value === 'ativas') === c.ativo) &&
            (!termo || c.nome.toLowerCase().includes(termo)));
    }

    function renderizar() {
        const itens = filtradas();
        lista.replaceChildren();
        if (!itens.length) {
            lista.appendChild(el('p', 'adm-meta-suave cq-adm-vazio', 'Nenhuma conquista encontrada com esses filtros.'));
            return;
        }
        itens.forEach((c) => lista.appendChild(cartao(c)));
    }

    function cartao(c) {
        const art = el('article', `cq-adm-cartao glass-card cq-cat-${c.categoria}${c.ativo ? '' : ' cq-adm-inativa'}`);
        const topo = el('div', 'cq-adm-cartao-topo');
        const icone = el('span', 'cq-cartao-icone');
        icone.innerHTML = c.icone_svg; // SVG da biblioteca do servidor
        const textos = el('div', 'cq-adm-cartao-textos');
        textos.appendChild(el('h3', 'adm-texto-quebravel', c.nome));
        textos.appendChild(el('p', 'adm-texto-quebravel', c.descricao));
        topo.appendChild(icone);
        topo.appendChild(textos);
        art.appendChild(topo);

        const chips = el('div', 'cq-adm-chips');
        chips.appendChild(el('span', 'adm-chip', c.categoria_rotulo));
        chips.appendChild(el('span', 'adm-chip', c.objetivo));
        chips.appendChild(el('span', 'adm-chip ' + (c.ativo ? 'cq-adm-chip-ativa' : 'cq-adm-chip-inativa'), c.ativo ? 'Ativa' : 'Inativa'));
        chips.appendChild(el('span', 'adm-chip', `${c.desbloqueios} desbloqueio${c.desbloqueios === 1 ? '' : 's'}`));
        art.appendChild(chips);

        const acoes = el('div', 'cq-adm-cartao-acoes');
        const editar = el('button', 'btn-adm-outline', 'Editar');
        editar.type = 'button';
        editar.addEventListener('click', () => abrirForm(c));
        const alternar = el('button', c.ativo ? 'btn-adm-ghost' : 'btn-adm-outline', c.ativo ? 'Desativar' : 'Ativar');
        alternar.type = 'button';
        alternar.addEventListener('click', () => alternarAtivo(c, alternar));
        const retro = el('button', 'btn-adm-ghost', 'Conceder retroativamente');
        retro.type = 'button';
        retro.disabled = !c.ativo;
        retro.addEventListener('click', () => retroativo(c.id, retro));
        acoes.append(editar, alternar, retro);
        art.appendChild(acoes);
        return art;
    }

    function alternarAtivo(c, botao) {
        if (c.ativo && !confirm(`Desativar "${c.nome}"? Ela deixa de aparecer para os usuários, mas quem já desbloqueou mantém o registro.`)) return;
        botao.disabled = true;
        enviar({ acao: 'ativo', id: c.id, ativo: !c.ativo }).then((r) => {
            avisar(r.success ? r.mensagem : r.error, !r.success);
            return carregar();
        }).finally(() => { botao.disabled = false; });
    }

    function retroativo(id, botao) {
        botao.disabled = true;
        const original = botao.textContent;
        botao.textContent = 'Concedendo...';
        enviar(id ? { acao: 'retroativo', id } : { acao: 'retroativo' }).then((r) => {
            avisar(r.success ? r.mensagem : r.error, !r.success);
            return carregar();
        }).finally(() => { botao.disabled = false; botao.textContent = original; });
    }

    /* ---------------- Formulário ---------------- */

    function renderizarIcones() {
        const termo = (form.iconesBusca.value || '').trim().toLowerCase();
        form.icones.replaceChildren();
        dados.icones.filter((i) => !termo || i.rotulo.toLowerCase().includes(termo) || i.chave.includes(termo)).forEach((i) => {
            const b = el('button', 'cq-adm-icone-opcao' + (i.chave === iconeSelecionado ? ' selecionado' : ''));
            b.type = 'button';
            b.setAttribute('role', 'radio');
            b.setAttribute('aria-checked', i.chave === iconeSelecionado ? 'true' : 'false');
            b.setAttribute('aria-label', i.rotulo);
            b.title = i.rotulo;
            b.innerHTML = i.svg; // SVG da biblioteca do servidor
            b.addEventListener('click', () => { iconeSelecionado = i.chave; renderizarIcones(); atualizarPrevia(); });
            form.icones.appendChild(b);
        });
    }

    function metrica(chave) {
        return dados.metricas.find((m) => m.chave === chave);
    }

    function atualizarTipo() {
        const ehCamada = form.objetivo.value === 'camada';
        form.grupoCamada.hidden = !ehCamada;
        form.grupoValor.hidden = ehCamada;
        const m = metrica(form.objetivo.value);
        form.objetivoAjuda.textContent = m ? m.descricao : '';
        atualizarPrevia();
    }

    function atualizarPrevia() {
        previa.caixa.className = `cq-adm-previa cq-cat-${form.categoria.value || 'quiz'}`;
        const icone = dados.icones.find((i) => i.chave === iconeSelecionado) || dados.icones[0];
        previa.icone.innerHTML = icone ? icone.svg : '';
        previa.nome.textContent = form.nome.value.trim() || 'Nome da conquista';
        previa.descricao.textContent = form.descricao.value.trim() || 'Descrição da conquista';
        if (form.objetivo.value === 'camada') {
            const op = form.camada.selectedOptions[0];
            previa.objetivo.textContent = op ? 'Objetivo: alcançar a camada ' + op.textContent : '';
        } else {
            const m = metrica(form.objetivo.value);
            const v = parseInt(form.valor.value, 10);
            previa.objetivo.textContent = m && v > 0 ? `Objetivo: ${m.rotulo} — ${v.toLocaleString('pt-BR')} ${v === 1 ? m.unidade_singular : m.unidade}` : '';
        }
    }

    function abrirForm(c) {
        form.erro.hidden = true;
        form.titulo.textContent = c ? 'Editar conquista' : 'Nova conquista';
        form.id.value = c ? c.id : '';
        form.nome.value = c ? c.nome : '';
        form.descricao.value = c ? c.descricao : '';
        form.categoria.value = c ? c.categoria : Object.keys(dados.categorias)[0];
        form.objetivo.value = c ? c.tipo_objetivo : dados.metricas[0].chave;
        form.valor.value = c && c.valor_necessario ? c.valor_necessario : '';
        if (c && c.id_camada) form.camada.value = String(c.id_camada);
        form.ativo.checked = c ? c.ativo : true;
        iconeSelecionado = c ? c.icone : 'estrela';
        form.iconesBusca.value = '';
        renderizarIcones();
        atualizarTipo();
        modal.classList.remove('hidden');
        form.nome.focus();
    }

    function fecharForm() {
        modal.classList.add('hidden');
    }

    function salvar() {
        form.erro.hidden = true;
        const corpo = {
            acao: 'salvar',
            nome: form.nome.value,
            descricao: form.descricao.value,
            categoria: form.categoria.value,
            tipo_objetivo: form.objetivo.value,
            valor_necessario: form.objetivo.value === 'camada' ? null : form.valor.value,
            id_camada: form.objetivo.value === 'camada' ? form.camada.value : null,
            icone: iconeSelecionado,
            ativo: form.ativo.checked
        };
        if (form.id.value) corpo.id = Number(form.id.value);
        form.salvar.disabled = true;
        enviar(corpo).then((r) => {
            if (!r.success) {
                form.erro.textContent = r.error || 'Não foi possível salvar.';
                form.erro.hidden = false;
                return null;
            }
            fecharForm();
            avisar(r.mensagem, false);
            return carregar();
        }).finally(() => { form.salvar.disabled = false; });
    }

    /* ---------------- Eventos ---------------- */

    Object.values(filtros).forEach((f) => f.addEventListener('input', () => dados && renderizar()));
    $('cq-adm-nova').addEventListener('click', () => dados && abrirForm(null));
    $('cq-adm-retroativo-todas').addEventListener('click', (e) => retroativo(null, e.currentTarget));
    $('cq-form-fechar').addEventListener('click', fecharForm);
    $('cq-form-cancelar').addEventListener('click', fecharForm);
    form.salvar.addEventListener('click', salvar);
    $('cq-form').addEventListener('submit', (e) => { e.preventDefault(); salvar(); });
    modal.addEventListener('click', (e) => { if (e.target === modal) fecharForm(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.classList.contains('hidden')) fecharForm(); });
    form.objetivo.addEventListener('change', atualizarTipo);
    [form.nome, form.descricao, form.valor].forEach((c) => c.addEventListener('input', atualizarPrevia));
    [form.categoria, form.camada].forEach((c) => c.addEventListener('change', atualizarPrevia));
    form.iconesBusca.addEventListener('input', renderizarIcones);

    // Carrega só quando a aba é aberta pela primeira vez (o painel já tem muitas consultas)
    function talvezCarregar() {
        if (!carregado && secao.classList.contains('active')) {
            carregado = true;
            carregar();
        }
    }
    new MutationObserver(talvezCarregar).observe(secao, { attributes: true, attributeFilter: ['class'] });
    talvezCarregar();
})();
