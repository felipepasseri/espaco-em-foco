<?php
/**
 * Registro FECHADO das métricas de missões e cálculo do progresso.
 *
 * O painel só permite escolher uma destas chaves como objetivo: nenhum administrador escreve SQL,
 * código ou expressões. O progresso é sempre RECALCULADO a partir das atividades válidas do usuário
 * (gamificacao_eventos) dentro do período da missão; por isso repetir uma requisição não soma nada.
 *
 * Cada métrica:
 *   rotulo, unidade [singular, plural], descricao   textos do painel
 *   familia        métricas parecidas; o gerador evita duas da mesma família no período
 *   eventos        atividades que podem mudar o valor (só essas disparam o cálculo)
 *   periodicidades onde o objetivo faz sentido ("em 4 dias diferentes" não cabe numa missão diária)
 *   topico         aceita ser restrita a um tópico
 *   destino        para onde leva o botão do card
 */

const MISSOES_CATEGORIAS = [
    'aprendizagem' => 'Aprendizagem',
    'desempenho' => 'Desempenho',
    'exploracao' => 'Exploração',
    'participacao' => 'Participação',
    'dedicacao' => 'Dedicação',
];

const MISSOES_DIFICULDADES = ['facil' => 'Fácil', 'medio' => 'Média', 'dificil' => 'Difícil'];
const MISSOES_PERIODICIDADES = ['diaria' => 'Diária', 'semanal' => 'Semanal'];

/** Acontecimentos internos (não são atividades do usuário, por isso não vão para gamificacao_eventos). */
const MISSOES_EVENTO_DIARIA_CONCLUIDA = 'MISSAO_DIARIA_CONCLUIDA';
const MISSOES_EVENTO_BONUS_DIARIO = 'BONUS_DIARIO_CONCEDIDO';

function missoesMetricas(): array
{
    static $metricas = null;
    if ($metricas !== null) {
        return $metricas;
    }
    $ambas = ['diaria', 'semanal'];
    $semanal = ['semanal'];
    $m = static fn(string $rotulo, array $unidade, string $descricao, string $familia, array $eventos, array $periodicidades, bool $topico, string $destino): array
        => compact('rotulo', 'unidade', 'descricao', 'familia', 'eventos', 'periodicidades', 'topico', 'destino');

    return $metricas = [
        'perguntas_respondidas' => $m('Perguntas respondidas', ['pergunta', 'perguntas'], 'Perguntas diferentes respondidas em quizzes enviados. Cada pergunta conta uma vez por período.', 'perguntas', ['PERGUNTA_RESPONDIDA'], $ambas, true, 'quiz'),
        'perguntas_acertadas' => $m('Perguntas acertadas', ['pergunta', 'perguntas'], 'Perguntas acertadas em quizzes aprovados. Uma pergunta já acertada não volta a ser oferecida.', 'acertos', ['PERGUNTA_ACERTADA'], $ambas, true, 'quiz'),
        'perguntas_dificeis' => $m('Perguntas difíceis acertadas', ['pergunta difícil', 'perguntas difíceis'], 'Perguntas de dificuldade "difícil" acertadas em quizzes aprovados.', 'dificeis', ['PERGUNTA_ACERTADA'], $ambas, true, 'quiz'),
        'sequencia_acertos' => $m('Acertos em sequência', ['acerto seguido', 'acertos seguidos'], 'Maior sequência de respostas certas, sem erro no meio. Vale a primeira resposta dada a cada pergunta.', 'precisao', ['PERGUNTA_RESPONDIDA'], $ambas, false, 'quiz'),
        'quizzes_concluidos' => $m('Quizzes concluídos', ['quiz', 'quizzes'], 'Quizzes de artigos diferentes, respondidos por inteiro e aprovados.', 'quizzes', ['QUIZ_CONCLUIDO'], $ambas, true, 'quiz'),
        'quizzes_perfeitos' => $m('Quizzes sem erros', ['quiz sem erros', 'quizzes sem erros'], 'Quizzes completos, com 2 perguntas ou mais, acertados de primeira.', 'precisao', ['QUIZ_SEM_ERROS'], $ambas, true, 'quiz'),
        'artigos_ineditos' => $m('Artigos inéditos', ['artigo inédito', 'artigos inéditos'], 'Artigos em que o usuário foi aprovado pela primeira vez.', 'ineditos', ['ARTIGO_INEDITO'], $ambas, true, 'quiz'),
        'topicos_perguntas' => $m('Tópicos com perguntas respondidas', ['tópico', 'tópicos'], 'Tópicos diferentes em que respondeu a perguntas.', 'topicos', ['PERGUNTA_RESPONDIDA'], $ambas, false, 'topicos'),
        'topicos_quizzes' => $m('Tópicos com quizzes concluídos', ['tópico', 'tópicos'], 'Tópicos diferentes em que concluiu um quiz.', 'topicos', ['QUIZ_CONCLUIDO'], $ambas, false, 'topicos'),
        'topicos_acertos' => $m('Tópicos com acertos', ['tópico', 'tópicos'], 'Tópicos diferentes em que acertou perguntas.', 'topicos', ['PERGUNTA_ACERTADA'], $ambas, false, 'topicos'),
        'areas_estudadas' => $m('Áreas estudadas', ['área', 'áreas'], 'Categorias de tópicos (planetas, estrelas, galáxias, cosmologia e outros) em que respondeu a perguntas.', 'topicos', ['PERGUNTA_RESPONDIDA'], $ambas, false, 'topicos'),
        'publicacoes_interagidas' => $m('Publicações com interação', ['publicação', 'publicações'], 'Publicações de outras pessoas curtidas, republicadas ou comentadas. Descurtir e curtir de novo não conta.', 'comunidade', ['PUBLICACAO_INTERAGIDA'], $ambas, false, 'comunidade'),
        'comentarios_validos' => $m('Comentários válidos', ['comentário', 'comentários'], 'Comentários com conteúdo e sem repetição em publicações de outras pessoas (até 3 por publicação por dia).', 'comunidade', ['COMENTARIO_PUBLICADO'], $ambas, false, 'comunidade'),
        'discussoes' => $m('Publicações comentadas', ['publicação', 'publicações'], 'Publicações diferentes em que fez um comentário válido.', 'comunidade', ['COMENTARIO_PUBLICADO'], $ambas, false, 'comunidade'),
        'autores_interagidos' => $m('Autores diferentes', ['autor', 'autores'], 'Autores diferentes com quem interagiu na comunidade.', 'comunidade', ['PUBLICACAO_INTERAGIDA'], $ambas, false, 'comunidade'),
        'dias_ativos' => $m('Dias com atividade', ['dia', 'dias'], 'Dias diferentes com alguma atividade válida (quiz ou comunidade). Só abrir o site não conta.', 'dias', ['PERGUNTA_RESPONDIDA', 'COMENTARIO_PUBLICADO', 'PUBLICACAO_INTERAGIDA'], $semanal, false, 'quiz'),
        'dias_estudo' => $m('Dias com quiz concluído', ['dia', 'dias'], 'Dias diferentes em que concluiu ao menos um quiz.', 'dias', ['QUIZ_CONCLUIDO'], $semanal, false, 'quiz'),
        'missoes_diarias' => $m('Missões diárias concluídas', ['missão diária', 'missões diárias'], 'Missões diárias concluídas durante a missão.', 'diarias', [MISSOES_EVENTO_DIARIA_CONCLUIDA], $semanal, false, 'diarias'),
        'dias_perfeitos' => $m('Dias com todas as missões diárias', ['dia', 'dias'], 'Dias em que concluiu todas as missões diárias.', 'diarias', [MISSOES_EVENTO_BONUS_DIARIO], $semanal, false, 'diarias'),
    ];
}

function missoesMetrica(string $chave): ?array
{
    return missoesMetricas()[$chave] ?? null;
}

/** Métricas cujo valor vem de missoes_usuario/missoes_bonus, e não das atividades. */
const MISSOES_METRICAS_INTERNAS = ['missoes_diarias', 'dias_perfeitos'];

/**
 * Valor de uma métrica a partir das atividades do usuário JÁ filtradas pelo período da missão,
 * em ordem de registro. Cada linha: tipo, referencia, id_topico, area, alvo, valor, dia.
 */
function missoesCalcularValor(string $metrica, array $eventos, ?int $idTopico = null): int
{
    $contar = static function (string $tipo, string $campo, ?callable $filtro = null) use ($eventos, $idTopico): int {
        $vistos = [];
        foreach ($eventos as $e) {
            if ($e['tipo'] !== $tipo || $e[$campo] === null || $e[$campo] === '') {
                continue;
            }
            if ($idTopico !== null && (int) $e['id_topico'] !== $idTopico) {
                continue;
            }
            if ($filtro === null || $filtro($e)) {
                $vistos[$e[$campo]] = true;
            }
        }
        return count($vistos);
    };

    switch ($metrica) {
        case 'perguntas_respondidas':
            return $contar('PERGUNTA_RESPONDIDA', 'referencia');
        case 'perguntas_acertadas':
            return $contar('PERGUNTA_ACERTADA', 'referencia');
        case 'perguntas_dificeis':
            return $contar('PERGUNTA_ACERTADA', 'referencia', static fn($e) => (int) $e['valor'] === 3);
        case 'quizzes_concluidos':
            return $contar('QUIZ_CONCLUIDO', 'referencia');
        case 'quizzes_perfeitos':
            return $contar('QUIZ_SEM_ERROS', 'referencia');
        case 'artigos_ineditos':
            return $contar('ARTIGO_INEDITO', 'referencia');
        case 'topicos_perguntas':
            return $contar('PERGUNTA_RESPONDIDA', 'id_topico');
        case 'topicos_quizzes':
            return $contar('QUIZ_CONCLUIDO', 'id_topico');
        case 'topicos_acertos':
            return $contar('PERGUNTA_ACERTADA', 'id_topico');
        case 'areas_estudadas':
            return $contar('PERGUNTA_RESPONDIDA', 'area');
        case 'publicacoes_interagidas':
            return $contar('PUBLICACAO_INTERAGIDA', 'referencia');
        case 'autores_interagidos':
            return $contar('PUBLICACAO_INTERAGIDA', 'alvo');
        case 'discussoes':
            return $contar('COMENTARIO_PUBLICADO', 'referencia');
        case 'comentarios_validos':
            return count(array_filter($eventos, static fn($e) => $e['tipo'] === 'COMENTARIO_PUBLICADO'));
        case 'dias_estudo':
            return $contar('QUIZ_CONCLUIDO', 'dia');
        case 'dias_ativos':
            $dias = [];
            foreach ($eventos as $e) {
                if (in_array($e['tipo'], ['PERGUNTA_RESPONDIDA', 'COMENTARIO_PUBLICADO', 'PUBLICACAO_INTERAGIDA'], true)) {
                    $dias[$e['dia']] = true;
                }
            }
            return count($dias);
        case 'sequencia_acertos':
            // Cada pergunta entra uma vez no período (a primeira resposta): refazer um quiz não alonga a sequência.
            $maior = 0;
            $atual = 0;
            $vistas = [];
            foreach ($eventos as $e) {
                if ($e['tipo'] !== 'PERGUNTA_RESPONDIDA' || isset($vistas[$e['referencia']])) {
                    continue;
                }
                $vistas[$e['referencia']] = true;
                $atual = (int) $e['valor'] === 1 ? $atual + 1 : 0;
                $maior = max($maior, $atual);
            }
            return $maior;
    }
    return 0;
}

/**
 * Maior objetivo viável para uma métrica, dado o conteúdo existente.
 * Folga proposital: exige mais conteúdo do que o objetivo, para que quem já respondeu parte dele
 * ainda consiga cumprir a missão.
 *
 * @param array $c conteúdo (RepositorioMissoes::conteudoDisponivel) + 'dias_restantes' e 'qtd_diaria'
 */
function missoesCapacidade(string $metrica, array $c, ?int $idTopico = null): int
{
    if ($idTopico !== null) {
        $t = $c['topicos'][$idTopico] ?? null;
        $folga = 0.6;
    } else {
        $t = $c['total'];
        $folga = 0.3;
    }
    if ($t === null) {
        return 0;
    }
    switch ($metrica) {
        case 'perguntas_respondidas':
        case 'perguntas_acertadas':
        case 'sequencia_acertos':
            return (int) floor($t['perguntas'] * $folga);
        case 'perguntas_dificeis':
            return (int) floor($t['dificeis'] * $folga);
        case 'quizzes_concluidos':
        case 'artigos_ineditos':
            return (int) floor($t['artigos'] * $folga);
        case 'quizzes_perfeitos':
            return (int) floor($t['artigos_completos'] * $folga);
        case 'topicos_perguntas':
        case 'topicos_quizzes':
        case 'topicos_acertos':
            return (int) floor(count($c['topicos']) * 0.5);
        case 'areas_estudadas':
            return count(array_unique(array_column($c['topicos'], 'area')));
        case 'publicacoes_interagidas':
        case 'comentarios_validos':
        case 'discussoes':
            return $c['posts_de_outros'];
        case 'autores_interagidos':
            return max(0, $c['autores'] - 1);
        case 'dias_ativos':
        case 'dias_estudo':
        case 'dias_perfeitos':
            return $c['dias_restantes'];
        case 'missoes_diarias':
            return $c['dias_restantes'] * $c['qtd_diaria'];
    }
    return 0;
}

/** Monta o texto da missão: {quantidade}, {topico} e {singular|plural}. */
function missoesDescricao(string $modelo, int $quantidade, ?string $topico = null): string
{
    $texto = preg_replace_callback('/\{([^{}|]*)\|([^{}|]*)\}/u', static fn($p) => $quantidade === 1 ? $p[1] : $p[2], $modelo) ?? $modelo;
    return strtr($texto, ['{quantidade}' => number_format($quantidade, 0, ',', '.'), '{topico}' => (string) $topico]);
}
