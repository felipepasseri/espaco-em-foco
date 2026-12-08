<?php
/**
 * Concessão de XP: o ÚNICO ponto do site que soma XP (quiz e missões).
 *
 * Camada e ranking são calculados na leitura, a partir de userpoints; o nível é gravado em userlevel
 * e só sobe. Deve ser chamada dentro da transação da atividade que gerou o XP; quem chama verifica as
 * conquistas depois do commit.
 */
require_once __DIR__ . '/../userScreen/calcularXp.php';

/** @return array{xp_total: int, upou_de_nivel: bool, novo_nivel: int} novo_nivel = 0 quando não subiu */
function concederXp(PDO $pdo, string $email, int $xp): array
{
    if ($xp > 0) {
        $stmt = $pdo->prepare('UPDATE userpoints SET userPoints = userPoints + ? WHERE emailPoints = ?');
        $stmt->execute([$xp, $email]);
        if ($stmt->rowCount() === 0) {
            $pdo->prepare('INSERT INTO userpoints (emailPoints, userPoints) VALUES (?, ?) ON DUPLICATE KEY UPDATE userPoints = userPoints + ?')
                ->execute([$email, $xp, $xp]);
        }
    }

    $stmt = $pdo->prepare('SELECT userPoints FROM userpoints WHERE emailPoints = ?');
    $stmt->execute([$email]);
    $total = (int) $stmt->fetchColumn();
    $nivel = calcularNivelPorXP($total);

    $subiu = false;
    if ($xp > 0) {
        $stmt = $pdo->prepare('UPDATE userlevel SET userLevel = ? WHERE emailLevel = ? AND userLevel < ?');
        $stmt->execute([$nivel, $email, $nivel]);
        $subiu = $stmt->rowCount() > 0;
    }
    return ['xp_total' => $total, 'upou_de_nivel' => $subiu, 'novo_nivel' => $subiu ? $nivel : 0];
}
