<?php
/**
 * Conquistas do ponto de vista do usuário (somente leitura, exceto marcar notificações como vistas).
 *
 * GET  ?usuario=<nome de usuário>   catálogo ativo com desbloqueios e datas. O PROGRESSO (valores das
 *                                    métricas) só é enviado quando o perfil é do próprio usuário.
 *                                    Sem "usuario" = o próprio usuário logado.
 * GET  ?pendentes=1                  desbloqueios ainda não notificados do usuário logado.
 * POST {"acao":"marcar","ids":[..]}  marca notificações como vistas (só as do próprio usuário).
 *
 * Nunca devolve e-mails; ícones vêm da biblioteca fixa do servidor.
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

$responder = static function (int $status, array $corpo): void {
    http_response_code($status);
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE);
    exit;
};

if (!isset($_SESSION['user'])) {
    $responder(401, ['success' => false, 'error' => 'Não autenticado']);
}

require_once __DIR__ . '/../login/verify-user.php';
verificarUsuario($_SESSION['user']);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../conquistas/servico.php';

$email = $_SESSION['user'];

try {
    $pdo = getDB();
    $servico = ServicoConquistas::com($pdo);
    $repo = $servico->repositorio();
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($metodo === 'POST') {
        // JSON obrigatório: um formulário de outro site não consegue enviar este corpo sem CORS
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
            $responder(415, ['success' => false, 'error' => 'Formato inválido.']);
        }
        $dados = json_decode(file_get_contents('php://input'), true);
        if (!is_array($dados) || ($dados['acao'] ?? '') !== 'marcar' || !is_array($dados['ids'] ?? null) || count($dados['ids']) > 100) {
            $responder(400, ['success' => false, 'error' => 'Dados inválidos.']);
        }
        $responder(200, ['success' => true, 'marcadas' => $repo->marcarNotificadas($email, $dados['ids'])]);
    }

    if ($metodo !== 'GET') {
        $responder(405, ['success' => false, 'error' => 'Método não permitido.']);
    }

    if (isset($_GET['pendentes'])) {
        $pendentes = array_map(
            static fn($c) => $servico->formatar($c, ['data' => $c['data_desbloqueio'], 'retroativa' => $c['retroativa']], null),
            $repo->pendentesDeNotificacao($email, 50)
        );
        $responder(200, ['success' => true, 'pendentes' => $pendentes]);
    }

    // Catálogo de um perfil
    $nome = isset($_GET['usuario']) ? trim((string) $_GET['usuario']) : '';
    $alvo = $email;
    if ($nome !== '') {
        $alvo = ServicoConquistas::emailPorNomeUsuario($pdo, mb_substr($nome, 0, 32));
        if ($alvo === null) {
            $responder(404, ['success' => false, 'error' => 'Usuário não encontrado.']);
        }
    }
    $proprio = strcasecmp($alvo, $email) === 0;
    $catalogo = $servico->catalogoDoUsuario($alvo, $proprio);
    $responder(200, ['success' => true, 'proprio' => $proprio] + $catalogo);
} catch (Throwable $e) {
    error_log('[api-conquistas] ' . $e->getMessage());
    $responder(500, ['success' => false, 'error' => 'Erro interno ao carregar as conquistas.']);
}
