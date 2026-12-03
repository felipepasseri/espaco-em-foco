/**
 * Notificação de conquista desbloqueada (toast no canto da tela).
 *
 * - Ao abrir a página, busca UMA vez os desbloqueios ainda não vistos (api-conquistas.php?pendentes=1);
 *   não há verificação periódica.
 * - Respostas de ações (ex.: quiz) podem trazer "conquistas_novas": window.ConquistasNotificacao.mostrar(lista).
 * - Fila: um toast por vez; mais de 3 de uma vez (ex.: concessão retroativa) viram UM aviso agrupado.
 * - Tudo o que é exibido é marcado como visto no servidor (não aparece de novo em outra página).
 */
(function () {
    'use strict';

    const API = () => `${window.URL_BASE || ''}/api/api-conquistas.php`;
    const DURACAO_MS = 5500;
    const LIMITE_INDIVIDUAL = 3;
    const fila = [];
    const jaExibidas = new Set();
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

    function marcarVistas(ids) {
        if (!ids.length) return;
        fetch(API(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ acao: 'marcar', ids })
        }).catch(() => { /* sem rede: aparece de novo na próxima página, sem prejuízo */ });
    }

    function mostrar(lista) {
        if (!Array.isArray(lista)) return;
        const novas = lista.filter((c) => c && c.id && !jaExibidas.has(c.id));
        if (!novas.length) return;
        novas.forEach((c) => jaExibidas.add(c.id));
        marcarVistas(novas.map((c) => c.id));

        if (novas.length > LIMITE_INDIVIDUAL) {
            fila.push({ agrupado: true, itens: novas });
        } else {
            novas.forEach((c) => fila.push({ agrupado: false, itens: [c] }));
        }
        proxima();
    }

    function proxima() {
        if (exibindo || !fila.length) return;
        exibindo = true;
        const aviso = fila.shift();
        const toast = aviso.agrupado ? toastAgrupado(aviso.itens) : toastIndividual(aviso.itens[0]);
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

    function buscarPendentes() {
        fetch(`${API()}?pendentes=1`, { credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : null))
            .then((d) => { if (d && d.success) mostrar(d.pendentes); })
            .catch(() => { /* silencioso: notificação não é essencial */ });
    }

    window.ConquistasNotificacao = { mostrar };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', buscarPendentes);
    } else {
        buscarPendentes();
    }
})();
