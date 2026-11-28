<?php
/**
 * Ação administrativa de moderação (compartilhada por moderarPost.php e
 * moderarArtigo.php). A permissão de administrador é validada no backend.
 *
 * POST id, acao (aprovar | reprovar | reanalisar), justificativa (opcional/obrigatória
 * conforme regras.php). Resposta: { sucesso, mensagem | erro, novoStatus? }
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../login/verify-user.php';
require_once __DIR__ . '/../moderacao/disparo.php';

function executarAcaoModeracaoAdm(string $tipo): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    header('Content-Type: application/json; charset=utf-8');

    $responder = static function (int $status, array $corpo): void {
        http_response_code($status);
        echo json_encode($corpo, JSON_UNESCAPED_UNICODE);
        exit;
    };

    if (!isset($_SESSION['user'])) {
        $responder(401, ['sucesso' => false, 'erro' => 'Usuário não autenticado.']);
    }
    $userroles = verificarUsuario($_SESSION['user']);
    if (!$userroles || (int) $userroles['codTypeRoles'] !== 1) {
        $responder(403, ['sucesso' => false, 'erro' => 'Acesso restrito a administradores.']);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        $responder(405, ['sucesso' => false, 'erro' => 'Método não permitido.']);
    }

    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $acao = (string) ($_POST['acao'] ?? '');
    $justificativa = (string) ($_POST['justificativa'] ?? '');
    if (!$id) {
        $responder(400, ['sucesso' => false, 'erro' => 'ID inválido.']);
    }

    $nome = $tipo === 'post' ? 'Post' : 'Artigo';

    try {
        $servico = new ServicoModeracao(getDB());

        if ($acao === 'reanalisar') {
            $servico->solicitarReanalise($tipo, $id);
            responderJsonEModerar(200, [
                'sucesso' => true,
                'mensagem' => "{$nome} reenviado para a análise automática.",
                'novoStatus' => 'AGUARDANDO_IA',
            ], $tipo, $id);
        }

        $r = $servico->registrarDecisaoAdmin($tipo, $id, $acao, $justificativa, $_SESSION['user']);
        $mensagem = $r['novo_status'] === 'APROVADO'
            ? ($r['reverteu_ia'] ? "{$nome} aprovado, revertendo a recusa automática da IA." : "{$nome} aprovado e publicado.")
            : "{$nome} recusado.";

        $responder(200, ['sucesso' => true, 'mensagem' => $mensagem, 'novoStatus' => $r['novo_status']]);
    } catch (DomainException $e) {
        $status = in_array($e->getCode(), [400, 404, 409, 422], true) ? $e->getCode() : 400;
        $responder($status, ['sucesso' => false, 'erro' => $e->getMessage()]);
    } catch (Throwable $e) {
        error_log("[moderar-{$tipo}] " . $e->getMessage());
        $responder(500, ['sucesso' => false, 'erro' => 'Erro interno ao registrar a decisão.']);
    }
}
