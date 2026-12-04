-- =====================================================================
-- MIGRAÇÃO — Tamanho de nome e sobrenome (03/12/2026) — Espaço em Foco
-- Na produção, `user.nome` e `user.sobrenome` eram VARCHAR(50); no banco local e no código
-- (DATABASE.sql, login com Google/Microsoft) são VARCHAR(150). Em modo strict, um nome maior
-- que 50 caracteres vindo do Google ou da Microsoft falharia (erro 1406).
--
-- Só AUMENTA as colunas (nada é cortado ou apagado) e mantém a collation de cada uma.
-- Seguro para rodar mais de uma vez: só altera se a coluna ainda for menor que 150.
-- Como usar: phpMyAdmin > selecione o banco do site > aba SQL > cole tudo > Executar.
-- =====================================================================

SET NAMES utf8mb4;

SET @colacao = (SELECT COLLATION_NAME FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user' AND COLUMN_NAME = 'nome');
SET @faz = (SELECT CHARACTER_MAXIMUM_LENGTH < 150 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user' AND COLUMN_NAME = 'nome');
SET @sql = IF(@faz, CONCAT('ALTER TABLE `user` MODIFY `nome` VARCHAR(150) COLLATE ', @colacao, ' NOT NULL'), 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @colacao = (SELECT COLLATION_NAME FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user' AND COLUMN_NAME = 'sobrenome');
SET @faz = (SELECT CHARACTER_MAXIMUM_LENGTH < 150 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user' AND COLUMN_NAME = 'sobrenome');
SET @sql = IF(@faz, CONCAT('ALTER TABLE `user` MODIFY `sobrenome` VARCHAR(150) COLLATE ', @colacao, ' NOT NULL'), 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Conferência: as duas linhas devem mostrar 150
SELECT COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH AS tamanho FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user' AND COLUMN_NAME IN ('nome', 'sobrenome');
