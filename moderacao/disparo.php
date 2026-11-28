<?php
/**
 * Processamento assíncrono "possível" em hospedagem compartilhada.
 *
 * A HostGator compartilhada não oferece filas/workers permanentes. A estratégia é:
 *  1) responder ao usuário imediatamente e só DEPOIS analisar com a IA, no mesmo
 *     processo (fastcgi_finish_request / litespeed_finish_request / Connection: close);
 *  2) o cron (moderacao/worker.php) é a rede de segurança: processa o que ficou na
 *     fila (falhas, timeouts, limite diário) com novas tentativas espaçadas.
 * A trava em moderacao_conteudo impede análises duplicadas entre (1) e (2).
 */

require_once __DIR__ . '/servico.php';

/**
 * Envia a resposta JSON ao cliente, encerra a conexão e então processa a moderação.
 * Não retorna (termina o script).
 */
function responderJsonEModerar(int $status, array $corpo, string $tipo, int $id): void
{
    $json = json_encode($corpo, JSON_UNESCAPED_UNICODE);

    ignore_user_abort(true);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close(); // libera a sessão para as próximas requisições do usuário
    }

    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');

    if (function_exists('fastcgi_finish_request')) {
        echo $json;
        fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        echo $json;
        litespeed_finish_request();
    } else {
        // mod_php (XAMPP): informa o tamanho e fecha a conexão antes de continuar
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Connection: close');
        header('Content-Encoding: none');
        header('Content-Length: ' . strlen($json));
        echo $json;
        flush();
    }

    @set_time_limit(180);
    try {
        (new ServicoModeracao(getDB()))->processar($tipo, $id);
    } catch (Throwable $e) {
        error_log('[moderacao] Falha no disparo pós-resposta: ' . $e->getMessage());
    }
    exit;
}
