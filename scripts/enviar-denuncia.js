/**
 * enviar-denuncia.js — envio do formulário de denúncia (post e perfil).
 *
 * Compartilhado por userScreen/post.php e userScreen/profile.php.
 * Exibe feedback dentro do próprio modal (.report-feedback) e trata respostas
 * de erro da API (400/403/404/409/500), usuário banido e falhas de rede.
 */
(function () {
    const URL_API = URL_BASE + '/api/api-report.php';
    const MOTIVO_MIN = 5;
    const MOTIVO_MAX = 400;

    function mostrarFeedback(form, tipo, mensagem) {
        const box = form.querySelector('.report-feedback');
        if (!box) {
            alert(mensagem);
            return;
        }
        box.textContent = mensagem;
        box.classList.remove('hidden', 'is-sucesso', 'is-erro');
        box.classList.add(tipo === 'sucesso' ? 'is-sucesso' : 'is-erro');
    }

    function limparFeedbackDenuncia(form) {
        const box = form && form.querySelector('.report-feedback');
        if (box) {
            box.textContent = '';
            box.classList.add('hidden');
            box.classList.remove('is-sucesso', 'is-erro');
        }
    }

    async function enviarDenuncia(form, opcoes = {}) {
        const btn = form.querySelector('.report-submit-btn');
        const textoOriginal = btn ? btn.textContent : '';

        const categoria = (form.elements.categoria?.value || '').trim();
        const motivo = (form.elements.motivo?.value || '').trim();

        if (!categoria) {
            mostrarFeedback(form, 'erro', 'Selecione o motivo da denúncia.');
            return;
        }
        if (motivo.length < MOTIVO_MIN) {
            mostrarFeedback(form, 'erro', `Descreva o motivo da denúncia (mínimo de ${MOTIVO_MIN} caracteres).`);
            return;
        }
        if (motivo.length > MOTIVO_MAX) {
            mostrarFeedback(form, 'erro', `A descrição deve ter no máximo ${MOTIVO_MAX} caracteres.`);
            return;
        }

        limparFeedbackDenuncia(form);
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Enviando...';
        }

        try {
            const res = await fetch(URL_API, {
                method: 'POST',
                body: new FormData(form),
                headers: { 'Accept': 'application/json' }
            });

            let data = null;
            try {
                data = await res.json();
            } catch (_) {
                data = null; // resposta não-JSON (ex.: erro do servidor)
            }

            if (res.ok && data && data.success) {
                mostrarFeedback(form, 'sucesso', data.message || 'Denúncia enviada com sucesso!');
                form.reset();
                if (typeof opcoes.aoConcluir === 'function') {
                    setTimeout(() => {
                        limparFeedbackDenuncia(form);
                        opcoes.aoConcluir();
                    }, 1800);
                }
                return;
            }

            const mensagem = (data && data.banido && data.mensagem)
                || (data && (data.error || data.erro))
                || 'Não foi possível enviar a denúncia. Tente novamente.';
            mostrarFeedback(form, 'erro', mensagem);
        } catch (_) {
            mostrarFeedback(form, 'erro', 'Falha de conexão. Verifique sua internet e tente novamente.');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.textContent = textoOriginal;
            }
        }
    }

    window.enviarDenuncia = enviarDenuncia;
    window.limparFeedbackDenuncia = limparFeedbackDenuncia;
})();
