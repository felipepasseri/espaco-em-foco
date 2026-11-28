/**
 * reenviar-email.js — reenvio do e-mail de verificação.
 * Usado por login/login.php, login/confirmar-usuario.php e cadastro03.php
 * (mesma assinatura de antes).
 *
 * Trata o limite de envios do servidor (HTTP 429 + retry_after) com contagem
 * regressiva, erros HTTP e respostas não-JSON.
 */
function reenviarEmail({
    btnId,
    feedbackId,
    linkId,
    spinnerId,
    textId,
    apiPath
} = {}) {
    const btn = btnId ? document.getElementById(btnId) : null;
    const feedback = feedbackId ? document.getElementById(feedbackId) : null;
    const link = linkId ? document.getElementById(linkId) : null;
    const spinner = spinnerId ? document.getElementById(spinnerId) : null;
    const text = textId ? document.getElementById(textId) : null;
    const ROTULO = 'Reenviar E-mail';

    function setRotulo(valor) {
        if (text) text.textContent = valor;
        else if (btn && !spinner) btn.textContent = valor;
    }

    function mostrar(mensagem, tipo) {
        if (!feedback) return;
        feedback.textContent = mensagem;
        feedback.classList.remove('text-success', 'text-danger');
        feedback.classList.add(tipo === 'ok' ? 'text-success' : 'text-danger');
        feedback.style.color = tipo === 'ok' ? '#28a745' : '#dc3545';
    }

    /** Bloqueia o reenvio por `segundos`, exibindo a contagem. */
    function aguardar(segundos, mensagemBase) {
        let restante = Math.max(1, Math.ceil(segundos));
        if (btn) btn.disabled = true;
        if (link) link.style.display = 'none';
        const tick = () => {
            if (restante <= 0) {
                clearInterval(timer);
                if (btn) btn.disabled = false;
                if (link) link.style.display = 'inline';
                setRotulo(ROTULO);
                return;
            }
            setRotulo(`Aguarde ${restante}s`);
            if (mensagemBase && feedback && feedback.classList.contains('text-danger')) {
                feedback.textContent = `${mensagemBase} (${restante}s)`;
            }
            restante--;
        };
        const timer = setInterval(tick, 1000);
        tick();
    }

    if (link) link.style.display = 'none';
    if (btn) btn.disabled = true;
    if (spinner) spinner.style.display = 'inline-block';
    setRotulo('Enviando...');
    if (feedback) {
        feedback.textContent = link ? 'Enviando...' : '';
        feedback.classList.remove('text-success', 'text-danger');
        feedback.style.color = '#333';
    }

    fetch(apiPath, { method: 'POST', headers: { 'Accept': 'application/json' } })
        .then(async (res) => {
            let data = null;
            try { data = await res.json(); } catch (_) { data = null; }
            return { res, data };
        })
        .then(({ res, data }) => {
            const mensagem = (data && data.message) || 'Não foi possível reenviar o e-mail. Tente novamente.';
            if (res.ok && data && data.success) {
                mostrar(mensagem, 'ok');
                aguardar(data.retry_after || 60);
                return;
            }
            mostrar(mensagem, 'erro');
            if (res.status === 429 && data && data.retry_after) {
                aguardar(data.retry_after, mensagem);
                return;
            }
            if (link) link.style.display = 'inline';
            if (btn) btn.disabled = false;
            setRotulo(ROTULO);
        })
        .catch(() => {
            mostrar('Erro de conexão. Verifique sua internet e tente novamente.', 'erro');
            if (link) link.style.display = 'inline';
            if (btn) btn.disabled = false;
            setRotulo(ROTULO);
        })
        .finally(() => {
            if (spinner) spinner.style.display = 'none';
        });
}
