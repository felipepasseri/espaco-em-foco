/**
 * selo-admin.js — selo visual de administrador para conteúdo montado no navegador
 * (hover cards, listas, comentários, cards da comunidade e prévia de perfil).
 *
 * O selo só é exibido quando o BACKEND informa is_admin / data-admin = 1
 * (calculado a partir de userroles). Mesmo desenho de seloAdminHtml() em
 * userScreen/user-functions.php — manter os paths iguais.
 */
(function () {
    const ESCUDO = 'M12 2.5l7.5 3.2v5.6c0 4.6-3.1 8.8-7.5 10.2c-4.4-1.4-7.5-5.6-7.5-10.2V5.7z';
    const CHECK = 'M8.6 12.2l2.4 2.4l4.6-4.8';

    function ehAdmin(valor) {
        return valor === true || valor === 1 || valor === '1';
    }

    /** HTML estático (sem dados do usuário) — seguro para template strings. */
    function html(tamanho = 'sm') {
        const t = ['sm', 'md', 'lg'].includes(tamanho) ? tamanho : 'sm';
        return `<span class="selo-admin selo-admin-${t}" tabindex="0" role="img" aria-label="Administrador" data-tooltip="Administrador">`
            + `<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">`
            + `<path class="selo-admin-escudo" d="${ESCUDO}"/><path class="selo-admin-check" d="${CHECK}"/>`
            + `</svg></span>`;
    }

    /** Selo apenas se o usuário for administrador (string vazia caso contrário). */
    function seAdmin(valor, tamanho = 'sm') {
        return ehAdmin(valor) ? html(tamanho) : '';
    }

    /** Mostra/oculta o selo do hover card (#hc-admin-badge) conforme data-admin do gatilho. */
    function atualizarHoverCard(trigger) {
        const alvo = document.getElementById('hc-admin-badge');
        if (!alvo) return;
        if (!alvo.firstChild) alvo.innerHTML = html('sm');
        alvo.hidden = !ehAdmin(trigger && trigger.dataset ? trigger.dataset.admin : null);
    }

    /** Põe o mini perfil logo abaixo do nome (ou acima, se não couber), sem sair da tela. */
    function posicionarHoverCard(cartao, trigger) {
        const r = trigger.getBoundingClientRect();
        const folga = 12;
        const esquerda = Math.min(r.left, document.documentElement.clientWidth - cartao.offsetWidth - folga);
        const cabeEmbaixo = r.bottom + 5 + cartao.offsetHeight <= window.innerHeight - folga;
        cartao.style.left = `${Math.max(folga, esquerda)}px`;
        cartao.style.top = `${cabeEmbaixo ? r.bottom + 5 : Math.max(folga, r.top - 5 - cartao.offsetHeight)}px`;
    }

    /**
     * Insere o selo ao lado do nome em todo gatilho de perfil (.hover-trigger) cujo
     * data-admin = 1 — inclusive listas e cards montados depois via fetch.
     * Gatilhos com data-selo="servidor" já receberam o selo no PHP e são ignorados.
     */
    function decorar(raiz) {
        const escopo = raiz && raiz.querySelectorAll ? raiz : document;
        const alvos = [];
        if (escopo.matches && escopo.matches('.hover-trigger[data-admin="1"]')) alvos.push(escopo);
        escopo.querySelectorAll('.hover-trigger[data-admin="1"]').forEach(el => alvos.push(el));

        alvos.forEach(gatilho => {
            if (gatilho.dataset.selo) return;
            gatilho.dataset.selo = 'cliente';
            // Itens de lista em que o gatilho é o <li>: o selo vai dentro do rótulo do nome
            const rotulo = gatilho.matches('li') ? gatilho.querySelector('.friend-name, .user-list-username') : null;
            const selo = document.createElement('span');
            selo.innerHTML = html('sm');
            const no = selo.firstChild;
            if (rotulo) rotulo.appendChild(no);
            else {
                // Nome e selo numa linha só: soltos num contêiner em coluna, o selo cairia embaixo do nome
                const linha = document.createElement('span');
                linha.className = 'nome-selo-linha';
                gatilho.replaceWith(linha);
                linha.append(gatilho, no);
            }
        });
    }

    function iniciar() {
        decorar(document);
        if (!('MutationObserver' in window)) return;
        new MutationObserver(mutacoes => {
            mutacoes.forEach(m => m.addedNodes.forEach(n => {
                if (n.nodeType === 1) decorar(n);
            }));
        }).observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
    else iniciar();

    window.SeloAdmin = { ehAdmin, html, seAdmin, atualizarHoverCard, posicionarHoverCard, decorar };
})();
