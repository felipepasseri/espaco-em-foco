<?php
require_once __DIR__ . '/../caminhos.php';
/**
 * Consultas de leitura do Painel Administrativo.
 *
 * Responsabilidade única: montar os dados que o painel exibe (denúncias, posts,
 * artigos) com um número CONSTANTE de consultas, independentemente da
 * quantidade de cards (sem N+1). As ações de escrita continuam nos endpoints
 * próprios (moderarPost.php, resolverDenuncia.php etc.).
 */

require_once __DIR__ . '/../sanitizar-html.php';
require_once __DIR__ . '/../artigos/midias.php';
require_once __DIR__ . '/../moderacao/politica.php';

/**
 * JOIN do autor do artigo. Em produção (MySQL 8) `artigo` usa utf8mb4_general_ci e `user`
 * usa utf8mb4_0900_ai_ci: comparar as duas colunas diretamente gera o erro 1267
 * ("Illegal mix of collations"). A collation explícita define a comparação e existe
 * tanto no MySQL quanto no MariaDB local.
 */
const SQL_JOIN_AUTOR_ARTIGO = 'LEFT JOIN user au ON au.email = a.autor_email COLLATE utf8mb4_general_ci';

/* =========================================================================
   REGRAS DE EXIBIÇÃO DA PUBLICAÇÃO DENUNCIADA
   ========================================================================= */

const SITUACAO_PUB_NAO_SE_APLICA = 'nao_se_aplica'; // denúncia de perfil
const SITUACAO_PUB_NAO_VINCULADA = 'nao_vinculada'; // denúncia antiga, sem id_post
const SITUACAO_PUB_EXCLUIDA      = 'excluida';      // id_post aponta para post inexistente
const SITUACAO_PUB_INDISPONIVEL  = 'indisponivel';  // post existe, mas não está aprovado
const SITUACAO_PUB_DISPONIVEL    = 'disponivel';

/**
 * Define se a publicação denunciada pode ser aberta em userScreen/post.php.
 * post.php só exibe posts com avaliacao_adm = 'Aprovado'.
 */
function situacaoPublicacaoDenunciada(array $den): string
{
    if (($den['tipo_alvo'] ?? '') !== 'post') {
        return SITUACAO_PUB_NAO_SE_APLICA;
    }
    if (empty($den['id_post'])) {
        return SITUACAO_PUB_NAO_VINCULADA;
    }
    if (empty($den['post_encontrado'])) {
        return SITUACAO_PUB_EXCLUIDA;
    }
    if (($den['post_status'] ?? '') !== 'Aprovado') {
        return SITUACAO_PUB_INDISPONIVEL;
    }
    return SITUACAO_PUB_DISPONIVEL;
}

function mensagemSituacaoPublicacao(string $situacao): string
{
    switch ($situacao) {
        case SITUACAO_PUB_NAO_VINCULADA:
            return 'Denúncia registrada antes do vínculo com a publicação. Não é possível identificar o post denunciado.';
        case SITUACAO_PUB_EXCLUIDA:
            return 'A publicação denunciada foi excluída e não está mais disponível.';
        case SITUACAO_PUB_INDISPONIVEL:
            return 'A publicação não está aprovada no fórum no momento e não pode ser aberta pela comunidade.';
        default:
            return '';
    }
}

/* =========================================================================
   UTILITÁRIOS
   ========================================================================= */

/**
 * Converte um caminho salvo no banco (ex.: "img/uploads/x.jpg") em URL relativa
 * a partir de /admScreen. Retorna o padrão quando vazio.
 */
function urlImagemAdm(?string $caminho, string $padrao = 'img/user-profile-default.jpg'): string
{
    $caminho = trim((string) $caminho);
    if ($caminho === '') {
        $caminho = $padrao;
    }
    return urlArquivoPublico($caminho, $padrao);
}

/**
 * Busca as imagens de vários posts em UMA consulta.
 * @return array<int, string[]> id_post => lista de caminhos
 */
function buscarImagensDosPosts(PDO $pdo, array $idsPosts): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $idsPosts))));
    if (empty($ids)) {
        return [];
    }

    $marcadores = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id_post, img_caminho FROM imgs_post WHERE id_post IN ($marcadores)");
    $stmt->execute($ids);

    $porPost = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
        $porPost[(int) $linha['id_post']][] = $linha['img_caminho'];
    }
    return $porPost;
}

/* =========================================================================
   DENÚNCIAS
   ========================================================================= */

/**
 * Consulta base de denúncias, já unindo o post denunciado e as fotos dos
 * usuários envolvidos. Com $id, retorna apenas aquela denúncia.
 */
function consultarDenuncias(PDO $pdo, ?int $id = null): array
{
    $sql = "
        SELECT d.id, d.nome_usuario_denunciante, d.nome_usuario_alvo, d.tipo_alvo, d.id_post,
               d.categoria_denuncia, d.motivo, d.status, d.data_denuncia,
               d.resolucao_acao, d.resolucao_obs, d.data_resolucao,
               u_den.fotoPerfil  AS foto_denunciante,
               u_alvo.fotoPerfil AS foto_alvo,
               u_alvo.email      AS email_alvo,
               pf.id             AS post_encontrado,
               pf.titulo_post    AS post_titulo,
               pf.desc_post      AS post_conteudo,
               pf.topic_post     AS post_topico,
               pf.avaliacao_adm  AS post_status,
               pf.created_at     AS post_data
        FROM denuncias d
        LEFT JOIN user u_den  ON u_den.nomeDeUsuario  = d.nome_usuario_denunciante
        LEFT JOIN user u_alvo ON u_alvo.nomeDeUsuario = d.nome_usuario_alvo
        LEFT JOIN postagens_forum pf ON pf.id = d.id_post
    ";
    $params = [];
    if ($id !== null) {
        $sql .= " WHERE d.id = ?";
        $params[] = $id;
    }
    $sql .= " ORDER BY CASE WHEN d.status = 'Em Analise' THEN 0 ELSE 1 END, d.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    // Indexa por id: nomeDeUsuario não é UNIQUE, então um JOIN poderia duplicar linhas.
    $denuncias = [];
    $idsPosts = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
        $idDen = (int) $linha['id'];
        if (isset($denuncias[$idDen])) {
            continue;
        }
        $denuncias[$idDen] = $linha;
        if (!empty($linha['post_encontrado'])) {
            $idsPosts[] = (int) $linha['post_encontrado'];
        }
    }

    $imagens = buscarImagensDosPosts($pdo, $idsPosts);

    foreach ($denuncias as &$den) {
        $den['situacao_publicacao'] = situacaoPublicacaoDenunciada($den);
        $den['post_imagens'] = $imagens[(int) ($den['post_encontrado'] ?? 0)] ?? [];
    }
    unset($den);

    return array_values($denuncias);
}

function listarDenunciasParaPainel(PDO $pdo): array
{
    return consultarDenuncias($pdo);
}

/**
 * Denúncia completa para o modal de análise, já no formato da resposta JSON
 * (somente os campos necessários; HTML do post sanitizado).
 */
function buscarDenunciaParaAnalise(PDO $pdo, int $id): ?array
{
    $lista = consultarDenuncias($pdo, $id);
    if (empty($lista)) {
        return null;
    }
    $d = $lista[0];
    $situacao = $d['situacao_publicacao'];
    $temConteudo = !empty($d['post_encontrado']);

    return [
        'id' => (int) $d['id'],
        'status' => $d['status'],
        'nome_usuario_denunciante' => $d['nome_usuario_denunciante'],
        'nome_usuario_alvo' => $d['nome_usuario_alvo'],
        'email_alvo' => $d['email_alvo'],
        'foto_denunciante' => urlImagemAdm($d['foto_denunciante']),
        'foto_alvo' => urlImagemAdm($d['foto_alvo']),
        'tipo_alvo' => $d['tipo_alvo'],
        'categoria_denuncia' => $d['categoria_denuncia'],
        'motivo' => $d['motivo'],
        'data_denuncia' => $d['data_denuncia'],
        'resolucao_acao' => $d['resolucao_acao'],
        'resolucao_obs' => $d['resolucao_obs'],
        'data_resolucao' => $d['data_resolucao'],
        'publicacao' => [
            'situacao' => $situacao,
            'mensagem' => mensagemSituacaoPublicacao($situacao),
            'url' => $situacao === SITUACAO_PUB_DISPONIVEL
                ? URL_BASE . '/userScreen/post.php?id=' . (int) $d['id_post']
                : null,
            'titulo' => $temConteudo ? $d['post_titulo'] : null,
            'topico' => $temConteudo ? $d['post_topico'] : null,
            'status' => $temConteudo ? $d['post_status'] : null,
            'data' => $temConteudo ? $d['post_data'] : null,
            'conteudo_html' => $temConteudo ? sanitizarHtmlPost($d['post_conteudo']) : null,
            'imagens' => array_map('urlImagemAdm', $d['post_imagens']),
        ],
        'perfil_url' => URL_BASE . '/userScreen/profile.php?user=' . rawurlencode($d['nome_usuario_alvo']),
    ];
}

/* =========================================================================
   MODERAÇÃO (parecer da IA + decisão humana) — colunas comuns a posts e artigos
   ========================================================================= */

/** Colunas de moderação para as consultas de listagem (uma única consulta). */
function sqlColunasModeracao(): string
{
    return "
        mc.status AS mod_status, mc.ultimo_erro AS mod_erro, mc.tentativas_ia AS mod_tentativas,
        mc.proxima_tentativa_em AS mod_proxima, mc.decidido_por AS mod_decidido_por,
        ma.resultado AS ia_resultado, ma.decisao_modelo AS ia_decisao_modelo, ma.decisao_aplicada AS ia_decisao,
        ma.confianca AS ia_confianca, ma.severidade AS ia_severidade, ma.categorias AS ia_categorias,
        ma.violacoes AS ia_violacoes, ma.resumo AS ia_resumo, ma.motivo_ajuste AS ia_motivo_ajuste,
        ma.modelo AS ia_modelo, ma.versao_prompt AS ia_versao, ma.created_at AS ia_data, ma.erro_codigo AS ia_erro_codigo,
        md.decisao AS adm_decisao, md.justificativa AS adm_justificativa, md.admin_email AS adm_email,
        md.created_at AS adm_data, md.reverteu_ia AS adm_reverteu";
}

function sqlJoinsModeracao(string $tipo, string $colunaId): string
{
    return "
        LEFT JOIN moderacao_conteudo mc ON mc.tipo_conteudo = '{$tipo}' AND mc.id_conteudo = {$colunaId}
        LEFT JOIN moderacao_analise_ia ma ON ma.id = mc.id_analise_atual
        LEFT JOIN moderacao_decisao_adm md ON md.id = mc.id_decisao_atual";
}

/** Conteúdos por página nas abas de posts e artigos. */
const ADM_MODERACAO_POR_PAGINA = 24;

/**
 * Filtros do painel => situações que cada um mostra. Suspeitos e recusados (pela IA ou por um
 * administrador) só existem nos próprios filtros: nunca aparecem em "Todos" nem em "Pendentes".
 */
const ADM_SITUACOES_POR_FILTRO = [
    'todos' => ['aguardando', 'sem_violacao', 'erro', 'aprovado'],
    'pendentes' => ['aguardando', 'sem_violacao', 'erro'],
    'aprovado' => ['aprovado'],
    'suspeito' => ['suspeito'],
    'recusado_ia' => ['recusado_ia'],
    'recusado_adm' => ['recusado_adm'],
    'aguardando' => ['aguardando'],
    'sem_violacao' => ['sem_violacao'],
    'erro' => ['erro'],
];

/** Ordem: o que precisa de atenção humana primeiro. */
const SQL_ORDEM_MODERACAO = "FIELD(COALESCE(mc.status, 'PENDENTE'), 'PENDENTE', 'REPROVADO_IA', 'ERRO_ANALISE', 'AGUARDANDO_IA', 'APROVADO', 'REPROVADO_ADM')";

/**
 * Situação EFETIVA do conteúdo, em SQL: o status atual de `moderacao_conteudo` (ou, em conteúdos
 * anteriores à pré-moderação, o de `avaliacao_adm`). O parecer da IA só conta enquanto nenhum
 * administrador decidiu: um suspeito já aprovado é "aprovado", e o parecer fica só no histórico.
 */
function sqlFiltroModeracao(string $colunaAvaliacao): string
{
    return "CASE COALESCE(mc.status, CASE {$colunaAvaliacao} WHEN 'Aprovado' THEN 'APROVADO' WHEN 'Reprovado' THEN 'REPROVADO_ADM' ELSE 'AGUARDANDO_IA' END)
            WHEN 'APROVADO' THEN 'aprovado'
            WHEN 'REPROVADO_ADM' THEN 'recusado_adm'
            WHEN 'REPROVADO_IA' THEN 'recusado_ia'
            WHEN 'ERRO_ANALISE' THEN 'erro'
            WHEN 'PENDENTE' THEN CASE WHEN ma.decisao_aplicada = 'FLAG_FOR_REVIEW' THEN 'suspeito' ELSE 'sem_violacao' END
            ELSE 'aguardando' END";
}

/** Tabela, coluna de ID e ordenação de cada tipo de conteúdo moderado. */
const ADM_FONTES_MODERACAO = [
    'post' => ['tabela' => 'postagens_forum', 'ordem' => 'c.created_at DESC, c.id DESC'],
    'artigo' => ['tabela' => 'artigo', 'ordem' => 'c.id DESC'],
];

/**
 * Quantidade de conteúdos em cada filtro do painel, inclusive "Todos" e "Pendentes".
 * @return array<string, int>
 */
function contarFiltrosModeracao(PDO $pdo, string $tipo): array
{
    $tabela = ADM_FONTES_MODERACAO[$tipo]['tabela'];
    $linhas = $pdo->query("
        SELECT " . sqlFiltroModeracao('c.avaliacao_adm') . " AS situacao, COUNT(*) AS total
        FROM {$tabela} c " . sqlJoinsModeracao($tipo, 'c.id') . "
        GROUP BY situacao
    ")->fetchAll(PDO::FETCH_KEY_PAIR);

    $contagem = [];
    foreach (ADM_SITUACOES_POR_FILTRO as $filtro => $situacoes) {
        $contagem[$filtro] = 0;
        foreach ($situacoes as $s) {
            $contagem[$filtro] += (int) ($linhas[$s] ?? 0);
        }
    }
    return $contagem;
}

/**
 * Uma página de posts ou artigos de um filtro. O filtro é aplicado no banco, antes da paginação:
 * o que está fora dele nunca sai do servidor.
 *
 * @return array{itens: array, tem_mais: bool}
 */
function listarModeracao(PDO $pdo, string $tipo, string $filtro, int $pagina = 0): array
{
    $fonte = ADM_FONTES_MODERACAO[$tipo];
    $situacoes = ADM_SITUACOES_POR_FILTRO[$filtro];
    $marcadores = implode(',', array_fill(0, count($situacoes), '?'));
    $inicio = max(0, $pagina) * ADM_MODERACAO_POR_PAGINA;
    $limite = ADM_MODERACAO_POR_PAGINA + 1; // um a mais para saber se há próxima página

    $stmt = $pdo->prepare("
        SELECT c.id
        FROM {$fonte['tabela']} c " . sqlJoinsModeracao($tipo, 'c.id') . "
        WHERE " . sqlFiltroModeracao('c.avaliacao_adm') . " IN ({$marcadores})
        ORDER BY " . SQL_ORDEM_MODERACAO . ", {$fonte['ordem']}
        LIMIT {$inicio}, {$limite}
    ");
    $stmt->execute($situacoes);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    $temMais = count($ids) > ADM_MODERACAO_POR_PAGINA;
    $ids = array_slice($ids, 0, ADM_MODERACAO_POR_PAGINA);

    $porId = $tipo === 'post' ? buscarPostsParaPainel($pdo, $ids) : buscarArtigosParaPainel($pdo, $ids);
    $itens = [];
    foreach ($ids as $id) { // mantém a ordem da consulta acima
        if (isset($porId[$id])) {
            $itens[] = $porId[$id];
        }
    }
    return ['itens' => $itens, 'tem_mais' => $temMais];
}

/**
 * Normaliza os campos de moderação de uma linha: decodifica JSON, define a
 * chave de filtro do painel e as imagens sinalizadas pela IA.
 */
function prepararModeracaoLinha(array $linha, string $tipo): array
{
    $status = $linha['mod_status'] ?: (
        $linha['avaliacao_adm'] === 'Aprovado' ? 'APROVADO' : ($linha['avaliacao_adm'] === 'Reprovado' ? 'REPROVADO_ADM' : 'AGUARDANDO_IA')
    );
    // Mesma regra de sqlFiltroModeracao(): ao mudar uma, mude a outra
    $linha['mod_status'] = $status;
    $linha['ia_categorias'] = json_decode((string) ($linha['ia_categorias'] ?? ''), true) ?: [];
    $linha['ia_violacoes'] = json_decode((string) ($linha['ia_violacoes'] ?? ''), true) ?: [];

    $mapa = [
        'AGUARDANDO_IA' => 'aguardando',
        'REPROVADO_IA' => 'recusado_ia',
        'ERRO_ANALISE' => 'erro',
        'APROVADO' => 'aprovado',
        'REPROVADO_ADM' => 'recusado_adm',
    ];
    if ($status === 'PENDENTE') {
        $linha['mod_filtro'] = ($linha['ia_decisao'] ?? null) === 'FLAG_FOR_REVIEW' ? 'suspeito' : 'sem_violacao';
    } else {
        $linha['mod_filtro'] = $mapa[$status] ?? 'aguardando';
    }

    // Índices de imagens citadas nas violações (ex.: post.imagens[1])
    $linha['ia_imagens_sinalizadas'] = [];
    foreach ($linha['ia_violacoes'] as $v) {
        if (preg_match('/^' . $tipo . '\.imagens\[(\d+)\]$/', (string) ($v['reference'] ?? ''), $m)) {
            $linha['ia_imagens_sinalizadas'][(int) $m[1]] = true;
        }
    }
    return $linha;
}

/* =========================================================================
   POSTS DO FÓRUM
   ========================================================================= */

/** @param int[] $ids @return array<int, array> id => post */
function buscarPostsParaPainel(PDO $pdo, array $ids): array
{
    if (!$ids) {
        return [];
    }
    $marcadores = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("
        SELECT pf.id, pf.nome_usuario_post, pf.topic_post, pf.titulo_post, pf.desc_post,
               pf.created_at, pf.avaliacao_adm,
               u.nome, u.sobrenome, u.fotoPerfil,
               " . sqlColunasModeracao() . "
        FROM postagens_forum pf
        LEFT JOIN user u ON u.nomeDeUsuario = pf.nome_usuario_post
        " . sqlJoinsModeracao('post', 'pf.id') . "
        WHERE pf.id IN ({$marcadores})
    ");
    $stmt->execute($ids);

    $posts = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
        $idPost = (int) $linha['id'];
        if (!isset($posts[$idPost])) {
            $posts[$idPost] = prepararModeracaoLinha($linha, 'post');
        }
    }

    $imagens = buscarImagensDosPosts($pdo, array_keys($posts));
    foreach ($posts as $id => &$post) {
        $post['imagens'] = $imagens[$id] ?? [];
    }
    unset($post);

    return $posts;
}

/* =========================================================================
   ARTIGOS INTERATIVOS
   ========================================================================= */

/**
 * Artigos com resumo do quiz, autor e moderação — uma única consulta.
 * @param int[] $ids
 * @return array<int, array> id => artigo
 */
function buscarArtigosParaPainel(PDO $pdo, array $ids): array
{
    if (!$ids) {
        return [];
    }
    $marcadores = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("
        SELECT a.id, a.id_topic, a.titulo, a.conteudo, a.formato, a.avaliacao_adm, a.created_at,
               COALESCE(mid.total_imagens, 0) AS total_imagens, COALESCE(mid.total_videos, 0) AS total_videos,
               tc.nameTopic AS nome_topico,
               tc.imgCard   AS img_topico,
               au.nomeDeUsuario AS autor_usuario, au.fotoPerfil AS autor_foto,
               COALESCE(q.total_perguntas, 0) AS total_perguntas,
               COALESCE(q.xp_total, 0) AS xp_total,
               " . sqlColunasModeracao() . "
        FROM artigo a
        LEFT JOIN topiccards tc ON tc.id = a.id_topic
        " . SQL_JOIN_AUTOR_ARTIGO . "
        LEFT JOIN (
            SELECT id_artigo, COUNT(*) AS total_perguntas, SUM(xp_recompensa) AS xp_total
            FROM quiz_pergunta WHERE id_artigo IN ({$marcadores}) GROUP BY id_artigo
        ) q ON q.id_artigo = a.id
        LEFT JOIN (
            SELECT id_artigo, SUM(tipo = 'imagem') AS total_imagens, SUM(tipo = 'video') AS total_videos
            FROM artigo_midia WHERE id_artigo IN ({$marcadores}) GROUP BY id_artigo
        ) mid ON mid.id_artigo = a.id
        " . sqlJoinsModeracao('artigo', 'a.id') . "
        WHERE a.id IN ({$marcadores})
    ");
    $stmt->execute(array_merge($ids, $ids, $ids));

    $artigos = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $l) {
        // Prévia do card: sempre texto puro (o HTML do artigo nunca vai cru para o painel)
        $l['conteudo_texto'] = artigoTextoPlano((string) $l['conteudo'], (string) $l['formato']);
        $artigos[(int) $l['id']] = prepararModeracaoLinha($l, 'artigo');
    }
    return $artigos;
}

/**
 * Artigo completo com perguntas e alternativas/respostas (2 consultas).
 * Para lacunas, as respostas seguem a ordem de cadastro (quiz_resposta.id),
 * que é a ordem usada na correção.
 */
function buscarArtigoComQuiz(PDO $pdo, int $id): ?array
{
    $stmtArt = $pdo->prepare("
        SELECT a.id, a.titulo, a.conteudo, a.formato, a.avaliacao_adm, a.created_at,
               tc.nameTopic AS nome_topico, tc.imgCard AS img_topico,
               au.nomeDeUsuario AS autor_usuario,
               " . sqlColunasModeracao() . "
        FROM artigo a
        LEFT JOIN topiccards tc ON tc.id = a.id_topic
        " . SQL_JOIN_AUTOR_ARTIGO . "
        " . sqlJoinsModeracao('artigo', 'a.id') . "
        WHERE a.id = ?
    ");
    $stmtArt->execute([$id]);
    $artigo = $stmtArt->fetch(PDO::FETCH_ASSOC);
    if (!$artigo) {
        return null;
    }

    $stmtQuiz = $pdo->prepare("
        SELECT qp.id AS pergunta_id, qp.texto_pergunta, qp.tipo, qp.dificuldade, qp.xp_recompensa,
               qr.id AS resposta_id, qr.texto_alternativa, qr.resposta_lacuna, qr.is_correct
        FROM quiz_pergunta qp
        LEFT JOIN quiz_resposta qr ON qr.id_pergunta = qp.id
        WHERE qp.id_artigo = ?
        ORDER BY qp.id ASC, qr.id ASC
    ");
    $stmtQuiz->execute([$id]);

    $perguntas = [];
    foreach ($stmtQuiz->fetchAll(PDO::FETCH_ASSOC) as $linha) {
        $pid = (int) $linha['pergunta_id'];
        if (!isset($perguntas[$pid])) {
            $perguntas[$pid] = [
                'id' => $pid,
                'texto' => $linha['texto_pergunta'],
                'tipo' => $linha['tipo'],
                'dificuldade' => $linha['dificuldade'],
                'xp' => (int) $linha['xp_recompensa'],
                'alternativas' => [],
                'respostas_lacuna' => [],
            ];
        }
        if ($linha['resposta_id'] === null) {
            continue;
        }
        if ($linha['tipo'] === 'lacuna') {
            $perguntas[$pid]['respostas_lacuna'][] = $linha['resposta_lacuna'];
        } else {
            $perguntas[$pid]['alternativas'][] = [
                'texto' => $linha['texto_alternativa'],
                'correta' => (int) $linha['is_correct'] === 1,
            ];
        }
    }

    return [
        'id' => (int) $artigo['id'],
        'titulo' => $artigo['titulo'],
        'conteudo' => artigoTextoPlano((string) $artigo['conteudo'], (string) $artigo['formato']),
        // HTML reconstruído e sanitizado no servidor, com as imagens e vídeos do artigo
        'conteudo_html' => artigoHtmlExibicao((string) $artigo['conteudo'], (string) $artigo['formato'], artigoCarregarMidias($pdo, $id)),
        'status' => $artigo['avaliacao_adm'],
        'topico' => $artigo['nome_topico'],
        'imagem' => !empty($artigo['img_topico']) ? urlImagemAdm($artigo['img_topico']) : null,
        'autor' => $artigo['autor_usuario'],
        'data' => $artigo['created_at'],
        'perguntas' => array_values($perguntas),
        'moderacao' => resumoModeracaoParaJson(prepararModeracaoLinha($artigo, 'artigo')),
    ];
}

/**
 * Parecer da moderação no formato da resposta JSON do painel (somente o necessário;
 * os textos são exibidos com textContent no navegador).
 */
function resumoModeracaoParaJson(array $l): array
{
    $categorias = array_map(static fn($c) => ['codigo' => $c, 'rotulo' => moderacaoRotuloCategoria($c)], $l['ia_categorias']);
    $violacoes = array_map(static fn($v) => [
        'fonte' => $v['source'] ?? '',
        'referencia' => $v['reference'] ?? '',
        'categoria' => moderacaoRotuloCategoria($v['category'] ?? ''),
        'motivo' => $v['reason'] ?? '',
    ], $l['ia_violacoes']);

    return [
        'status' => $l['mod_status'],
        'status_rotulo' => moderacaoRotuloStatusAdm($l['mod_status']),
        'filtro' => $l['mod_filtro'],
        'ia' => $l['ia_resultado'] ? [
            'resultado' => $l['ia_resultado'],
            'decisao_modelo' => $l['ia_decisao_modelo'],
            'decisao' => $l['ia_decisao'],
            'confianca' => $l['ia_confianca'],
            'severidade' => $l['ia_severidade'],
            'categorias' => $categorias,
            'violacoes' => $violacoes,
            'resumo' => $l['ia_resumo'],
            'ajuste' => $l['ia_motivo_ajuste'],
            'modelo' => $l['ia_modelo'],
            'versao_prompt' => $l['ia_versao'],
            'data' => $l['ia_data'],
            'erro' => moderacaoMensagemErroAdm($l['ia_erro_codigo']),
        ] : null,
        'erro' => moderacaoMensagemErroAdm($l['mod_erro']),
        'adm' => $l['adm_decisao'] ? [
            'decisao' => $l['adm_decisao'],
            'justificativa' => $l['adm_justificativa'],
            'admin' => $l['adm_email'],
            'data' => $l['adm_data'],
            'reverteu_ia' => (bool) $l['adm_reverteu'],
        ] : null,
    ];
}
