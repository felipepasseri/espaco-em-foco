<?php
/**
 * Serviço central de gamificação: o único ponto de entrada das atividades do usuário.
 *
 *   atividade confirmada pelo backend
 *        -> registrarEventoGamificacao()
 *              -> missões (progresso, XP e bônus)      missoes/servico.php + gamificacao/xp.php
 *              -> conquistas (inclui camadas, por XP)  conquistas/servico.php
 *              -> avisos para a resposta da requisição
 *
 * Chame DEPOIS do commit da atividade. Uma falha aqui vai para o log e nunca desfaz a atividade.
 *
 * Sem ciclos: o XP de missões e bônus é somado direto por concederXp() e não vira atividade; as
 * conquistas não dão XP. Nada do que acontece aqui dentro dispara outro evento.
 *
 * Anti-farm: cada atividade tem uma CHAVE única por usuário (ver cada função abaixo). Repetir a
 * atividade gera a mesma chave, que o banco recusa, e o progresso não muda.
 */
require_once __DIR__ . '/../missoes/servico.php';
require_once __DIR__ . '/../conquistas/servico.php';

/** Evento => conquistas que ele pode desbloquear, além das de missões. */
const GAMIFICACAO_EVENTOS = [
    'QUIZ_PROCESSADO' => ['quizzes_respondidos', 'perguntas_acertadas', 'quizzes_perfeitos', 'artigos_concluidos', 'xp_total'],
    'COMENTARIO_PUBLICADO' => ['comentarios'],
    'PUBLICACAO_INTERAGIDA' => [],
];
const GAMIFICACAO_METRICAS_MISSOES = ['missoes_concluidas', 'missoes_diarias', 'missoes_semanais', 'missoes_dias_completos',
    'missoes_semanas_completas', 'missoes_sequencia_dias', 'missoes_sequencia_semanas', 'missoes_xp', 'xp_total'];

/**
 * @param array $dados QUIZ_PROCESSADO: ver gamificacaoAtividadesQuiz()
 *                     COMENTARIO_PUBLICADO: id_post, usuario (nome público), texto
 *                     PUBLICACAO_INTERAGIDA: id_post, usuario (nome público)
 * @return array{missoes: array{concluidas: array, bonus: array, xp: int}, upou_de_nivel: bool, novo_nivel: int, conquistas_novas: array}
 */
function registrarEventoGamificacao(PDO $pdo, string $email, string $evento, array $dados): array
{
    $resultado = ['missoes' => ['concluidas' => [], 'bonus' => [], 'xp' => 0], 'upou_de_nivel' => false, 'novo_nivel' => 0, 'conquistas_novas' => []];
    if (!isset(GAMIFICACAO_EVENTOS[$evento])) {
        error_log('[gamificacao] evento desconhecido: ' . $evento);
        return $resultado;
    }
    $metricas = GAMIFICACAO_EVENTOS[$evento];
    $agora = missoesAgora(); // um só instante: a atividade conta no período em que aconteceu

    for ($tentativa = 1; ; $tentativa++) {
        try {
            $atividades = match ($evento) {
                'QUIZ_PROCESSADO' => gamificacaoAtividadesQuiz($pdo, $dados, $agora),
                'COMENTARIO_PUBLICADO' => gamificacaoAtividadesComentario($pdo, $dados, $agora),
                'PUBLICACAO_INTERAGIDA' => gamificacaoAtividadesInteracao($pdo, $dados),
            };
            $m = ServicoMissoes::com($pdo)->processar($email, $atividades, $agora);
            $resultado['missoes'] = ['concluidas' => $m['concluidas'], 'bonus' => $m['bonus'], 'xp' => $m['xp']];
            $resultado['upou_de_nivel'] = $m['upou_de_nivel'];
            $resultado['novo_nivel'] = $m['novo_nivel'];
            if ($m['concluidas']) {
                $metricas = array_merge($metricas, GAMIFICACAO_METRICAS_MISSOES);
            }
            break;
        } catch (Throwable $e) {
            if (ServicoMissoes::ehConflito($e) && $tentativa < 3) {
                continue;
            }
            error_log('[gamificacao] ' . $evento . ': ' . $e->getMessage());
            break;
        }
    }

    if ($metricas) {
        $resultado['conquistas_novas'] = ServicoConquistas::verificarSemFalhar($pdo, $email, $metricas);
    }
    return $resultado;
}

/**
 * Quiz enviado e gravado. Só artigos publicados.
 *
 *   resp:{pergunta}:{dia}   respondida (valor 1 = acertou na primeira resposta)
 *   acerto:{pergunta}       acertada em tentativa aprovada; uma vez na vida
 *   quiz:{artigo}:{dia}     aprovado, com todas as perguntas entregues respondidas
 *   perfeito:{artigo}       quiz inteiro (2+ perguntas) certo de primeira; uma vez na vida
 *   inedito:{artigo}        primeira aprovação no artigo; uma vez na vida
 *
 * @param array $d id_artigo, respostas [id => ['is_correct' => bool]], servidas (quantas foram entregues),
 *                 primeiras [id => bool] (respostas dadas antes de recarregar a página), aprovado,
 *                 acertos_antigos, total_artigo
 */
function gamificacaoAtividadesQuiz(PDO $pdo, array $d, DateTimeImmutable $agora): array
{
    $artigo = (int) $d['id_artigo'];
    $stmt = $pdo->prepare("SELECT id_topic FROM artigo WHERE id = ? AND avaliacao_adm = 'Aprovado'");
    $stmt->execute([$artigo]);
    $topico = $stmt->fetchColumn();
    if ($topico === false) {
        return [];
    }
    $topico = (int) $topico;

    $stmt = $pdo->prepare("SELECT id, FIELD(dificuldade, 'facil', 'medio', 'dificil') FROM quiz_pergunta WHERE id_artigo = ?");
    $stmt->execute([$artigo]);
    $dificuldades = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $dia = $agora->format('Y-m-d');
    $atividades = [];
    $todasDePrimeira = true;
    foreach ($d['respostas'] as $id => $resposta) {
        $id = (int) $id;
        if (!isset($dificuldades[$id])) {
            $todasDePrimeira = false;
            continue;
        }
        $dePrimeira = (bool) ($d['primeiras'][$id] ?? $resposta['is_correct']);
        $todasDePrimeira = $todasDePrimeira && $dePrimeira;
        $atividades[] = ['tipo' => 'PERGUNTA_RESPONDIDA', 'chave' => "resp:$id:$dia", 'referencia' => $id, 'id_topico' => $topico, 'valor' => $dePrimeira ? 1 : 0];
        if ($d['aprovado'] && $resposta['is_correct']) {
            $atividades[] = ['tipo' => 'PERGUNTA_ACERTADA', 'chave' => "acerto:$id", 'referencia' => $id, 'id_topico' => $topico, 'valor' => (int) $dificuldades[$id]];
        }
    }

    if ($d['aprovado']) {
        $respondidas = count($d['respostas']);
        if ($respondidas >= (int) $d['servidas']) {
            $atividades[] = ['tipo' => 'QUIZ_CONCLUIDO', 'chave' => "quiz:$artigo:$dia", 'referencia' => $artigo, 'id_topico' => $topico];
        }
        if ($todasDePrimeira && $respondidas >= 2 && $respondidas >= (int) $d['total_artigo']) {
            $atividades[] = ['tipo' => 'QUIZ_SEM_ERROS', 'chave' => "perfeito:$artigo", 'referencia' => $artigo, 'id_topico' => $topico];
        }
        if ((int) $d['acertos_antigos'] === 0) {
            $atividades[] = ['tipo' => 'ARTIGO_INEDITO', 'chave' => "inedito:$artigo", 'referencia' => $artigo, 'id_topico' => $topico];
        }
    }
    return $atividades;
}

/**
 * Comentário publicado. Só conta em post aprovado de outra pessoa, com texto de verdade.
 *
 *   txt:{hash do texto}         texto já usado por este usuário não conta de novo (guarda)
 *   com:{post}:{dia}:{1 a 3}    até três por publicação por dia; apagar e recriar não libera outra vaga
 *   int:{post}:com:{dia}        também é uma interação com a publicação
 */
function gamificacaoAtividadesComentario(PDO $pdo, array $d, DateTimeImmutable $agora): array
{
    $alvo = gamificacaoAutorDoPost($pdo, (int) $d['id_post'], (string) $d['usuario']);
    $texto = gamificacaoNormalizarTexto((string) $d['texto']);
    if ($alvo === null || !gamificacaoTextoRelevante($texto)) {
        return [];
    }
    $post = (int) $d['id_post'];
    $dia = $agora->format('Y-m-d');
    return [
        ['tipo' => 'COMENTARIO_TEXTO', 'chave' => 'txt:' . sha1($texto), 'referencia' => $post, 'guarda' => true],
        ['tipo' => 'COMENTARIO_PUBLICADO', 'chaves' => ["com:$post:$dia:1", "com:$post:$dia:2", "com:$post:$dia:3"], 'referencia' => $post, 'alvo' => $alvo],
        ['tipo' => 'PUBLICACAO_INTERAGIDA', 'chave' => "int:$post:com:$dia", 'referencia' => $post, 'alvo' => $alvo],
    ];
}

/** Curtida ou republicação. int:{post}: uma vez na vida; descurtir e curtir de novo não conta. */
function gamificacaoAtividadesInteracao(PDO $pdo, array $d): array
{
    $alvo = gamificacaoAutorDoPost($pdo, (int) $d['id_post'], (string) $d['usuario']);
    if ($alvo === null) {
        return [];
    }
    $post = (int) $d['id_post'];
    return [['tipo' => 'PUBLICACAO_INTERAGIDA', 'chave' => "int:$post", 'referencia' => $post, 'alvo' => $alvo]];
}

/** Identificador (hash) do autor de um post aprovado; null se não houver post ou se for do próprio usuário. */
function gamificacaoAutorDoPost(PDO $pdo, int $idPost, string $usuario): ?string
{
    $stmt = $pdo->prepare("SELECT nome_usuario_post FROM postagens_forum WHERE id = ? AND avaliacao_adm = 'Aprovado'");
    $stmt->execute([$idPost]);
    $autor = $stmt->fetchColumn();
    if ($autor === false || $autor === '' || mb_strtolower($autor) === mb_strtolower($usuario)) {
        return null;
    }
    // O e-mail não muda quando a pessoa troca o nome de usuário; só o hash é gravado
    $email = ServicoConquistas::emailPorNomeUsuario($pdo, $autor) ?? $autor;
    return substr(sha1(mb_strtolower($email)), 0, 16);
}

/** Minúsculas, só letras e números separados por um espaço (para comparar textos). */
function gamificacaoNormalizarTexto(string $texto): string
{
    return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($texto)) ?? '');
}

/** Pelo menos 12 letras, 2 palavras e 5 caracteres diferentes: descarta "aaaa", "top" e "!!!!". */
function gamificacaoTextoRelevante(string $normalizado): bool
{
    $letras = preg_replace('/[^\p{L}]/u', '', $normalizado) ?? '';
    return mb_strlen($letras) >= 12
        && count(array_unique(mb_str_split($letras))) >= 5
        && count(array_unique(explode(' ', $normalizado))) >= 2;
}
