<?php
/**
 * MODELO do oauth_config.php (login com Google e Microsoft).
 * Copie para "oauth_config.php" na raiz e preencha. O oauth_config.php NÃO vai para o Git
 * (.gitignore) e é bloqueado na web (.htaccess). Nunca coloque essas chaves em JS ou HTML.
 * Variáveis de ambiente têm prioridade (OAUTH_GOOGLE_CLIENT_ID, OAUTH_MICROSOFT_TENANT...).
 * Provedor sem client_id/client_secret: o botão dele mostra "ainda não disponível".
 *
 * Redirect URI (cadastrar igualzinho nos dois consoles):
 *   http://localhost/espaco-em-foco/login/oauth-retorno.php        (XAMPP)
 *   https://espacoemfoco.online/login/oauth-retorno.php            (produção)
 *   https://www.espacoemfoco.online/login/oauth-retorno.php        (produção com www)
 *
 * Telas de consentimento (Google e Microsoft):
 *   Página inicial:            https://espacoemfoco.online/
 *   Política de privacidade:   https://espacoemfoco.online/privacidade.php
 *   Termos de serviço:         https://espacoemfoco.online/termos.php
 *
 * GOOGLE (gratuito) — console.cloud.google.com:
 *   APIs e serviços > Tela de consentimento OAuth (tipo Externo; escopos openid, email, profile)
 *   > Credenciais > Criar credenciais > ID do cliente OAuth > Aplicativo da Web
 *   > ORIGENS JAVASCRIPT AUTORIZADAS (o Google usa login em janela, ver oauth/config.php):
 *       http://localhost   https://espacoemfoco.online   https://www.espacoemfoco.online
 *   (As URIs de redirecionamento acima não são usadas pelo Google; só pela Microsoft.)
 *
 * MICROSOFT (gratuito) — entra.microsoft.com:
 *   Identidade > Aplicativos > Registros de aplicativo > Novo registro
 *   > Tipos de conta: "Contas em qualquer diretório organizacional e contas pessoais da Microsoft"
 *   > URI de redirecionamento: Web + as URIs acima
 *   > Certificados e segredos > Novo segredo do cliente (copie o VALOR, não o ID; ele expira:
 *     anote a data e gere outro antes de vencer).
 *   "ID do aplicativo (cliente)" = client_id.
 */
return [
    'google' => [
        'client_id' => '',      // termina em .apps.googleusercontent.com
        'client_secret' => '',
    ],
    'microsoft' => [
        'client_id' => '',      // GUID do "ID do aplicativo (cliente)"
        'client_secret' => '',
        'tenant' => 'common',   // common = contas pessoais + escola/trabalho
    ],
    // 'redirect_uri' => '',   // opcional: fixa o redirect URI (senão é calculado pelo host)
];
