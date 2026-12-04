<?php
/**
 * Login social — estado guardado na sessão PHP (nunca em cookie próprio nem na URL):
 *  - fluxos iniciados (state => provedor, nonce, verificador PKCE, origem, aceite dos Termos);
 *  - cadastro pendente (identidade confirmada pelo provedor, aguardando o aceite dos Termos).
 * Exige session_start() antes.
 */
declare(strict_types=1);

require_once __DIR__ . '/provedores.php';

/**
 * Cria um fluxo e devolve [state, nonce, desafio PKCE]. Guarda no máximo 5 fluxos recentes.
 * No login em janela ($origem = 'janela') só o state é usado; origem e aceite dos Termos chegam
 * junto com o código (ver api/api-oauth-google.php).
 */
function oauthRegistrarFluxo(string $provedor, string $origem, bool $termosAceitos): array
{
    $state = oauthBase64Url(random_bytes(24));
    $nonce = oauthBase64Url(random_bytes(24));
    $verificador = oauthBase64Url(random_bytes(48));

    $fluxos = array_filter(
        (array) ($_SESSION['oauth_fluxos'] ?? []),
        static fn($f) => is_array($f) && time() - (int) ($f['criado'] ?? 0) < OAUTH_FLUXO_VALIDADE_SEG
    );
    $fluxos[$state] = [
        'provedor' => $provedor,
        'nonce' => $nonce,
        'verificador' => $verificador,
        'origem' => $origem,
        'termos' => $termosAceitos,
        'criado' => time(),
    ];
    $_SESSION['oauth_fluxos'] = array_slice($fluxos, -5, null, true);

    return [$state, $nonce, oauthBase64Url(hash('sha256', $verificador, true))];
}

/** Retira o fluxo do state recebido (uso único). null = desconhecido ou expirado. */
function oauthConsumirFluxo(string $state): ?array
{
    $fluxos = (array) ($_SESSION['oauth_fluxos'] ?? []);
    $fluxo = ($state !== '' && isset($fluxos[$state]) && is_array($fluxos[$state])) ? $fluxos[$state] : null;
    unset($fluxos[$state]);
    $_SESSION['oauth_fluxos'] = $fluxos;

    if ($fluxo === null || time() - (int) $fluxo['criado'] >= OAUTH_FLUXO_VALIDADE_SEG) {
        return null;
    }
    return $fluxo;
}

/**
 * Aplica o resultado do login social na sessão (comum ao redirecionamento e à janela).
 * Devolve o caminho (sem URL_BASE) para onde a pessoa vai em seguida:
 *  - cadastro pendente ou conta sem nome de usuário: etapa "Seu Perfil";
 *  - senão: login.php, que manda usuário/admin para a área certa e mostra a tela de banimento.
 */
function oauthAplicarResultado(ResultadoOAuth $resultado, IdentidadeOAuth $identidade): string
{
    session_regenerate_id(true);
    unset($_SESSION['email_verificacao']);

    if ($resultado->tipo === ResultadoOAuth::PENDENTE) {
        // Conta nova vinda do painel de login: só é criada depois do aceite dos Termos em "Seu Perfil"
        oauthGuardarPendente($identidade);
        return '/login/finalizarCadastro/cadastro04.php';
    }

    oauthLimparPendente();
    $_SESSION['user'] = $resultado->email;
    return $resultado->precisaPerfil ? '/login/finalizarCadastro/cadastro04.php' : '/login/login.php';
}

function oauthGuardarPendente(IdentidadeOAuth $id): void
{
    $_SESSION['oauth_pendente'] = ['identidade' => $id->paraArray(), 'criado' => time()];
}

/** Cadastro social aguardando o aceite dos Termos, ou null (inexistente/expirado). */
function oauthPendente(): ?IdentidadeOAuth
{
    $p = $_SESSION['oauth_pendente'] ?? null;
    if (!is_array($p) || time() - (int) ($p['criado'] ?? 0) >= OAUTH_PENDENTE_VALIDADE_SEG) {
        unset($_SESSION['oauth_pendente']);
        return null;
    }
    return IdentidadeOAuth::deArray($p['identidade']);
}

function oauthLimparPendente(): void
{
    unset($_SESSION['oauth_pendente']);
}

/** Mensagens da tela de login por código de erro (lista fechada: nada da URL é impresso). */
function oauthMensagemErro(string $codigo): ?string
{
    return [
        'nao_configurado' => 'Esse tipo de login ainda não está disponível. Entre com e-mail e senha.',
        'cancelado' => 'O login foi cancelado.',
        'estado' => 'O login demorou demais ou foi aberto em outra aba. Tente de novo.',
        'provedor' => 'Não foi possível entrar com essa conta agora. Tente de novo em instantes.',
        'email_ausente' => 'Essa conta não informou um e-mail. Use outra conta ou cadastre-se com e-mail e senha.',
        'vinculo_nao_confiavel' => 'Já existe uma conta com esse e-mail. Entre com e-mail e senha.',
        'conta_em_uso' => 'Essa conta acabou de ser criada ou vinculada. Tente entrar de novo.',
        'cadastro_expirado' => 'O cadastro demorou demais. Clique de novo em Google ou Microsoft.',
        'janela' => 'Não foi possível abrir a janela do Google. Permita janelas pop-up para este site e tente de novo.',
        'interno' => 'Ocorreu um erro ao entrar. Tente de novo.',
    ][$codigo] ?? null;
}
