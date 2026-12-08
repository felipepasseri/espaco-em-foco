/**
 * Painel ADM, aba "Missões": modelos, missões geradas, especiais e configurações.
 * Toda regra e permissão é validada no backend (api-missoes-admin.php); aqui só há exibição.
 * Textos entram por textContent; SVGs vêm da biblioteca fixa do servidor.
 */
(function () {
    'use strict';

    const secao = document.getElementById('tab-missoes');
    if (!secao) return;

    const API = `${window.URL_BASE || ''}/api/api-missoes-admin.php`;
    const $ = (id) => document.getElementById(id);
    const mensagem = $('ms-adm-mensagem');
    const modal = $('modalMissao');
    const filtros = ['periodicidade', 'categoria', 'dificuldade', 'situacao'].map((f) => $(`ms-adm-filtro-${f}`)).concat($('ms-adm-busca'));
    const SITUACAO = { em_andamento: 'Em andamento', agendada: 'Agendada', encerrada: 'Encerrada', desativada: 'Desativada' };

    let dados = null;
    let carregado = false;
    let geradas = { tipo: 'diaria', pagina: 0 };
    let form = { alvo: 'modelo', id: null, icone: 'foguete' };

    function el(tag, classe, texto) {
        const e = document.createElement(tag);
        if (classe) e.className = classe;
        if (texto !== undefined && texto !== null) e.textContent = texto;
        return e;
    }

    function botao(texto, classe, aoClicar) {
        const b = el('button', classe, texto);
        b.type = 'button';
        b.addEventListener('click', () => aoClicar(b));
        return b;
    }

    const numero = (n) => Number(n).toLocaleString('pt-BR');

    function avisar(texto, erro) {
        mensagem.textContent = texto;
        mensagem.classList.toggle('erro', !!erro);
        mensagem.hidden = false;
        clearTimeout(avisar.timer);
        avisar.timer = setTimeout(() => { mensagem.hidden = true; }, 8000);
    }

    function obter(url) {
        return fetch(url, { credentials: 'same-origin' }).then((r) => r.json()).then((d) => {
            if (!d || !d.success) throw new Error((d && d.error) || 'Falha ao carregar.');
            return d;
        });
    }

    function enviar(corpo) {
        return fetch(API, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(corpo)
        }).then((r) => r.json()).catch(() => ({ success: false, error: 'Não foi possível falar com o servidor.' }));
    }

    function carregar() {
        return obter(API).then((d) => {
            dados = d;
            preencherOpcoes();
            desenharModelos();
            desenharEspeciais();
            desenharConfig();
        }).catch((e) => {
            $('ms-adm-modelos').replaceChildren(el('p', 'adm-meta-suave cq-adm-vazio', 'Não foi possível carregar as missões: ' + e.message),
                botao('Tentar de novo', 'btn-adm-outline', carregar));
        });
    }

    /** Executa uma ação, avisa o resultado e recarrega os dados. */
    function executar(corpo, b) {
        if (b) b.disabled = true;
        return enviar(corpo).then((r) => {
            avisar(r.success ? r.mensagem : r.error, !r.success);
            return r.success ? carregar() : null;
        }).finally(() => { if (b) b.disabled = false; });
    }

    function opcoes(select, pares, primeira) {
        const atual = select.value;
        select.replaceChildren();
        if (primeira !== undefined) select.appendChild(new Option(primeira, ''));
        pares.forEach(([v, r]) => select.appendChild(new Option(r, v)));
        if ([...select.options].some((o) => o.value === atual)) select.value = atual;
    }

    function preencherOpcoes() {
        const lista = (o) => Object.entries(o);
        opcoes($('ms-adm-filtro-periodicidade'), lista(dados.periodicidades), 'Todas');
        opcoes($('ms-adm-filtro-categoria'), lista(dados.categorias), 'Todas');
        opcoes($('ms-adm-filtro-dificuldade'), lista(dados.dificuldades), 'Todas');
        opcoes($('ms-form-periodicidade'), lista(dados.periodicidades));
        opcoes($('ms-form-categoria'), lista(dados.categorias));
        opcoes($('ms-form-dificuldade'), lista(dados.dificuldades));
        opcoes($('ms-form-topico'), dados.topicos.map((t) => [String(t.id), t.nome]), 'Qualquer tópico');
    }

    /* ---------------- Cartões ---------------- */

    function cartaoBase(m, inativa) {
        const art = el('article', `cq-adm-cartao glass-card ms-dif-${m.dificuldade}${inativa ? ' cq-adm-inativa' : ''}`);
        const topo = el('div', 'cq-adm-cartao-topo');
        const icone = el('span', 'cq-cartao-icone');
        icone.innerHTML = m.icone_svg; // SVG da biblioteca do servidor
        const textos = el('div', 'cq-adm-cartao-textos');
        textos.appendChild(el('h3', 'adm-texto-quebravel', m.nome));
        textos.appendChild(el('p', 'adm-texto-quebravel', m.descricao));
        topo.append(icone, textos);
        art.appendChild(topo);
        return art;
    }

    function chips(lista) {
        const c = el('div', 'cq-adm-chips');
        lista.filter(Boolean).forEach(([texto, classe]) => c.appendChild(el('span', 'adm-chip' + (classe ? ' ' + classe : ''), texto)));
        return c;
    }

    function listaExemplos(ul, exemplos) {
        ul.replaceChildren(...exemplos.map((x) => {
            const li = el('li', x.possivel ? '' : 'ms-adm-impossivel');
            li.appendChild(el('span', 'adm-texto-quebravel', x.descricao));
            li.appendChild(el('strong', null, `+${numero(x.xp)} XP`));
            if (!x.possivel) li.appendChild(el('em', null, 'não será gerada: falta conteúdo no site'));
            return li;
        }));
    }

    function desenharModelos() {
        const [periodicidade, categoria, dificuldade, situacao, busca] = filtros.map((f) => f.value.trim());
        const termo = busca.toLowerCase();
        const itens = dados.modelos.filter((m) =>
            (!periodicidade || m.periodicidade === periodicidade) &&
            (!categoria || m.categoria === categoria) &&
            (!dificuldade || m.dificuldade === dificuldade) &&
            (!situacao || (situacao === 'ativos') === m.ativo) &&
            (!termo || m.nome.toLowerCase().includes(termo)));
        const alvo = $('ms-adm-modelos');
        if (!itens.length) {
            alvo.replaceChildren(el('p', 'adm-meta-suave cq-adm-vazio', 'Nenhum modelo encontrado com esses filtros.'));
            return;
        }
        alvo.replaceChildren(...itens.map((m) => {
            const art = cartaoBase(m, !m.ativo);
            art.appendChild(chips([[m.periodicidade_rotulo], [m.categoria_rotulo], [m.dificuldade_rotulo, 'ms-chip-dif'], [m.objetivo_rotulo],
                [m.ativo ? 'Ativo' : 'Inativo', m.ativo ? 'cq-adm-chip-ativa' : 'cq-adm-chip-inativa']]));
            const det = el('details', 'ms-adm-detalhes');
            det.appendChild(el('summary', null, `Exemplos (${m.exemplos.length})`));
            const ul = el('ul', 'ms-adm-exemplos');
            listaExemplos(ul, m.exemplos);
            det.appendChild(ul);
            art.appendChild(det);
            const acoes = el('div', 'cq-adm-cartao-acoes');
            acoes.append(
                botao('Editar', 'btn-adm-outline', () => abrirForm('modelo', m)),
                botao(m.ativo ? 'Desativar' : 'Ativar', m.ativo ? 'btn-adm-ghost' : 'btn-adm-outline', (b) => executar({ acao: 'modelo_ativo', id: m.id, ativo: !m.ativo }, b))
            );
            art.appendChild(acoes);
            return art;
        }));
    }

    function desenharEspeciais() {
        const alvo = $('ms-adm-especiais');
        const blocos = [];
        if (!dados.config.especiais_ativas) blocos.push(el('p', 'cq-adm-mensagem erro cq-adm-col-inteira', 'As missões especiais estão desativadas nas configurações: nenhuma aparece para os usuários.'));
        if (!dados.especiais.length) blocos.push(el('p', 'adm-meta-suave cq-adm-vazio', 'Nenhuma missão especial criada.'));
        dados.especiais.forEach((m) => {
            const art = cartaoBase(m, m.situacao === 'encerrada' || m.situacao === 'desativada');
            art.appendChild(chips([[SITUACAO[m.situacao], m.situacao === 'em_andamento' ? 'cq-adm-chip-ativa' : ''], [`${m.objetivo_rotulo}: ${numero(m.objetivo)}`],
                [`+${numero(m.xp)} XP`], [m.dificuldade_rotulo, 'ms-chip-dif']]));
            art.appendChild(el('p', 'ms-adm-datas', `De ${m.inicio} a ${m.fim}`));
            art.appendChild(el('p', 'ms-adm-datas', resumoEstatisticas(m)));
            if (m.situacao !== 'encerrada') {
                const acoes = el('div', 'cq-adm-cartao-acoes');
                acoes.append(
                    botao('Editar', 'btn-adm-outline', () => abrirForm('especial', m)),
                    botao(m.ativo ? 'Desativar' : 'Ativar', m.ativo ? 'btn-adm-ghost' : 'btn-adm-outline', (b) => executar({ acao: 'especial_ativo', id: m.id, ativo: !m.ativo }, b))
                );
                art.appendChild(acoes);
            }
            blocos.push(art);
        });
        alvo.replaceChildren(...blocos);
    }

    function resumoEstatisticas(m) {
        return `${numero(m.iniciaram)} ${m.iniciaram === 1 ? 'usuário iniciou' : 'usuários iniciaram'}, ${numero(m.concluiram)} ${m.concluiram === 1 ? 'concluiu' : 'concluíram'}`
            + (m.taxa === null ? '' : ` (${m.taxa}%)`);
    }

    /* ---------------- Missões geradas ---------------- */

    function carregarGeradas(tipo, pagina) {
        const alvo = $('ms-adm-geradas');
        const mais = $('ms-adm-mais');
        geradas = { tipo, pagina };
        mais.disabled = true;
        if (pagina === 0) {
            mais.hidden = true;
            alvo.replaceChildren(el('p', 'adm-meta-suave', 'Carregando missões...'));
        }
        obter(`${API}?geradas=${tipo}&pagina=${pagina}`).then((d) => {
            if (geradas.tipo !== tipo || geradas.pagina !== pagina) return; // outra consulta foi feita nesse meio-tempo
            if (pagina === 0) alvo.replaceChildren();
            if (!d.periodos.length && pagina === 0) alvo.appendChild(el('p', 'adm-meta-suave', 'Nenhuma missão gerada ainda.'));
            d.periodos.forEach((p) => alvo.appendChild(blocoPeriodo(p)));
            mais.hidden = !d.tem_mais;
        }).catch((e) => {
            if (pagina === 0) alvo.replaceChildren(el('p', 'adm-meta-suave', 'Não foi possível carregar: ' + e.message));
            else avisar(e.message, true);
            geradas.pagina = Math.max(0, pagina - 1);
        }).finally(() => { mais.disabled = false; });
    }

    function blocoPeriodo(p) {
        const bloco = el('section', 'ms-adm-periodo glass-card' + (p.atual ? ' ms-adm-atual' : ''));
        const topo = el('div', 'ms-adm-periodo-topo');
        topo.appendChild(el('h3', null, `${p.inicio} a ${p.fim}`));
        topo.appendChild(chips([p.atual ? ['Em vigor', 'cq-adm-chip-ativa'] : ['Encerrado'],
            [`Bônus de ${numero(p.bonus_xp)} XP: ${numero(p.bonus_ganhadores)} ${p.bonus_ganhadores === 1 ? 'usuário' : 'usuários'}`]]));
        bloco.appendChild(topo);

        const rolagem = el('div', 'ms-adm-rolagem');
        const tabela = el('table', 'ms-adm-tabela');
        const cab = tabela.createTHead().insertRow();
        ['Missão', 'Objetivo', 'Dificuldade', 'XP', 'Iniciaram', 'Concluíram', 'Taxa'].forEach((t) => {
            const th = el('th', null, t);
            th.scope = 'col';
            cab.appendChild(th);
        });
        const corpo = tabela.createTBody();
        p.missoes.forEach((m) => {
            const tr = corpo.insertRow();
            const nome = tr.insertCell();
            nome.append(el('strong', null, m.nome), el('span', null, m.descricao));
            [`${m.objetivo_rotulo}: ${numero(m.objetivo)}`, m.dificuldade_rotulo, numero(m.xp), numero(m.iniciaram), numero(m.concluiram), m.taxa === null ? 'sem dados' : `${m.taxa}%`]
                .forEach((t) => { tr.insertCell().textContent = t; });
        });
        rolagem.appendChild(tabela);
        bloco.appendChild(rolagem);
        return bloco;
    }

    /* ---------------- Configurações ---------------- */

    function campoNumero(rotulo, id, valor, max) {
        const l = el('label', 'cq-adm-campo');
        l.appendChild(el('span', 'detail-label', rotulo));
        const i = el('input', 'adm-input');
        i.type = 'number';
        i.min = 0;
        i.max = max;
        i.step = 1;
        i.id = id;
        i.value = valor;
        l.appendChild(i);
        return l;
    }

    function desenharConfig() {
        const alvo = $('ms-adm-config-campos');
        alvo.replaceChildren(...Object.keys(dados.periodicidades).map((tipo) => {
            const c = dados.config[tipo];
            const nome = tipo === 'diaria' ? 'Missões diárias' : 'Missões semanais';
            const bloco = el('fieldset', 'ms-adm-fieldset glass-card');
            bloco.appendChild(el('legend', null, nome));
            const linha = el('div', 'ms-adm-linha ms-adm-linha-2');
            linha.append(campoNumero('Quantidade por período', `ms-cfg-${tipo}-qtd`, c.qtd, c.qtd_maxima), campoNumero('Bônus por concluir todas (XP)', `ms-cfg-${tipo}-bonus`, c.bonus, 2000));
            bloco.appendChild(linha);
            bloco.appendChild(el('p', 'ms-adm-cab', 'Por dificuldade: proporção no sorteio e limites da recompensa'));
            Object.entries(dados.dificuldades).forEach(([dif, rotulo]) => {
                const l = el('div', 'ms-adm-linha ms-adm-linha-3');
                l.append(campoNumero(`${rotulo}: proporção`, `ms-cfg-${tipo}-${dif}-peso`, c.distribuicao[dif], 10),
                    campoNumero('XP mínimo', `ms-cfg-${tipo}-${dif}-min`, c.limites[dif][0], 2000),
                    campoNumero('XP máximo', `ms-cfg-${tipo}-${dif}-max`, c.limites[dif][1], 2000));
                bloco.appendChild(l);
            });
            return bloco;
        }));
        $('ms-adm-config-especiais').checked = dados.config.especiais_ativas;
    }

    function salvarConfig() {
        const corpo = { acao: 'config_salvar', especiais_ativas: $('ms-adm-config-especiais').checked };
        Object.keys(dados.periodicidades).forEach((tipo) => {
            const v = (sufixo) => $(`ms-cfg-${tipo}-${sufixo}`).value;
            corpo[tipo] = { qtd: v('qtd'), bonus: v('bonus'), distribuicao: {}, limites: {} };
            Object.keys(dados.dificuldades).forEach((dif) => {
                corpo[tipo].distribuicao[dif] = v(`${dif}-peso`);
                corpo[tipo].limites[dif] = [v(`${dif}-min`), v(`${dif}-max`)];
            });
        });
        const erro = $('ms-adm-config-erro');
        erro.hidden = true;
        const b = $('ms-adm-config-salvar');
        b.disabled = true;
        enviar(corpo).then((r) => {
            if (!r.success) {
                erro.textContent = r.error;
                erro.hidden = false;
                return null;
            }
            avisar(r.mensagem, false);
            mensagem.scrollIntoView({ block: 'center', behavior: 'smooth' });
            return carregar();
        }).finally(() => { b.disabled = false; });
    }

    /* ---------------- Formulário (modelo ou especial) ---------------- */

    const CAMPOS = { nome: 'nome', descricao: 'descricao', categoria: 'categoria', dificuldade: 'dificuldade', tipo_objetivo: 'objetivo-tipo' };
    const CAMPOS_DO_ALVO = {
        modelo: { periodicidade: 'periodicidade', objetivos: 'objetivos', xp_base: 'xp-base', xp_por_unidade: 'xp-unidade', intervalo_minimo: 'intervalo' },
        especial: { objetivo: 'objetivo', xp: 'xp', id_topico: 'topico', inicio: 'inicio', fim: 'fim' }
    };
    const campo = (sufixo) => $(`ms-form-${sufixo}`);
    const metricaAtual = () => dados.metricas.find((m) => m.chave === campo('objetivo-tipo').value);

    function desenharIcones() {
        const termo = campo('icones-busca').value.trim().toLowerCase();
        campo('icones').replaceChildren(...dados.icones.filter((i) => !termo || i.rotulo.toLowerCase().includes(termo)).map((i) => {
            const b = el('button', 'cq-adm-icone-opcao' + (i.chave === form.icone ? ' selecionado' : ''));
            b.type = 'button';
            b.setAttribute('role', 'radio');
            b.setAttribute('aria-checked', String(i.chave === form.icone));
            b.setAttribute('aria-label', i.rotulo);
            b.title = i.rotulo;
            b.innerHTML = i.svg; // SVG da biblioteca do servidor
            b.addEventListener('click', () => { form.icone = i.chave; desenharIcones(); });
            return b;
        }));
    }

    /** Só os objetivos que funcionam na periodicidade escolhida. */
    function atualizarObjetivos() {
        const periodicidade = campo('periodicidade').value;
        const validas = dados.metricas.filter((m) => form.alvo === 'especial' || m.periodicidades.includes(periodicidade));
        opcoes(campo('objetivo-tipo'), validas.map((m) => [m.chave, m.rotulo]));
        atualizarMetrica();
    }

    function atualizarMetrica() {
        const m = metricaAtual();
        campo('objetivo-ajuda').textContent = m ? m.descricao : '';
        const aceita = !!m && m.topico;
        campo('grupo-sortear').hidden = form.alvo !== 'modelo' || !aceita;
        campo('grupo-topico').hidden = form.alvo !== 'especial' || !aceita;
        if (!aceita) {
            campo('sortear').checked = false;
            campo('topico').value = '';
        }
    }

    function abrirForm(alvo, m) {
        form = { alvo, id: m ? m.id : null, icone: m ? m.icone : 'foguete' };
        modal.querySelectorAll('[data-ms-so]').forEach((e) => { e.hidden = e.dataset.msSo !== alvo; });
        campo('titulo').textContent = alvo === 'modelo' ? (m ? 'Editar modelo' : 'Novo modelo') : (m ? 'Editar missão especial' : 'Nova missão especial');
        campo('subtitulo').textContent = alvo === 'modelo'
            ? 'As missões já geradas não mudam: a alteração vale a partir do próximo período'
            : 'Aparece para todos os usuários entre as datas escolhidas';
        campo('ativo-rotulo').textContent = alvo === 'modelo' ? 'Ativo (pode ser sorteado nas próximas missões)' : 'Ativa (visível para os usuários)';

        const valores = m || { nome: '', descricao: '', periodicidade: 'diaria', categoria: 'aprendizagem', dificuldade: 'facil', objetivos: '', xp_base: 20, xp_por_unidade: 5, intervalo_minimo: 1, objetivo: '', xp: 100, id_topico: '' };
        campo('periodicidade').value = valores.periodicidade || 'diaria';
        atualizarObjetivos();
        Object.entries({ ...CAMPOS, ...CAMPOS_DO_ALVO[alvo] }).forEach(([chave, sufixo]) => {
            if (valores[chave] !== undefined) campo(sufixo).value = valores[chave] === null ? '' : String(valores[chave]);
        });
        atualizarMetrica();
        campo('inicio').value = (m && m.inicio_campo) || '';
        campo('fim').value = (m && m.fim_campo) || '';
        campo('inicio').disabled = !!m && m.situacao === 'em_andamento';
        campo('sortear').checked = !!(m && m.utilizar_topico);
        campo('ativo').checked = m ? m.ativo : true;
        campo('icones-busca').value = '';
        campo('erro').hidden = true;
        campo('exemplos').replaceChildren();
        desenharIcones();
        pedirPrevia();
        modal.classList.remove('hidden');
        campo('nome').focus();
    }

    const fecharForm = () => {
        modal.classList.add('hidden');
        document.body.style.overflow = '';
    };

    function lerForm() {
        const corpo = { icone: form.icone, ativo: campo('ativo').checked };
        Object.entries({ ...CAMPOS, ...CAMPOS_DO_ALVO[form.alvo] }).forEach(([chave, sufixo]) => { corpo[chave] = campo(sufixo).value; });
        if (form.alvo === 'modelo') corpo.utilizar_topico = campo('sortear').checked;
        if (form.id) corpo.id = form.id;
        return corpo;
    }

    /** Exemplos calculados pelo gerador do servidor, um pouco depois de a pessoa parar de digitar. */
    function pedirPrevia() {
        clearTimeout(pedirPrevia.timer);
        if (form.alvo !== 'modelo') return;
        const pedido = pedirPrevia.pedido = (pedirPrevia.pedido || 0) + 1;
        pedirPrevia.timer = setTimeout(() => {
            const corpo = lerForm();
            if (!corpo.nome.trim() || !corpo.descricao.trim() || !corpo.objetivos.trim()) {
                campo('exemplos').replaceChildren(el('li', 'adm-meta-suave', 'Preencha o nome, a descrição e os valores do objetivo.'));
                return;
            }
            enviar({ ...corpo, acao: 'modelo_previa' }).then((r) => {
                if (pedido !== pedirPrevia.pedido) return;
                if (r.success) listaExemplos(campo('exemplos'), r.exemplos);
                else campo('exemplos').replaceChildren(el('li', 'adm-meta-suave', r.error));
            });
        }, 400);
    }

    function salvar() {
        campo('erro').hidden = true;
        campo('salvar').disabled = true;
        enviar({ ...lerForm(), acao: form.alvo === 'modelo' ? 'modelo_salvar' : 'especial_salvar' }).then((r) => {
            if (!r.success) {
                campo('erro').textContent = r.error;
                campo('erro').hidden = false;
                campo('erro').scrollIntoView({ block: 'nearest' });
                return null;
            }
            fecharForm();
            avisar(r.mensagem, false);
            return carregar();
        }).finally(() => { campo('salvar').disabled = false; });
    }

    /* ---------------- Eventos ---------------- */

    secao.querySelectorAll('[data-ms-secao]').forEach((b) => b.addEventListener('click', () => {
        const alvo = b.dataset.msSecao;
        secao.querySelectorAll('[data-ms-secao]').forEach((x) => {
            x.classList.toggle('active', x === b);
            x.setAttribute('aria-selected', String(x === b));
        });
        secao.querySelectorAll('[data-ms-conteudo]').forEach((c) => { c.hidden = c.dataset.msConteudo !== alvo; });
        $('ms-adm-novo-modelo').hidden = alvo !== 'modelos';
        $('ms-adm-nova-especial').hidden = alvo !== 'especiais';
        if (alvo === 'geradas') carregarGeradas(geradas.tipo, 0);
    }));
    secao.querySelectorAll('[data-ms-geradas]').forEach((b) => b.addEventListener('click', () => {
        secao.querySelectorAll('[data-ms-geradas]').forEach((x) => x.classList.toggle('active', x === b));
        carregarGeradas(b.dataset.msGeradas, 0);
    }));
    $('ms-adm-mais').addEventListener('click', () => carregarGeradas(geradas.tipo, geradas.pagina + 1));

    filtros.forEach((f) => f.addEventListener('input', () => dados && desenharModelos()));
    $('ms-adm-novo-modelo').addEventListener('click', () => dados && abrirForm('modelo', null));
    $('ms-adm-nova-especial').addEventListener('click', () => dados && abrirForm('especial', null));
    $('ms-adm-config').addEventListener('submit', (e) => { e.preventDefault(); if (dados) salvarConfig(); });

    campo('cancelar').addEventListener('click', fecharForm);
    campo('salvar').addEventListener('click', salvar);
    $('ms-form').addEventListener('submit', (e) => { e.preventDefault(); salvar(); });
    $('ms-form').addEventListener('input', pedirPrevia);
    campo('periodicidade').addEventListener('change', () => { atualizarObjetivos(); pedirPrevia(); });
    campo('objetivo-tipo').addEventListener('change', atualizarMetrica);
    campo('icones-busca').addEventListener('input', desenharIcones);
    // Clicar fora, no X ou apertar Esc: já tratado para todos os modais em home-adm.js

    // Carrega só quando a aba é aberta pela primeira vez
    function talvezCarregar() {
        if (!carregado && secao.classList.contains('active')) {
            carregado = true;
            carregar();
        }
    }
    new MutationObserver(talvezCarregar).observe(secao, { attributes: true, attributeFilter: ['class'] });
    talvezCarregar();
})();
