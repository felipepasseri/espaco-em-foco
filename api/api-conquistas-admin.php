<?php
/**
 * Gestão de conquistas (painel ADM). Permissão de administrador validada AQUI, no backend.
 *
 * GET                                   catálogo completo + métricas, categorias, camadas e ícones
 * POST {"acao":"salvar", "id"?, ...}    cria (sem id) ou edita; concede retroativamente se ativa
 * POST {"acao":"ativo", "id", "ativo"}  ativa/desativa (nada é excluído; desbloqueios são mantidos)
 * POST {"acao":"retroativo", "id"?}     concede a quem já cumpre (uma ou todas as ativas)
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

$responder = static function (int $status, array $corpo): void {
    http_response_code($status);
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE);
    exit;
};

if (!isset($_SESSION['user'])) {
    $responder(401, ['success' => false, 'error' => 'Usuário não autenticado.']);
}
require_once __DIR__ . '/../login/verify-user.php';
$papel = verificarUsuario($_SESSION['user']);
if (!$papel || (int) $papel['codTypeRoles'] !== 1) {
    $responder(403, ['success' => false, 'error' => 'Acesso restrito a administradores.']);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../conquistas/servico.php';

try {
    $servico = ServicoConquistas::com(getDB());
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($metodo === 'GET') {
        $responder(200, ['success' => true] + $servico->painel());
    }
    if ($metodo !== 'POST') {
        $responder(405, ['success' => false, 'error' => 'Método não permitido.']);
    }
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
        $responder(415, ['success' => false, 'error' => 'Formato inválido.']);
    }
    $dados = json_decode(file_get_contents('php://input'), true);
    if (!is_array($dados)) {
        $responder(400, ['success' => false, 'error' => 'Dados inválidos.']);
    }

    $id = null;
    if (isset($dados['id']) && $dados['id'] !== '' && $dados['id'] !== null) {
        $id = filter_var($dados['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $responder(400, ['success' => false, 'error' => 'ID inválido.']);
        }
    }

    switch ($dados['acao'] ?? '') {
        case 'salvar':
            $r = $servico->salvar($dados, $id);
            $msg = ($id ? 'Conquista atualizada.' : 'Conquista criada.')
                . ($r['concessoes'] ? ' Concedida agora a ' . $r['concessoes'] . ' usuário(s) que já cumpriam o requisito.' : '');
            $responder(200, ['success' => true, 'mensagem' => $msg, 'id' => $r['id']]);
            // no break (responder encerra)
        case 'ativo':
            if ($id === null) {
                $responder(400, ['success' => false, 'error' => 'ID inválido.']);
            }
            $ativo = filter_var($dados['ativo'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($ativo === null) {
                $responder(400, ['success' => false, 'error' => 'Situação inválida.']);
            }
            $r = $servico->definirAtivo($id, $ativo);
            $responder(200, ['success' => true, 'mensagem' => $ativo
                ? 'Conquista ativada.' . ($r['concessoes'] ? ' Concedida a ' . $r['concessoes'] . ' usuário(s).' : '')
                : 'Conquista desativada. Quem já a desbloqueou mantém o registro.']);
            // no break
        case 'retroativo':
            $r = $servico->concederRetroativo($id);
            $responder(200, ['success' => true, 'mensagem' => sprintf('%d conquista(s) verificada(s); %d desbloqueio(s) concedido(s).', $r['conquistas'], $r['concessoes'])]);
            // no break
        default:
            $responder(400, ['success' => false, 'error' => 'Ação inválida.']);
    }
} catch (DomainException $e) {
    $codigo = (int) $e->getCode();
    $responder($codigo >= 400 && $codigo < 500 ? $codigo : 400, ['success' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('[api-conquistas-admin] ' . $e->getMessage());
    $responder(500, ['success' => false, 'error' => 'Erro interno ao processar a conquista.']);
}
