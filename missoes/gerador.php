<?php
/**
 * Geração procedural das missões de um período, a partir dos modelos ativos. Sem IA.
 *
 * 1. Cada vaga do período aceita algumas categorias (ver VAGAS) e recebe uma dificuldade, na proporção
 *    configurada no painel.
 * 2. Para cada vaga sorteia-se um modelo, um objetivo e, se for o caso, um tópico, sempre dentro do
 *    conteúdo que existe no site (missoesCapacidade).
 * 3. Se a vaga não puder ser preenchida com todas as regras, elas são afrouxadas uma a uma (NIVEIS).
 *    Três nunca são afrouxadas: modelo ativo, objetivo possível e missões diferentes entre si.
 * 4. São montados vários conjuntos e fica o que menos precisou afrouxar.
 */
require_once __DIR__ . '/metricas.php';
require_once __DIR__ . '/config.php';

final class GeradorMissoes
{
    private const VAGAS = [
        'diaria' => [['aprendizagem'], ['desempenho', 'exploracao'], ['aprendizagem', 'participacao', 'exploracao']],
        'semanal' => [['aprendizagem'], ['aprendizagem'], ['desempenho'], ['participacao', 'exploracao'], ['dedicacao']],
    ];
    /** Vagas além das previstas acima (quando o administrador aumenta a quantidade). */
    private const VAGA_EXTRA = ['aprendizagem', 'desempenho', 'exploracao', 'participacao'];

    /** Regras exigidas em cada nível, do mais rígido ao mais flexível. */
    private const NIVEIS = [
        ['categoria', 'dificuldade', 'recente', 'familia'],
        ['categoria', 'recente', 'familia'],
        ['categoria', 'familia'],
        ['recente', 'familia'],
        ['familia'],
        [],
    ];
    private const TENTATIVAS = 40;

    private \Random\Randomizer $sorteio;

    /**
     * @param array $conteudo RepositorioMissoes::conteudoDisponivel()
     * @param array $cfg      missoesInterpretarConfig()
     */
    public function __construct(private array $conteudo, private array $cfg, ?\Random\Randomizer $sorteio = null)
    {
        $this->sorteio = $sorteio ?? new \Random\Randomizer();
    }

    /**
     * @param array $modelos  modelos ativos da periodicidade
     * @param array $recentes RepositorioMissoes::usadosRecentemente()
     * @return array missões prontas para gravar (sem período nem datas)
     */
    public function gerar(string $tipo, array $modelos, array $recentes, int $diasRestantes): array
    {
        $conteudo = $this->conteudo + ['dias_restantes' => $diasRestantes, 'qtd_diaria' => $this->cfg['qtd']['diaria']];
        $quantidade = $this->cfg['qtd'][$tipo];
        $vagas = array_slice(self::VAGAS[$tipo], 0, $quantidade);
        while (count($vagas) < $quantidade) {
            $vagas[] = self::VAGA_EXTRA;
        }
        $dificuldades = missoesRepartirDificuldades($this->cfg['distribuicao'][$tipo], $quantidade);

        $melhor = [];
        $menorCusto = PHP_INT_MAX;
        for ($i = 0; $i < self::TENTATIVAS && $menorCusto > 0; $i++) {
            [$missoes, $custo] = $this->montarConjunto($tipo, $vagas, $this->sorteio->shuffleArray($dificuldades), $modelos, $recentes, $conteudo);
            if ($custo < $menorCusto) {
                [$melhor, $menorCusto] = [$missoes, $custo];
            }
        }
        return $melhor;
    }

    /** @return array{0: array, 1: int} missões e custo (quanto as regras foram afrouxadas) */
    private function montarConjunto(string $tipo, array $vagas, array $dificuldades, array $modelos, array $recentes, array $conteudo): array
    {
        $escolhidas = [];
        $custo = 0;
        foreach ($vagas as $i => $categorias) {
            $missao = null;
            foreach (self::NIVEIS as $nivel => $regras) {
                $missao = $this->escolher($tipo, $regras, $categorias, $dificuldades[$i], $modelos, $escolhidas, $recentes, $conteudo);
                if ($missao) {
                    $custo += $nivel;
                    break;
                }
            }
            if ($missao) {
                $escolhidas[] = $missao;
            } else {
                $custo += 100; // vaga vazia: só se não houver mesmo nenhum modelo viável
            }
        }
        return [$escolhidas, $custo];
    }

    private function escolher(string $tipo, array $regras, array $categorias, string $dificuldade, array $modelos, array $escolhidas, array $recentes, array $conteudo): ?array
    {
        $familias = array_map(static fn($m) => missoesMetrica($m['tipo_objetivo'])['familia'], $escolhidas);
        $topicosUsados = array_column($escolhidas, 'id_topico');

        foreach ($this->sorteio->shuffleArray($modelos) as $modelo) {
            $metrica = missoesMetrica($modelo['tipo_objetivo']);
            if (!$metrica || !in_array($tipo, $metrica['periodicidades'], true) || !isset(MISSOES_CATEGORIAS[$modelo['categoria']])) {
                continue;
            }
            if (in_array('categoria', $regras, true) && !in_array($modelo['categoria'], $categorias, true)) {
                continue;
            }
            if (in_array('dificuldade', $regras, true) && $modelo['dificuldade'] !== $dificuldade) {
                continue;
            }
            $usadoHa = $recentes['modelos'][$modelo['id_modelo']] ?? PHP_INT_MAX;
            if (in_array('recente', $regras, true) && $usadoHa <= $modelo['intervalo_minimo']) {
                continue;
            }
            if (in_array('familia', $regras, true) && in_array($metrica['familia'], $familias, true)) {
                continue;
            }
            $missao = $this->montar($modelo, $conteudo, $topicosUsados, array_keys($recentes['topicos']));
            if (!$missao) {
                continue;
            }
            // Nunca duas missões com o mesmo objetivo (mesma métrica e mesmo tópico) no período
            foreach ($escolhidas as $e) {
                if ($e['id_modelo'] === $missao['id_modelo'] || ($e['tipo_objetivo'] === $missao['tipo_objetivo'] && $e['id_topico'] === $missao['id_topico'])) {
                    continue 2;
                }
            }
            return $missao;
        }
        return null;
    }

    /** Aplica um modelo: sorteia tópico e objetivo viáveis. null = impossível com o conteúdo atual. */
    private function montar(array $modelo, array $conteudo, array $topicosUsados = [], array $topicosRecentes = []): ?array
    {
        if (!$modelo['objetivos']) {
            return null;
        }
        $idTopico = null;
        if ($modelo['utilizar_topico']) {
            $minimo = min($modelo['objetivos']);
            $viaveis = array_values(array_filter(array_keys($conteudo['topicos']), static fn($id) => !in_array($id, $topicosUsados, true)
                && missoesCapacidade($modelo['tipo_objetivo'], $conteudo, $id) >= $minimo));
            $novos = array_values(array_diff($viaveis, $topicosRecentes));
            $viaveis = $novos ?: $viaveis;
            if (!$viaveis) {
                return null;
            }
            $idTopico = $viaveis[$this->sorteio->getInt(0, count($viaveis) - 1)];
        }
        $maximo = missoesCapacidade($modelo['tipo_objetivo'], $conteudo, $idTopico);
        $objetivos = array_values(array_filter($modelo['objetivos'], static fn($o) => $o <= $maximo));
        if (!$objetivos) {
            return null;
        }
        $objetivo = $objetivos[$this->sorteio->getInt(0, count($objetivos) - 1)];
        return [
            'tipo' => $modelo['periodicidade'],
            'id_modelo' => $modelo['id_modelo'],
            'nome' => $modelo['nome'],
            'descricao' => mb_substr(missoesDescricao($modelo['descricao'], $objetivo, $idTopico !== null ? $conteudo['topicos'][$idTopico]['nome'] : null), 0, 255),
            'tipo_objetivo' => $modelo['tipo_objetivo'],
            'objetivo' => $objetivo,
            'recompensa_xp' => self::recompensa($modelo, $objetivo, $this->cfg),
            'dificuldade' => $modelo['dificuldade'],
            'categoria' => $modelo['categoria'],
            'id_topico' => $idTopico,
            'icone' => $modelo['icone'],
        ];
    }

    /** XP = base + unidade × objetivo, dentro dos limites da periodicidade e da dificuldade. */
    public static function recompensa(array $modelo, int $objetivo, array $cfg): int
    {
        [$min, $max] = $cfg['limites'][$modelo['periodicidade']][$modelo['dificuldade']];
        return max($min, min($max, $modelo['xp_base'] + $modelo['xp_por_unidade'] * $objetivo));
    }

    /** Exemplos de missões de um modelo para o painel (um por objetivo). 'possivel' = viável com o conteúdo atual. */
    public function exemplos(array $modelo): array
    {
        $conteudo = $this->conteudo + ['dias_restantes' => $modelo['periodicidade'] === 'semanal' ? 7 : 1, 'qtd_diaria' => $this->cfg['qtd']['diaria']];
        $exemplos = [];
        foreach ($modelo['objetivos'] as $objetivo) {
            $um = $this->montar(array_merge($modelo, ['objetivos' => [$objetivo]]), $conteudo);
            $exemplos[] = [
                'descricao' => $um['descricao'] ?? missoesDescricao($modelo['descricao'], $objetivo, $modelo['utilizar_topico'] ? '(tópico)' : null),
                'xp' => self::recompensa($modelo, $objetivo, $this->cfg),
                'possivel' => $um !== null,
            ];
        }
        return $exemplos;
    }
}
