<?php
require_once __DIR__ . '/../caminhos.php';
/**
 * Situação das publicações do próprio usuário (posts e artigos).
 *
 * Mensagens vêm de moderacaoSituacaoParaUsuario(): nunca expõem o texto gerado
 * pela IA, nomes de modelo, instruções do agente ou detalhes técnicos. Em recusas
 * da IA, o motivo é derivado das CATEGORIAS (texto fixo e revisado); em recusas da
 * administração, é a justificativa escrita pelo administrador.
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Não autenticado']);
    exit;
}

require_once __DIR__ . '/../login/verify-user.php';
verificarUsuario($_SESSION['user']);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../moderacao/politica.php';

try {
    $pdo = getDB();
    $email = $_SESSION['user'];

    $stmtMe = $pdo->prepare("SELECT nomeDeUsuario FROM user WHERE email = ?");
    $stmtMe->execute([$email]);
    $usuario = (string) $stmtMe->fetchColumn();

    $colunas = "
        mc.status AS mod_status, ma.categorias AS ia_categorias, ma.decisao_aplicada AS ia_decisao,
        md.justificativa AS adm_justificativa";
    $joins = static fn(string $tipo, string $col) => "
        LEFT JOIN moderacao_conteudo mc ON mc.tipo_conteudo = '{$tipo}' AND mc.id_conteudo = {$col}
        LEFT JOIN moderacao_analise_ia ma ON ma.id = mc.id_analise_atual
        LEFT JOIN moderacao_decisao_adm md ON md.id = mc.id_decisao_atual";

    $stmtPosts = $pdo->prepare("
        SELECT pf.id, pf.titulo_post AS titulo, pf.topic_post AS topico, pf.created_at AS data, pf.avaliacao_adm, {$colunas}
        FROM postagens_forum pf {$joins('post', 'pf.id')}
        WHERE pf.nome_usuario_post = ?
        ORDER BY pf.created_at DESC
        LIMIT 50
    ");
    $stmtPosts->execute([$usuario]);

    $stmtArtigos = $pdo->prepare("
        SELECT a.id, a.titulo, tc.nameTopic AS topico, a.created_at AS data, a.avaliacao_adm, {$colunas}
        FROM artigo a
        LEFT JOIN topiccards tc ON tc.id = a.id_topic
        {$joins('artigo', 'a.id')}
        WHERE a.autor_email = ?
        ORDER BY a.id DESC
        LIMIT 50
    ");
    $stmtArtigos->execute([$email]);

    $formatar = static function (array $l, string $tipo): array {
        $status = $l['mod_status'] ?: (
            $l['avaliacao_adm'] === 'Aprovado' ? 'APROVADO' : ($l['avaliacao_adm'] === 'Reprovado' ? 'REPROVADO_ADM' : 'AGUARDANDO_IA')
        );
        // Categorias só justificam a mensagem quando a IA de fato recusou
        $categorias = ($status === 'REPROVADO_IA') ? (json_decode((string) $l['ia_categorias'], true) ?: []) : [];
        $situacao = moderacaoSituacaoParaUsuario($status, $categorias, $status === 'REPROVADO_ADM' ? $l['adm_justificativa'] : null);

        $url = null;
        if ($status === 'APROVADO') {
            $url = $tipo === 'post' ? URL_BASE . '/userScreen/post.php?id=' . (int) $l['id'] : URL_BASE . '/userScreen/article-screen/artigo.php?id=' . (int) $l['id'];
        }

        return [
            'id' => (int) $l['id'],
            'titulo' => $l['titulo'],
            'topico' => $l['topico'],
            'data' => $l['data'],
            'situacao' => $situacao['rotulo'],
            'tom' => $situacao['tom'],
            'mensagem' => $situacao['mensagem'],
            'url' => $url,
        ];
    };

    echo json_encode([
        'success' => true,
        'posts' => array_map(static fn($l) => $formatar($l, 'post'), $stmtPosts->fetchAll(PDO::FETCH_ASSOC)),
        'artigos' => array_map(static fn($l) => $formatar($l, 'artigo'), $stmtArtigos->fetchAll(PDO::FETCH_ASSOC)),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[api-minhas-publicacoes] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Não foi possível carregar suas publicações.']);
}
