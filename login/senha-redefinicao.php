<?php
/**
 * Redefinição de senha ("Esqueci minha senha").
 *
 *   mudarsenha.php   pede o e-mail      -> mudarsenha02.php  gera e envia o código
 *   mudarsenha03.php pede o código      -> mudarsenha04.php  confere
 *   mudarsenha05.php pede a nova senha  -> mudarsenha06.php  troca a senha
 *
 * Segurança:
 *  - o código vale 15 minutos, aceita 5 tentativas e só pode ser usado uma vez;
 *  - ele só vale na sessão que o pediu: o banco guarda um HMAC com uma chave que fica apenas na
 *    sessão, então nem quem lê o banco descobre o código, nem outra pessoa gasta as tentativas;
 *  - envios: 1 a cada 60 s e 5 por hora por conta (mesmas regras do e-mail de verificação);
 *  - as telas respondem igual para e-mail com e sem conta.
 */

require_once __DIR__ . '/enviar_email.php';

const SENHA_CODIGO_VALIDADE_MIN = 15;
const SENHA_CODIGO_TENTATIVAS = 5;
const SENHA_TROCA_VALIDADE_MIN = 10; // depois de conferir o código, tempo para escolher a nova senha
const SENHA_SESSAO = 'redefinir_senha';

/** Redireciona para uma tela de login/ e encerra. */
function senhaIrPara(string $pagina): void
{
    header('Location: ' . URL_BASE . '/login/' . $pagina);
    exit;
}

/** Pedido em andamento nesta sessão (email, chave e, depois do código, validado_ate e csrf). */
function senhaPedido(): ?array
{
    $p = $_SESSION[SENHA_SESSAO] ?? null;
    return is_array($p) && isset($p['email'], $p['chave']) ? $p : null;
}

/** O código já foi conferido e ainda dá tempo de trocar a senha? */
function senhaPedidoValidado(): bool
{
    $p = senhaPedido();
    return $p !== null && ($p['validado_ate'] ?? 0) > time();
}

/** Campo de texto do formulário (string vazia se faltar ou vier em outro formato). */
function senhaCampo(string $nome): string
{
    $v = $_POST[$nome] ?? '';
    return is_string($v) ? $v : '';
}

/**
 * Gera e envia um código para a conta. E-mail sem conta recebe a mesma resposta de "enviado",
 * mas nada é gravado nem enviado.
 */
function senhaSolicitarCodigo(PDO $pdo, string $email, string $chave): ResultadoVerificacao
{
    $trava = 'senha_' . sha1(mb_strtolower($email));
    $travado = false;
    try {
        $stmt = $pdo->prepare('SELECT email FROM user WHERE email = ?');
        $stmt->execute([$email]);
        $conta = $stmt->fetchColumn();
        if ($conta === false) {
            return new ResultadoVerificacao(ResultadoVerificacao::ENVIADO);
        }

        // Uma solicitação por vez por conta: pedidos simultâneos não furam o limite de envios
        $stmt = $pdo->prepare('SELECT GET_LOCK(?, 5)');
        $stmt->execute([$trava]);
        $travado = (int) $stmt->fetchColumn() === 1;
        $espera = $travado ? segundosAteProximoEnvio($pdo, $conta, 'redefinir_senha') : VERIFICACAO_INTERVALO_MIN_SEG;
        if ($espera > 0) {
            return new ResultadoVerificacao(ResultadoVerificacao::LIMITE, $espera, 'limite_envios');
        }

        $codigo = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $pdo->prepare('
            INSERT INTO userresetcode (email, codigo, pedido, expira_em, tentativas) VALUES (?, ?, ?, ?, 0)
            ON DUPLICATE KEY UPDATE codigo = VALUES(codigo), pedido = VALUES(pedido), expira_em = VALUES(expira_em), tentativas = 0
        ')->execute([
            $conta,
            hash_hmac('sha256', $codigo, $chave),
            hash('sha256', $chave),
            date('Y-m-d H:i:s', time() + SENHA_CODIGO_VALIDADE_MIN * 60), // relógio do PHP, como na conferência
        ]);

        return senhaEnviarCodigo($pdo, $conta, $codigo);
    } catch (Throwable $e) {
        error_log('[senha] Falha ao solicitar o código: ' . $e->getMessage());
        return new ResultadoVerificacao(ResultadoVerificacao::FALHA_INTERNA, 0, 'erro_interno');
    } finally {
        if ($travado) {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$trava]);
        }
    }
}

function senhaEnviarCodigo(PDO $pdo, string $email, string $codigo): ResultadoVerificacao
{
    $visivel = substr($codigo, 0, 4) . ' ' . substr($codigo, 4);
    $validade = SENHA_CODIGO_VALIDADE_MIN;
    $html = "
        <div style=\"font-family:Arial,sans-serif;font-size:15px;line-height:1.6;color:#222\">
          <h2 style=\"color:#552be2\">Redefinir a sua senha</h2>
          <p>Digite este código no Espaço em Foco para escolher uma nova senha:</p>
          <p style=\"font-size:28px;font-weight:bold;letter-spacing:4px;color:#552be2\">{$visivel}</p>
          <p>O código vale por {$validade} minutos. Não passe este código para ninguém: nossa equipe nunca vai pedir.</p>
          <p>Se você não pediu para redefinir a senha, ignore esta mensagem. A sua senha continua a mesma.</p>
          <p>Equipe Espaço em Foco</p>
        </div>";
    $texto = "Redefinir a sua senha no Espaço em Foco\n\n"
        . "Digite este código para escolher uma nova senha: {$visivel}\n\n"
        . "O código vale por {$validade} minutos. Não passe este código para ninguém: nossa equipe nunca vai pedir.\n\n"
        . "Se você não pediu para redefinir a senha, ignore esta mensagem. A sua senha continua a mesma.\n\n"
        . 'Equipe Espaço em Foco';

    $r = enviarEmail($email, '', 'Seu código para redefinir a senha - Espaço em Foco', $html, $texto, 'redefinir_senha', $pdo);
    return $r->aceitoPeloSmtp()
        ? new ResultadoVerificacao(ResultadoVerificacao::ENVIADO)
        : new ResultadoVerificacao(ResultadoVerificacao::FALHA_ENVIO, 0, $r->erroCodigo);
}

/**
 * Confere o código digitado. Devolve o e-mail da conta, ou null se ele estiver errado, vencido,
 * já usado, sem tentativas ou tiver sido pedido em outra sessão.
 */
function senhaConferirCodigo(PDO $pdo, string $email, string $chave, string $codigo): ?string
{
    $pedido = hash('sha256', $chave);

    // A tentativa é contada ANTES de comparar e numa única operação: tentativas simultâneas
    // não passam do limite
    $stmt = $pdo->prepare('
        UPDATE userresetcode SET tentativas = tentativas + 1
        WHERE email = ? AND pedido = ? AND expira_em > ? AND tentativas < ?
    ');
    $stmt->execute([$email, $pedido, date('Y-m-d H:i:s'), SENHA_CODIGO_TENTATIVAS]);
    if ($stmt->rowCount() !== 1) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT email, codigo FROM userresetcode WHERE email = ? AND pedido = ?');
    $stmt->execute([$email, $pedido]);
    $linha = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$linha || !hash_equals($linha['codigo'], hash_hmac('sha256', $codigo, $chave))) {
        return null;
    }

    // Uso único: só quem apagou a linha segue adiante
    $stmt = $pdo->prepare('DELETE FROM userresetcode WHERE email = ? AND pedido = ?');
    $stmt->execute([$email, $pedido]);
    return $stmt->rowCount() === 1 ? $linha['email'] : null;
}

/** Grava a nova senha e avisa o dono da conta por e-mail. */
function senhaTrocar(PDO $pdo, string $email, string $senha): void
{
    // Quem digitou o código provou ser dono do e-mail: a conta também fica verificada
    $pdo->prepare('UPDATE user SET senha = ?, email_verified = 1 WHERE email = ?')
        ->execute([password_hash($senha, PASSWORD_DEFAULT), $email]);

    $aviso = 'A senha da sua conta no Espaço em Foco acabou de ser alterada. Se foi você, não precisa fazer nada.';
    $alerta = 'Se não foi você, redefina a senha agora em "Esqueci minha senha", na tela de login, e troque também a senha do seu e-mail.';
    $html = "
        <div style=\"font-family:Arial,sans-serif;font-size:15px;line-height:1.6;color:#222\">
          <h2 style=\"color:#552be2\">Sua senha foi alterada</h2>
          <p>{$aviso}</p>
          <p>{$alerta}</p>
          <p>Equipe Espaço em Foco</p>
        </div>";
    enviarEmail($email, '', 'Sua senha foi alterada - Espaço em Foco', $html, "{$aviso}\n\n{$alerta}\n\nEquipe Espaço em Foco", 'senha_alterada', $pdo);
}
