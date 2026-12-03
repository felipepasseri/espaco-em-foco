-- =====================================================================
-- MIGRAÇÃO — Sistema de Conquistas (02/12/2026) — Espaço em Foco
-- Reúne as alterações de banco desta etapa:
--   1) tabelas `conquistas` (catálogo) e `conquistas_usuario` (desbloqueios)
--   2) usuario_progresso: id_progresso TINYINT -> INT (o TINYINT estoura em 127
--      respostas registradas no site todo) + índice das tentativas
--   3) índices usados pelas métricas das conquistas
--   4) nome de usuário único (só se não houver duplicados) e seguidores sem repetição
--   5) seed das conquistas iniciais (10 de camada + 32 temáticas)
--
-- Seguro para rodar mais de uma vez: cada passo verifica antes se já foi aplicado,
-- e o seed nunca duplica nem sobrescreve conquistas editadas pelos administradores.
-- Não apaga dados nem tabelas. Faça um backup antes (phpMyAdmin > Exportar).
-- Como usar: phpMyAdmin > selecione o banco do site > aba SQL > cole tudo > Executar.
-- Depois: conceda as conquistas a quem já cumpre os requisitos pelo painel
-- (aba Conquistas > "Conceder retroativamente") ou por "php conquistas/conceder-retroativo.php".
-- =====================================================================

SET NAMES utf8mb4;

-- As novas tabelas usam a MESMA collation da tabela `user` (exigência da chave estrangeira
-- em colunas de texto). Na HostGator `user` está em utf8mb4_0900_ai_ci; no XAMPP, general_ci.
SET @colacao = (SELECT TABLE_COLLATION FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user');

-- ---------------------------------------------------------------------
-- 1) TABELAS DE CONQUISTAS
-- ---------------------------------------------------------------------
SET @sql = CONCAT('CREATE TABLE IF NOT EXISTS `conquistas` (
  `id_conquista` INT(11) NOT NULL AUTO_INCREMENT,
  `codigo` VARCHAR(60) NOT NULL COMMENT ''Identificador estável (seed e integrações); não aparece para o usuário'',
  `nome` VARCHAR(80) NOT NULL,
  `descricao` VARCHAR(255) NOT NULL,
  `icone` VARCHAR(40) NOT NULL COMMENT ''Chave da biblioteca de ícones (conquistas/icones.php); nunca SVG livre'',
  `categoria` VARCHAR(30) NOT NULL,
  `tipo_objetivo` VARCHAR(40) NOT NULL COMMENT ''Métrica do registro fechado (conquistas/metricas.php)'',
  `valor_necessario` INT(11) DEFAULT NULL COMMENT ''Meta da métrica; NULL quando o objetivo é uma camada'',
  `id_camada` TINYINT(4) DEFAULT NULL COMMENT ''Só para tipo_objetivo = camada: o XP vem sempre de camadas.xp_necessario'',
  `ativo` TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''Conquistas nunca são excluídas, só desativadas'',
  `data_criacao` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `data_atualizacao` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_conquista`),
  UNIQUE KEY `uk_conquista_codigo` (`codigo`),
  KEY `idx_conquista_objetivo` (`tipo_objetivo`, `ativo`),
  KEY `idx_conquista_camada` (`id_camada`),
  CONSTRAINT `fk_conquista_camada` FOREIGN KEY (`id_camada`) REFERENCES `camadas` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=', @colacao);
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = CONCAT('CREATE TABLE IF NOT EXISTS `conquistas_usuario` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `email_usuario` VARCHAR(150) NOT NULL,
  `id_conquista` INT(11) NOT NULL,
  `data_desbloqueio` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `retroativa` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = concedida pela verificação retroativa (requisito já cumprido antes)'',
  `notificada_em` DATETIME DEFAULT NULL COMMENT ''NULL = o usuário ainda não viu a notificação'',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_conquista_usuario` (`email_usuario`, `id_conquista`),
  KEY `idx_conquista_usuario_notif` (`email_usuario`, `notificada_em`),
  KEY `idx_conquista_usuario_conquista` (`id_conquista`),
  CONSTRAINT `fk_cu_usuario` FOREIGN KEY (`email_usuario`) REFERENCES `user` (`email`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_cu_conquista` FOREIGN KEY (`id_conquista`) REFERENCES `conquistas` (`id_conquista`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=', @colacao);
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------------
-- 2) PROGRESSO DO QUIZ
-- ---------------------------------------------------------------------
SET @faz = (SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario_progresso'
              AND COLUMN_NAME = 'id_progresso' AND DATA_TYPE = 'tinyint');
SET @sql = IF(@faz, 'ALTER TABLE `usuario_progresso` MODIFY `id_progresso` INT(11) NOT NULL AUTO_INCREMENT', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @faz = (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario_progresso' AND INDEX_NAME = 'idx_progresso_tentativa');
SET @sql = IF(@faz, 'ALTER TABLE `usuario_progresso` ADD KEY `idx_progresso_tentativa` (`email_usuario`, `id_artigo`, `data_tentativa`)', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------------
-- 3) ÍNDICES DAS MÉTRICAS (autor de posts e de comentários)
-- ---------------------------------------------------------------------
SET @faz = (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'postagens_forum' AND INDEX_NAME = 'idx_post_autor');
SET @sql = IF(@faz, 'ALTER TABLE `postagens_forum` ADD KEY `idx_post_autor` (`nome_usuario_post`, `avaliacao_adm`)', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @faz = (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comentarios_post' AND INDEX_NAME = 'idx_comentario_autor');
SET @sql = IF(@faz, 'ALTER TABLE `comentarios_post` ADD KEY `idx_comentario_autor` (`nome_usuario`)', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------------
-- 4) NOME DE USUÁRIO ÚNICO E SEGUIDORES SEM REPETIÇÃO
-- ---------------------------------------------------------------------
-- Nome vazio vira NULL ("ainda não escolhido"): vários NULL são permitidos num índice único.
UPDATE `user` SET `nomeDeUsuario` = NULL WHERE `nomeDeUsuario` = '';

-- Só cria o índice único se não houver nomes repetidos. Se houver, a migração NÃO altera
-- os dados (a unicidade continua garantida pela aplicação) e a consulta abaixo lista os casos.
SET @duplicados = (SELECT COUNT(*) FROM (SELECT `nomeDeUsuario` FROM `user` WHERE `nomeDeUsuario` IS NOT NULL
                   GROUP BY `nomeDeUsuario` HAVING COUNT(*) > 1) d);
SET @faz = (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user' AND INDEX_NAME = 'uk_user_nome_usuario');
SET @sql = IF(@faz AND @duplicados = 0, 'ALTER TABLE `user` ADD UNIQUE KEY `uk_user_nome_usuario` (`nomeDeUsuario`)', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SELECT IF(@duplicados = 0, 'OK: nome de usuário único garantido no banco',
          CONCAT('ATENÇÃO: ', @duplicados, ' nome(s) de usuário repetido(s); índice único não criado (veja a lista a seguir)')) AS `nome_de_usuario`;
SELECT `nomeDeUsuario`, COUNT(*) AS contas FROM `user` WHERE `nomeDeUsuario` IS NOT NULL
GROUP BY `nomeDeUsuario` HAVING COUNT(*) > 1;

-- Seguir a mesma pessoa duas vezes: único só se não houver repetições já gravadas
-- (as métricas contam seguidores com DISTINCT de qualquer forma).
SET @duplicados = (SELECT COUNT(*) FROM (SELECT 1 FROM `userfollowers`
                   GROUP BY `emailFollower`, `emailFollowed` HAVING COUNT(*) > 1) d);
SET @faz = (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'userfollowers' AND INDEX_NAME = 'uk_follow');
SET @sql = IF(@faz AND @duplicados = 0, 'ALTER TABLE `userfollowers` ADD UNIQUE KEY `uk_follow` (`emailFollower`, `emailFollowed`)', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------------
-- 5) SEED — CONQUISTAS INICIAIS
-- ON DUPLICATE KEY (pelo `codigo`) não altera nada: rodar de novo não duplica
-- e não sobrescreve nome, descrição, ícone ou meta editados no painel.
-- ---------------------------------------------------------------------

-- 5.1) Uma conquista por camada. O XP exigido NÃO é copiado: é lido de camadas.xp_necessario.
INSERT INTO `conquistas` (`codigo`, `nome`, `descricao`, `icone`, `categoria`, `tipo_objetivo`, `valor_necessario`, `id_camada`)
SELECT CONCAT('camada_', c.`id`), d.nome, d.descricao, d.icone, 'camadas', 'camada', NULL, c.`id`
FROM `camadas` c
JOIN (
    SELECT 1 AS id, 'Coração do Planeta' AS nome, 'Comece a jornada no Núcleo, o ponto de partida de todo explorador.' AS descricao, 'camada_nucleo' AS icone
    UNION ALL SELECT 2, 'Correntes do Manto', 'Alcance a camada Manto e sinta o calor que move os continentes.', 'camada_manto'
    UNION ALL SELECT 3, 'Superfície Conquistada', 'Chegue à Crosta: o conhecimento começa a ganhar forma.', 'camada_crosta'
    UNION ALL SELECT 4, 'Além das Nuvens', 'Atravesse a Atmosfera e veja o planeta de cima.', 'camada_atmosfera'
    UNION ALL SELECT 5, 'Companheira da Lua', 'Entre na Órbita Lunar, onde a Terra vira um ponto azul.', 'camada_orbita_lunar'
    UNION ALL SELECT 6, 'Viajante Solar', 'Explore o Sistema Solar de ponta a ponta.', 'camada_sistema_solar'
    UNION ALL SELECT 7, 'Braço da Galáxia', 'Alcance a Via Láctea e seus bilhões de estrelas.', 'camada_via_lactea'
    UNION ALL SELECT 8, 'Senhor dos Aglomerados', 'Chegue ao Aglomerado Galáctico, onde galáxias viajam juntas.', 'camada_aglomerado'
    UNION ALL SELECT 9, 'Tecelão Cósmico', 'Percorra a Teia Cósmica, a maior estrutura do universo.', 'camada_teia_cosmica'
    UNION ALL SELECT 10, 'Horizonte Observável', 'Alcance o Universo Observável, o limite de tudo o que podemos ver.', 'camada_universo'
) d ON d.id = c.`id`
ON DUPLICATE KEY UPDATE `id_conquista` = `id_conquista`;

-- 5.2) Conquistas temáticas
INSERT INTO `conquistas` (`codigo`, `nome`, `descricao`, `icone`, `categoria`, `tipo_objetivo`, `valor_necessario`) VALUES
-- Quiz: questionários respondidos
('quiz_1',            'Primeiro Contato',            'Responda o seu primeiro quiz.',                                      'sonda',          'quiz',           'quizzes_respondidos', 1),
('quiz_10',           'Aprendiz Cósmico',            'Responda 10 quizzes.',                                               'livro_estelar',  'quiz',           'quizzes_respondidos', 10),
('quiz_50',           'Explorador do Conhecimento',  'Responda 50 quizzes.',                                               'telescopio',     'quiz',           'quizzes_respondidos', 50),
('quiz_100',          'Mestre do Cosmos',            'Responda 100 quizzes.',                                              'coroa_estelar',  'quiz',           'quizzes_respondidos', 100),
-- Quiz: perguntas acertadas
('acertos_1',         'Primeira Descoberta',         'Acerte a sua primeira pergunta.',                                    'lampada',        'quiz',           'perguntas_acertadas', 1),
('acertos_50',        'Conhecimento Estelar',        'Acerte 50 perguntas.',                                               'estrela',        'quiz',           'perguntas_acertadas', 50),
('acertos_100',       'Mente Científica',            'Acerte 100 perguntas.',                                              'atomo',          'quiz',           'perguntas_acertadas', 100),
('acertos_500',       'Enciclopédia Cósmica',        'Acerte 500 perguntas.',                                              'enciclopedia',   'quiz',           'perguntas_acertadas', 500),
-- Quiz: desempenho
('quiz_perfeito_1',   'Precisão Orbital',            'Acerte todas as perguntas de um quiz na mesma tentativa.',          'alvo',           'quiz',           'quizzes_perfeitos',   1),
('artigo_completo_1', 'Missão Cumprida',             'Complete 100% das perguntas de um artigo.',                         'bandeira',       'quiz',           'artigos_concluidos',  1),
('artigo_completo_5', 'Constelação Completa',        'Complete 100% das perguntas de 5 artigos.',                         'constelacao',    'quiz',           'artigos_concluidos',  5),
-- Conteúdo: posts aprovados
('post_1',            'Primeiro Sinal',              'Tenha o seu primeiro post aprovado na comunidade.',                 'antena',         'conteudo',       'posts_aprovados',     1),
('post_10',           'Transmissor Cósmico',         'Tenha 10 posts aprovados.',                                          'satelite',       'conteudo',       'posts_aprovados',     10),
('post_50',           'Voz do Universo',             'Tenha 50 posts aprovados.',                                          'radiotelescopio','conteudo',       'posts_aprovados',     50),
-- Conteúdo: artigos aprovados
('artigo_1',          'Jovem Pesquisador',           'Tenha o seu primeiro artigo aprovado.',                              'pergaminho',     'conteudo',       'artigos_aprovados',   1),
('artigo_5',          'Cientista Estelar',           'Tenha 5 artigos aprovados.',                                         'microscopio',    'conteudo',       'artigos_aprovados',   5),
('artigo_20',         'Legado Científico',           'Tenha 20 artigos aprovados.',                                        'observatorio',   'conteudo',       'artigos_aprovados',   20),
-- Comunidade: comentários
('comentario_1',      'Contato Interestelar',        'Faça o seu primeiro comentário.',                                    'balao',          'comunidade',     'comentarios',         1),
('comentario_25',     'Comunicador Cósmico',         'Faça 25 comentários.',                                               'baloes',         'comunidade',     'comentarios',         25),
('comentario_100',    'Embaixador Galáctico',        'Faça 100 comentários.',                                              'megafone',       'comunidade',     'comentarios',         100),
-- Comunidade: seguindo
('seguindo_1',        'Primeira Órbita',             'Siga o seu primeiro explorador.',                                    'orbita',         'comunidade',     'seguindo',            1),
('seguindo_10',       'Sistema Planetário',          'Siga 10 exploradores.',                                              'sistema',        'comunidade',     'seguindo',            10),
-- Comunidade: seguidores
('seguidores_10',     'Gravidade Social',            'Conquiste 10 seguidores.',                                           'gravidade',      'comunidade',     'seguidores',          10),
('seguidores_50',     'Constelação Social',          'Conquiste 50 seguidores.',                                           'aglomerado',     'comunidade',     'seguidores',          50),
('seguidores_100',    'Centro Galáctico',            'Conquiste 100 seguidores.',                                          'galaxia',        'comunidade',     'seguidores',          100),
-- Reconhecimento: curtidas recebidas
('curtidas_1',        'Pequeno Brilho',              'Receba a sua primeira curtida.',                                     'brilho',         'reconhecimento', 'curtidas_recebidas',  1),
('curtidas_25',       'Estrela em Ascensão',         'Receba 25 curtidas.',                                                'estrela_cadente','reconhecimento', 'curtidas_recebidas',  25),
('curtidas_100',      'Supernova',                   'Receba 100 curtidas.',                                               'supernova',      'reconhecimento', 'curtidas_recebidas',  100),
('curtidas_500',      'Fenômeno Cósmico',            'Receba 500 curtidas.',                                               'quasar',         'reconhecimento', 'curtidas_recebidas',  500),
-- XP acumulado
('xp_1000',           'Energia Inicial',             'Acumule 1.000 de XP.',                                               'raio',           'xp',             'xp_total',            1000),
('xp_5000',           'Fusão Nuclear',               'Acumule 5.000 de XP.',                                               'fusao',          'xp',             'xp_total',            5000),
('xp_10000',          'Energia Estelar',             'Acumule 10.000 de XP.',                                              'sol',            'xp',             'xp_total',            10000),
('xp_50000',          'Poder Galáctico',             'Acumule 50.000 de XP.',                                              'buraco_negro',   'xp',             'xp_total',            50000)
ON DUPLICATE KEY UPDATE `id_conquista` = `id_conquista`;

SELECT COUNT(*) AS conquistas_cadastradas FROM `conquistas`;
