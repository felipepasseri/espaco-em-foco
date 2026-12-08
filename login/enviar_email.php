<?php
require_once __DIR__ . '/../caminhos.php';
/**
 * E-mail de verificação de conta.
 *
 * Regras (confirmadas com o responsável pelo projeto, 27/11/2026):
 *  - link válido por 20 minutos (regra pré-existente);
 *  - no máximo 1 envio a cada 60 segundos e 5 envios por hora, por conta.
 *
 * Retorna sempre um ResultadoVerificacao — nunca uma string "verdadeira" em caso
 * de falha (era o que fazia o cadastro mostrar sucesso mesmo quando o envio falhava).
 */

require_once __DIR__ . '/../email.php';

const VERIFICACAO_VALIDADE_MIN = 20;
const VERIFICACAO_INTERVALO_MIN_SEG = 60;
const VERIFICACAO_MAX_POR_HORA = 5;

final class ResultadoVerificacao
{
    public const ENVIADO = 'enviado';             // aceito pelo SMTP
    public const LIMITE = 'limite';               // bloqueado pelo limite de envios
    public const FALHA_ENVIO = 'falha_envio';     // SMTP recusou / indisponível
    public const FALHA_INTERNA = 'falha_interna'; // banco, configuração etc.

    public string $status;
    public int $aguardarSegundos;
    public ?string $codigo;

    public function __construct(string $status, int $aguardarSegundos = 0, ?string $codigo = null)
    {
        $this->status = $status;
        $this->aguardarSegundos = $aguardarSegundos;
        $this->codigo = $codigo;
    }

    public function enviado(): bool
    {
        return $this->status === self::ENVIADO;
    }
}

/**
 * Segundos que a conta ainda precisa aguardar para um novo envio do mesmo tipo (0 = liberado).
 * Usa o relógio do banco para evitar divergência entre PHP e MySQL.
 */
function segundosAteProximoEnvio(PDO $pdo, string $email, string $tipo): int
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS total,
               TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) AS desde_ultimo,
               TIMESTAMPDIFF(SECOND, MIN(created_at), NOW()) AS desde_primeiro
        FROM email_envios
        WHERE destinatario = ? AND tipo = ?
          AND created_at >= NOW() - INTERVAL 1 HOUR
    ");
    $stmt->execute([$email, $tipo]);
    $l = $stmt->fetch(PDO::FETCH_ASSOC);

    $total = (int) ($l['total'] ?? 0);
    if ($total === 0) {
        return 0;
    }

    $espera = 0;
    if ($total >= VERIFICACAO_MAX_POR_HORA) {
        $espera = max($espera, 3600 - (int) $l['desde_primeiro']);
    }
    $desdeUltimo = (int) $l['desde_ultimo'];
    if ($desdeUltimo < VERIFICACAO_INTERVALO_MIN_SEG) {
        $espera = max($espera, VERIFICACAO_INTERVALO_MIN_SEG - $desdeUltimo);
    }
    return max(0, $espera);
}

/**
 * URL base para links enviados por e-mail (precisam ser absolutos).
 * Localmente inclui a pasta do projeto (URL_BASE); em produção o site fica na raiz do domínio.
 * Em produção o domínio é fixo de propósito: usar o cabeçalho Host da requisição
 * permitiria a um atacante gerar e-mails com links para outro domínio.
 */
function urlBaseAplicacao(): string
{
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (preg_match('/^(localhost|127\.0\.0\.1)(:\d{1,5})?$/', $host)) {
        return 'http://' . $host . URL_BASE; // desenvolvimento local (XAMPP: /espaco-em-foco; php -S: raiz)
    }
    if (PHP_SAPI === 'cli') {
        return 'http://localhost';
    }
    return 'https://espacoemfoco.online';
}

function enviarEmailConfirmacao(PDO $pdo, string $emailDestino): ResultadoVerificacao
{
    try {
        $espera = segundosAteProximoEnvio($pdo, $emailDestino, 'verificacao');
        if ($espera > 0) {
            return new ResultadoVerificacao(ResultadoVerificacao::LIMITE, $espera, 'limite_envios');
        }

        // 1. Gera token (o banco guarda apenas o hash) e substitui tokens anteriores
        $token = bin2hex(random_bytes(32));
        $hashedToken = hash('sha256', $token);

        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM email_verifications WHERE user_email = ?")->execute([$emailDestino]);
        // Expiração calculada no PHP: confirmar-usuario.php compara com time() do PHP,
        // então ambos usam o mesmo relógio/fuso (evita divergência PHP x MySQL).
        $expiraEm = date('Y-m-d H:i:s', time() + VERIFICACAO_VALIDADE_MIN * 60);
        $pdo->prepare("
            INSERT INTO email_verifications (user_email, token, expires_at, used_at)
            VALUES (?, ?, ?, NULL)
        ")->execute([$emailDestino, $hashedToken, $expiraEm]);
        $pdo->commit();

        // 2. Monta e envia
        $link = urlBaseAplicacao() . '/login/confirmar-usuario.php?t=' . $token;
        $linkHtml = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
        $validade = VERIFICACAO_VALIDADE_MIN;

        $html = "
            <div style=\"font-family:Arial,sans-serif;font-size:15px;line-height:1.6;color:#222\">
              <h2 style=\"color:#552be2\">Falta pouco para concluir seu cadastro!</h2>
              <p>Obrigado por se juntar ao Espaço em Foco. Para garantir a segurança da sua conta e concluir o seu registro, confirme este e-mail.</p>
              <p><a href=\"{$linkHtml}\" style=\"display:inline-block;padding:10px 18px;background:#552be2;color:#ffffff;text-decoration:none;border-radius:6px\">Confirmar e-mail</a></p>
              <p>Ou copie e cole este endereço no navegador:<br>{$linkHtml}</p>
              <p>Este link é válido por {$validade} minutos. Se você não criou uma conta, ignore esta mensagem.</p>
              <p>Equipe Espaço em Foco</p>
            </div>";
        $texto = "Falta pouco para concluir seu cadastro no Espaço em Foco!\n\n"
            . "Confirme seu e-mail acessando: {$link}\n\n"
            . "Este link é válido por {$validade} minutos. Se você não criou uma conta, ignore esta mensagem.\n\n"
            . "Equipe Espaço em Foco";

        $r = enviarEmail($emailDestino, '', 'Confirme seu cadastro - Espaço em Foco', $html, $texto, 'verificacao', $pdo);

        return $r->aceitoPeloSmtp()
            ? new ResultadoVerificacao(ResultadoVerificacao::ENVIADO)
            : new ResultadoVerificacao(ResultadoVerificacao::FALHA_ENVIO, 0, $r->erroCodigo);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[verificacao] Falha interna ao preparar e-mail: ' . $e->getMessage());
        return new ResultadoVerificacao(ResultadoVerificacao::FALHA_INTERNA, 0, 'erro_interno');
    }
}
