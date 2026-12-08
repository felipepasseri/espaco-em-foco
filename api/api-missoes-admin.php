<?php
/**
 * Gestão de missões (painel ADM). Permissão de administrador validada AQUI, no backend.
 *
 * GET                                     modelos, especiais, configurações e opções dos formulários
 * GET ?geradas=diaria|semanal&pagina=N    missões geradas por período, com estatísticas
 * POST {"acao":"modelo_salvar", "id"?}    cria ou edita um modelo
 * POST {"acao":"modelo_ativo", "id", "ativo"}
 * POST {"acao":"modelo_previa", ...}      exemplos de missões, sem gravar nada
 * POST {"acao":"especial_salvar", "id"?}  cria ou edita uma missão especial
 * POST {"acao":"especial_ativo", "id", "ativo"}
 * POST {"acao":"config_salvar", ...}      vale a partir do próximo período
 */
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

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
require_once __DIR__ . '/../missoes/admin.php';

try {
    $admin = ServicoMissoesAdmin::com(getDB());
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($metodo === 'GET') {
        if (isset($_GET['geradas'])) {
            $tipo = is_string($_GET['geradas']) ? $_GET['geradas'] : '';
            $pagina = filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10000]]) ?: 0;
            $responder(200, ['success' => true] + $admin->geradas($tipo, $pagina));
        }
        $responder(200, ['success' => true] + $admin->painel());
    }
    if ($metodo !== 'POST') {
        $responder(405, ['success' => false, 'error' => 'Método não permitido.']);
    }
    // JSON obrigatório: um formulário de outro site não consegue enviar este corpo sem CORS
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
        $responder(415, ['success' => false, 'error' => 'Formato inválido.']);
    }
    $dados = json_decode(file_get_contents('php://input'), true);
    if (!is_array($dados)) {
        $responder(400, ['success' => false, 'error' => 'Dados inválidos.']);
    }

    $acao = $dados['acao'] ?? '';
    $id = null;
    if (($dados['id'] ?? '') !== '') {
        $id = filter_var($dados['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $responder(400, ['success' => false, 'error' => 'ID inválido.']);
        }
    }
    $ativo = filter_var($dados['ativo'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    if (in_array($acao, ['modelo_ativo', 'especial_ativo'], true) && ($id === null || !isset($dados['ativo']) || $ativo === null)) {
        $responder(400, ['success' => false, 'error' => 'Dados inválidos.']);
    }

    switch ($acao) {
        case 'modelo_salvar':
            $admin->salvarModelo($dados, $id);
            $mensagem = ($id ? 'Modelo atualizado.' : 'Modelo criado.') . ' Vale para as próximas missões geradas.';
            break;
        case 'modelo_ativo':
            $admin->definirModeloAtivo($id, $ativo);
            $mensagem = $ativo ? 'Modelo ativado.' : 'Modelo desativado. As missões já geradas continuam valendo.';
            break;
        case 'modelo_previa':
            $responder(200, ['success' => true, 'exemplos' => $admin->previa($dados)]);
            // no break (responder encerra)
        case 'especial_salvar':
            $admin->salvarEspecial($dados, $id);
            $mensagem = $id ? 'Missão especial atualizada.' : 'Missão especial criada.';
            break;
        case 'especial_ativo':
            $admin->definirEspecialAtiva($id, $ativo);
            $mensagem = $ativo ? 'Missão especial ativada.' : 'Missão especial desativada.';
            break;
        case 'config_salvar':
            $admin->salvarConfig($dados);
            $mensagem = 'Configurações salvas. Quantidades, bônus, recompensas e dificuldades valem a partir do próximo período.';
            break;
        default:
            $responder(400, ['success' => false, 'error' => 'Ação inválida.']);
    }
    $responder(200, ['success' => true, 'mensagem' => $mensagem]);
} catch (DomainException $e) {
    $codigo = (int) $e->getCode();
    $responder($codigo >= 400 && $codigo < 500 ? $codigo : 400, ['success' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('[api-missoes-admin] ' . $e->getMessage());
    $responder(500, ['success' => false, 'error' => 'Erro interno ao processar as missões.']);
}
