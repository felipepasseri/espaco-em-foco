-- =====================================================================
-- MIGRAÇÃO — Artigos com formatação, imagens e vídeos (04/12/2026) — Espaço em Foco
--
-- 1) IDs de artigos, perguntas e respostas passam de TINYINT (máximo 127) para INT.
--    Com TINYINT o site para de aceitar artigos novos no 128º artigo (e no 128º quiz/resposta).
--    As chaves estrangeiras do quiz são recriadas com o mesmo comportamento (sem cascata).
-- 2) `artigo.conteudo` passa de VARCHAR(4000) para TEXT (o HTML de formatação ocupa espaço;
--    o limite de caracteres VISÍVEIS continua sendo validado pela aplicação).
-- 3) `artigo.formato`: 'texto' (artigos antigos, texto puro) ou 'html' (editor novo).
-- 4) Nova tabela `artigo_midia`: imagens e vídeos enviados dentro do artigo.
--
-- Seguro para rodar mais de uma vez: cada passo confere o estado atual em information_schema.
-- Não apaga nem altera dados (só aumenta colunas). Faça um backup antes.
-- Como usar: phpMyAdmin > selecione o banco do site > aba SQL > cole tudo > Executar.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 0) `quiz_pergunta.tipo` foi criado como ENUM('multipla_escolha','lacuna','','') — o valor
--    vazio repetido. Em modo strict (MySQL da HostGator) QUALQUER ALTER na tabela falha com
--    "Column 'tipo' has duplicated value '' in ENUM". Remove só a repetição: os valores
--    aceitos continuam os mesmos. Só roda se a coluna ainda estiver com a repetição.
-- ---------------------------------------------------------------------
SET @colacao = (SELECT COLLATION_NAME FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_pergunta' AND COLUMN_NAME = 'tipo');
SET @sql = IF((SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_pergunta' AND COLUMN_NAME = 'tipo') = 'enum(''multipla_escolha'',''lacuna'','''','''')',
    CONCAT('ALTER TABLE `quiz_pergunta` MODIFY `tipo` ENUM(''multipla_escolha'',''lacuna'','''') CHARACTER SET utf8mb4 COLLATE ', @colacao, ' NOT NULL'), 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------------
-- 1) Remove as chaves estrangeiras do quiz SÓ enquanto as colunas ainda são TINYINT
--    (o MySQL não deixa mudar o tipo de uma coluna ligada por chave estrangeira).
-- ---------------------------------------------------------------------
SET @precisa = (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_pergunta' AND COLUMN_NAME = 'id_artigo' AND DATA_TYPE <> 'int');
SET @fk = (SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_pergunta' AND COLUMN_NAME = 'id_artigo' AND REFERENCED_TABLE_NAME = 'artigo' LIMIT 1);
SET @sql = IF(@precisa > 0 AND @fk IS NOT NULL, CONCAT('ALTER TABLE `quiz_pergunta` DROP FOREIGN KEY `', @fk, '`'), 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @precisa = (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_resposta' AND COLUMN_NAME = 'id_pergunta' AND DATA_TYPE <> 'int');
SET @fk = (SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_resposta' AND COLUMN_NAME = 'id_pergunta' AND REFERENCED_TABLE_NAME = 'quiz_pergunta' LIMIT 1);
SET @sql = IF(@precisa > 0 AND @fk IS NOT NULL, CONCAT('ALTER TABLE `quiz_resposta` DROP FOREIGN KEY `', @fk, '`'), 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------------
-- 2) TINYINT -> INT (cada coluna só é alterada se ainda não for INT)
-- ---------------------------------------------------------------------
SET @sql = IF((SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo' AND COLUMN_NAME = 'id') <> 'int',
    'ALTER TABLE `artigo` MODIFY `id` INT(11) NOT NULL AUTO_INCREMENT', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_pergunta' AND COLUMN_NAME = 'id') <> 'int',
    'ALTER TABLE `quiz_pergunta` MODIFY `id` INT(11) NOT NULL AUTO_INCREMENT', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_pergunta' AND COLUMN_NAME = 'id_artigo') <> 'int',
    'ALTER TABLE `quiz_pergunta` MODIFY `id_artigo` INT(11) NOT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_resposta' AND COLUMN_NAME = 'id') <> 'int',
    'ALTER TABLE `quiz_resposta` MODIFY `id` INT(11) NOT NULL AUTO_INCREMENT', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_resposta' AND COLUMN_NAME = 'id_pergunta') <> 'int',
    'ALTER TABLE `quiz_resposta` MODIFY `id_pergunta` INT(11) NOT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario_progresso' AND COLUMN_NAME = 'id_artigo') <> 'int',
    'ALTER TABLE `usuario_progresso` MODIFY `id_artigo` INT(11) NOT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario_progresso' AND COLUMN_NAME = 'id_pergunta') <> 'int',
    'ALTER TABLE `usuario_progresso` MODIFY `id_pergunta` INT(11) NOT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo_completo' AND COLUMN_NAME = 'id_artigo') <> 'int',
    'ALTER TABLE `artigo_completo` MODIFY `id_artigo` INT(11) NOT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------------
-- 3) Recria as chaves estrangeiras do quiz (se não existirem)
-- ---------------------------------------------------------------------
SET @sql = IF((SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_pergunta' AND COLUMN_NAME = 'id_artigo' AND REFERENCED_TABLE_NAME = 'artigo') = 0,
    'ALTER TABLE `quiz_pergunta` ADD CONSTRAINT `quiz_pergunta_ibfk_1` FOREIGN KEY (`id_artigo`) REFERENCES `artigo` (`id`)', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_resposta' AND COLUMN_NAME = 'id_pergunta' AND REFERENCED_TABLE_NAME = 'quiz_pergunta') = 0,
    'ALTER TABLE `quiz_resposta` ADD CONSTRAINT `quiz_resposta_ibfk_1` FOREIGN KEY (`id_pergunta`) REFERENCES `quiz_pergunta` (`id`)', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------------
-- 4) Conteúdo maior (TEXT) mantendo a collation atual da coluna, e coluna `formato`
-- ---------------------------------------------------------------------
SET @colacao = (SELECT COLLATION_NAME FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo' AND COLUMN_NAME = 'conteudo');
SET @sql = IF((SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo' AND COLUMN_NAME = 'conteudo') = 'varchar',
    CONCAT('ALTER TABLE `artigo` MODIFY `conteudo` TEXT CHARACTER SET utf8mb4 COLLATE ', @colacao, ' NOT NULL'), 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo' AND COLUMN_NAME = 'formato') = 0,
    'ALTER TABLE `artigo` ADD COLUMN `formato` ENUM(''texto'',''html'') NOT NULL DEFAULT ''texto'' COMMENT ''texto = artigo antigo em texto puro; html = editor com formatação e mídias'' AFTER `conteudo`', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------------
-- 5) Mídias dos artigos (mesma collation da tabela `artigo`)
-- ---------------------------------------------------------------------
SET @colacao = (SELECT TABLE_COLLATION FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo');
SET @sql = CONCAT('CREATE TABLE IF NOT EXISTS `artigo_midia` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `id_artigo` INT(11) NOT NULL,
  `tipo` ENUM(''imagem'',''video'') NOT NULL,
  `caminho` VARCHAR(255) NOT NULL COMMENT ''img/uploads/artigos/<nome aleatório>'',
  `mime` VARCHAR(40) NOT NULL,
  `tamanho_bytes` INT(10) UNSIGNED NOT NULL,
  `largura` SMALLINT(5) UNSIGNED DEFAULT NULL,
  `altura` SMALLINT(5) UNSIGNED DEFAULT NULL,
  `legenda` VARCHAR(200) DEFAULT NULL,
  `ordem` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0 COMMENT ''Posição no artigo (0 = primeira mídia)'',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_midia_artigo` (`id_artigo`, `ordem`),
  CONSTRAINT `fk_midia_artigo` FOREIGN KEY (`id_artigo`) REFERENCES `artigo` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=', @colacao);
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------------
-- Conferência: todas as linhas devem mostrar 1
-- ---------------------------------------------------------------------
SELECT 'artigo.id INT' AS item, (SELECT DATA_TYPE = 'int' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo' AND COLUMN_NAME = 'id') AS ok
UNION ALL SELECT 'quiz_pergunta.id INT', (SELECT DATA_TYPE = 'int' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_pergunta' AND COLUMN_NAME = 'id')
UNION ALL SELECT 'quiz_resposta.id INT', (SELECT DATA_TYPE = 'int' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_resposta' AND COLUMN_NAME = 'id')
UNION ALL SELECT 'usuario_progresso.id_pergunta INT', (SELECT DATA_TYPE = 'int' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario_progresso' AND COLUMN_NAME = 'id_pergunta')
UNION ALL SELECT 'artigo_completo.id_artigo INT', (SELECT DATA_TYPE = 'int' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo_completo' AND COLUMN_NAME = 'id_artigo')
UNION ALL SELECT 'FK quiz_pergunta -> artigo', (SELECT COUNT(*) = 1 FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_pergunta' AND REFERENCED_TABLE_NAME = 'artigo')
UNION ALL SELECT 'FK quiz_resposta -> quiz_pergunta', (SELECT COUNT(*) = 1 FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_resposta' AND REFERENCED_TABLE_NAME = 'quiz_pergunta')
UNION ALL SELECT 'artigo.conteudo TEXT', (SELECT DATA_TYPE = 'text' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo' AND COLUMN_NAME = 'conteudo')
UNION ALL SELECT 'artigo.formato', (SELECT COUNT(*) = 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo' AND COLUMN_NAME = 'formato')
UNION ALL SELECT 'quiz_pergunta.tipo sem repetição', (SELECT COLUMN_TYPE = 'enum(''multipla_escolha'',''lacuna'','''')' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quiz_pergunta' AND COLUMN_NAME = 'tipo')
UNION ALL SELECT 'tabela artigo_midia', (SELECT COUNT(*) = 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo_midia');
