<?php
/**
 * Endpoint legado de status de post (corpo JSON: { id, acao: aceitar|recusar, justificativa? }).
 *
 * CORREÇÃO DE SEGURANÇA: a autenticação e a verificação de administrador estavam
 * comentadas, permitindo que QUALQUER visitante aprovasse e publicasse posts.
 * Agora exige sessão de administrador e delega ao ServicoModeracao (mesmas regras,
 * auditoria e preservação do parecer da IA que moderarPost.php).
 */

session_start();
header('Content-Type: application/json; charset=utf-8');

function responder(int $status, array $dados): void
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['user'])) {
    responder(401, ['sucesso' => false, 'mensagem' => 'Sua sessão expirou. Entre novamente.']);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../login/verify-user.php';
require_once __DIR__ . '/../moderacao/servico.php';

$userroles = verificarUsuario($_SESSION['user']);
if (!$userroles || (int) ($userroles['codTypeRoles'] ?? 0) !== 1) {
    responder(403, ['sucesso' => false, 'mensagem' => 'Você não tem permissão para realizar esta ação.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, ['sucesso' => false, 'mensagem' => 'Método não permitido.']);
}

$dados = json_decode(file_get_contents('php://input'), true);
if (!is_array($dados)) {
    responder(400, ['sucesso' => false, 'mensagem' => 'Dados JSON inválidos.']);
}

$id = filter_var($dados['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$acoes = ['aceitar' => 'aprovar', 'recusar' => 'reprovar'];
$acao = $dados['acao'] ?? '';

if (!$id || !isset($acoes[$acao])) {
    responder(400, ['sucesso' => false, 'mensagem' => 'ID ou ação inválida.']);
}

try {
    $r = (new ServicoModeracao(getDB()))->registrarDecisaoAdmin('post', $id, $acoes[$acao], $dados['justificativa'] ?? null, $_SESSION['user']);
    responder(200, [
        'sucesso' => true,
        'mensagem' => $r['novo_status'] === 'APROVADO' ? 'Post aceito com sucesso!' : 'Post recusado com sucesso!',
    ]);
} catch (DomainException $e) {
    $status = in_array($e->getCode(), [400, 404, 409, 422], true) ? $e->getCode() : 400;
    responder($status, ['sucesso' => false, 'mensagem' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Erro ao atualizar post: ' . get_class($e) . ': ' . $e->getMessage());
    responder(500, ['sucesso' => false, 'mensagem' => 'Erro interno ao atualizar o post.']);
}
