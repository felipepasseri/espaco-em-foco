/**
 * Avisos de gamificação (toast no canto da tela): missão concluída, bônus e conquista desbloqueada.
 *
 * - Ao abrir a página, busca UMA vez os avisos ainda não vistos (api-conquistas.php?pendentes=1);
 *   não há verificação periódica.
 * - Respostas de ações (quiz, comentário, curtida) podem trazer "missoes" e "conquistas_novas":
 *   window.ConquistasNotificacao.mostrarResultado(resposta).
 * - Fila: um toast por vez; mais de 3 do mesmo tipo de uma vez viram UM aviso agrupado.
 * - Tudo o que é exibido é marcado como visto no servidor (não aparece de novo em outra página).
 */
(function () {
    'use strict';

    const API = () => `${window.URL_BASE || ''}/api/api-conquistas.php`;
    const DURACAO_MS = 5500;
    const LIMITE_INDIVIDUAL = 3;
    const fila = [];
    const jaExibidas = new Set();
    const missoesExibidas = new Set();
    const bonusExibidos = new Set();
    let exibindo = false;
    let container = null;

    function el(tag, classe, texto) {
        const e = document.createElement(tag);
        if (classe) e.className = classe;
        if (texto !== undefined && texto !== null) e.textContent = texto;
        return e;
    }

    function garantirContainer() {
        if (container) return container;
        container = el('div', 'cq-toasts');
        container.setAttribute('aria-live', 'polite');
        container.setAttribute('aria-atomic', 'false');
        document.body.appendChild(container);
        return container;
    }

    function marcarVistas(vistas) {
        fetch(API(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ acao: 'marcar', ...vistas })
        }).catch(() => { /* sem rede: aparece de novo na próxima página, sem prejuízo */ });
    }

    function mostrar(lista) {
        if (!Array.isArray(lista)) return;
        const novas = lista.filter((c) => c && c.id && !jaExibidas.has(c.id));
        if (!novas.length) return;
        novas.forEach((c) => jaExibidas.add(c.id));
        marcarVistas({ ids: novas.map((c) => c.id) });

        if (novas.length > LIMITE_INDIVIDUAL) {
            fila.push(() => toastAgrupado(novas));
        } else {
            novas.forEach((c) => fila.push(() => toastIndividual(c)));
        }
        proxima();
    }

    /** Missões concluídas e bônus de período: { concluidas: [...], bonus: [...] } */
    function mostrarMissoes(avisos) {
        if (!avisos) return;
        const novas = (lista, vistas) => (Array.isArray(lista) ? lista : []).filter((a) => a && a.id && !vistas.has(a.id));
        const concluidas = novas(avisos.concluidas, missoesExibidas);
        const bonus = novas(avisos.bonus, bonusExibidos);
        if (!concluidas.length && !bonus.length) return;
        concluidas.forEach((m) => missoesExibidas.add(m.id));
        bonus.forEach((b) => bonusExibidos.add(b.id));
        marcarVistas({ missoes: concluidas.map((m) => m.id), bonus: bonus.map((b) => b.id) });

        if (concluidas.length > LIMITE_INDIVIDUAL) {
            fila.push(() => toastMissoesAgrupadas(concluidas));
        } else {
            concluidas.forEach((m) => fila.push(() => toastMissao(m)));
        }
        if (bonus.length > LIMITE_INDIVIDUAL) {
            fila.push(() => toastBonusAgrupados(bonus));
        } else {
            bonus.forEach((b) => fila.push(() => toastBonus(b)));
        }
        proxima();
    }

    /** Resposta de uma ação do site: mostra tudo o que ela trouxe. */
    function mostrarResultado(resposta) {
        if (!resposta) return;
        mostrarMissoes(resposta.missoes);
        mostrar(resposta.conquistas_novas);
    }

    function proxima() {
        if (exibindo || !fila.length) return;
        exibindo = true;
        const toast = fila.shift()();
        garantirContainer().appendChild(toast);
        requestAnimationFrame(() => toast.classList.add('visivel'));

        let timer = setTimeout(remover, DURACAO_MS);
        // Pausa enquanto o mouse ou o foco estiverem no aviso
        toast.addEventListener('mouseenter', () => clearTimeout(timer));
        toast.addEventListener('mouseleave', () => { timer = setTimeout(remover, 2000); });
        toast.querySelector('.cq-toast-fechar').addEventListener('click', remover);

        let removido = false;
        function remover() {
            if (removido) return;
            removido = true;
            clearTimeout(timer);
            toast.classList.remove('visivel');
            toast.classList.add('saindo');
            setTimeout(() => {
                toast.remove();
                exibindo = false;
                proxima();
            }, 400);
        }
    }

    function base(classeExtra) {
        const toast = el('div', 'cq-toast ' + classeExtra);
        toast.setAttribute('role', 'status');
        const fechar = el('button', 'cq-toast-fechar', '×');
        fechar.type = 'button';
        fechar.setAttribute('aria-label', 'Fechar aviso');
        toast.appendChild(fechar);
        toast.appendChild(el('span', 'cq-toast-brilho'));
        return toast;
    }

    function botaoVer(texto) {
        if (!window.Conquistas) return null;
        const b = el('button', 'cq-toast-ver', texto);
        b.type = 'button';
        b.addEventListener('click', () => window.Conquistas.abrir(''));
        return b;
    }

    function toastIndividual(c) {
        const toast = base(`cq-cat-${c.categoria}`);
        const icone = el('span', 'cq-toast-icone');
        icone.innerHTML = c.icone_svg; // SVG da biblioteca do servidor (somente paths)
        const texto = el('div', 'cq-toast-texto');
        texto.appendChild(el('span', 'cq-toast-rotulo', 'Conquista desbloqueada!'));
        texto.appendChild(el('strong', 'cq-toast-nome', c.nome));
        texto.appendChild(el('span', 'cq-toast-descricao', c.descricao));
        const ver = botaoVer('Ver conquistas');
        if (ver) texto.appendChild(ver);
        toast.appendChild(icone);
        toast.appendChild(texto);
        return toast;
    }

    function toastAgrupado(itens) {
        const toast = base('cq-toast-agrupado');
        const icones = el('span', 'cq-toast-icones');
        itens.slice(0, 5).forEach((c) => {
            const mini = el('span', `cq-toast-mini cq-cat-${c.categoria}`);
            mini.innerHTML = c.icone_svg;
            mini.title = c.nome;
            icones.appendChild(mini);
        });
        const texto = el('div', 'cq-toast-texto');
        texto.appendChild(el('span', 'cq-toast-rotulo', 'Novas conquistas!'));
        texto.appendChild(el('strong', 'cq-toast-nome', `Você desbloqueou ${itens.length} conquistas`));
        texto.appendChild(el('span', 'cq-toast-descricao',
            itens.slice(0, 3).map((c) => c.nome).join(', ') + (itens.length > 3 ? ' e mais...' : '')));
        const ver = botaoVer('Ver todas');
        if (ver) texto.appendChild(ver);
        toast.appendChild(icones);
        toast.appendChild(texto);
        return toast;
    }

    const formatarXp = (xp) => `+${Number(xp).toLocaleString('pt-BR')} XP`;
    const somarXp = (lista) => lista.reduce((t, a) => t + Number(a.xp), 0);

    /** Estrutura comum dos avisos de missão. */
    function toastDeMissao({ classe, icones, rotulo, nome, descricao, xp }) {
        const toast = base(classe);
        if (icones.length === 1) {
            const icone = el('span', 'cq-toast-icone');
            icone.innerHTML = icones[0].icone_svg; // SVG da biblioteca do servidor (somente paths)
            toast.appendChild(icone);
        } else {
            const grupo = el('span', 'cq-toast-icones');
            icones.slice(0, 5).forEach((m) => {
                const mini = el('span', 'cq-toast-mini');
                mini.innerHTML = m.icone_svg;
                mini.title = m.nome || '';
                grupo.appendChild(mini);
            });
            toast.appendChild(grupo);
        }
        const texto = el('div', 'cq-toast-texto');
        texto.appendChild(el('span', 'cq-toast-rotulo', rotulo));
        texto.appendChild(el('strong', 'cq-toast-nome', nome));
        texto.appendChild(el('span', 'cq-toast-descricao', descricao));
        texto.appendChild(el('span', 'cq-toast-xp', formatarXp(xp)));
        toast.appendChild(texto);
        return toast;
    }

    function toastMissao(m) {
        return toastDeMissao({
            classe: 'cq-cat-missoes', icones: [m], rotulo: 'Missão concluída!', nome: m.nome, descricao: m.descricao, xp: m.xp
        });
    }

    function toastMissoesAgrupadas(itens) {
        return toastDeMissao({
            classe: 'cq-cat-missoes', icones: itens, rotulo: 'Missões concluídas!', nome: `Você concluiu ${itens.length} missões`,
            descricao: itens.slice(0, 3).map((m) => m.nome).join(', ') + (itens.length > 3 ? ' e mais...' : ''), xp: somarXp(itens)
        });
    }

    function toastBonus(b) {
        const diario = b.tipo === 'diaria';
        const sequencia = b.sequencia > 1 ? ` Sequência: ${b.sequencia} ${diario ? 'dias' : 'semanas'}.` : '';
        return toastDeMissao({
            classe: 'cq-toast-bonus', icones: [b], rotulo: diario ? 'Bônus diário!' : 'Bônus semanal!',
            nome: diario ? 'Todas as missões do dia concluídas' : 'Todas as missões da semana concluídas',
            descricao: `Você completou o período inteiro.${sequencia}`, xp: b.xp
        });
    }

    function toastBonusAgrupados(itens) {
        return toastDeMissao({
            classe: 'cq-toast-bonus', icones: [itens[0]], rotulo: 'Bônus de missões!', nome: `${itens.length} bônus recebidos`,
            descricao: 'Você completou todas as missões desses períodos.', xp: somarXp(itens)
        });
    }

    function buscarPendentes() {
        fetch(`${API()}?pendentes=1`, { credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : null))
            .then((d) => { if (d && d.success) mostrarResultado({ missoes: d.missoes, conquistas_novas: d.pendentes }); })
            .catch(() => { /* silencioso: notificação não é essencial */ });
    }

    window.ConquistasNotificacao = { mostrar, mostrarMissoes, mostrarResultado };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', buscarPendentes);
    } else {
        buscarPendentes();
    }
})();
