/**
 * equipe.js — seção "Conheça nossa equipe" (index.php)
 *
 * - Um único modal reutilizável, alimentado pelos dados de equipe-dados.php
 *   (embutidos na página como JSON).
 * - Prévia flutuante do perfil na plataforma: hover/foco no desktop, toque no mobile.
 *   Os dados do perfil vêm do banco via api/api-equipe-perfil.php (nada hardcoded
 *   além do vínculo membro -> nome de usuário, feito no servidor).
 * - Todo texto dinâmico é inserido com textContent.
 */

const API_PERFIL = URL_BASE + '/api/api-equipe-perfil.php';
const SVG_NS = 'http://www.w3.org/2000/svg';
const ICONES = {
    github: 'M9 19c-5 1.5-5-2.5-7-3 M15 22v-3.9a3.4 3.4 0 0 0-.9-2.6c3.1-.4 6.4-1.5 6.4-6.9a5.4 5.4 0 0 0-1.5-3.7a5 5 0 0 0-.1-3.8s-1.2-.3-3.9 1.5a13.4 13.4 0 0 0-7 0C5.3 1.1 4.1 1.4 4.1 1.4a5 5 0 0 0-.1 3.8A5.4 5.4 0 0 0 2.5 8.9c0 5.4 3.3 6.5 6.4 6.9a3.4 3.4 0 0 0-.9 2.6V22',
    linkedin: 'M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-4 0v7h-4v-7a6 6 0 0 1 6-6z M2 9h4v12H2z M4 2a2 2 0 1 0 0 4a2 2 0 1 0 0-4z',
    site: 'M12 2a10 10 0 1 0 0 20a10 10 0 1 0 0-20z M2 12h20 M12 2a15 15 0 0 1 4 10a15 15 0 0 1-4 10a15 15 0 0 1-4-10a15 15 0 0 1 4-10z',
    instagram: 'M7 2h10a5 5 0 0 1 5 5v10a5 5 0 0 1-5 5H7a5 5 0 0 1-5-5V7a5 5 0 0 1 5-5z M16 11.4A4 4 0 1 1 12.6 8A4 4 0 0 1 16 11.4z M17.5 6.5h.01',
    email: 'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z M22 6l-10 7L2 6',
    usuario: 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2 M12 3a4 4 0 1 0 0 8a4 4 0 1 0 0-8z',
    externo: 'M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6 M15 3h6v6 M10 14L21 3',
    alerta: 'M12 2a10 10 0 1 0 0 20a10 10 0 1 0 0-20z M12 8v4 M12 16h.01',
};

function icone(nome) {
    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    const path = document.createElementNS(SVG_NS, 'path');
    path.setAttribute('d', ICONES[nome] || ICONES.site);
    svg.appendChild(path);
    return svg;
}

function el(tag, classe = '', texto = null) {
    const n = document.createElement(tag);
    if (classe) n.className = classe;
    if (texto !== null && texto !== undefined) n.textContent = texto;
    return n;
}

function placeholder(texto) {
    return el('span', 'equipe-placeholder', texto);
}

function urlSegura(url) {
    try {
        const u = new URL(url, window.location.href);
        return ['https:', 'http:', 'mailto:'].includes(u.protocol) ? u.href : null;
    } catch (_) {
        return null;
    }
}

export default function iniciarEquipe() {
    const fonte = document.getElementById('equipe-dados');
    const overlay = document.getElementById('equipe-modal');
    const preview = document.getElementById('perfil-preview');
    if (!fonte || !overlay || !preview) return;

    let equipe = [];
    try {
        equipe = JSON.parse(fonte.textContent || '[]');
    } catch (_) {
        return;
    }
    const porId = new Map(equipe.map(m => [m.id, m]));
    const cachePerfis = new Map();
    const semHover = window.matchMedia('(hover: none)').matches;

    const modal = overlay.querySelector('.equipe-modal');
    const campos = {
        foto: document.getElementById('equipe-modal-foto'),
        nome: document.getElementById('equipe-modal-nome'),
        cargo: document.getElementById('equipe-modal-cargo'),
        bio: document.getElementById('equipe-modal-bio'),
        contribuicoes: document.getElementById('equipe-modal-contribuicoes'),
        tecnologias: document.getElementById('equipe-modal-tecnologias'),
        links: document.getElementById('equipe-modal-links'),
        perfil: document.getElementById('equipe-modal-perfil'),
    };

    let gatilhoAnterior = null;
    let membroAtual = null;
    let timerPreview = null;

    // ------------------------------------------------------------------
    // Modal
    // ------------------------------------------------------------------
    function preencher(m) {
        campos.foto.src = m.foto;
        campos.foto.alt = `Foto de ${m.nome}`;
        campos.nome.textContent = m.nome;
        campos.cargo.textContent = m.cargo || 'Função no projeto: em breve';
        campos.cargo.classList.toggle('is-placeholder', !m.cargo);

        campos.bio.replaceChildren(m.biografia ? document.createTextNode(m.biografia) : placeholder('Biografia em breve.'));

        campos.contribuicoes.replaceChildren();
        if (Array.isArray(m.contribuicoes) && m.contribuicoes.length) {
            m.contribuicoes.forEach(c => campos.contribuicoes.appendChild(el('li', '', c)));
        } else {
            campos.contribuicoes.appendChild(el('li', 'equipe-placeholder', 'Contribuições em breve.'));
        }

        campos.tecnologias.replaceChildren();
        if (Array.isArray(m.tecnologias) && m.tecnologias.length) {
            m.tecnologias.forEach(t => campos.tecnologias.appendChild(el('span', 'equipe-chip', t)));
        } else {
            campos.tecnologias.appendChild(placeholder('Em breve.'));
        }

        campos.links.replaceChildren();
        const links = (Array.isArray(m.links) ? m.links : []).filter(l => l && urlSegura(l.url));
        if (links.length) {
            links.forEach(l => {
                const a = el('a', 'equipe-link');
                a.href = urlSegura(l.url);
                a.target = '_blank';
                a.rel = 'noopener noreferrer';
                a.append(icone(ICONES[l.tipo] ? l.tipo : 'site'), el('span', '', l.rotulo || l.url));
                campos.links.appendChild(a);
            });
        } else {
            campos.links.appendChild(placeholder('Nenhum link disponível ainda.'));
        }

        campos.perfil.replaceChildren();
        if (m.usuario_plataforma) {
            const chip = el('button', 'perfil-chip');
            chip.type = 'button';
            chip.dataset.membro = m.id;
            chip.setAttribute('aria-haspopup', 'dialog');
            chip.setAttribute('aria-expanded', 'false');
            chip.append(icone('usuario'), el('span', '', '@' + m.usuario_plataforma));
            const dica = el('span', 'perfil-chip-dica', semHover ? 'Toque para ver a prévia' : 'Passe o cursor para ver a prévia');
            campos.perfil.append(chip, dica);
            ligarPreview(chip);
        } else {
            campos.perfil.appendChild(placeholder('Perfil na plataforma em breve.'));
        }
    }

    function focaveis() {
        return Array.from(modal.querySelectorAll('button, a[href], [tabindex]:not([tabindex="-1"])'))
            .filter(n => !n.hasAttribute('disabled') && n.offsetParent !== null);
    }

    function abrir(id, gatilho) {
        const m = porId.get(id);
        if (!m) return;
        membroAtual = m;
        gatilhoAnterior = gatilho || document.activeElement;
        preencher(m);
        overlay.hidden = false;
        requestAnimationFrame(() => overlay.classList.add('is-aberto'));
        document.body.style.overflow = 'hidden';
        overlay.querySelector('[data-fechar-equipe]').focus();
    }

    function fechar() {
        esconderPreview();
        overlay.classList.remove('is-aberto');
        overlay.hidden = true;
        document.body.style.overflow = '';
        membroAtual = null;
        if (gatilhoAnterior && typeof gatilhoAnterior.focus === 'function') gatilhoAnterior.focus();
    }

    document.querySelectorAll('.team-card[data-membro]').forEach(card => {
        card.addEventListener('click', () => abrir(card.dataset.membro, card));
    });

    overlay.addEventListener('click', e => {
        if (e.target === overlay || e.target.closest('[data-fechar-equipe]')) fechar();
    });

    document.addEventListener('keydown', e => {
        if (overlay.hidden) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            if (!preview.hidden) esconderPreview(true);
            else fechar();
            return;
        }
        if (e.key === 'Tab') {
            const itens = focaveis();
            if (!itens.length) return;
            const primeiro = itens[0];
            const ultimo = itens[itens.length - 1];
            if (e.shiftKey && document.activeElement === primeiro) { e.preventDefault(); ultimo.focus(); }
            else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primeiro.focus(); }
        }
    });

    // ------------------------------------------------------------------
    // Prévia do perfil
    // ------------------------------------------------------------------
    async function carregarPerfil(id) {
        if (cachePerfis.has(id)) return cachePerfis.get(id);
        const res = await fetch(`${API_PERFIL}?membro=${encodeURIComponent(id)}`, { headers: { Accept: 'application/json' } });
        let data = null;
        try { data = await res.json(); } catch (_) { data = null; }
        const resultado = { ok: res.ok && data && data.encontrado, status: res.status, data };
        if (resultado.ok || res.status === 404) cachePerfis.set(id, resultado); // não guarda erros temporários
        return resultado;
    }

    function posicionar(ancora) {
        if (window.innerWidth <= 560) {
            preview.classList.add('is-folha');
            preview.style.top = '';
            preview.style.left = '';
            return;
        }
        preview.classList.remove('is-folha');
        const r = ancora.getBoundingClientRect();
        const largura = preview.offsetWidth || 300;
        const altura = preview.offsetHeight || 220;
        let top = r.bottom + 10;
        if (top + altura > window.innerHeight - 12) top = Math.max(12, r.top - altura - 10);
        let left = r.left;
        left = Math.min(Math.max(12, left), window.innerWidth - largura - 12);
        preview.style.top = `${top}px`;
        preview.style.left = `${left}px`;
    }

    function renderEstado(tipo, mensagem) {
        preview.replaceChildren();
        const box = el('div', `perfil-preview-estado perfil-preview-${tipo}`);
        box.setAttribute('role', tipo === 'erro' ? 'alert' : 'status');
        box.appendChild(tipo === 'carregando' ? el('span', 'perfil-preview-spinner') : icone('alerta'));
        box.appendChild(el('span', '', mensagem));
        preview.appendChild(box);
    }

    function renderPerfil(resultado) {
        const { perfil, logado } = resultado.data;
        preview.replaceChildren();

        const topo = el('div', 'perfil-preview-topo');
        const foto = el('img', 'perfil-preview-foto');
        foto.src = perfil.foto;
        foto.alt = '';
        const nomes = el('div', 'perfil-preview-nomes');
        const linhaNome = el('span', 'perfil-preview-nome nome-com-selo', perfil.nome);
        if (perfil.is_admin && window.SeloAdmin) linhaNome.insertAdjacentHTML('beforeend', window.SeloAdmin.html('sm'));
        nomes.append(linhaNome, el('span', 'perfil-preview-usuario', '@' + perfil.nomeDeUsuario));
        topo.append(foto, nomes);

        const bio = el('p', 'perfil-preview-bio');
        if (perfil.biografia) bio.textContent = perfil.biografia;
        else bio.appendChild(placeholder('Biografia ainda não informada.'));

        const stats = el('div', 'perfil-preview-stats');
        [
            ['Nível', perfil.nivel],
            ['Camada', perfil.camada],
            ['Seguidores', perfil.seguidores],
            ['Posts', perfil.posts_publicados],
        ].forEach(([rotulo, valor]) => {
            const s = el('div', 'perfil-preview-stat');
            s.append(el('strong', '', String(valor)), el('span', '', rotulo));
            stats.appendChild(s);
        });

        const link = el('a', 'perfil-preview-botao');
        if (logado) {
            link.href = `${URL_BASE}/userScreen/profile.php?user=${encodeURIComponent(perfil.nomeDeUsuario)}`;
            link.append(el('span', '', 'Ver perfil completo'), icone('externo'));
        } else {
            link.href = URL_BASE + '/login/login.php';
            link.append(el('span', '', 'Entre para ver o perfil completo'), icone('externo'));
        }

        preview.append(topo, bio, stats, link);
    }

    async function mostrarPreview(chip) {
        clearTimeout(timerPreview);
        preview.hidden = false;
        chip.setAttribute('aria-expanded', 'true');
        preview.dataset.ancora = chip.dataset.membro;
        renderEstado('carregando', 'Carregando perfil...');
        posicionar(chip);
        try {
            const resultado = await carregarPerfil(chip.dataset.membro);
            if (preview.hidden || preview.dataset.ancora !== chip.dataset.membro) return;
            if (resultado.ok) renderPerfil(resultado);
            else if (resultado.status === 404) renderEstado('vazio', (resultado.data && resultado.data.erro) || 'Perfil não encontrado na plataforma.');
            else renderEstado('erro', 'Não foi possível carregar o perfil. Tente novamente.');
        } catch (_) {
            renderEstado('erro', 'Falha de conexão ao carregar o perfil.');
        }
        posicionar(chip);
    }

    function esconderPreview(imediato = false) {
        clearTimeout(timerPreview);
        const executar = () => {
            preview.hidden = true;
            preview.replaceChildren();
            delete preview.dataset.ancora;
            document.querySelectorAll('.perfil-chip[aria-expanded="true"]').forEach(c => c.setAttribute('aria-expanded', 'false'));
        };
        if (imediato) executar();
        else timerPreview = setTimeout(executar, 220);
    }

    function ligarPreview(chip) {
        if (!semHover) {
            chip.addEventListener('mouseenter', () => mostrarPreview(chip));
            chip.addEventListener('mouseleave', () => esconderPreview());
            chip.addEventListener('focus', () => mostrarPreview(chip));
            chip.addEventListener('blur', () => esconderPreview());
        }
        // Toque (e clique/Enter como alternativa ao hover)
        chip.addEventListener('click', e => {
            e.stopPropagation();
            if (!preview.hidden && preview.dataset.ancora === chip.dataset.membro && semHover) esconderPreview(true);
            else mostrarPreview(chip);
        });
    }

    preview.addEventListener('mouseenter', () => clearTimeout(timerPreview));
    preview.addEventListener('mouseleave', () => { if (!semHover) esconderPreview(); });
    document.addEventListener('click', e => {
        if (!preview.hidden && !preview.contains(e.target) && !e.target.closest('.perfil-chip')) esconderPreview(true);
    });
    window.addEventListener('resize', () => { if (!preview.hidden) esconderPreview(true); });
    modal.addEventListener('scroll', () => { if (!preview.hidden) esconderPreview(true); }, { passive: true });
}
