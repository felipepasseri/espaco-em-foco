// scripts/index.js
// ---- Lógica de Transição (Slide) ----
const signUpSection = document.querySelector('.sign-up-section');
const btnGoLogin = document.querySelectorAll('.login-link');
const btnGoSignup = document.querySelectorAll('.signup-link');
btnGoLogin.forEach(btn => {
    btn.addEventListener('click', (e) => {
        e.preventDefault();
        signUpSection.classList.add('is-login');
    });
});
btnGoSignup.forEach(btn => {
    btn.addEventListener('click', (e) => {
        e.preventDefault();
        signUpSection.classList.remove('is-login');
    });
});
// ---- Lógica de Validação: Cadastro ----
const nameSign = document.querySelector('#nameSign')
const lastNameSign = document.querySelector('#lastNameSign')
const emailSign = document.querySelector('#emailSign')
const passwordSign = document.querySelector('#passwordSign')
const terms = document.querySelector('#terms')
const botaoSign = document.querySelector('.create-account-btn')

// Agrupa todos os avisos de erro de ambos os forms
const inputEmpty = document.querySelectorAll('.input-empty')

const emptyName = document.querySelector('.empty-name')
const emptyLastName = document.querySelector('.empty-lastname')
const emptyEmail = document.querySelector('.empty-email')
const emptyPassword = document.querySelector('.empty-password')
const emptyTerms = document.querySelector('.empty-terms')

//Termos e condições
const termsScreen = document.getElementById('terms-screen')
const termsScreenLink = document.getElementById('terms-screen-link')
const termsScreenBtn = document.querySelector('.terms-screen-button')

botaoSign.addEventListener('click', (event) => {
    let enviar = true
    
    // Esconde os erros apenas do form de cadastro para não interferir
    const signupErrors = document.querySelectorAll('.signup-active .input-empty');
    signupErrors.forEach(input => {
        input.setAttribute('style', 'display: none')
    })
    if (nameSign.value.trim() == "") {
        emptyName.setAttribute('style', 'display: block')
        enviar = false
    }
    if (lastNameSign.value.trim() == "") {
        emptyLastName.setAttribute('style', 'display: block')
        enviar = false
    }
    if (emailSign.value.trim() == "") {
        emptyEmail.setAttribute('style', 'display: block')
        enviar = false
    }
    if (passwordSign.value.trim() == "") {
        emptyPassword.setAttribute('style', 'display: block')
        enviar = false
    }
    if (!terms.checked) {
        emptyTerms.setAttribute('style', 'display: block')
        enviar = false
    }
    
    if(!enviar) {
        event.preventDefault()
    }
});
// ---- Lógica de Validação: Login ----
const emailLogin = document.querySelector('#emailLogin');
const passwordLogin = document.querySelector('#passwordLogin');
const btnLogin = document.querySelector('.login-account-btn');
const emptyEmailLogin = document.querySelector('.empty-email-login');
const emptyPasswordLogin = document.querySelector('.empty-password-login');
btnLogin.addEventListener('click', (event) => {
    let enviar = true;
    
    const loginErrors = document.querySelectorAll('.login-active .input-empty');
    loginErrors.forEach(input => {
        input.setAttribute('style', 'display: none');
    });
    if (emailLogin.value.trim() == "") {
        emptyEmailLogin.setAttribute('style', 'display: block');
        enviar = false;
    }
    if (passwordLogin.value.trim() == "") {
        emptyPasswordLogin.setAttribute('style', 'display: block');
        enviar = false;
    }
    if(!enviar) {
        event.preventDefault();
    }
});

// Logica dos termos e condições

termsScreenLink.addEventListener('click', () => {
    termsScreen.style.display = 'block'
})

termsScreenBtn.addEventListener('click', () => {
    termsScreen.style.display = 'none'
})



// ---- Login / cadastro com Google e Microsoft ----
// Credenciais e validação ficam todas no servidor.
// No painel de cadastro, os Termos precisam estar aceitos antes (como no cadastro por e-mail);
// no painel de login, se a conta for nova, o aceite é pedido na etapa "Seu Perfil".
//  - Microsoft: redirecionamento (login/oauth-iniciar.php -> Microsoft -> login/oauth-retorno.php).
//  - Google: janela do próprio Google (Google Identity Services). O redirecionamento do Google não
//    funciona na hospedagem: o retorno traz "iss=https://..." na URL e o ModSecurity recusa (406).
//    A janela entrega o código a esta página, que o envia por POST a api/api-oauth-google.php.

const loginSocial = {
    irParaErro(codigo) {
        window.location.href = `${URL_BASE}/login/login.php?erro_social=${encodeURIComponent(codigo)}`;
    },
    contexto(botao) {
        const noCadastro = botao.closest('#form-signup') !== null;
        if (noCadastro && !terms.checked) {
            emptyTerms.setAttribute('style', 'display: block');
            return null;
        }
        return { origem: noCadastro ? 'cadastro' : 'login', termos: noCadastro ? '1' : '' };
    },
};

const googleJanela = {
    cliente: null,
    state: null,
    indisponivel: false,
    contexto: null,

    // Pede ao servidor um state novo (vale 10 min) e prepara a janela. A janela precisa ser aberta
    // direto no clique (senão o navegador bloqueia), por isso tudo é preparado antes.
    async preparar() {
        try {
            const resp = await fetch(`${URL_BASE}/api/api-oauth-google.php?acao=preparar`, { credentials: 'same-origin', cache: 'no-store' });
            const dados = await resp.json();
            if (!dados.disponivel) {
                this.cliente = null;
                this.indisponivel = !dados.logado;
                return;
            }
            this.quandoGoogleCarregar(() => {
                this.state = dados.state;
                this.cliente = google.accounts.oauth2.initCodeClient({
                    client_id: dados.client_id,
                    scope: 'openid email profile',
                    ux_mode: 'popup',
                    select_account: true,
                    state: dados.state,
                    callback: (r) => this.receberCodigo(r),
                    error_callback: (erro) => {
                        // Fechar a janela não é erro; janela bloqueada pelo navegador é
                        if (erro && erro.type === 'popup_failed_to_open') loginSocial.irParaErro('janela');
                    },
                });
            });
        } catch (e) {
            this.cliente = null;
        }
    },

    quandoGoogleCarregar(acao, tentativas = 0) {
        if (window.google && google.accounts && google.accounts.oauth2) {
            acao();
        } else if (tentativas < 50) {
            setTimeout(() => this.quandoGoogleCarregar(acao, tentativas + 1), 200);
        }
    },

    abrir(contexto) {
        if (!this.cliente) {
            loginSocial.irParaErro(this.indisponivel ? 'nao_configurado' : 'janela');
            return;
        }
        this.contexto = contexto;
        this.cliente.requestCode();
    },

    async receberCodigo(r) {
        if (r.error) {
            loginSocial.irParaErro(r.error === 'access_denied' ? 'cancelado' : 'provedor');
            return;
        }
        if (!r.code || r.state !== this.state) {
            loginSocial.irParaErro('estado');
            return;
        }
        const corpo = new URLSearchParams({
            acao: 'entrar',
            code: r.code,
            state: r.state,
            origem: this.contexto ? this.contexto.origem : 'login',
            termos: this.contexto ? this.contexto.termos : '',
        });
        try {
            const resp = await fetch(`${URL_BASE}/api/api-oauth-google.php`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: corpo,
            });
            const dados = await resp.json();
            if (dados.destino) {
                window.location.href = dados.destino;
            } else {
                loginSocial.irParaErro(dados.erro || 'interno');
            }
        } catch (e) {
            loginSocial.irParaErro('interno');
        }
    },
};

document.querySelectorAll('.social-btn[data-oauth]').forEach((botao) => {
    botao.addEventListener('click', () => {
        const contexto = loginSocial.contexto(botao);
        if (!contexto) return;
        if (botao.dataset.oauth === 'google') {
            googleJanela.abrir(contexto);
            return;
        }
        const params = new URLSearchParams({ provedor: botao.dataset.oauth, origem: contexto.origem });
        if (contexto.termos) params.set('termos', '1');
        window.location.href = `${URL_BASE}/login/oauth-iniciar.php?${params}`;
    });
});

if (document.querySelector('.social-btn[data-oauth="google"]')) {
    googleJanela.preparar();
    // O state vale 10 minutos: renova antes de vencer para quem fica muito tempo na tela
    setInterval(() => googleJanela.preparar(), 8 * 60 * 1000);
}
