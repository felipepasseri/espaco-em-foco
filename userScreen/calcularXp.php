<?php
/**
 * Progressão de nível (desde 04/12/2026): curva QUADRÁTICA.
 *
 * XP total acumulado para chegar ao nível N = NIVEL_XP_BASE × (N − 1)².
 * O XP nunca é zerado. Com NIVEL_XP_BASE = 1500:
 *
 *   Nível 1 → 0      Nível 2 → 1.500    Nível 3 → 6.000    Nível 5 → 24.000
 *   Nível 10 → 121.500    Nível 15 → 294.000    Nível 20 → 541.500
 *
 * Um artigo dá em média ~630 XP (3 perguntas: fácil 100, médio 250, difícil 360) e as missões
 * de um dia, mais ou menos o mesmo. Só com artigos, o nível 2 pede ~3, o 5 ~38 e o 10 ~190. A curva anterior (500 × 1,2ⁿ,
 * exponencial) dava o nível 3 com um único artigo.
 * Se mudar a fórmula, recalcule `userlevel` de todos (ver migracao-progressao-xp-2026-12-04.sql).
 */
const NIVEL_XP_BASE = 1500;

/** XP TOTAL acumulado necessário para alcançar o nível informado. */
function xpNecessario($nivel)
{
    $n = max(1, (int) $nivel);
    return NIVEL_XP_BASE * ($n - 1) * ($n - 1);
}

/** XP necessário APENAS para passar do nível informado ao seguinte (delta da barra de progresso). */
function xpParaProximoNivel($nivel)
{
    return xpNecessario((int) $nivel + 1) - xpNecessario($nivel);
}

/** Nível do usuário a partir do XP total acumulado. */
function calcularNivelPorXP($xpTotal)
{
    $xpTotal = max(0, (int) $xpTotal);
    $nivel = (int) floor(sqrt($xpTotal / NIVEL_XP_BASE)) + 1;
    // Corrige possíveis arredondamentos da raiz nas fronteiras exatas.
    while ($nivel > 1 && xpNecessario($nivel) > $xpTotal) {
        $nivel--;
    }
    while (xpNecessario($nivel + 1) <= $xpTotal) {
        $nivel++;
    }
    return $nivel;
}

/**
 * Formata o XP para exibição:
 * - Abaixo de 1000: mostra o número inteiro (ex: 750)
 * - 1000 a 999999: mostra em "k" (ex: 1.5k, 150.8k)
 * - 1000000+: mostra em "M" (ex: 1.2M)
 */
function formatarXP($xp)
{
    $xp = (int) $xp;

    if ($xp < 1000) {
        return (string) $xp;
    }

    if ($xp < 1000000) {
        $valor = $xp / 1000;
        // Remove casas decimais desnecessárias (ex: 2.0k → 2k)
        if (fmod($valor, 1) == 0) {
            return number_format($valor, 0) . 'k';
        }
        return number_format($valor, 1, '.', '') . 'k';
    }

    $valor = $xp / 1000000;
    if (fmod($valor, 1) == 0) {
        return number_format($valor, 0) . 'M';
    }
    return number_format($valor, 1, '.', '') . 'M';
}
