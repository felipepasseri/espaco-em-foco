<?php
/**
 * Registro FECHADO de métricas das conquistas.
 *
 * O painel só deixa escolher uma destas chaves como "tipo de objetivo"; nenhuma regra é
 * escrita livremente. Cada métrica tem UMA definição SQL (expressão correlacionada ao alias
 * `u` da tabela `user`), usada tanto para um usuário (verificação por evento) quanto para
 * todos (concessão retroativa) — assim as duas contagens nunca divergem.
 *
 * Só contam dados confiáveis, gravados pelo backend:
 *  - XP de `userpoints` (atualizado só por concederXp(): quiz e missões);
 *  - quiz de `usuario_progresso` (respostas validadas no servidor);
 *  - posts/artigos/comentários/curtidas apenas de conteúdo APROVADO pela moderação;
 *  - autocurtida e seguir a si mesmo não contam; repetições contam uma vez (DISTINCT).
 *
 * Collation: na produção `usuario_progresso`, `artigo` e `quiz_*` estão em general_ci e
 * `user`/fórum em 0900_ai_ci — comparações de texto entre os dois grupos usam COLLATE explícito.
 */

const CONQUISTAS_CATEGORIAS = [
    'camadas' => 'Camadas',
    'quiz' => 'Quiz',
    'conteudo' => 'Conteúdo',
    'comunidade' => 'Comunidade',
    'reconhecimento' => 'Reconhecimento',
    'xp' => 'Experiência',
    'missoes' => 'Missões',
];

/** E-mail do usuário externo comparado com tabelas do grupo general_ci. */
const CQ_EMAIL_GERAL = 'u.email COLLATE utf8mb4_general_ci';

/**
 * Métricas: chave => [rótulo, unidade (singular|plural), descrição, expressão SQL].
 * A métrica "camada" reaproveita o XP total; a meta vem de camadas.xp_necessario.
 */
function conquistasMetricasDefinicoes(): array
{
    $g = CQ_EMAIL_GERAL;
    return [
        'xp_total' => ['XP acumulado', ['XP', 'XP'], 'Total de XP do usuário.',
            "(SELECT COALESCE(MAX(p.userPoints), 0) FROM userpoints p WHERE p.emailPoints = u.email)"],

        'camada' => ['Alcançar uma camada', ['camada', 'camadas'], 'XP igual ou maior que o exigido pela camada escolhida.',
            "(SELECT COALESCE(MAX(p.userPoints), 0) FROM userpoints p WHERE p.emailPoints = u.email)"],

        'quizzes_respondidos' => ['Quizzes respondidos', ['quiz', 'quizzes'], 'Tentativas de quiz concluídas (cada envio conta uma vez).',
            "(SELECT COUNT(DISTINCT up.id_artigo, up.data_tentativa) FROM usuario_progresso up WHERE up.email_usuario = {$g})"],

        'perguntas_acertadas' => ['Perguntas acertadas', ['pergunta', 'perguntas'], 'Perguntas diferentes acertadas em tentativas aprovadas.',
            "(SELECT COUNT(DISTINCT up.id_pergunta) FROM usuario_progresso up WHERE up.email_usuario = {$g} AND up.status = 'aprovado')"],

        // Tentativa perfeita: todas as perguntas do artigo acertadas no MESMO envio.
        // A tentativa é contada uma vez, ancorada na primeira pergunta do artigo.
        'quizzes_perfeitos' => ['Quizzes perfeitos', ['quiz perfeito', 'quizzes perfeitos'], 'Tentativas com todas as perguntas do artigo corretas.',
            "(SELECT COUNT(*) FROM usuario_progresso up
              WHERE up.email_usuario = {$g} AND up.status = 'aprovado'
                AND up.id_pergunta = (SELECT MIN(q1.id) FROM quiz_pergunta q1 WHERE q1.id_artigo = up.id_artigo)
                AND (SELECT COUNT(DISTINCT u2.id_pergunta) FROM usuario_progresso u2
                     WHERE u2.email_usuario = up.email_usuario AND u2.id_artigo = up.id_artigo
                       AND u2.data_tentativa = up.data_tentativa AND u2.status = 'aprovado')
                    = (SELECT COUNT(*) FROM quiz_pergunta q2 WHERE q2.id_artigo = up.id_artigo))"],

        // Artigo concluído: todas as perguntas do artigo já acertadas (em uma ou mais tentativas).
        'artigos_concluidos' => ['Artigos concluídos', ['artigo', 'artigos'], 'Artigos com 100% das perguntas acertadas.',
            "(SELECT COUNT(*) FROM quiz_pergunta qa
              WHERE qa.id = (SELECT MIN(q1.id) FROM quiz_pergunta q1 WHERE q1.id_artigo = qa.id_artigo)
                AND (SELECT COUNT(DISTINCT up.id_pergunta) FROM usuario_progresso up
                     JOIN quiz_pergunta qp ON qp.id = up.id_pergunta
                     WHERE up.email_usuario = {$g} AND up.status = 'aprovado' AND qp.id_artigo = qa.id_artigo)
                    = (SELECT COUNT(*) FROM quiz_pergunta q2 WHERE q2.id_artigo = qa.id_artigo))"],

        'posts_aprovados' => ['Posts aprovados', ['post', 'posts'], 'Publicações da comunidade aprovadas pela moderação.',
            "(SELECT COUNT(*) FROM postagens_forum pf WHERE pf.nome_usuario_post = u.nomeDeUsuario AND pf.avaliacao_adm = 'Aprovado')"],

        'artigos_aprovados' => ['Artigos aprovados', ['artigo', 'artigos'], 'Artigos de autoria do usuário aprovados pela moderação.',
            "(SELECT COUNT(*) FROM artigo a WHERE a.autor_email = {$g} AND a.avaliacao_adm = 'Aprovado')"],

        'comentarios' => ['Comentários', ['comentário', 'comentários'], 'Comentários feitos em posts aprovados.',
            "(SELECT COUNT(*) FROM comentarios_post cm JOIN postagens_forum pc ON pc.id = cm.id_post AND pc.avaliacao_adm = 'Aprovado'
              WHERE cm.nome_usuario = u.nomeDeUsuario)"],

        // Curtidas de OUTRAS pessoas nos posts aprovados e nos comentários do usuário (uma por pessoa por item).
        'curtidas_recebidas' => ['Curtidas recebidas', ['curtida', 'curtidas'], 'Curtidas de outros usuários em posts aprovados e comentários.',
            "((SELECT COUNT(DISTINCT i.nome_usuario, i.id_post) FROM postagens_forum pf
               JOIN interacao_post i ON i.id_post = pf.id AND i.tipo = 'Like'
               WHERE pf.nome_usuario_post = u.nomeDeUsuario AND pf.avaliacao_adm = 'Aprovado' AND i.nome_usuario <> pf.nome_usuario_post)
            + (SELECT COUNT(DISTINCT i.nome_usuario, i.id_comentario) FROM comentarios_post cm
               JOIN postagens_forum pc ON pc.id = cm.id_post AND pc.avaliacao_adm = 'Aprovado'
               JOIN interacao_post i ON i.id_comentario = cm.id AND i.tipo = 'Like'
               WHERE cm.nome_usuario = u.nomeDeUsuario AND i.nome_usuario <> cm.nome_usuario))"],

        'seguidores' => ['Seguidores', ['seguidor', 'seguidores'], 'Pessoas diferentes que seguem o usuário.',
            "(SELECT COUNT(DISTINCT f.emailFollower) FROM userfollowers f WHERE f.emailFollowed = u.email AND f.emailFollower <> u.email)"],

        'seguindo' => ['Seguindo', ['pessoa', 'pessoas'], 'Pessoas diferentes que o usuário segue.',
            "(SELECT COUNT(DISTINCT f.emailFollowed) FROM userfollowers f WHERE f.emailFollower = u.email AND f.emailFollowed <> u.email)"],

        // Missões (missoes/): só contam conclusões e bônus gravados pelo backend.
        'missoes_concluidas' => ['Missões concluídas', ['missão', 'missões'], 'Total de missões concluídas: diárias, semanais e especiais.',
            "(SELECT COUNT(*) FROM missoes_usuario mu WHERE mu.email_usuario = u.email AND mu.concluida = 1)"],

        'missoes_diarias' => ['Missões diárias concluídas', ['missão diária', 'missões diárias'], 'Total de missões diárias concluídas.',
            "(SELECT COUNT(*) FROM missoes_usuario mu JOIN missoes m ON m.id_missao = mu.id_missao AND m.tipo = 'diaria'
              WHERE mu.email_usuario = u.email AND mu.concluida = 1)"],

        'missoes_semanais' => ['Missões semanais concluídas', ['missão semanal', 'missões semanais'], 'Total de missões semanais concluídas.',
            "(SELECT COUNT(*) FROM missoes_usuario mu JOIN missoes m ON m.id_missao = mu.id_missao AND m.tipo = 'semanal'
              WHERE mu.email_usuario = u.email AND mu.concluida = 1)"],

        'missoes_dias_completos' => ['Dias com todas as missões', ['dia completo', 'dias completos'], 'Dias em que todas as missões diárias foram concluídas.',
            "(SELECT COUNT(*) FROM missoes_bonus mb JOIN missoes_periodos mp ON mp.id_periodo = mb.id_periodo AND mp.tipo_periodo = 'diaria'
              WHERE mb.email_usuario = u.email)"],

        'missoes_semanas_completas' => ['Semanas com todas as missões', ['semana completa', 'semanas completas'], 'Semanas em que todas as missões semanais foram concluídas.',
            "(SELECT COUNT(*) FROM missoes_bonus mb JOIN missoes_periodos mp ON mp.id_periodo = mb.id_periodo AND mp.tipo_periodo = 'semanal'
              WHERE mb.email_usuario = u.email)"],

        // A sequência é gravada no próprio bônus, então o recorde é só o maior valor.
        'missoes_sequencia_dias' => ['Sequência de dias completos', ['dia seguido', 'dias seguidos'], 'Maior sequência de dias seguidos com todas as missões diárias concluídas.',
            "(SELECT COALESCE(MAX(mb.sequencia), 0) FROM missoes_bonus mb JOIN missoes_periodos mp ON mp.id_periodo = mb.id_periodo AND mp.tipo_periodo = 'diaria'
              WHERE mb.email_usuario = u.email)"],

        'missoes_sequencia_semanas' => ['Sequência de semanas completas', ['semana seguida', 'semanas seguidas'], 'Maior sequência de semanas seguidas com todas as missões semanais concluídas.',
            "(SELECT COALESCE(MAX(mb.sequencia), 0) FROM missoes_bonus mb JOIN missoes_periodos mp ON mp.id_periodo = mb.id_periodo AND mp.tipo_periodo = 'semanal'
              WHERE mb.email_usuario = u.email)"],

        'missoes_xp' => ['XP obtido em missões', ['XP em missões', 'XP em missões'], 'XP recebido por missões e bônus.',
            "((SELECT COALESCE(SUM(mu.xp_recebido), 0) FROM missoes_usuario mu WHERE mu.email_usuario = u.email)
            + (SELECT COALESCE(SUM(mb.xp_recebido), 0) FROM missoes_bonus mb WHERE mb.email_usuario = u.email))"],
    ];
}

function conquistasMetricaExiste(string $chave): bool
{
    return isset(conquistasMetricasDefinicoes()[$chave]);
}

/** Expressão SQL da métrica (somente do registro fechado). */
function conquistasMetricaSql(string $chave): string
{
    $defs = conquistasMetricasDefinicoes();
    if (!isset($defs[$chave])) {
        throw new InvalidArgumentException('Métrica de conquista desconhecida.');
    }
    return $defs[$chave][3];
}

/** Lista para o painel e para o frontend (sem SQL). */
function conquistasMetricasPublicas(): array
{
    $lista = [];
    foreach (conquistasMetricasDefinicoes() as $chave => [$rotulo, $unidade, $descricao]) {
        $lista[] = ['chave' => $chave, 'rotulo' => $rotulo, 'unidade' => $unidade[1], 'unidade_singular' => $unidade[0], 'descricao' => $descricao];
    }
    return $lista;
}

/** Verbo de cada métrica para descrever o objetivo ("Responder 10 quizzes"). */
const CONQUISTAS_VERBOS = [
    'xp_total' => 'Acumular', 'quizzes_respondidos' => 'Responder', 'perguntas_acertadas' => 'Acertar',
    'quizzes_perfeitos' => 'Fazer', 'artigos_concluidos' => 'Concluir', 'posts_aprovados' => 'Ter aprovado(s)',
    'artigos_aprovados' => 'Ter aprovado(s)', 'comentarios' => 'Fazer', 'curtidas_recebidas' => 'Receber',
    'seguidores' => 'Conquistar', 'seguindo' => 'Seguir',
    'missoes_concluidas' => 'Concluir', 'missoes_diarias' => 'Concluir', 'missoes_semanais' => 'Concluir',
    'missoes_dias_completos' => 'Ter', 'missoes_semanas_completas' => 'Ter',
    'missoes_sequencia_dias' => 'Completar', 'missoes_sequencia_semanas' => 'Completar', 'missoes_xp' => 'Receber',
];

/** Texto do objetivo de uma conquista (camada: nome e XP da camada). */
function conquistasDescreverObjetivo(string $metrica, ?int $valor, ?string $nomeCamada = null, ?int $xpCamada = null): string
{
    if ($metrica === 'camada') {
        return 'Alcançar a camada ' . ($nomeCamada ?? '?') . ($xpCamada !== null ? ' (' . number_format($xpCamada, 0, ',', '.') . ' XP)' : '');
    }
    $verbo = CONQUISTAS_VERBOS[$metrica] ?? '';
    $meta = conquistasFormatarMeta($metrica, (int) $valor);
    if ($verbo === 'Ter aprovado(s)') {
        return 'Ter ' . $meta . ' aprovado' . ((int) $valor === 1 ? '' : 's');
    }
    return trim($verbo . ' ' . $meta);
}

/** "10 quizzes", "1 quiz", "5.000 XP". */
function conquistasFormatarMeta(string $metrica, int $valor): string
{
    $defs = conquistasMetricasDefinicoes();
    $unidade = $defs[$metrica][1] ?? ['', ''];
    return number_format($valor, 0, ',', '.') . ' ' . ($valor === 1 ? $unidade[0] : $unidade[1]);
}
