<?php
require_once __DIR__ . '/../caminhos.php';
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: " . URL_BASE . "/index.php");
    exit;
}

require_once __DIR__ . '/../login/verify-user.php';
$userroles = verificarUsuario($_SESSION['user']);
if (!$userroles || $userroles['codTypeRoles'] == 0) {
    header("Location: " . URL_BASE . "/userScreen/home-user.php");
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../userScreen/user-functions.php';
require_once __DIR__ . '/adm-consultas.php';
require_once __DIR__ . '/adm-icones.php';
require_once __DIR__ . '/adm-moderacao-view.php';
require_once __DIR__ . '/../moderacao/config.php';
require_once __DIR__ . '/../moderacao/metricas.php';
require_once __DIR__ . '/../moderacao/prompt-sistema.php';
require_once __DIR__ . '/../conquistas/servico.php';

$pdo = getDB();

// 1. Dados do Administrador
$adminData = getUserData($pdo, $_SESSION['user']);
if (!$adminData) {
    $adminData = [
        'nome' => 'Admin',
        'sobrenome' => 'Geral',
        'nomeDeUsuario' => 'admin',
        'fotoPerfil' => '',
        'bannerPerfil' => ''
    ];
}

// 2. Contadores para KPIs
$totalDenunciasPendentes = (int)$pdo->query("SELECT COUNT(*) FROM denuncias WHERE status = 'Em Analise'")->fetchColumn();
$totalBanimentosAtivos = (int)$pdo->query("SELECT COUNT(*) FROM banimentos WHERE ativo = 1 AND (tipo_banimento = 'permanente' OR data_fim > NOW())")->fetchColumn();
$totalPostsPendentes = (int)$pdo->query("SELECT COUNT(*) FROM postagens_forum WHERE avaliacao_adm = 'Em Analise'")->fetchColumn();
$totalArtigosPendentes = (int)$pdo->query("SELECT COUNT(*) FROM artigo WHERE avaliacao_adm = 'Em Analise'")->fetchColumn();
$totalTopicos = (int)$pdo->query("SELECT COUNT(*) FROM topiccards")->fetchColumn();
// Conquistas ativas (badge da aba); falha aqui não derruba o painel (ex.: migração ainda não aplicada)
try {
    $totalConquistasAtivas = (new RepositorioConquistas($pdo))->contarAtivas();
} catch (Throwable $e) {
    error_log('[home-adm] conquistas: ' . $e->getMessage());
    $totalConquistasAtivas = 0;
}

// 3. Listagens (consultas em lote, sem N+1 — ver adm-consultas.php)
$denuncias = listarDenunciasParaPainel($pdo);
$posts = listarPostsParaPainel($pdo);
$artigos = listarArtigosParaPainel($pdo);

// Pré-moderação por IA: métricas (30 dias) e situação da configuração (sem expor a chave)
$metricasIa = metricasModeracao($pdo, 30);
$cfgIa = moderacaoConfig();
$iaSdkInstalado = is_file(__DIR__ . '/../vendor/autoload.php');
$iaChaveConfigurada = !empty($cfgIa['api_key']);
$totalRevisaoIa = ($metricasIa['fila']['REPROVADO_IA'] ?? 0) + ($metricasIa['fila']['ERRO_ANALISE'] ?? 0);

// 4. Listagem de Banimentos
$stmtBan = $pdo->prepare("
    SELECT b.*, u.nome, u.sobrenome, u.nomeDeUsuario, u.fotoPerfil,
           CASE
               WHEN b.ativo = 0 THEN 'Revogado'
               WHEN b.tipo_banimento = 'temporario' AND b.data_fim <= NOW() THEN 'Expirado'
               ELSE 'Ativo'
           END AS status_calculado
    FROM banimentos b
    LEFT JOIN user u ON u.email = b.email
    ORDER BY b.data_inicio DESC
");
$stmtBan->execute();
$banimentos = $stmtBan->fetchAll(PDO::FETCH_ASSOC);

// 5. Listagem de Tópicos
$stmtTop = $pdo->prepare("SELECT * FROM topiccards ORDER BY id DESC");
$stmtTop->execute();
$topicos = $stmtTop->fetchAll(PDO::FETCH_ASSOC);

/* ---------------------------------------------------------------------
   Helpers de apresentação (somente formatação, sem regra de negócio)
--------------------------------------------------------------------- */
function admEsc($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function admData(?string $data, string $formato = 'd/m/Y \à\s H:i'): ?string
{
    if (empty($data) || strpos($data, '0000-00-00') === 0) {
        return null;
    }
    $ts = strtotime($data);
    return $ts ? date($formato, $ts) : null;
}

function admClasseStatus(string $status): string
{
    if ($status === 'Aprovado') return 'status-aprovado';
    if ($status === 'Reprovado') return 'status-reprovado';
    return 'status-analise';
}

function admRotuloStatus(string $status, string $contexto = 'conteudo'): string
{
    if ($contexto === 'denuncia') {
        $mapa = ['Em Analise' => 'Em Análise', 'Aprovado' => 'Resolvida', 'Reprovado' => 'Recusada'];
    } else {
        $mapa = ['Em Analise' => 'Em Análise', 'Aprovado' => 'Aprovado', 'Reprovado' => 'Reprovado'];
    }
    return $mapa[$status] ?? 'Em Análise';
}

/**
 * Miniaturas das imagens de um post (máx. $max visíveis + contador).
 * $sinalizadas: índices das imagens apontadas pela IA (destacadas).
 */
function admGaleria(array $imagens, int $max = 3, array $sinalizadas = []): string
{
    if (empty($imagens)) {
        return '';
    }
    $total = count($imagens);
    $html = '<div class="adm-galeria" data-qtd="' . min($total, $max) . '">';
    foreach (array_slice($imagens, 0, $max) as $i => $img) {
        $restantes = ($i === $max - 1 && $total > $max) ? $total - $max : 0;
        $marcada = isset($sinalizadas[$i]);
        $html .= '<figure class="adm-galeria-item' . ($marcada ? ' is-sinalizada' : '') . '"' . ($marcada ? ' title="Imagem sinalizada pela IA"' : '') . '>'
            . '<img src="' . admEsc(urlImagemAdm($img)) . '" alt="Imagem anexada ' . ($i + 1) . '" loading="lazy" />'
            . ($marcada ? '<span class="adm-galeria-flag">' . admIcone('alerta') . ' IA</span>' : '')
            . ($restantes > 0 ? '<span class="adm-galeria-mais">+' . $restantes . '</span>' : '')
            . '</figure>';
    }
    return $html . '</div>';
}
?>
<!DOCTYPE html>
<html lang="pt-br">

<head>
    <?= tagUrlBase() ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel Administrativo - Espaço em Foco</title>
    <link rel="stylesheet" href="<?= URL_BASE ?>/style.css" />
    <link rel="stylesheet" href="<?= URL_BASE ?>/admScreen/styleadm.css" />
    <script src="<?= URL_BASE ?>/scripts/home-adm.js" defer></script>
    <script src="<?= URL_BASE ?>/scripts/conquistas-admin.js" defer></script>
</head>

<body>
    <?= renderizarSpriteIconesAdm() ?>

    <header id="main-header">
        <?php
        // Header enxuto: apenas logo + botão de administrador (ver navBar.php)
        $navBarContexto = 'admin';
        include __DIR__ . "/../navBar.php";
        ?>
    </header>

    <main class="home-user-main adm-container">
        <!-- =========================================
             HERO / CABEÇALHO DO ADMINISTRADOR
        ========================================= -->
        <section class="profile-dashboard adm-dashboard-hero">
            <div class="user-info adm-user-info">
                <div class="user-banner">
                    <img src="<?= admEsc(urlImagemAdm($adminData['bannerPerfil'] ?? '', 'userScreen/banner-exemplo.jpg')) ?>" alt="Banner do Painel ADM" class="banner-img" />
                </div>

                <div class="user-profile adm-profile-row">
                    <div class="profile-avatar">
                        <img src="<?= admEsc(urlImagemAdm($adminData['fotoPerfil'] ?? '')) ?>" alt="Avatar Admin" class="avatar-img" />
                    </div>
                    <div class="profile-details">
                        <h1 class="user-name"><?= admEsc($adminData['nome'] . " " . $adminData['sobrenome']) ?></h1>
                        <span class="user-handle">@<?= admEsc($adminData['nomeDeUsuario']) ?></span>
                        <div class="adm-badge-wrap">
                            <span class="adm-shield-badge"><?= admIcone('escudo') ?> Painel Administrativo</span>
                        </div>
                    </div>
                    <div class="adm-quick-actions">
                        <button type="button" class="btn-adm-primary" id="btn-abrir-banimento-manual">
                            <?= admIcone('proibido') ?> Banimento Manual
                        </button>
                        <button type="button" class="btn-adm-outline" id="btn-abrir-novo-topico">
                            <?= admIcone('planeta') ?> Novo Tópico
                        </button>
                        <a href="<?= URL_BASE ?>/userScreen/home-user.php" class="btn-adm-ghost" title="Navegar pela área comum mantendo as permissões de administrador">
                            <?= admIcone('olho') ?> Ver como Usuário
                        </a>
                    </div>
                </div>

                <div class="adm-header-stats">
                    <div class="adm-header-stat-item">
                        <span class="adm-stat-kpi-val"><?= $totalDenunciasPendentes ?></span>
                        <span class="adm-stat-kpi-lbl">Denúncias Pendentes</span>
                    </div>
                    <div class="adm-header-stat-item">
                        <span class="adm-stat-kpi-val"><?= $totalBanimentosAtivos ?></span>
                        <span class="adm-stat-kpi-lbl">Banimentos Ativos</span>
                    </div>
                    <div class="adm-header-stat-item">
                        <span class="adm-stat-kpi-val"><?= $totalPostsPendentes + $totalArtigosPendentes ?></span>
                        <span class="adm-stat-kpi-lbl">Conteúdos Pendentes</span>
                    </div>
                </div>
            </div>

            <!-- CARDS DE ESTATÍSTICA (KPI GRID) -->
            <div class="user-extra-stats adm-extra-stats">
                <div class="extra-stats-grid adm-kpi-grid">
                    <div class="extra-card adm-kpi-card <?= $totalDenunciasPendentes > 0 ? 'kpi-alerta' : '' ?>" data-tab-target="tab-denuncias">
                        <span class="adm-kpi-icon"><?= admIcone('bandeira') ?></span>
                        <span class="extra-title">Denúncias</span>
                        <span class="extra-value"><?= $totalDenunciasPendentes ?></span>
                        <span class="adm-kpi-sub">pendentes</span>
                    </div>

                    <div class="extra-card adm-kpi-card" data-tab-target="tab-banimentos">
                        <span class="adm-kpi-icon"><?= admIcone('proibido') ?></span>
                        <span class="extra-title">Banimentos</span>
                        <span class="extra-value"><?= $totalBanimentosAtivos ?></span>
                        <span class="adm-kpi-sub">ativos</span>
                    </div>

                    <div class="extra-card adm-kpi-card <?= $totalPostsPendentes > 0 ? 'kpi-alerta' : '' ?>" data-tab-target="tab-posts">
                        <span class="adm-kpi-icon"><?= admIcone('documento') ?></span>
                        <span class="extra-title">Posts Fórum</span>
                        <span class="extra-value"><?= $totalPostsPendentes ?></span>
                        <span class="adm-kpi-sub">em análise</span>
                    </div>

                    <div class="extra-card adm-kpi-card <?= $totalArtigosPendentes > 0 ? 'kpi-alerta' : '' ?>" data-tab-target="tab-artigos">
                        <span class="adm-kpi-icon"><?= admIcone('livro') ?></span>
                        <span class="extra-title">Artigos</span>
                        <span class="extra-value"><?= $totalArtigosPendentes ?></span>
                        <span class="adm-kpi-sub">em análise</span>
                    </div>

                    <div class="extra-card adm-kpi-card" data-tab-target="tab-topicos">
                        <span class="adm-kpi-icon"><?= admIcone('planeta') ?></span>
                        <span class="extra-title">Tópicos</span>
                        <span class="extra-value"><?= $totalTopicos ?></span>
                        <span class="adm-kpi-sub">cadastrados</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- =========================================
             BARRA DE NAVEGAÇÃO DE ABAS ADMINISTRATIVAS
        ========================================= -->
        <nav class="adm-tabs-nav">
            <button class="adm-tab-btn active" data-tab="tab-denuncias">
                <?= admIcone('bandeira') ?> Denúncias
                <?php if ($totalDenunciasPendentes > 0): ?>
                    <span class="tab-badge"><?= $totalDenunciasPendentes ?></span>
                <?php endif; ?>
            </button>
            <button class="adm-tab-btn" data-tab="tab-banimentos">
                <?= admIcone('proibido') ?> Banimentos
                <span class="tab-badge tab-badge-neutral"><?= count($banimentos) ?></span>
            </button>
            <button class="adm-tab-btn" data-tab="tab-posts">
                <?= admIcone('documento') ?> Solicitações de Posts
                <?php if ($totalPostsPendentes > 0): ?>
                    <span class="tab-badge"><?= $totalPostsPendentes ?></span>
                <?php endif; ?>
            </button>
            <button class="adm-tab-btn" data-tab="tab-artigos">
                <?= admIcone('livro') ?> Solicitações de Artigos
                <?php if ($totalArtigosPendentes > 0): ?>
                    <span class="tab-badge"><?= $totalArtigosPendentes ?></span>
                <?php endif; ?>
            </button>
            <button class="adm-tab-btn" data-tab="tab-ia">
                <?= admIcone('ia') ?> Moderação IA
                <?php if ($totalRevisaoIa > 0): ?>
                    <span class="tab-badge" title="Recusados pela IA ou com falha na análise"><?= $totalRevisaoIa ?></span>
                <?php endif; ?>
            </button>
            <button class="adm-tab-btn" data-tab="tab-topicos">
                <?= admIcone('planeta') ?> Gerenciar Tópicos
                <span class="tab-badge tab-badge-neutral"><?= $totalTopicos ?></span>
            </button>
            <button class="adm-tab-btn" data-tab="tab-conquistas">
                <?= admIcone('trofeu') ?> Conquistas
                <span class="tab-badge tab-badge-neutral" title="Conquistas ativas"><?= (int) $totalConquistasAtivas ?></span>
            </button>
        </nav>

        <!-- =======================================================
             ABA 1: DENÚNCIAS
        ======================================================= -->
        <section id="tab-denuncias" class="adm-tab-content active">
            <div class="adm-section-header">
                <div>
                    <h2 class="adm-section-title">Gerenciamento de Denúncias</h2>
                    <p class="adm-section-subtitle">Analise infrações reportadas pela comunidade e aplique avisos ou banimentos.</p>
                </div>
                <div class="adm-filter-pills" data-filter-group="denuncias">
                    <button class="filter-pill active" data-filter="all">Todas (<?= count($denuncias) ?>)</button>
                    <button class="filter-pill" data-filter="Em Analise">Em Análise (<?= $totalDenunciasPendentes ?>)</button>
                    <button class="filter-pill" data-filter="Aprovado">Resolvidas</button>
                    <button class="filter-pill" data-filter="Reprovado">Recusadas</button>
                </div>
            </div>

            <?php if (empty($denuncias)): ?>
                <div class="adm-empty-state glass-card">
                    <span class="empty-icon"><?= admIcone('brilho') ?></span>
                    <h3>Nenhuma denúncia registrada</h3>
                    <p>A comunidade está em perfeita harmonia cósmica.</p>
                </div>
            <?php else: ?>
                <div class="adm-cards-grid">
                    <?php foreach ($denuncias as $den): ?>
                        <?php
                            $isPostDen = ($den['tipo_alvo'] === 'post');
                            $situacao = $den['situacao_publicacao'];
                            $dataDen = admData($den['data_denuncia']);
                        ?>
                        <article class="adm-item-card glass-card" data-status="<?= admEsc($den['status']) ?>">
                            <div class="adm-card-header">
                                <div class="adm-card-header-left">
                                    <span class="adm-card-id">#<?= (int) $den['id'] ?></span>
                                    <span class="adm-alvo-tag">
                                        <?= admIcone($isPostDen ? 'documento' : 'usuario') ?>
                                        <?= $isPostDen ? 'Post' : 'Perfil' ?>
                                    </span>
                                </div>
                                <span class="adm-status-badge <?= admClasseStatus($den['status']) ?>">
                                    <?= admRotuloStatus($den['status'], 'denuncia') ?>
                                </span>
                            </div>

                            <div class="adm-card-body">
                                <div class="adm-den-pessoas">
                                    <div class="adm-pessoa">
                                        <img src="<?= admEsc(urlImagemAdm($den['foto_alvo'])) ?>" alt="" class="adm-mini-avatar" loading="lazy" />
                                        <div class="adm-pessoa-info">
                                            <span class="adm-info-label"><?= $isPostDen ? 'Autor do conteúdo' : 'Usuário denunciado' ?></span>
                                            <strong class="adm-info-user">@<?= admEsc($den['nome_usuario_alvo']) ?></strong>
                                        </div>
                                    </div>
                                    <div class="adm-pessoa">
                                        <img src="<?= admEsc(urlImagemAdm($den['foto_denunciante'])) ?>" alt="" class="adm-mini-avatar adm-mini-avatar-neutro" loading="lazy" />
                                        <div class="adm-pessoa-info">
                                            <span class="adm-info-label">Denunciante</span>
                                            <span class="adm-pessoa-nome">@<?= admEsc($den['nome_usuario_denunciante']) ?></span>
                                        </div>
                                    </div>
                                </div>

                                <div class="adm-info-row">
                                    <span class="adm-info-label">Motivo:</span>
                                    <span class="adm-cat-tag"><?= admEsc($den['categoria_denuncia'] ?: 'Geral') ?></span>
                                </div>

                                <div class="adm-reason-box">
                                    <span class="adm-info-label">Descrição complementar</span>
                                    <p class="adm-texto-quebravel adm-clamp adm-clamp-3"><?= nl2br(admEsc($den['motivo'])) ?></p>
                                </div>

                                <span class="adm-meta-line">
                                    <?= admIcone('calendario') ?>
                                    <?= $dataDen ? 'Denunciada em ' . $dataDen : 'Data da denúncia não registrada' ?>
                                </span>

                                <?php if ($isPostDen): ?>
                                    <div class="adm-conteudo-denunciado">
                                        <span class="adm-info-label">Conteúdo denunciado</span>
                                        <?php if (!empty($den['post_encontrado'])): ?>
                                            <h4 class="adm-conteudo-titulo adm-texto-quebravel"><?= admEsc($den['post_titulo']) ?></h4>
                                            <div class="adm-rich-box"><div class="adm-rich-content adm-clamp adm-clamp-4"><?= sanitizarHtmlPost($den['post_conteudo']) ?></div></div>
                                            <?= admGaleria($den['post_imagens']) ?>
                                        <?php endif; ?>
                                        <?php if ($situacao !== SITUACAO_PUB_DISPONIVEL): ?>
                                            <div class="adm-aviso-indisponivel">
                                                <?= admIcone('alerta') ?>
                                                <span><?= admEsc(mensagemSituacaoPublicacao($situacao)) ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($den['resolucao_acao'])): ?>
                                    <div class="adm-resolution-box">
                                        <span class="adm-info-label">Resolução: <strong><?= admEsc($den['resolucao_acao']) ?></strong></span>
                                        <?php if (!empty($den['resolucao_obs'])): ?>
                                            <p class="adm-res-obs adm-texto-quebravel">"<?= admEsc($den['resolucao_obs']) ?>"</p>
                                        <?php endif; ?>
                                        <?php if (admData($den['data_resolucao'])): ?>
                                            <span class="adm-res-date">Em <?= admData($den['data_resolucao']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="adm-card-footer">
                                <?php if ($den['status'] === 'Em Analise'): ?>
                                    <button class="btn-adm-action btn-analisar-denuncia" data-id="<?= (int) $den['id'] ?>">
                                        <?= admIcone('lupa') ?> Analisar / Resolver
                                    </button>
                                <?php else: ?>
                                    <button class="btn-adm-ghost btn-ver-detalhes-denuncia" data-id="<?= (int) $den['id'] ?>">
                                        <?= admIcone('lista') ?> Ver Detalhes
                                    </button>
                                <?php endif; ?>

                                <?php if ($isPostDen && $situacao === SITUACAO_PUB_DISPONIVEL): ?>
                                    <a class="btn-adm-outline" href="<?= URL_BASE ?>/userScreen/post.php?id=<?= (int) $den['id_post'] ?>" target="_blank" rel="noopener">
                                        <?= admIcone('externo') ?> Visualizar publicação
                                    </a>
                                <?php elseif ($isPostDen): ?>
                                    <span class="btn-adm-ghost is-disabled" aria-disabled="true" title="<?= admEsc(mensagemSituacaoPublicacao($situacao)) ?>">
                                        <?= admIcone('externo') ?> Publicação indisponível
                                    </span>
                                <?php else: ?>
                                    <a class="btn-adm-outline" href="<?= URL_BASE ?>/userScreen/profile.php?user=<?= rawurlencode($den['nome_usuario_alvo']) ?>" target="_blank" rel="noopener">
                                        <?= admIcone('usuario') ?> Visualizar perfil
                                    </a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- =======================================================
             ABA 2: BANIMENTOS
        ======================================================= -->
        <section id="tab-banimentos" class="adm-tab-content">
            <div class="adm-section-header">
                <div>
                    <h2 class="adm-section-title">Usuários Banidos</h2>
                    <p class="adm-section-subtitle">Histórico e gestão em tempo real de banimentos temporários e permanentes.</p>
                </div>
                <div class="adm-header-actions-group">
                    <button type="button" class="btn-adm-primary" id="btn-novo-banimento-tab">
                        <?= admIcone('mais') ?> Aplicar Banimento Manual
                    </button>
                    <div class="adm-filter-pills" data-filter-group="banimentos">
                        <button class="filter-pill active" data-filter="all">Todos (<?= count($banimentos) ?>)</button>
                        <button class="filter-pill" data-filter="Ativo">Ativos (<?= $totalBanimentosAtivos ?>)</button>
                        <button class="filter-pill" data-filter="Expirado">Expirados</button>
                        <button class="filter-pill" data-filter="Revogado">Revogados</button>
                    </div>
                </div>
            </div>

            <?php if (empty($banimentos)): ?>
                <div class="adm-empty-state glass-card">
                    <span class="empty-icon"><?= admIcone('concluido') ?></span>
                    <h3>Nenhum banimento registrado</h3>
                    <p>Nenhum usuário foi banido até o momento.</p>
                </div>
            <?php else: ?>
                <div class="adm-cards-grid">
                    <?php foreach ($banimentos as $ban): ?>
                        <?php
                            $statusCalc = $ban['status_calculado'];
                            $statusClass = 'status-ban-ativo';
                            if ($statusCalc === 'Expirado') $statusClass = 'status-ban-expirado';
                            if ($statusCalc === 'Revogado') $statusClass = 'status-ban-revogado';

                            $isPerm = ($ban['tipo_banimento'] === 'permanente');
                        ?>
                        <article class="adm-item-card glass-card" data-status="<?= admEsc($statusCalc) ?>">
                            <div class="adm-card-header">
                                <div class="adm-ban-user-header">
                                    <img src="<?= admEsc(urlImagemAdm($ban['fotoPerfil'])) ?>" alt="" class="adm-mini-avatar" loading="lazy" />
                                    <div class="adm-pessoa-info">
                                        <strong class="adm-info-user">@<?= admEsc($ban['nomeDeUsuario'] ?? 'desconhecido') ?></strong>
                                        <span class="adm-user-email"><?= admEsc($ban['email']) ?></span>
                                    </div>
                                </div>
                                <span class="adm-status-badge <?= $statusClass ?>">
                                    <?= admEsc($statusCalc) ?>
                                </span>
                            </div>

                            <div class="adm-card-body">
                                <div class="adm-info-row">
                                    <span class="adm-info-label">Tipo de Banimento:</span>
                                    <span class="adm-ban-tipo-badge <?= $isPerm ? 'tipo-permanente' : 'tipo-temporario' ?>">
                                        <?= admIcone($isPerm ? 'proibido' : 'relogio') ?>
                                        <?= $isPerm ? 'Permanente' : 'Temporário' ?>
                                    </span>
                                </div>
                                <div class="adm-info-row">
                                    <span class="adm-info-label">Data de Início:</span>
                                    <span><?= admData($ban['data_inicio']) ?? '—' ?></span>
                                </div>
                                <div class="adm-info-row">
                                    <span class="adm-info-label">Data de Término:</span>
                                    <strong>
                                        <?= (!$isPerm && admData($ban['data_fim'])) ? admData($ban['data_fim']) : '— Permanente —' ?>
                                    </strong>
                                </div>
                                <div class="adm-reason-box">
                                    <span class="adm-info-label">Motivo Registrado:</span>
                                    <p class="adm-texto-quebravel"><?= admEsc($ban['motivo'] ?: 'Nenhum motivo detalhado informado.') ?></p>
                                </div>
                                <div class="adm-info-meta">
                                    <span>Admin: <strong><?= admEsc($ban['admin_responsavel'] ?: 'Sistema') ?></strong></span>
                                    <?php if (!empty($ban['id_denuncia'])): ?>
                                        <span>• Via Denúncia #<?= (int) $ban['id_denuncia'] ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="adm-card-footer">
                                <?php if ($statusCalc === 'Ativo'): ?>
                                    <button class="btn-adm-danger btn-revogar-banimento" data-id="<?= (int) $ban['id'] ?>" data-user="@<?= admEsc($ban['nomeDeUsuario'] ?? $ban['email']) ?>">
                                        <?= admIcone('cadeado') ?> Revogar Banimento (Desbanir)
                                    </button>
                                <?php else: ?>
                                    <span class="adm-footer-note">Acesso liberado ao usuário</span>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- =======================================================
             ABA 3: SOLICITAÇÕES DE POSTS
        ======================================================= -->
        <section id="tab-posts" class="adm-tab-content">
            <div class="adm-section-header">
                <div>
                    <h2 class="adm-section-title">Moderação de Posts do Fórum</h2>
                    <p class="adm-section-subtitle">A IA faz a pré-moderação; nenhum post é publicado sem a aprovação de um administrador.</p>
                </div>
                <?= admPillsModeracao('posts', $posts) ?>
            </div>

            <?php if (empty($posts)): ?>
                <div class="adm-empty-state glass-card">
                    <span class="empty-icon"><?= admIcone('documento') ?></span>
                    <h3>Nenhum post no fórum</h3>
                    <p>Nenhuma solicitação de publicação de post encontrada.</p>
                </div>
            <?php else: ?>
                <div class="adm-cards-grid">
                    <?php foreach ($posts as $post): ?>
                        <?php
                            $nomeAutor = trim(($post['nome'] ?? '') . ' ' . ($post['sobrenome'] ?? ''));
                            $imagensUrl = array_map('urlImagemAdm', $post['imagens']);
                            $dataPost = admData($post['created_at']);
                        ?>
                        <article class="adm-item-card glass-card adm-post-card"
                            data-status="<?= admEsc($post['mod_filtro']) ?>"<?= admModeracaoVisivelEmTodos($post) ? '' : ' hidden' ?>
                            data-id="<?= (int) $post['id'] ?>"
                            data-titulo="<?= admEsc($post['titulo_post']) ?>"
                            data-autor="<?= admEsc($post['nome_usuario_post']) ?>"
                            data-topico="<?= admEsc($post['topic_post']) ?>"
                            data-data="<?= admEsc($dataPost ?? '') ?>"
                            data-status-label="<?= admEsc(ADM_FILTROS_MODERACAO[$post['mod_filtro']] ?? '') ?>"
                            data-publicado="<?= $post['mod_status'] === 'APROVADO' ? '1' : '0' ?>"
                            data-imagens="<?= admEsc(json_encode($imagensUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>">
                            <div class="adm-card-header">
                                <div class="adm-ban-user-header">
                                    <img src="<?= admEsc(urlImagemAdm($post['fotoPerfil'])) ?>" alt="" class="adm-mini-avatar" loading="lazy" />
                                    <div class="adm-pessoa-info">
                                        <strong class="adm-info-user">@<?= admEsc($post['nome_usuario_post']) ?></strong>
                                        <?php if ($nomeAutor !== ''): ?>
                                            <span class="adm-user-email"><?= admEsc($nomeAutor) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?= admBadgeModeracao($post) ?>
                            </div>

                            <div class="adm-card-body">
                                <div class="adm-meta-row">
                                    <span class="adm-post-topic-tag"><?= admIcone('planeta') ?> <?= admEsc($post['topic_post']) ?></span>
                                    <span class="adm-meta-line"><?= admIcone('calendario') ?> <?= $dataPost ?? 'Data não registrada' ?></span>
                                </div>
                                <h3 class="adm-post-title adm-texto-quebravel"><?= admEsc($post['titulo_post']) ?></h3>
                                <div class="adm-rich-box"><div class="adm-rich-content adm-clamp adm-clamp-5 js-conteudo-post"><?= sanitizarHtmlPost($post['desc_post']) ?></div></div>
                                <?php if (!empty($post['imagens'])): ?>
                                    <?= admGaleria($post['imagens'], 3, $post['ia_imagens_sinalizadas']) ?>
                                <?php else: ?>
                                    <span class="adm-meta-line adm-meta-suave"><?= admIcone('imagem') ?> Sem imagens anexadas</span>
                                <?php endif; ?>
                                <div class="js-bloco-moderacao"><?= admBlocoModeracao($post) ?></div>
                            </div>

                            <div class="adm-card-footer">
                                <button class="btn-adm-ghost btn-ver-conteudo-post" data-id="<?= (int) $post['id'] ?>">
                                    <?= admIcone('olho') ?> Ver Completo
                                </button>
                                <?php if ($post['mod_status'] === 'APROVADO'): ?>
                                    <a class="btn-adm-outline" href="<?= URL_BASE ?>/userScreen/post.php?id=<?= (int) $post['id'] ?>" target="_blank" rel="noopener">
                                        <?= admIcone('externo') ?> Abrir publicação
                                    </a>
                                <?php endif; ?>
                                <?= admAcoesModeracao($post, 'post', (int) $post['id'], $post['titulo_post']) ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- =======================================================
             ABA 4: SOLICITAÇÕES DE ARTIGOS
        ======================================================= -->
        <section id="tab-artigos" class="adm-tab-content">
            <div class="adm-section-header">
                <div>
                    <h2 class="adm-section-title">Moderação de Artigos Interativos</h2>
                    <p class="adm-section-subtitle">A IA analisa título, conteúdo e quiz; nenhum artigo é publicado sem a aprovação de um administrador.</p>
                </div>
                <?= admPillsModeracao('artigos', $artigos) ?>
            </div>

            <?php if (empty($artigos)): ?>
                <div class="adm-empty-state glass-card">
                    <span class="empty-icon"><?= admIcone('livro') ?></span>
                    <h3>Nenhum artigo encontrado</h3>
                    <p>Não há solicitações de artigos no momento.</p>
                </div>
            <?php else: ?>
                <div class="adm-cards-grid">
                    <?php foreach ($artigos as $art): ?>
                        <?php
                            $nomeTopico = $art['nome_topico'] ?: 'Tópico #' . (int) $art['id_topic'];
                            $totalPerguntas = (int) $art['total_perguntas'];
                        ?>
                        <article class="adm-item-card glass-card adm-art-card" data-status="<?= admEsc($art['mod_filtro']) ?>"<?= admModeracaoVisivelEmTodos($art) ? '' : ' hidden' ?>>
                            <?php if (!empty($art['img_topico'])): ?>
                                <div class="adm-art-capa" style="background-image: url('<?= admEsc(urlImagemAdm($art['img_topico'])) ?>');" role="img" aria-label="Imagem do tópico <?= admEsc($nomeTopico) ?>"></div>
                            <?php endif; ?>

                            <div class="adm-card-header">
                                <span class="adm-post-topic-tag"><?= admIcone('livro') ?> <?= admEsc($nomeTopico) ?></span>
                                <?= admBadgeModeracao($art) ?>
                            </div>

                            <div class="adm-card-body">
                                <div class="adm-meta-row">
                                    <span class="adm-meta-line"><?= admIcone('usuario') ?> <?= !empty($art['autor_usuario']) ? '@' . admEsc($art['autor_usuario']) : 'Autor não registrado' ?></span>
                                    <span class="adm-meta-line"><?= admIcone('calendario') ?> <?= admData($art['created_at']) ?? 'Data não registrada' ?></span>
                                </div>
                                <h3 class="adm-post-title adm-texto-quebravel"><?= admEsc($art['titulo']) ?></h3>
                                <div class="adm-post-preview"><p class="adm-texto-quebravel adm-clamp adm-clamp-4"><?= admEsc($art['conteudo_texto']) ?></p></div>
                                <div class="adm-chips">
                                    <span class="adm-chip"><?= admIcone('pergunta') ?> <?= $totalPerguntas ?> <?= $totalPerguntas === 1 ? 'pergunta' : 'perguntas' ?></span>
                                    <span class="adm-chip"><?= admIcone('estrela') ?> <?= (int) $art['xp_total'] ?> XP no quiz</span>
                                    <?php if ((int) $art['total_imagens'] > 0): ?>
                                        <span class="adm-chip"><?= admIcone('imagem') ?> <?= (int) $art['total_imagens'] ?> <?= (int) $art['total_imagens'] === 1 ? 'imagem' : 'imagens' ?></span>
                                    <?php endif; ?>
                                    <?php if ((int) $art['total_videos'] > 0): ?>
                                        <span class="adm-chip adm-chip-video"><?= admIcone('video') ?> <?= (int) $art['total_videos'] ?> <?= (int) $art['total_videos'] === 1 ? 'vídeo' : 'vídeos' ?> (assista antes de aprovar)</span>
                                    <?php endif; ?>
                                </div>
                                <?= admBlocoModeracao($art) ?>
                            </div>

                            <div class="adm-card-footer">
                                <button class="btn-adm-ghost btn-ver-conteudo-artigo" data-id="<?= (int) $art['id'] ?>">
                                    <?= admIcone('olho') ?> Ver Detalhes
                                </button>
                                <?= admAcoesModeracao($art, 'artigo', (int) $art['id'], $art['titulo']) ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- =======================================================
             ABA: MODERAÇÃO POR IA (qualidade e configuração)
        ======================================================= -->
        <?php
            $ma = $metricasIa['analises'];
            $md = $metricasIa['decisoes'];
            $fmtPct = static fn($v) => $v === null ? '—' : number_format((float) $v, 1, ',', '.') . '%';
        ?>
        <section id="tab-ia" class="adm-tab-content">
            <div class="adm-section-header">
                <div>
                    <h2 class="adm-section-title">Pré-moderação por IA</h2>
                    <p class="adm-section-subtitle">Últimos <?= (int) $metricasIa['periodo_dias'] ?> dias. A IA só recusa violações claras; todo o resto aguarda um administrador.</p>
                </div>
            </div>

            <div class="adm-ia-config <?= ($iaSdkInstalado && $iaChaveConfigurada && $cfgIa['habilitada']) ? 'is-ok' : 'is-alerta' ?>">
                <?= admIcone(($iaSdkInstalado && $iaChaveConfigurada && $cfgIa['habilitada']) ? 'concluido' : 'alerta') ?>
                <div>
                    <strong>
                        <?php if (!$cfgIa['habilitada']): ?>Análise automática desativada — todo conteúdo aguarda revisão humana.
                        <?php elseif (!$iaSdkInstalado): ?>Dependências da IA não instaladas no servidor (pasta <code>vendor/</code>) — execute <code>composer install</code>. Conteúdos aguardam revisão humana.
                        <?php elseif (!$iaChaveConfigurada): ?>Chave da API não configurada (<?= admEsc(MODERACAO_PROVEDORES[$cfgIa['provedor']]['env_chave']) ?> ou ia_config.php). Conteúdos aguardam revisão humana.
                        <?php else: ?>Pré-moderação ativa.<?php endif; ?>
                    </strong>
                    <span>Provedor: <?= admEsc(MODERACAO_PROVEDORES[$cfgIa['provedor']]['nome']) ?> · Modelo: <?= admEsc($cfgIa['modelo']) ?> · Limite diário: <?= (int) $cfgIa['limite_diario'] ?> análises</span>
                </div>
            </div>

            <div class="adm-ia-kpis">
                <div class="adm-ia-kpi"><span>Análises</span><strong><?= (int) $ma['total'] ?></strong><em><?= (int) $ma['concluidas'] ?> concluídas · <?= (int) $ma['erros'] ?> com erro</em></div>
                <div class="adm-ia-kpi"><span>Recusa automática</span><strong><?= $fmtPct($metricasIa['taxa_recusa_auto']) ?></strong><em><?= (int) $ma['recusas_auto'] ?> recusas · <?= (int) $ma['sinalizados'] ?> suspeitos</em></div>
                <div class="adm-ia-kpi"><span>Concordância IA × ADM</span><strong><?= $fmtPct($metricasIa['taxa_concordancia']) ?></strong><em><?= (int) $md['comparaveis'] ?> decisões comparáveis</em></div>
                <div class="adm-ia-kpi"><span>Falsos positivos</span><strong><?= (int) $md['falsos_positivos'] ?></strong><em>recusas da IA revertidas</em></div>
                <div class="adm-ia-kpi"><span>Violações não vistas</span><strong><?= (int) $md['violacoes_nao_identificadas'] ?></strong><em>"sem violação" recusados pela ADM</em></div>
            </div>

            <div class="adm-ia-paineis">
                <div class="adm-ia-painel glass-card">
                    <h3>Categorias com mais falsos positivos</h3>
                    <?php if (empty($metricasIa['categorias_falso_positivo'])): ?>
                        <p class="adm-meta-suave">Nenhuma reversão registrada no período.</p>
                    <?php else: ?>
                        <ul class="adm-ia-lista">
                            <?php foreach ($metricasIa['categorias_falso_positivo'] as $cat => $n): ?>
                                <li><span><?= admEsc(moderacaoRotuloCategoria($cat)) ?></span><strong><?= (int) $n ?></strong></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <div class="adm-ia-painel glass-card">
                    <h3>Por versão de prompt e modelo</h3>
                    <?php if (empty($metricasIa['por_versao'])): ?>
                        <p class="adm-meta-suave">Nenhuma análise no período.</p>
                    <?php else: ?>
                        <ul class="adm-ia-lista">
                            <?php foreach ($metricasIa['por_versao'] as $v): ?>
                                <li><span><?= admEsc($v['versao_prompt']) ?> · <?= admEsc($v['modelo']) ?></span><strong><?= (int) $v['analises'] ?> análises · <?= (int) $v['recusas'] ?> recusas · <?= (int) $v['erros'] ?> erros</strong></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <div class="adm-ia-painel glass-card">
                    <h3>Fila de moderação agora</h3>
                    <ul class="adm-ia-lista">
                        <?php foreach (MODERACAO_STATUS as $st => $rot): ?>
                            <li><span><?= admEsc($rot['adm']) ?></span><strong><?= (int) ($metricasIa['fila'][$st] ?? 0) ?></strong></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </section>

        <!-- =======================================================
             ABA 5: GERENCIAR TÓPICOS
        ======================================================= -->
        <section id="tab-topicos" class="adm-tab-content">
            <div class="adm-section-header">
                <div>
                    <h2 class="adm-section-title">Gerenciamento de Tópicos</h2>
                    <p class="adm-section-subtitle">Crie, edite e organize os cards temáticos de astronomia da plataforma.</p>
                </div>
                <div>
                    <button type="button" class="btn-adm-primary" id="btn-novo-topico-tab">
                        <?= admIcone('mais') ?> Adicionar Novo Tópico
                    </button>
                </div>
            </div>

            <?php if (empty($topicos)): ?>
                <div class="adm-empty-state glass-card">
                    <span class="empty-icon"><?= admIcone('planeta') ?></span>
                    <h3>Nenhum tópico cadastrado</h3>
                    <p>Cadastre tópicos para que os artigos possam ser organizados.</p>
                </div>
            <?php else: ?>
                <div class="adm-topics-grid">
                    <?php foreach ($topicos as $top): ?>
                        <div class="adm-topic-card glass-card">
                            <div class="adm-topic-img-wrap" style="background-image: url('<?= admEsc(urlImagemAdm($top['imgCard'])) ?>');">
                                <span class="adm-topic-cat-badge"><?= admEsc($top['tipoTopic']) ?></span>
                            </div>
                            <div class="adm-topic-body">
                                <h3 class="adm-texto-quebravel"><?= admEsc($top['nameTopic']) ?></h3>
                                <p class="adm-texto-quebravel"><?= admEsc($top['descTopic']) ?></p>
                            </div>
                            <div class="adm-topic-actions">
                                <a href="<?= URL_BASE ?>/admScreen/editaCard.php?id=<?= (int) $top['id'] ?>" class="btn-adm-outline">
                                    <?= admIcone('lapis') ?> Editar
                                </a>
                                <button class="btn-adm-danger btn-excluir-topico" data-id="<?= (int) $top['id'] ?>" data-nome="<?= admEsc($top['nameTopic']) ?>">
                                    <?= admIcone('lixeira') ?> Excluir
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- =======================================================
             ABA: CONQUISTAS (dados carregados por scripts/conquistas-admin.js)
        ======================================================= -->
        <section id="tab-conquistas" class="adm-tab-content">
            <div class="adm-section-header">
                <div>
                    <h2 class="adm-section-title">Conquistas</h2>
                    <p class="adm-section-subtitle">Crie e edite conquistas usando apenas as métricas do sistema. Nada é excluído: conquistas são desativadas e quem já desbloqueou mantém o registro.</p>
                </div>
                <div class="cq-adm-acoes">
                    <button type="button" class="btn-adm-outline" id="cq-adm-retroativo-todas" title="Concede a todos os usuários que já cumprem os requisitos">
                        <?= admIcone('recarregar') ?> Conceder retroativamente
                    </button>
                    <button type="button" class="btn-adm-primary" id="cq-adm-nova">
                        <?= admIcone('mais') ?> Nova conquista
                    </button>
                </div>
            </div>

            <div class="cq-adm-filtros glass-card">
                <label class="cq-adm-campo">
                    <span class="detail-label">Categoria</span>
                    <select id="cq-adm-filtro-categoria" class="adm-input"><option value="">Todas</option></select>
                </label>
                <label class="cq-adm-campo">
                    <span class="detail-label">Tipo de objetivo</span>
                    <select id="cq-adm-filtro-objetivo" class="adm-input"><option value="">Todos</option></select>
                </label>
                <label class="cq-adm-campo">
                    <span class="detail-label">Situação</span>
                    <select id="cq-adm-filtro-situacao" class="adm-input">
                        <option value="">Todas</option>
                        <option value="ativas">Ativas</option>
                        <option value="inativas">Inativas</option>
                    </select>
                </label>
                <label class="cq-adm-campo cq-adm-campo-busca">
                    <span class="detail-label">Buscar</span>
                    <input type="search" id="cq-adm-busca" class="adm-input" placeholder="Nome da conquista" maxlength="80" />
                </label>
            </div>

            <p id="cq-adm-mensagem" class="cq-adm-mensagem" role="status" hidden></p>
            <div id="cq-adm-lista" class="cq-adm-grade" aria-live="polite">
                <p class="adm-meta-suave">Carregando conquistas...</p>
            </div>
        </section>
    </main>

    <!-- =======================================================
         MODAL 1: ANÁLISE DE DENÚNCIA
    ======================================================= -->
    <div id="modalDenuncia" class="modal-overlay hidden">
        <div class="modal-content glass-card adm-modal-box adm-modal-largo">
            <div class="modal-header adm-modal-header">
                <div>
                    <h3 id="modal-denuncia-header-title">Analisar Denúncia</h3>
                    <span class="adm-modal-subtitle" id="modal-denuncia-subtitle">Revise os detalhes e decida a ação cabível</span>
                </div>
                <button class="close-btn" id="fecharModalDenuncia" aria-label="Fechar">&times;</button>
            </div>

            <div class="modal-body adm-modal-body">
                <div id="modal-den-estado" class="adm-estado hidden" role="status"></div>

                <div id="modal-den-conteudo">
                    <div class="adm-modal-details-grid">
                        <div class="adm-detail-box">
                            <span class="detail-label" id="modal-denunciado-label">Usuário Denunciado:</span>
                            <div class="adm-pessoa">
                                <img id="modal-denunciado-foto" src="<?= URL_BASE ?>/img/user-profile-default.jpg" alt="" class="adm-mini-avatar" />
                                <div class="adm-pessoa-info">
                                    <strong class="adm-info-user" id="modal-denunciado-val">...</strong>
                                    <span class="detail-sub" id="modal-denunciado-email">...</span>
                                </div>
                            </div>
                        </div>
                        <div class="adm-detail-box">
                            <span class="detail-label">Denunciante:</span>
                            <div class="adm-pessoa">
                                <img id="modal-denunciante-foto" src="<?= URL_BASE ?>/img/user-profile-default.jpg" alt="" class="adm-mini-avatar adm-mini-avatar-neutro" />
                                <span id="modal-denunciante-val" class="adm-pessoa-nome">...</span>
                            </div>
                        </div>
                        <div class="adm-detail-box">
                            <span class="detail-label">Motivo:</span>
                            <span class="adm-cat-tag" id="modal-categoria-val">...</span>
                        </div>
                        <div class="adm-detail-box">
                            <span class="detail-label">Tipo do Alvo / Data:</span>
                            <span id="modal-tipoalvo-val">...</span>
                            <span class="detail-sub" id="modal-data-val">...</span>
                        </div>
                    </div>

                    <div class="adm-reason-box adm-modal-reason">
                        <span class="detail-label">Descrição complementar:</span>
                        <p id="modal-motivo-val" class="adm-texto-quebravel">...</p>
                    </div>

                    <div id="modal-den-publicacao" class="adm-conteudo-denunciado hidden"></div>
                </div>
            </div>

            <div class="adm-modal-footer">
                <a id="modal-den-link" class="btn-adm-outline hidden" href="#" target="_blank" rel="noopener">
                    <?= admIcone('externo') ?> <span id="modal-den-link-texto">Visualizar publicação</span>
                </a>
                <span class="adm-footer-spacer"></span>
                <button type="button" class="btn-adm-danger" id="btn-recusar-denuncia">
                    <?= admIcone('x') ?> Recusar Denúncia
                </button>
                <button type="button" class="btn-adm-primary" id="btn-abrir-resolucao">
                    <?= admIcone('balanca') ?> <span class="js-rotulo">Resolver Denúncia</span>
                </button>
            </div>
        </div>
    </div>

    <!-- =======================================================
         MODAL 2: RESOLUÇÃO DE DENÚNCIA
    ======================================================= -->
    <div id="modalResolucao" class="modal-overlay hidden">
        <div class="modal-content glass-card adm-modal-box">
            <div class="modal-header adm-modal-header">
                <div>
                    <h3>Resolver Denúncia #<span id="res-modal-id"></span></h3>
                    <span class="adm-modal-subtitle">Escolha uma ação disciplinar para o usuário <strong id="res-target-user">@...</strong></span>
                </div>
                <button class="close-btn" id="fecharModalResolucao" aria-label="Fechar">&times;</button>
            </div>

            <div class="modal-body adm-modal-body">
                <span class="detail-label" style="margin-bottom: 10px; display: block;">Selecione a Ação a ser Executada:</span>

                <div class="adm-radio-options">
                    <!-- Opção 1: Aviso por E-mail -->
                    <label class="adm-radio-card">
                        <input type="radio" name="acaoResolucao" value="aviso_email" checked />
                        <div class="radio-card-content">
                            <div class="radio-header">
                                <span class="radio-icon"><?= admIcone('email') ?></span>
                                <strong>Opção 1 — Enviar aviso por e-mail</strong>
                            </div>
                            <p>Envia uma advertência oficial orientando o usuário sobre a conduta. <strong>Não aplica banimento.</strong></p>
                        </div>
                    </label>

                    <!-- Opção 2: Banimento Permanente -->
                    <label class="adm-radio-card">
                        <input type="radio" name="acaoResolucao" value="banir_permanente" />
                        <div class="radio-card-content">
                            <div class="radio-header">
                                <span class="radio-icon"><?= admIcone('proibido') ?></span>
                                <strong>Opção 2 — Banimento permanente</strong>
                            </div>
                            <p>Suspende a conta indefinidamente sem data de término. O acesso só poderá ser restaurado por um administrador.</p>
                        </div>
                    </label>

                    <!-- Opção 3: Banimento Personalizado -->
                    <label class="adm-radio-card">
                        <input type="radio" name="acaoResolucao" value="banir_personalizado" id="radio-ban-personalizado" />
                        <div class="radio-card-content">
                            <div class="radio-header">
                                <span class="radio-icon"><?= admIcone('relogio') ?></span>
                                <strong>Opção 3 — Banimento personalizado</strong>
                            </div>
                            <p>Define uma data específica de término. Após o período, <strong>o usuário recupera o acesso automaticamente</strong>.</p>

                            <!-- Campo dinâmico de data -->
                            <div id="campo-data-personalizada" class="campo-data-ban hidden">
                                <label for="dataFimResolucao" class="detail-label">Data e Horário de Término (Desbanimento Automático):</label>
                                <input type="datetime-local" id="dataFimResolucao" class="adm-input" />
                            </div>
                        </div>
                    </label>
                </div>

                <div class="adm-form-group" style="margin-top: 18px;">
                    <label for="observacaoResolucao" class="detail-label">Observação / Justificativa da Decisão (Obrigatório):</label>
                    <textarea id="observacaoResolucao" class="adm-textarea" rows="4" placeholder="Explique o motivo da decisão tomada. Esse texto será registrado no sistema e enviado ao usuário..."></textarea>
                </div>
            </div>

            <div class="adm-modal-footer">
                <button type="button" class="btn-adm-ghost" id="btn-cancelar-resolucao">Cancelar</button>
                <button type="button" class="btn-adm-primary" id="btn-confirmar-resolucao">Confirmar e Aplicar</button>
            </div>
        </div>
    </div>

    <!-- =======================================================
         MODAL 3: BANIMENTO MANUAL DIRETO
    ======================================================= -->
    <div id="modalBanimentoManual" class="modal-overlay hidden">
        <div class="modal-content glass-card adm-modal-box">
            <div class="modal-header adm-modal-header">
                <div>
                    <h3>Aplicar Banimento Manual</h3>
                    <span class="adm-modal-subtitle">Aplique uma punição direta a qualquer conta de usuário</span>
                </div>
                <button class="close-btn" id="fecharModalBanManual" aria-label="Fechar">&times;</button>
            </div>

            <div class="modal-body adm-modal-body">
                <div class="adm-form-group">
                    <label for="manualTargetUser" class="detail-label">Usuário Alvo (E-mail ou @nomeDeUsuario):</label>
                    <input type="text" id="manualTargetUser" class="adm-input" placeholder="ex: @usuario ou usuario@email.com" />
                </div>

                <div class="adm-radio-options" style="margin-top: 14px;">
                    <label class="adm-radio-card">
                        <input type="radio" name="manualTipoBan" value="permanente" checked />
                        <div class="radio-card-content">
                            <div class="radio-header">
                                <span class="radio-icon"><?= admIcone('proibido') ?></span>
                                <strong>Banimento Permanente</strong>
                            </div>
                            <p>Sem data de expiração definida.</p>
                        </div>
                    </label>

                    <label class="adm-radio-card">
                        <input type="radio" name="manualTipoBan" value="temporario" id="radio-manual-temp" />
                        <div class="radio-card-content">
                            <div class="radio-header">
                                <span class="radio-icon"><?= admIcone('relogio') ?></span>
                                <strong>Banimento Temporário</strong>
                            </div>
                            <p>Expira automaticamente na data selecionada.</p>
                            <div id="campo-data-manual" class="campo-data-ban hidden">
                                <label for="manualDataFim" class="detail-label">Data e Hora de Desbanimento:</label>
                                <input type="datetime-local" id="manualDataFim" class="adm-input" />
                            </div>
                        </div>
                    </label>
                </div>

                <div class="adm-form-group" style="margin-top: 14px;">
                    <label for="manualMotivo" class="detail-label">Motivo / Justificativa:</label>
                    <textarea id="manualMotivo" class="adm-textarea" rows="3" placeholder="Descreva a infração cometida pelo usuário..."></textarea>
                </div>
            </div>

            <div class="adm-modal-footer">
                <button type="button" class="btn-adm-ghost" id="btn-cancelar-ban-manual">Cancelar</button>
                <button type="button" class="btn-adm-danger" id="btn-confirmar-ban-manual">Aplicar Banimento</button>
            </div>
        </div>
    </div>

    <!-- =======================================================
         MODAL: CRIAR / EDITAR CONQUISTA
    ======================================================= -->
    <div id="modalConquista" class="modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="cq-form-titulo">
        <div class="modal-content glass-card adm-modal-box adm-modal-largo cq-adm-modal">
            <div class="modal-header adm-modal-header">
                <div>
                    <h3 id="cq-form-titulo">Nova conquista</h3>
                    <span class="adm-modal-subtitle">O requisito é verificado automaticamente pelo sistema</span>
                </div>
                <button type="button" class="close-btn" id="cq-form-fechar" aria-label="Fechar">&times;</button>
            </div>

            <form id="cq-form" class="modal-body adm-modal-body" novalidate>
                <input type="hidden" id="cq-form-id" />
                <div class="cq-adm-previa cq-cat-quiz" id="cq-form-previa" aria-live="polite">
                    <span class="cq-cartao-icone" id="cq-previa-icone"></span>
                    <div>
                        <strong id="cq-previa-nome">Nome da conquista</strong>
                        <p id="cq-previa-descricao">Descrição da conquista</p>
                        <span id="cq-previa-objetivo" class="adm-meta-suave"></span>
                    </div>
                </div>

                <div class="cq-adm-form-grade">
                    <div class="adm-form-group">
                        <label for="cq-form-nome" class="detail-label">Nome</label>
                        <input type="text" id="cq-form-nome" class="adm-input" maxlength="80" required />
                    </div>
                    <div class="adm-form-group">
                        <label for="cq-form-categoria" class="detail-label">Categoria</label>
                        <select id="cq-form-categoria" class="adm-input" required></select>
                    </div>
                    <div class="adm-form-group cq-adm-col-inteira">
                        <label for="cq-form-descricao" class="detail-label">Descrição</label>
                        <textarea id="cq-form-descricao" class="adm-textarea" rows="2" maxlength="255" required></textarea>
                    </div>
                    <div class="adm-form-group">
                        <label for="cq-form-objetivo" class="detail-label">Tipo de objetivo (métrica)</label>
                        <select id="cq-form-objetivo" class="adm-input" required></select>
                        <span class="adm-meta-suave" id="cq-form-objetivo-ajuda"></span>
                    </div>
                    <div class="adm-form-group" id="cq-form-grupo-valor">
                        <label for="cq-form-valor" class="detail-label">Meta (valor necessário)</label>
                        <input type="number" id="cq-form-valor" class="adm-input" min="1" max="100000000" step="1" />
                    </div>
                    <div class="adm-form-group" id="cq-form-grupo-camada" hidden>
                        <label for="cq-form-camada" class="detail-label">Camada a alcançar</label>
                        <select id="cq-form-camada" class="adm-input"></select>
                    </div>
                    <div class="adm-form-group cq-adm-col-inteira">
                        <label class="cq-adm-check">
                            <input type="checkbox" id="cq-form-ativo" checked />
                            <span>Ativa (visível para os usuários e concedida automaticamente)</span>
                        </label>
                    </div>
                    <div class="adm-form-group cq-adm-col-inteira">
                        <span class="detail-label" id="cq-form-icones-rotulo">Ícone</span>
                        <input type="search" id="cq-form-icones-busca" class="adm-input" placeholder="Filtrar ícones" maxlength="40" aria-label="Filtrar ícones" />
                        <div id="cq-form-icones" class="cq-adm-icones" role="radiogroup" aria-labelledby="cq-form-icones-rotulo"></div>
                    </div>
                </div>
                <p id="cq-form-erro" class="cq-adm-erro" role="alert" hidden></p>
            </form>

            <div class="adm-modal-footer">
                <button type="button" class="btn-adm-ghost" id="cq-form-cancelar">Cancelar</button>
                <button type="button" class="btn-adm-primary" id="cq-form-salvar">Salvar conquista</button>
            </div>
        </div>
    </div>

    <!-- =======================================================
         MODAL 4: VISUALIZAÇÃO DE CONTEÚDO (POST/ARTIGO)
    ======================================================= -->
    <div id="modalVisualizacao" class="modal-overlay hidden">
        <div class="modal-content glass-card adm-modal-box adm-modal-largo">
            <div class="modal-header adm-modal-header">
                <div class="adm-modal-header-texto">
                    <h3 id="vis-modal-title" class="adm-texto-quebravel">Visualização</h3>
                    <span class="adm-modal-subtitle" id="vis-modal-meta">...</span>
                </div>
                <button class="close-btn" id="fecharModalVis" aria-label="Fechar">&times;</button>
            </div>

            <div class="modal-body adm-modal-body" id="vis-modal-body-content">
                ...
            </div>

            <div class="adm-modal-footer">
                <a id="vis-modal-link" class="btn-adm-outline hidden" href="#" target="_blank" rel="noopener">
                    <?= admIcone('externo') ?> Abrir publicação
                </a>
                <span class="adm-footer-spacer"></span>
                <button type="button" class="btn-adm-ghost" id="btn-fechar-vis">Fechar</button>
            </div>
        </div>
    </div>

    <!-- =======================================================
         MODAL: DECISÃO DE MODERAÇÃO (aprovar / reprovar / reverter IA)
    ======================================================= -->
    <div id="modalDecisaoModeracao" class="modal-overlay hidden">
        <div class="modal-content glass-card adm-modal-box">
            <div class="modal-header adm-modal-header">
                <div class="adm-modal-header-texto">
                    <h3 id="decisao-titulo">Decisão de moderação</h3>
                    <span class="adm-modal-subtitle adm-texto-quebravel" id="decisao-subtitulo"></span>
                </div>
                <button class="close-btn" aria-label="Fechar">&times;</button>
            </div>
            <div class="modal-body adm-modal-body">
                <div id="decisao-aviso" class="adm-aviso-indisponivel hidden"></div>
                <div class="adm-form-group">
                    <label for="decisao-justificativa" class="detail-label" id="decisao-rotulo">Justificativa</label>
                    <textarea id="decisao-justificativa" class="adm-textarea" rows="4" maxlength="500"></textarea>
                    <span class="adm-meta-line" id="decisao-ajuda"></span>
                </div>
                <div id="decisao-erro" class="adm-estado adm-estado-erro hidden" role="alert"></div>
            </div>
            <div class="adm-modal-footer">
                <button type="button" class="btn-adm-ghost" id="decisao-cancelar">Cancelar</button>
                <button type="button" class="btn-adm-primary" id="decisao-confirmar">Confirmar</button>
            </div>
        </div>
    </div>

    <!-- =======================================================
         MODAL 5: NOVO TÓPICO
    ======================================================= -->
    <div id="modalNovoTopico" class="modal-overlay hidden">
        <div class="modal-content glass-card adm-modal-box">
            <div class="modal-header adm-modal-header">
                <div>
                    <h3>Cadastrar Novo Tópico</h3>
                    <span class="adm-modal-subtitle">Adicione uma nova categoria de exploração</span>
                </div>
                <button class="close-btn" id="fecharModalNovoTopico" aria-label="Fechar">&times;</button>
            </div>

            <form action="<?= URL_BASE ?>/admScreen/adicionaCard2.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="redirect" value="home-adm.php" />
                <div class="modal-body adm-modal-body">
                    <div class="adm-form-group">
                        <label for="topicImage" class="detail-label">Imagem de Capa (Arquivo):</label>
                        <input type="file" id="topicImage" name="image" class="adm-input" accept="image/*" required />
                    </div>

                    <div class="adm-form-group">
                        <label for="topicTitle" class="detail-label">Título do Tópico:</label>
                        <input type="text" id="topicTitle" name="title" class="adm-input" placeholder="ex: Buracos Negros, Marte, etc." required />
                    </div>

                    <div class="adm-form-group">
                        <label for="topicType" class="detail-label">Categoria do Tópico:</label>
                        <select id="topicType" name="type" class="adm-input" required>
                            <option value="planets">Planetas (Planets)</option>
                            <option value="stars">Estrelas (Stars)</option>
                            <option value="galaxies">Galáxias (Galaxies)</option>
                            <option value="cosmology">Cosmologia (Cosmology)</option>
                            <option value="other">Outros (Other)</option>
                        </select>
                    </div>

                    <div class="adm-form-group">
                        <label for="topicDesc" class="detail-label">Descrição Resumida:</label>
                        <textarea id="topicDesc" name="description" class="adm-textarea" rows="3" placeholder="Breve introdução sobre o tema..." required></textarea>
                    </div>
                </div>

                <div class="adm-modal-footer">
                    <button type="button" class="btn-adm-ghost" id="btn-cancelar-novo-topico">Cancelar</button>
                    <button type="submit" class="btn-adm-primary">Salvar Tópico</button>
                </div>
            </form>
        </div>
    </div>

    <?php include_once "../footer.php"; ?>
</body>

</html>
