<?php
/**
 * Configurações das missões: padrões + o que foi alterado no painel (tabela missoes_config).
 * Quantidades, bônus, limites e distribuição valem a partir do PRÓXIMO período, porque são copiados
 * para o período no momento da geração.
 */
const MISSOES_CONFIG_PADRAO = [
    'qtd_diaria' => '3',
    'qtd_semanal' => '5',
    'bonus_diaria' => '150',
    'bonus_semanal' => '500',
    'dist_diaria' => '1,1,1',      // proporção fácil, média, difícil
    'dist_semanal' => '2,2,1',
    'xp_diaria_facil' => '60,120', // recompensa mínima e máxima
    'xp_diaria_medio' => '120,210',
    'xp_diaria_dificil' => '210,300',
    'xp_semanal_facil' => '250,375',
    'xp_semanal_medio' => '375,625',
    'xp_semanal_dificil' => '625,1000',
    'especiais_ativas' => '1',
];

const MISSOES_DIFICULDADES_ORDEM = ['facil', 'medio', 'dificil'];

/** Configuração já interpretada. */
function missoesInterpretarConfig(array $gravado): array
{
    $v = array_merge(MISSOES_CONFIG_PADRAO, array_intersect_key($gravado, MISSOES_CONFIG_PADRAO));
    $lista = static fn(string $chave): array => array_map('intval', explode(',', $v[$chave]));
    $cfg = ['especiais_ativas' => $v['especiais_ativas'] === '1'];
    foreach (['diaria', 'semanal'] as $tipo) {
        $cfg['qtd'][$tipo] = max(1, (int) $v["qtd_$tipo"]);
        $cfg['bonus'][$tipo] = max(0, (int) $v["bonus_$tipo"]);
        $cfg['distribuicao'][$tipo] = array_combine(MISSOES_DIFICULDADES_ORDEM, array_pad(array_slice($lista("dist_$tipo"), 0, 3), 3, 0));
        foreach (MISSOES_DIFICULDADES_ORDEM as $d) {
            [$min, $max] = array_pad($lista("xp_{$tipo}_{$d}"), 2, 0);
            $cfg['limites'][$tipo][$d] = [$min, max($min, $max)];
        }
    }
    return $cfg;
}

/** Reparte a quantidade de missões entre as dificuldades, na proporção configurada (maiores restos). */
function missoesRepartirDificuldades(array $pesos, int $quantidade): array
{
    $soma = array_sum($pesos);
    if ($soma <= 0) {
        $pesos = ['facil' => 1, 'medio' => 1, 'dificil' => 1];
        $soma = 3;
    }
    $cotas = [];
    $restos = [];
    foreach ($pesos as $d => $p) {
        $exato = $quantidade * $p / $soma;
        $cotas[$d] = (int) floor($exato);
        $restos[$d] = $exato - floor($exato);
    }
    arsort($restos);
    $falta = $quantidade - array_sum($cotas);
    foreach (array_keys($restos) as $d) {
        if ($falta-- <= 0) {
            break;
        }
        $cotas[$d]++;
    }
    $lista = [];
    foreach ($cotas as $d => $n) {
        $lista = array_merge($lista, $n > 0 ? array_fill(0, $n, $d) : []);
    }
    return $lista;
}
