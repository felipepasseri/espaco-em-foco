// Requisitos e força da senha (cadastro, redefinição e edição de perfil).
// As regras vêm de login/senha-regras.php, em data-regra; o servidor confere tudo de novo.

(() => {
    const NIVEIS = ['', 'Fraca', 'Média', 'Forte', 'Muito forte'];
    // Trechos fáceis de adivinhar: não impedem a senha, mas ela não passa de "Média"
    const PREVISIVEL = /(.)\1\1|0123|1234|4321|abcd|qwert|asdf|senha|password/iu;

    function calcularNivel(senha, cumpridas, total) {
        const tamanho = [...senha].length;
        if (tamanho === 0) return 0;
        if (tamanho < 8 || cumpridas < 3) return 1;
        if (cumpridas < total || PREVISIVEL.test(senha)) return 2;
        return tamanho >= 12 ? 4 : 3;
    }

    document.querySelectorAll('.senha-forca').forEach((caixa) => {
        const campo = document.getElementById(caixa.dataset.campo);
        if (!campo) return;

        const nivelTexto = caixa.querySelector('.senha-forca-nivel');
        const regras = [...caixa.querySelectorAll('[data-regra]')].map((item) => ({
            item,
            aviso: item.querySelector('.senha-forca-oculto'),
            teste: new RegExp(item.dataset.regra, 'u'),
        }));

        function atualizar() {
            let cumpridas = 0;
            regras.forEach(({ item, aviso, teste }) => {
                const ok = teste.test(campo.value);
                item.classList.toggle('cumprida', ok);
                aviso.textContent = ok ? ' (cumprido)' : '';
                if (ok) cumpridas++;
            });

            const nivel = calcularNivel(campo.value, cumpridas, regras.length);
            caixa.dataset.nivel = nivel;
            const texto = nivel ? `Força da senha: ${NIVEIS[nivel]}` : 'Força da senha';
            if (nivelTexto.textContent !== texto) nivelTexto.textContent = texto;

            const completa = cumpridas === regras.length;
            if (completa) caixa.classList.remove('com-erro');
            if (campo.value !== '') caixa.hidden = false;
            return completa;
        }

        campo.setAttribute('aria-describedby', caixa.id);
        campo.addEventListener('input', atualizar);
        campo.addEventListener('change', atualizar);
        campo.addEventListener('focus', () => { caixa.hidden = false; });

        campo.form.addEventListener('submit', (evento) => {
            const completa = atualizar();
            if (completa || (campo.value === '' && 'opcional' in caixa.dataset)) return;
            evento.preventDefault();
            caixa.classList.add('com-erro');
            campo.focus();
        });

        atualizar();
    });
})();
