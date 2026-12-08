<?php
/** Salva a edição de um tópico e volta para a tela de edição com o resultado. */
require_once __DIR__ . '/topico-regras.php';
topicoExigirAdmin();

// O id vem na URL: continua disponível mesmo se o envio passar do post_max_size (aí $_POST chega vazio)
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . URL_BASE . '/admScreen/home-adm.php#tab-topicos');
    exit;
}

$dados = topicoLerFormulario($_POST);
$novaImagem = null;
unset($_SESSION['topico_aviso']);
try {
    if (!$_POST) {
        throw new TopicoException('O envio passou do tamanho permitido. Use uma imagem de até 5 MB.');
    }
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf_topico']) || !hash_equals($_SESSION['csrf_topico'], $token)) {
        throw new TopicoException('A página expirou. Confira os dados e salve de novo.');
    }

    $pdo = getDB();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $atual = topicoBuscar($pdo, $id);
    if (!$atual) {
        throw new TopicoException('Tópico não encontrado.');
    }
    topicoValidar($dados);

    $novaImagem = topicoSalvarImagem($_FILES['image'] ?? null);
    $pdo->prepare('UPDATE topiccards SET tipoTopic = ?, imgCard = ?, nameTopic = ?, descTopic = ? WHERE id = ?')
        ->execute([$dados['type'], $novaImagem ?? $atual['imgCard'], $dados['title'], $dados['description'], $id]);

    $_SESSION['topico_aviso'] = ['id' => $id, 'tipo' => 'sucesso', 'texto' => 'Tópico salvo com sucesso!'];

    // A imagem antiga só sai depois que a nova já está gravada no banco
    if ($novaImagem !== null) {
        $gravada = $novaImagem;
        $novaImagem = null;
        if ($atual['imgCard'] !== $gravada) {
            topicoApagarImagemSemUso($pdo, $atual['imgCard']);
        }
    }
} catch (Throwable $e) {
    if ($novaImagem !== null) {
        @unlink(__DIR__ . '/../' . $novaImagem);
    }
    $esperado = $e instanceof TopicoException;
    if (!$esperado) {
        error_log('[editaCard2] ' . get_class($e) . ': ' . $e->getMessage());
    }
    // Um erro na limpeza da imagem antiga não desfaz o salvamento
    if (($_SESSION['topico_aviso']['tipo'] ?? '') !== 'sucesso') {
        $_SESSION['topico_aviso'] = [
            'id' => $id,
            'tipo' => 'erro',
            'texto' => $esperado ? $e->getMessage() : 'Não foi possível salvar o tópico agora. Tente novamente em instantes.',
            'dados' => $_POST ? $dados : null,
        ];
    }
}

header('Location: ' . URL_BASE . '/admScreen/editaCard.php?id=' . $id);
exit;
