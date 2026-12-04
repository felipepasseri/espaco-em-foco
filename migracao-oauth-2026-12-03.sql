-- =====================================================================
-- MIGRAÇÃO — Login com Google e Microsoft (03/12/2026) — Espaço em Foco
-- Cria a tabela `user_oauth`: cada linha liga uma conta do site a uma conta do Google ou da
-- Microsoft (pelo identificador "sub" que o provedor dá a essa pessoa neste app).
--
-- Seguro para rodar mais de uma vez (CREATE TABLE IF NOT EXISTS). Não altera nem apaga dados.
-- Como usar: phpMyAdmin > selecione o banco do site > aba SQL > cole tudo > Executar.
-- =====================================================================

SET NAMES utf8mb4;

-- Mesma collation da tabela `user` (exigência da chave estrangeira em coluna de texto):
-- utf8mb4_0900_ai_ci na HostGator (MySQL 8), utf8mb4_general_ci no XAMPP.
SET @colacao = (SELECT TABLE_COLLATION FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user');

SET @sql = CONCAT('CREATE TABLE IF NOT EXISTS `user_oauth` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `email_usuario` VARCHAR(150) NOT NULL COMMENT ''Conta do site'',
  `provedor` VARCHAR(20) NOT NULL COMMENT ''google | microsoft'',
  `sujeito` VARCHAR(255) NOT NULL COMMENT ''Claim sub do ID token: id estável da pessoa neste app'',
  `email_provedor` VARCHAR(150) DEFAULT NULL COMMENT ''E-mail informado pelo provedor no vínculo (só referência)'',
  `data_vinculo` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ultimo_acesso` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_oauth_sujeito` (`provedor`, `sujeito`),
  KEY `idx_oauth_usuario` (`email_usuario`),
  CONSTRAINT `fk_oauth_usuario` FOREIGN KEY (`email_usuario`) REFERENCES `user` (`email`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=', @colacao);
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Conferência: deve mostrar 1
SELECT COUNT(*) AS tabela_user_oauth_criada FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_oauth';
