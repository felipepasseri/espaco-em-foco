<?php
/**
 * Serviço central de envio de e-mail (PHPMailer + SMTP).
 *
 * Um envio pode terminar em três situações diferentes, registradas em `email_envios`:
 *  - falha_processamento: o e-mail nem chegou a ser entregue ao SMTP (configuração
 *    ausente, destinatário inválido, erro interno);
 *  - falha_smtp: o servidor SMTP recusou (conexão, autenticação, destinatário, dados);
 *  - aceito_smtp: o servidor SMTP ACEITOU a mensagem. Isso NÃO garante que ela chegou
 *    à caixa de entrada: entregabilidade (spam, SPF/DKIM/DMARC, caixa cheia, bounce)
 *    acontece depois e não é observável por este código.
 *
 * Credenciais ficam somente em mail_config.php (não versionado, bloqueado no .htaccess)
 * e nunca são devolvidas ao frontend nem gravadas em log.
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

require_once __DIR__ . '/src/Exception.php';
require_once __DIR__ . '/src/PHPMailer.php';
require_once __DIR__ . '/src/SMTP.php';

if (is_file(__DIR__ . '/mail_config.php')) {
    require_once __DIR__ . '/mail_config.php';
}

const EMAIL_TIMEOUT_SMTP_SEG = 15;

final class ResultadoEnvioEmail
{
    public const ACEITO_SMTP = 'aceito_smtp';
    public const FALHA_SMTP = 'falha_smtp';
    public const FALHA_PROCESSAMENTO = 'falha_processamento';

    public string $status;
    public ?string $erroCodigo;
    public ?string $erroDetalhe;
    public ?string $messageId;

    public function __construct(string $status, ?string $erroCodigo = null, ?string $erroDetalhe = null, ?string $messageId = null)
    {
        $this->status = $status;
        $this->erroCodigo = $erroCodigo;
        $this->erroDetalhe = $erroDetalhe;
        $this->messageId = $messageId;
    }

    /** O servidor SMTP aceitou a mensagem (não significa entrega confirmada). */
    public function aceitoPeloSmtp(): bool
    {
        return $this->status === self::ACEITO_SMTP;
    }
}

function emailConfigurado(): bool
{
    return defined('MAIL_HOST') && defined('MAIL_USERNAME') && defined('MAIL_PASSWORD')
        && defined('MAIL_PORT') && defined('MAIL_FROM_ADDRESS') && MAIL_HOST !== '' && MAIL_PASSWORD !== '';
}

/** Instância do PHPMailer já configurada para o SMTP do projeto. */
function criarMailerSmtp(): PHPMailer
{
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = MAIL_HOST;
    $mail->SMTPAuth = true;
    $mail->Username = MAIL_USERNAME;
    $mail->Password = MAIL_PASSWORD;
    $mail->Port = (int) MAIL_PORT;
    // 465 = TLS implícito (SMTPS); 587 = STARTTLS
    $mail->SMTPSecure = ((int) MAIL_PORT === 465) ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Timeout = EMAIL_TIMEOUT_SMTP_SEG;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom(MAIL_FROM_ADDRESS, defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'Espaço em Foco');
    // Message-ID e HELO com o domínio do remetente (sem isso o PHPMailer usa o nome da
    // máquina, ex.: "@DESKTOP-XXXX", o que expõe o host e piora a reputação de envio).
    $dominio = substr(strrchr(MAIL_FROM_ADDRESS, '@'), 1);
    if ($dominio !== false && $dominio !== '') {
        $mail->Hostname = $dominio;
    }
    return $mail;
}

/**
 * Classifica a falha do PHPMailer em um código estável (sem dados sensíveis).
 */
function classificarFalhaSmtp(string $erroInfo): string
{
    $e = strtolower($erroInfo);
    if (strpos($e, 'could not authenticate') !== false || strpos($e, 'authentication') !== false) {
        return 'smtp_autenticacao';
    }
    if (strpos($e, 'connect') !== false || strpos($e, 'timed out') !== false || strpos($e, 'connection') !== false) {
        return 'smtp_conexao';
    }
    if (strpos($e, 'recipient') !== false) {
        return 'smtp_destinatario_recusado';
    }
    if (strpos($e, 'data not accepted') !== false) {
        return 'smtp_dados_recusados';
    }
    return 'smtp_erro';
}

/** Registra o envio. Falha no registro nunca interrompe o fluxo principal. */
function registrarEnvioEmail(?PDO $pdo, string $destinatario, string $tipo, ResultadoEnvioEmail $r): void
{
    if (!$pdo) {
        return;
    }
    try {
        $stmt = $pdo->prepare("
            INSERT INTO email_envios (destinatario, tipo, status, erro_codigo, erro_detalhe, message_id)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $destinatario,
            $tipo,
            $r->status,
            $r->erroCodigo,
            $r->erroDetalhe !== null ? mb_substr($r->erroDetalhe, 0, 500) : null,
            $r->messageId,
        ]);
    } catch (Throwable $e) {
        error_log('[email] Falha ao registrar envio: ' . $e->getMessage());
    }
}

/**
 * Envia um e-mail via SMTP e registra o resultado.
 *
 * @param string $html  corpo HTML (já escapado por quem chama)
 * @param string $texto versão em texto puro (melhora a entregabilidade)
 */
function enviarEmail(string $destino, string $nomeDestino, string $assunto, string $html, string $texto, string $tipo, ?PDO $pdo = null): ResultadoEnvioEmail
{
    if (!filter_var($destino, FILTER_VALIDATE_EMAIL)) {
        $r = new ResultadoEnvioEmail(ResultadoEnvioEmail::FALHA_PROCESSAMENTO, 'destinatario_invalido');
        registrarEnvioEmail($pdo, $destino, $tipo, $r);
        return $r;
    }
    if (!emailConfigurado()) {
        error_log('[email] mail_config.php ausente ou incompleto.');
        $r = new ResultadoEnvioEmail(ResultadoEnvioEmail::FALHA_PROCESSAMENTO, 'config_ausente');
        registrarEnvioEmail($pdo, $destino, $tipo, $r);
        return $r;
    }

    $mail = null;
    try {
        $mail = criarMailerSmtp();
        $mail->addAddress($destino, $nomeDestino);
        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body = $html;
        $mail->AltBody = $texto;

        $mail->send(); // true = o servidor SMTP aceitou a mensagem
        $r = new ResultadoEnvioEmail(ResultadoEnvioEmail::ACEITO_SMTP, null, null, $mail->getLastMessageID() ?: null);
    } catch (PHPMailerException $e) {
        $info = $mail ? $mail->ErrorInfo : $e->getMessage();
        $codigo = classificarFalhaSmtp($info);
        error_log("[email] Falha SMTP ({$codigo}) tipo={$tipo}: {$info}");
        $r = new ResultadoEnvioEmail(ResultadoEnvioEmail::FALHA_SMTP, $codigo, $info);
    } catch (Throwable $e) {
        error_log("[email] Falha de processamento tipo={$tipo}: " . $e->getMessage());
        $r = new ResultadoEnvioEmail(ResultadoEnvioEmail::FALHA_PROCESSAMENTO, 'erro_interno', $e->getMessage());
    }

    registrarEnvioEmail($pdo, $destino, $tipo, $r);
    return $r;
}

/**
 * Compatibilidade com admScreen/resolverDenuncia.php (avisos disciplinares).
 * Lança exceção quando o SMTP não aceita a mensagem — o chamador já trata.
 */
function mandarEmail(string $nomeDestino, string $emailDestino, string $assunto, string $mensagemTexto): void
{
    $pdo = null;
    try {
        if (function_exists('getDB')) {
            $pdo = getDB();
        }
    } catch (Throwable $e) {
        $pdo = null;
    }

    $html = '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.6">'
        . nl2br(htmlspecialchars($mensagemTexto, ENT_QUOTES, 'UTF-8'))
        . '</div>';

    $r = enviarEmail($emailDestino, $nomeDestino, $assunto, $html, $mensagemTexto, 'disciplinar', $pdo);
    if (!$r->aceitoPeloSmtp()) {
        throw new RuntimeException('Envio de e-mail não aceito pelo SMTP (' . ($r->erroCodigo ?? 'desconhecido') . ').');
    }
}

/**
 * Diagnóstico de SMTP: conecta (e opcionalmente autentica) SEM enviar mensagem.
 * Retorna apenas dados não sensíveis.
 */
function diagnosticarSmtp(bool $autenticar = true): array
{
    $base = [
        'configurado' => emailConfigurado(),
        'servidor' => defined('MAIL_HOST') ? MAIL_HOST : null,
        'porta' => defined('MAIL_PORT') ? (int) MAIL_PORT : null,
        'conexao_tls' => false,
        'autenticacao' => null,
        'erro_codigo' => null,
        'duracao_ms' => null,
    ];
    if (!$base['configurado']) {
        $base['erro_codigo'] = 'config_ausente';
        return $base;
    }

    $inicio = microtime(true);
    $transporte = (int) MAIL_PORT === 465 ? 'ssl://' : 'tcp://';
    $sock = @stream_socket_client($transporte . MAIL_HOST . ':' . (int) MAIL_PORT, $errno, $errstr, EMAIL_TIMEOUT_SMTP_SEG);
    if (!$sock) {
        $base['erro_codigo'] = 'smtp_conexao';
        $base['duracao_ms'] = (int) round((microtime(true) - $inicio) * 1000);
        return $base;
    }
    fclose($sock);
    $base['conexao_tls'] = true;

    if ($autenticar) {
        // Usa a classe SMTP diretamente para capturar o código de resposta do servidor
        // (ex.: 535 5.7.8 = usuário/senha de app recusados). do_debug = 0: nada de
        // credenciais (nem em base64) é impresso.
        $smtp = new \PHPMailer\PHPMailer\SMTP();
        $smtp->do_debug = 0;
        $smtp->Timeout = EMAIL_TIMEOUT_SMTP_SEG;
        if ($smtp->connect($transporte === 'ssl://' ? 'ssl://' . MAIL_HOST : MAIL_HOST, (int) MAIL_PORT, EMAIL_TIMEOUT_SMTP_SEG)) {
            $smtp->hello(gethostname() ?: 'localhost');
            if ($transporte === 'tcp://') {
                $smtp->startTLS();
                $smtp->hello(gethostname() ?: 'localhost');
            }
            $base['autenticacao'] = $smtp->authenticate(MAIL_USERNAME, MAIL_PASSWORD);
            if (!$base['autenticacao']) {
                $err = $smtp->getError();
                $base['erro_codigo'] = 'smtp_autenticacao';
                $base['smtp_resposta'] = trim(($err['smtp_code'] ?? '') . ' ' . ($err['smtp_code_ex'] ?? '') . ' '
                    . preg_replace('/\S+@\S+/', '[email]', mb_substr((string) ($err['detail'] ?? ''), 0, 160)));
            }
            $smtp->quit();
            $smtp->close();
        } else {
            $base['autenticacao'] = false;
            $base['erro_codigo'] = 'smtp_conexao';
        }
    }
    $base['duracao_ms'] = (int) round((microtime(true) - $inicio) * 1000);
    return $base;
}
