-- =====================================================================
-- MIGRAÇÃO — Progressão de XP mais difícil (04/12/2026) — Espaço em Foco
--
-- 1) Novo XP necessário para cada camada (todas aumentam). Referência: um artigo
--    dá em média ~1.300 XP (3 perguntas), então a Manto pede ~5 artigos, a Crosta ~12,
--    a Atmosfera ~25 ... e o Universo Observável ~580 (mais do que o site tem hoje:
--    é a meta de longo prazo).
--    Só altera a camada se ela ainda tiver o valor ANTIGO (não sobrescreve ajustes manuais).
-- 2) Recalcula o nível (`userlevel`) de todos pela nova fórmula do
--    userScreen/calcularXp.php: XP para o nível N = 1500 × (N − 1)², ou seja,
--    nível = FLOOR(SQRT(XP DIV 1500)) + 1. Usuários podem DESCER de nível.
--    O XP (`userpoints`) não muda. Conquistas já desbloqueadas não são retiradas.
--
-- Seguro para rodar mais de uma vez. Não apaga dados. Faça um backup antes.
-- Como usar: phpMyAdmin > selecione o banco do site > aba SQL > cole tudo > Executar.
-- =====================================================================

SET NAMES utf8mb4;

UPDATE camadas SET xp_necessario = 6000   WHERE id = 2  AND xp_necessario = 1100;
UPDATE camadas SET xp_necessario = 15000  WHERE id = 3  AND xp_necessario = 2684;
UPDATE camadas SET xp_necessario = 32000  WHERE id = 4  AND xp_necessario = 6458;
UPDATE camadas SET xp_necessario = 60000  WHERE id = 5  AND xp_necessario = 16493;
UPDATE camadas SET xp_necessario = 100000 WHERE id = 6  AND xp_necessario = 34245;
UPDATE camadas SET xp_necessario = 150000 WHERE id = 7  AND xp_necessario = 64087;
UPDATE camadas SET xp_necessario = 220000 WHERE id = 8  AND xp_necessario = 122380;
UPDATE camadas SET xp_necessario = 320000 WHERE id = 9  AND xp_necessario = 220398;
UPDATE camadas SET xp_necessario = 750000 WHERE id = 10 AND xp_necessario = 683471;

UPDATE userlevel l
  JOIN userpoints p ON p.emailPoints = l.emailLevel
   SET l.userLevel = FLOOR(SQRT(GREATEST(p.userPoints, 0) DIV 1500)) + 1;

-- Conferência
SELECT id, nome_camada, xp_necessario FROM camadas ORDER BY id;
SELECT l.userLevel AS nivel, COUNT(*) AS usuarios FROM userlevel l GROUP BY l.userLevel ORDER BY l.userLevel;
