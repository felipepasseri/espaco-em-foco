<?php
/**
 * Regras de negócio para REGISTRO de denúncias feitas pela comunidade.
 *
 * Fluxo: validação de entrada (formato) → validação de negócio → persistência.
 * O endpoint HTTP (api/api-report.php) apenas traduz o resultado/erros para JSON.
 *
 * Regras definidas com o responsável pelo projeto:
 *  - O alvo de uma denúncia de post é sempre resolvido no servidor a partir do id_post
 *    (o autor nunca é confiado ao cliente).
 *  - Autodenúncia é bloqueada.
 *  - Denúncia duplicada é bloqueada somente enquanto houver uma do mesmo denunciante
 *    para o mesmo alvo com status 'Em Analise'. Depois de resolvida/recusada, pode
 *    ser feita novamente (ex.: reincidência).
 */

const DENUNCIA_STATUS_PENDENTE = 'Em Analise'; // valor EXATO do ENUM denuncias.status
const DENUNCIA_TIPOS_ALVO = ['post', 'usuario'];
const DENUNCIA_CATEGORIAS = ['Spam', 'Conteúdo impróprio', 'Assédio', 'Informações falsas', 'Outro'];
const DENUNCIA_MOTIVO_MAX = 400;   // denuncias.motivo VARCHAR(400)
const DENUNCIA_MOTIVO_MIN = 5;

/**
 * Erro de entrada ou de negócio, com o status HTTP correspondente.
 * Mensagens são seguras para exibição ao usuário.
 */
class DenunciaException extends RuntimeException
{
    private $statusHttp;

    public function __construct(string $mensagem, int $statusHttp = 400)
    {
        parent::__construct($mensagem);
        $this->statusHttp = $statusHttp;
    }

    public function getStatusHttp(): int
    {
        return $this->statusHttp;
    }
}

/**
 * Validação de ENTRADA (formato). Não consulta o banco.
 * @return array{tipo_alvo:string, id_post:?int, nome_usuario_alvo:?string, categoria:string, motivo:string}
 */
function validarEntradaDenuncia(array $entrada): array
{
    $tipoAlvo = trim((string) ($entrada['tipo_alvo'] ?? ''));
    $categoria = trim((string) ($entrada['categoria'] ?? ''));
    $motivo = trim((string) ($entrada['motivo'] ?? ''));

    if (!in_array($tipoAlvo, DENUNCIA_TIPOS_ALVO, true)) {
        throw new DenunciaException('Tipo de denúncia inválido.');
    }
    if (!in_array($categoria, DENUNCIA_CATEGORIAS, true)) {
        throw new DenunciaException('Selecione o motivo da denúncia.');
    }
    if (mb_strlen($motivo, 'UTF-8') < DENUNCIA_MOTIVO_MIN) {
        throw new DenunciaException('Descreva o motivo da denúncia (mínimo de ' . DENUNCIA_MOTIVO_MIN . ' caracteres).');
    }
    if (mb_strlen($motivo, 'UTF-8') > DENUNCIA_MOTIVO_MAX) {
        throw new DenunciaException('A descrição deve ter no máximo ' . DENUNCIA_MOTIVO_MAX . ' caracteres.');
    }

    $idPost = null;
    $nomeAlvo = null;
    if ($tipoAlvo === 'post') {
        $idPost = filter_var($entrada['id_post'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$idPost) {
            throw new DenunciaException('Publicação denunciada não identificada.');
        }
    } else {
        $nomeAlvo = trim((string) ($entrada['nome_usuario_alvo'] ?? ''));
        if ($nomeAlvo === '') {
            throw new DenunciaException('Usuário denunciado não identificado.');
        }
    }

    return [
        'tipo_alvo' => $tipoAlvo,
        'id_post' => $idPost,
        'nome_usuario_alvo' => $nomeAlvo,
        'categoria' => $categoria,
        'motivo' => $motivo,
    ];
}

/**
 * Validação de NEGÓCIO + persistência.
 * @return int id da denúncia criada
 */
function registrarDenuncia(PDO $pdo, string $emailDenunciante, array $dados): int
{
    // 1. Denunciante
    $stmtMe = $pdo->prepare("SELECT nomeDeUsuario FROM user WHERE email = ?");
    $stmtMe->execute([$emailDenunciante]);
    $denunciante = (string) $stmtMe->fetchColumn();
    if ($denunciante === '') {
        throw new DenunciaException('Não foi possível identificar sua conta. Faça login novamente.', 401);
    }

    // 2. Resolve o alvo no servidor
    $idPost = null;
    if ($dados['tipo_alvo'] === 'post') {
        $stmtPost = $pdo->prepare("SELECT id, nome_usuario_post, avaliacao_adm FROM postagens_forum WHERE id = ?");
        $stmtPost->execute([$dados['id_post']]);
        $post = $stmtPost->fetch(PDO::FETCH_ASSOC);
        if (!$post || $post['avaliacao_adm'] !== 'Aprovado') {
            throw new DenunciaException('Esta publicação não está mais disponível.', 404);
        }
        $idPost = (int) $post['id'];
        $alvo = $post['nome_usuario_post'];
    } else {
        $stmtAlvo = $pdo->prepare("SELECT nomeDeUsuario FROM user WHERE nomeDeUsuario = ? LIMIT 1");
        $stmtAlvo->execute([$dados['nome_usuario_alvo']]);
        $alvo = (string) $stmtAlvo->fetchColumn();
        if ($alvo === '') {
            throw new DenunciaException('Usuário denunciado não encontrado.', 404);
        }
    }

    // 3. Autodenúncia
    if (mb_strtolower($alvo, 'UTF-8') === mb_strtolower($denunciante, 'UTF-8')) {
        throw new DenunciaException('Você não pode denunciar o seu próprio conteúdo ou perfil.', 403);
    }

    // 4. Duplicidade: já existe denúncia pendente deste denunciante para o mesmo alvo?
    if ($dados['tipo_alvo'] === 'post') {
        $stmtDup = $pdo->prepare("
            SELECT 1 FROM denuncias
            WHERE nome_usuario_denunciante = ? AND tipo_alvo = 'post' AND id_post = ? AND status = ?
            LIMIT 1
        ");
        $stmtDup->execute([$denunciante, $idPost, DENUNCIA_STATUS_PENDENTE]);
    } else {
        $stmtDup = $pdo->prepare("
            SELECT 1 FROM denuncias
            WHERE nome_usuario_denunciante = ? AND tipo_alvo = 'usuario' AND nome_usuario_alvo = ? AND status = ?
            LIMIT 1
        ");
        $stmtDup->execute([$denunciante, $alvo, DENUNCIA_STATUS_PENDENTE]);
    }
    if ($stmtDup->fetchColumn()) {
        throw new DenunciaException('Você já enviou uma denúncia sobre isso e ela ainda está em análise pela moderação.', 409);
    }

    // 5. Persistência
    $stmt = $pdo->prepare("
        INSERT INTO denuncias
            (nome_usuario_denunciante, nome_usuario_alvo, tipo_alvo, id_post, categoria_denuncia, motivo, status, data_denuncia)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([
        $denunciante,
        $alvo,
        $dados['tipo_alvo'],
        $idPost,
        $dados['categoria'],
        $dados['motivo'],
        DENUNCIA_STATUS_PENDENTE,
    ]);

    return (int) $pdo->lastInsertId();
}
