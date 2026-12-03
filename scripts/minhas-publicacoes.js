/**
 * minhas-publicacoes.js — situação dos posts e artigos do usuário (home-user.php).
 * Estados: carregando, erro (com nova tentativa), vazio e lista.
 * Todo texto vindo da API é inserido com textContent.
 */
(function () {
    const API = URL_BASE + '/api/api-minhas-publicacoes.php';
    const SVG_NS = 'http://www.w3.org/2000/svg';
    const ICONES = {
        pendente: 'M12 2a10 10 0 1 0 0 20a10 10 0 1 0 0-20z M12 6v6l4 2',
        ok: 'M22 11.1V12a10 10 0 1 1-5.9-9.1 M22 4L12 14l-3-3',
        recusado: 'M12 2a10 10 0 1 0 0 20a10 10 0 1 0 0-20z M15 9l-6 6 M9 9l6 6',
        erro: 'M12 2a10 10 0 1 0 0 20a10 10 0 1 0 0-20z M12 8v4 M12 16h.01',
        externo: 'M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6 M15 3h6v6 M10 14L21 3',
    };

    function icone(nome) {
        const svg = document.createElementNS(SVG_NS, 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        const p = document.createElementNS(SVG_NS, 'path');
        p.setAttribute('d', ICONES[nome] || ICONES.pendente);
        svg.appendChild(p);
        return svg;
    }

    function el(tag, classe = '', texto = null) {
        const n = document.createElement(tag);
        if (classe) n.className = classe;
        if (texto !== null && texto !== undefined) n.textContent = texto;
        return n;
    }

    function formatarData(valor) {
        if (!valor) return '';
        const d = new Date(String(valor).replace(' ', 'T'));
        return isNaN(d) ? '' : d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric' });
    }

    document.addEventListener('DOMContentLoaded', () => {
        const conteudo = document.getElementById('mp-conteudo');
        const abas = document.querySelectorAll('.mp-aba');
        if (!conteudo) return;

        let dados = null;
        let abaAtual = 'posts';

        function estado(tipo, mensagem, acao) {
            conteudo.replaceChildren();
            const box = el('div', `mp-estado mp-estado-${tipo}`);
            box.setAttribute('role', tipo === 'erro' ? 'alert' : 'status');
            box.appendChild(tipo === 'carregando' ? el('span', 'mp-spinner') : icone(tipo === 'erro' ? 'erro' : 'pendente'));
            box.appendChild(el('span', '', mensagem));
            if (acao) box.appendChild(acao);
            conteudo.appendChild(box);
        }

        function render() {
            const itens = (dados && dados[abaAtual]) || [];
            if (!itens.length) {
                const link = el('a', 'mp-link', abaAtual === 'posts' ? 'Criar uma postagem' : 'Escrever um artigo');
                link.href = abaAtual === 'posts' ? URL_BASE + '/userScreen/create-post.php' : URL_BASE + '/userScreen/create-article.php';
                estado('vazio', abaAtual === 'posts' ? 'Você ainda não enviou nenhum post.' : 'Você ainda não enviou nenhum artigo.', link);
                return;
            }
            const lista = el('ul', 'mp-lista');
            itens.forEach(item => {
                const li = el('li', `mp-item mp-tom-${item.tom}`);
                const topo = el('div', 'mp-item-topo');
                const titulo = el('strong', 'mp-item-titulo', item.titulo);
                const chip = el('span', `mp-chip mp-chip-${item.tom}`);
                chip.append(icone(item.tom === 'ok' ? 'ok' : (item.tom === 'recusado' ? 'recusado' : 'pendente')), el('span', '', item.situacao));
                topo.append(titulo, chip);

                const meta = el('span', 'mp-item-meta', [item.topico, formatarData(item.data)].filter(Boolean).join(' • '));
                const msg = el('p', 'mp-item-msg', item.mensagem);
                li.append(topo, meta, msg);

                if (item.url) {
                    const a = el('a', 'mp-link');
                    a.href = item.url;
                    a.append(el('span', '', 'Ver publicação'), icone('externo'));
                    li.appendChild(a);
                }
                lista.appendChild(li);
            });
            conteudo.replaceChildren(lista);
        }

        async function carregar() {
            estado('carregando', 'Carregando suas publicações...');
            try {
                const res = await fetch(API, { headers: { Accept: 'application/json' } });
                let data = null;
                try { data = await res.json(); } catch (_) { data = null; }
                if (!res.ok || !data || !data.success) throw new Error((data && data.error) || 'erro');
                dados = data;
                render();
            } catch (_) {
                const tentar = el('button', 'mp-link', 'Tentar novamente');
                tentar.type = 'button';
                tentar.addEventListener('click', carregar);
                estado('erro', 'Não foi possível carregar suas publicações.', tentar);
            }
        }

        abas.forEach(aba => {
            aba.addEventListener('click', () => {
                abaAtual = aba.dataset.mpAba;
                abas.forEach(a => {
                    a.classList.toggle('is-ativa', a === aba);
                    a.setAttribute('aria-selected', a === aba ? 'true' : 'false');
                });
                if (dados) render();
            });
        });

        carregar();
    });
})();
