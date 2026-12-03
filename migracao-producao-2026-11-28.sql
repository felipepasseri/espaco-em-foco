-- =====================================================================
-- MIGRAÇÃO PARA PRODUÇÃO — Espaço em Foco (28/11/2026)
-- Reúne todas as alterações de banco desta etapa:
--   1) denúncias: post denunciado, data e índices (painel ADM)
--   2) e-mail: used_at anulável (erro 1364 em modo strict) + tabela email_envios
--   3) artigos: autor e data de criação
--   4) pré-moderação por IA: 3 tabelas + estado inicial dos conteúdos existentes
--
-- Seguro para rodar mais de uma vez: cada passo verifica antes se já foi aplicado.
-- Não apaga dados nem tabelas. Faça um backup antes (phpMyAdmin > Exportar).
-- Como usar: phpMyAdmin > selecione o banco do site > aba SQL > cole tudo > Executar.
-- =====================================================================

-- O passo do used_at precisa ler datas '0000-00-00' antigas; em modo strict isso
-- falharia, então só esta sessão é relaxada (não altera a configuração do servidor).
SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION';
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1) DENÚNCIAS
-- ---------------------------------------------------------------------
SET @faz = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'denuncias' AND COLUMN_NAME = 'id_post');
SET @sql = IF(@faz, 'ALTER TABLE `denuncias` ADD COLUMN `id_post` INT(11) NULL DEFAULT NULL COMMENT ''Post denunciado (tipo_alvo = post). Sem FK de propósito: a denúncia é registro de auditoria e preserva o id mesmo se o post for excluído'' AFTER `tipo_alvo`', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Criada sem default para que denúncias antigas fiquem NULL ("data não registrada")
SET @faz = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'denuncias' AND COLUMN_NAME = 'data_denuncia');
SET @sql = IF(@faz, 'ALTER TABLE `denuncias` ADD COLUMN `data_denuncia` DATETIME NULL DEFAULT NULL AFTER `status`', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
ALTER TABLE `denuncias` MODIFY `data_denuncia` DATETIME NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'NULL = denúncia registrada antes da coluna existir';

SET @faz = (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'denuncias' AND INDEX_NAME = 'idx_denuncia_post');
SET @sql = IF(@faz, 'ALTER TABLE `denuncias` ADD KEY `idx_denuncia_post` (`id_post`)', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @faz = (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'denuncias' AND INDEX_NAME = 'idx_denuncia_duplicidade');
SET @sql = IF(@faz, 'ALTER TABLE `denuncias` ADD KEY `idx_denuncia_duplicidade` (`nome_usuario_denunciante`, `tipo_alvo`, `status`)', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Denúncias gravadas com status vazio (valor fora do ENUM) voltam para "Em Analise"
UPDATE `denuncias` SET `status` = 'Em Analise' WHERE `status` = '';

-- ---------------------------------------------------------------------
-- 2) E-MAIL
-- ---------------------------------------------------------------------
-- Token de verificação: used_at passa a aceitar NULL (= token ainda não usado)
ALTER TABLE `email_verifications` MODIFY `used_at` DATETIME NULL DEFAULT NULL COMMENT 'NULL = token ainda não utilizado';
UPDATE `email_verifications` SET `used_at` = NULL WHERE `used_at` < '1000-01-01';

-- Registro de cada envio (auditoria e limite de reenvio)
CREATE TABLE IF NOT EXISTS `email_envios` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `destinatario` VARCHAR(150) NOT NULL,
  `tipo` VARCHAR(30) NOT NULL,
  `status` ENUM('aceito_smtp','falha_smtp','falha_processamento') NOT NULL,
  `erro_codigo` VARCHAR(60) DEFAULT NULL,
  `erro_detalhe` VARCHAR(500) DEFAULT NULL,
  `message_id` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_email_envios_dest` (`destinatario`, `tipo`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- 3) ARTIGOS: autor e data (artigos antigos ficam NULL = não registrado)
-- ---------------------------------------------------------------------
SET @faz = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo' AND COLUMN_NAME = 'autor_email');
SET @sql = IF(@faz, 'ALTER TABLE `artigo` ADD COLUMN `autor_email` VARCHAR(150) NULL DEFAULT NULL COMMENT ''Autor do artigo (NULL = artigo criado antes da coluna existir)'' AFTER `id_topic`', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @faz = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo' AND COLUMN_NAME = 'created_at');
SET @sql = IF(@faz, 'ALTER TABLE `artigo` ADD COLUMN `created_at` DATETIME NULL DEFAULT NULL AFTER `avaliacao_adm`', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
ALTER TABLE `artigo` MODIFY `created_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP;

SET @faz = (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo' AND INDEX_NAME = 'idx_artigo_autor');
SET @sql = IF(@faz, 'ALTER TABLE `artigo` ADD KEY `idx_artigo_autor` (`autor_email`)', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------------
-- 4) PRÉ-MODERAÇÃO POR IA
-- ---------------------------------------------------------------------
-- Estado atual de moderação (1 linha por post/artigo)
CREATE TABLE IF NOT EXISTS `moderacao_conteudo` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `tipo_conteudo` ENUM('post','artigo') NOT NULL,
  `id_conteudo` INT(11) NOT NULL,
  `status` ENUM('AGUARDANDO_IA','PENDENTE','REPROVADO_IA','APROVADO','REPROVADO_ADM','ERRO_ANALISE') NOT NULL DEFAULT 'AGUARDANDO_IA',
  `hash_conteudo` CHAR(64) DEFAULT NULL,
  `id_analise_atual` INT(11) DEFAULT NULL,
  `id_decisao_atual` INT(11) DEFAULT NULL,
  `decidido_por` ENUM('ia','adm') DEFAULT NULL,
  `tentativas_ia` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
  `proxima_tentativa_em` DATETIME DEFAULT NULL,
  `processando_ate` DATETIME DEFAULT NULL COMMENT 'Trava (lease) do worker',
  `ultimo_erro` VARCHAR(60) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_moderacao_conteudo` (`tipo_conteudo`, `id_conteudo`),
  KEY `idx_moderacao_fila` (`status`, `proxima_tentativa_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Histórico (somente inserções) de todas as análises da IA
CREATE TABLE IF NOT EXISTS `moderacao_analise_ia` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `tipo_conteudo` ENUM('post','artigo') NOT NULL,
  `id_conteudo` INT(11) NOT NULL,
  `hash_conteudo` CHAR(64) NOT NULL,
  `resultado` ENUM('CONCLUIDA','ERRO','RECUSA_MODELO','DESCARTADA') NOT NULL,
  `chamou_api` TINYINT(1) NOT NULL DEFAULT 0,
  `decisao_modelo` ENUM('REJECT','FLAG_FOR_REVIEW','NO_VIOLATION_FOUND') DEFAULT NULL,
  `decisao_aplicada` ENUM('REJECT','FLAG_FOR_REVIEW','NO_VIOLATION_FOUND') DEFAULT NULL,
  `confianca` ENUM('LOW','MEDIUM','HIGH') DEFAULT NULL,
  `severidade` ENUM('NONE','LOW','MEDIUM','HIGH','CRITICAL') DEFAULT NULL,
  `categorias` TEXT DEFAULT NULL,
  `violacoes` TEXT DEFAULT NULL,
  `resumo` VARCHAR(1000) DEFAULT NULL,
  `motivo_ajuste` VARCHAR(255) DEFAULT NULL,
  `modelo` VARCHAR(60) DEFAULT NULL,
  `modelo_resposta` VARCHAR(60) DEFAULT NULL,
  `versao_prompt` VARCHAR(20) NOT NULL,
  `tokens_entrada` INT(11) DEFAULT NULL,
  `tokens_saida` INT(11) DEFAULT NULL,
  `tokens_cache_leitura` INT(11) DEFAULT NULL,
  `tokens_cache_escrita` INT(11) DEFAULT NULL,
  `custo_estimado_usd` DECIMAL(10,6) DEFAULT NULL,
  `duracao_ms` INT(11) DEFAULT NULL,
  `erro_codigo` VARCHAR(60) DEFAULT NULL,
  `erro_detalhe` VARCHAR(500) DEFAULT NULL,
  `id_requisicao` VARCHAR(100) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_analise_conteudo` (`tipo_conteudo`, `id_conteudo`, `created_at`),
  KEY `idx_analise_reuso` (`hash_conteudo`, `versao_prompt`, `modelo`, `resultado`),
  KEY `idx_analise_data` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Histórico (somente inserções) das decisões dos administradores
CREATE TABLE IF NOT EXISTS `moderacao_decisao_adm` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `tipo_conteudo` ENUM('post','artigo') NOT NULL,
  `id_conteudo` INT(11) NOT NULL,
  `decisao` ENUM('APROVADO','REPROVADO') NOT NULL,
  `status_anterior` VARCHAR(20) NOT NULL,
  `id_analise_ia` INT(11) DEFAULT NULL,
  `decisao_ia` ENUM('REJECT','FLAG_FOR_REVIEW','NO_VIOLATION_FOUND') DEFAULT NULL,
  `reverteu_ia` TINYINT(1) NOT NULL DEFAULT 0,
  `justificativa` VARCHAR(500) DEFAULT NULL,
  `admin_email` VARCHAR(150) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_decisao_conteudo` (`tipo_conteudo`, `id_conteudo`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Estado inicial dos conteúdos que já existem:
-- Aprovado/Reprovado já foram decididos por humanos; 'Em Analise' entra na fila da IA.
-- INSERT IGNORE: não duplica nem altera conteúdos que já estejam na tabela.
INSERT IGNORE INTO `moderacao_conteudo` (`tipo_conteudo`, `id_conteudo`, `status`, `decidido_por`)
SELECT 'post', `id`,
       CASE `avaliacao_adm` WHEN 'Aprovado' THEN 'APROVADO' WHEN 'Reprovado' THEN 'REPROVADO_ADM' ELSE 'AGUARDANDO_IA' END,
       CASE WHEN `avaliacao_adm` IN ('Aprovado','Reprovado') THEN 'adm' ELSE NULL END
FROM `postagens_forum`;

INSERT IGNORE INTO `moderacao_conteudo` (`tipo_conteudo`, `id_conteudo`, `status`, `decidido_por`)
SELECT 'artigo', `id`,
       CASE `avaliacao_adm` WHEN 'Aprovado' THEN 'APROVADO' WHEN 'Reprovado' THEN 'REPROVADO_ADM' ELSE 'AGUARDANDO_IA' END,
       CASE WHEN `avaliacao_adm` IN ('Aprovado','Reprovado') THEN 'adm' ELSE NULL END
FROM `artigo`;

-- Conferência: deve listar as 4 tabelas novas/alteradas e as colunas adicionadas
SELECT 'email_envios' AS item, COUNT(*) AS ok FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_envios'
UNION ALL SELECT 'moderacao_conteudo', COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'moderacao_conteudo'
UNION ALL SELECT 'moderacao_analise_ia', COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'moderacao_analise_ia'
UNION ALL SELECT 'moderacao_decisao_adm', COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'moderacao_decisao_adm'
UNION ALL SELECT 'denuncias.id_post', COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'denuncias' AND COLUMN_NAME = 'id_post'
UNION ALL SELECT 'denuncias.data_denuncia', COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'denuncias' AND COLUMN_NAME = 'data_denuncia'
UNION ALL SELECT 'artigo.autor_email', COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo' AND COLUMN_NAME = 'autor_email'
UNION ALL SELECT 'artigo.created_at', COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artigo' AND COLUMN_NAME = 'created_at'
UNION ALL SELECT 'email_verifications.used_at anulável', COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_verifications' AND COLUMN_NAME = 'used_at' AND IS_NULLABLE = 'YES';
