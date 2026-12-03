/**
 * Links do header que apontam para seções (#inicio, #topicos, #sobre, #equipe, #missoes).
 * Incluído pelo navBar.php em todas as telas com o header padrão.
 *
 * - Mesma página: rolagem suave até a seção, descontando o header fixo.
 * - Vindo de outra página (ex.: fórum -> home-user.php#topicos): o navegador já pula para a
 *   seção, mas cards carregados depois (tópicos, artigos...) mudam a altura da página; por isso
 *   a posição é corrigida de novo quando a página termina de carregar.
 * - No mobile, fecha o menu aberto ao escolher um link.
 */
(function () {
    'use strict';

    const reduzirMovimento = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function alturaHeader() {
        const header = document.getElementById('main-header');
        return header ? header.getBoundingClientRect().height : 0;
    }

    function rolarPara(id, suave) {
        const alvo = id ? document.getElementById(id) : null;
        if (!alvo) return false;
        const topo = alvo.getBoundingClientRect().top + window.scrollY - alturaHeader() - 12;
        window.scrollTo({ top: id === 'inicio' ? 0 : Math.max(0, topo), behavior: suave && !reduzirMovimento ? 'smooth' : 'auto' });
        return true;
    }

    function fecharMenuMobile() {
        document.getElementById('main-nav-container')?.classList.remove('mobile-open');
        document.getElementById('hamburger-btn')?.classList.remove('open');
    }

    // Cliques em links do header para uma seção da MESMA página: rola sem recarregar
    document.addEventListener('click', (e) => {
        const link = e.target.closest('#main-header a[href*="#"]');
        if (!link) return;
        const url = new URL(link.href, window.location.href);
        const mesmaPagina = url.pathname === window.location.pathname;
        const id = decodeURIComponent(url.hash.slice(1));
        if (mesmaPagina && rolarPara(id, true)) {
            e.preventDefault();
            history.replaceState(null, '', url.hash);
        }
        fecharMenuMobile();
    });

    // Chegada por link de outra página: corrige a posição depois que o conteúdo carregou
    const idInicial = decodeURIComponent(window.location.hash.slice(1));
    if (idInicial && document.getElementById(idInicial)) {
        window.addEventListener('load', () => {
            rolarPara(idInicial, false);
            // Conteúdo carregado por fetch logo após o load (cards de tópicos, artigos)
            setTimeout(() => rolarPara(idInicial, true), 700);
        });
    }
})();
