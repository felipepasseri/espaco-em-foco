<?php
/**
 * Orquestração da pré-moderação (camada de aplicação).
 *
 * Fluxo: conteúdo criado -> AGUARDANDO_IA -> (IA) -> PENDENTE | REPROVADO_IA | ERRO_ANALISE
 *        -> (administrador) -> APROVADO | REPROVADO_ADM
 *
 * Garantias:
 *  - a IA nunca aprova: no máximo leva a PENDENTE;
 *  - falha da IA => ERRO_ANALISE (sem publicação) + nova tentativa agendada;
 *  - resultado da IA nunca sobrescreve decisão humana;
 *  - conteúdo alterado durante a análise => resultado descartado e nova análise;
 *  - análise idêntica (mesmo conteúdo, prompt e modelo) é reaproveitada;
 *  - nenhum banimento é aplicado automaticamente.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/politica.php';
require_once __DIR__ . '/regras.php';
require_once __DIR__ . '/esquema.php';
require_once __DIR__ . '/prompt-sistema.php';
require_once __DIR__ . '/conteudo.php';
require_once __DIR__ . '/provedores.php';
require_once __DIR__ . '/repositorio.php';

final class ServicoModeracao
{
    private RepositorioModeracao $repo;
    private ?ProvedorModeracaoIA $provedor;
    private array $cfg;
    private PDO $pdo;

    public function __construct(PDO $pdo, ?ProvedorModeracaoIA $provedor = null, ?array $cfg = null)
    {
        $this->pdo = $pdo;
        $this->repo = new RepositorioModeracao($pdo);
        $this->cfg = $cfg ?? moderacaoConfig();
        $this->provedor = $provedor; // criado sob demanda (enfileirar não precisa da IA)
    }

    private function provedor(): ProvedorModeracaoIA
    {
        if (!$this->provedor) {
            $this->provedor = criarProvedorModeracao($this->cfg);
        }
        return $this->provedor;
    }

    private static function validarTipo(string $tipo): void
    {
        if (!in_array($tipo, MODERACAO_TIPOS_CONTEUDO, true)) {
            throw new InvalidArgumentException('Tipo de conteúdo inválido.');
        }
    }

    /** Novo conteúdo: entra na fila (use dentro da transação de criação). */
    public function enfileirarNovo(string $tipo, int $id): void
    {
        self::validarTipo($tipo);
        $this->repo->enfileirarNovo($tipo, $id);
    }

    /**
     * Gancho para EDIÇÃO de conteúdo: deve ser chamado por qualquer funcionalidade
     * futura que altere título, texto, imagens ou quiz de um post/artigo.
     * O conteúdo sai de publicação e passa de novo pela moderação.
     */
    public function conteudoEditado(string $tipo, int $id): void
    {
        self::validarTipo($tipo);
        $this->repo->reenfileirar($tipo, $id);
    }

    /** Administrador pede nova análise automática (ex.: após falha ou ajuste do prompt). */
    public function solicitarReanalise(string $tipo, int $id): void
    {
        self::validarTipo($tipo);
        $estado = $this->repo->estado($tipo, $id);
        if ($estado && in_array($estado['status'], ['APROVADO', 'REPROVADO_ADM'], true)) {
            throw new DomainException('Conteúdo já decidido pela administração.', 409);
        }
        $this->repo->reenfileirar($tipo, $id);
    }

    /**
     * Analisa um conteúdo. Retorna o status resultante (ou o atual, se nada mudou).
     * Nunca lança exceção de provedor: falhas viram ERRO_ANALISE.
     */
    public function processar(string $tipo, int $id, bool $ignorarAgenda = false): string
    {
        self::validarTipo($tipo);

        if (!$this->cfg['habilitada']) {
            return $this->repo->estado($tipo, $id)['status'] ?? 'AGUARDANDO_IA';
        }

        $trava = (int) ceil($this->cfg['timeout_seg'] * ($this->cfg['max_retries_sdk'] + 1)) + 60;
        if (!$this->repo->reivindicar($tipo, $id, $trava, $ignorarAgenda)) {
            return $this->repo->estado($tipo, $id)['status'] ?? 'AGUARDANDO_IA';
        }

        $pdo = $this->repo->pdo();
        $pacote = null;
        try {
            $pacote = moderacaoMontarPacote($pdo, $tipo, $id);
            if (!$pacote) {
                $this->repo->liberarTrava($tipo, $id);
                return 'AGUARDANDO_IA';
            }

            $modelo = $this->provedor()->modelo();

            // 1) Reaproveita análise idêntica (sem custo)
            $existente = $this->repo->analiseReutilizavel($pacote->hash, moderacaoVersaoAnalise($this->cfg), $modelo);
            if ($existente) {
                $status = moderacaoStatusPorDecisao($existente['decisao_aplicada']);
                $this->repo->aplicarResultadoIA($tipo, $id, $status, (int) $existente['id'], $pacote->hash);
                return $status;
            }

            // 2) Controle de custo diário
            if ($this->repo->chamadasApiHoje() >= $this->cfg['limite_diario']) {
                error_log("[moderacao] Limite diário de análises atingido; {$tipo}#{$id} continua na fila.");
                $this->repo->liberarTrava($tipo, $id, date('Y-m-d 00:05:00', strtotime('+1 day')));
                return 'AGUARDANDO_IA';
            }

            // 3) Chamada à IA
            $inicio = microtime(true);
            $resposta = $this->provedor()->analisar(moderacaoPromptSistema(), $pacote->blocosParaIA(), esquemaRespostaModeracao(), $pacote);
            $duracao = (int) round((microtime(true) - $inicio) * 1000);

            $base = [
                'tipo' => $tipo, 'id' => $id, 'hash' => $pacote->hash, 'chamou_api' => true,
                'modelo' => $modelo, 'modelo_resposta' => $resposta->modeloResposta,
                'versao_prompt' => moderacaoVersaoAnalise($this->cfg), 'uso' => $resposta->uso,
                'custo' => !empty($this->cfg['nivel_gratuito']) ? 0.0 : estimarCustoModeracao($resposta->modeloResposta ?: $modelo, $resposta->uso),
                'duracao_ms' => $duracao, 'id_requisicao' => $resposta->idRequisicao,
            ];

            // 4) Conteúdo mudou durante a análise? Descarta e analisa de novo.
            $atual = moderacaoMontarPacote($pdo, $tipo, $id);
            if (!$atual || $atual->hash !== $pacote->hash) {
                $this->repo->registrarAnalise($base + ['resultado' => 'DESCARTADA', 'motivo_ajuste' => 'Conteúdo alterado durante a análise.']);
                $this->repo->liberarTrava($tipo, $id);
                return 'AGUARDANDO_IA';
            }

            // 5) Recusa do próprio modelo => revisão humana obrigatória
            if ($resposta->recusa) {
                $idAnalise = $this->repo->registrarAnalise($base + [
                    'resultado' => 'RECUSA_MODELO', 'decisao_aplicada' => 'FLAG_FOR_REVIEW',
                    'resumo' => 'O modelo de IA se recusou a analisar este conteúdo. Revisão humana necessária.',
                    'motivo_ajuste' => 'Recusa do modelo tratada como FLAG_FOR_REVIEW.',
                ]);
                $this->repo->aplicarResultadoIA($tipo, $id, 'PENDENTE', $idAnalise, $pacote->hash);
                return 'PENDENTE';
            }

            // 6) Validação rigorosa da saída estruturada
            $validada = validarRespostaModeracao($resposta->json, $pacote->referencias);
            $r = $validada['resposta'];

            // 7) Regras de negócio
            $regra = moderacaoAplicarRegras($r, [
                'referencias_invalidas' => $validada['referencias_invalidas'],
                'imagens_nao_analisadas' => $pacote->imagensNaoAnalisadas,
            ]);
            $status = moderacaoStatusPorDecisao($regra['decisao']);

            $idAnalise = $this->repo->registrarAnalise($base + [
                'resultado' => 'CONCLUIDA',
                'decisao_modelo' => $r['decision'], 'decisao_aplicada' => $regra['decisao'],
                'confianca' => $r['confidence'], 'severidade' => $r['severity'],
                'categorias' => $r['categories'], 'violacoes' => $r['violations'],
                'resumo' => self::resumoComVideos($r['summary'], $pacote), 'motivo_ajuste' => $regra['motivo_ajuste'],
            ]);
            $this->repo->aplicarResultadoIA($tipo, $id, $status, $idAnalise, $pacote->hash);
            return $status;
        } catch (FalhaProvedorIA $e) {
            return $this->falha($tipo, $id, $pacote, $e->codigo, $e->getMessage(), $e->retentavel, $e->chamouApi);
        } catch (RespostaIAInvalidaException $e) {
            return $this->falha($tipo, $id, $pacote, 'resposta_invalida', $e->getMessage(), true, true);
        } catch (Throwable $e) {
            return $this->falha($tipo, $id, $pacote, 'erro_interno', $e->getMessage(), true, false);
        }
    }

    /** Vídeos não são analisados por nenhum provedor: o resumo avisa o administrador. */
    private static function resumoComVideos(?string $resumo, PacoteModeracao $pacote): ?string
    {
        if (!$pacote->videosNaoAnalisados) {
            return $resumo;
        }
        $aviso = 'Vídeos não são analisados pela IA (' . count($pacote->videosNaoAnalisados) . '): assista antes de aprovar.';
        return mb_substr(trim(($resumo ?? '') . ' ' . $aviso), 0, 1000);
    }

    private function falha(string $tipo, int $id, ?PacoteModeracao $pacote, string $codigo, string $detalhe, bool $retentavel, bool $chamouApi): string
    {
        error_log("[moderacao] {$tipo}#{$id} falhou ({$codigo}).");
        try {
            $estado = $this->repo->estado($tipo, $id);
            $tentativas = (int) ($estado['tentativas_ia'] ?? 0) + 1;
            $idAnalise = $this->repo->registrarAnalise([
                'tipo' => $tipo, 'id' => $id, 'hash' => $pacote->hash ?? str_repeat('0', 64),
                'resultado' => 'ERRO', 'chamou_api' => $chamouApi,
                'modelo' => $this->cfg['modelo'], 'versao_prompt' => moderacaoVersaoAnalise($this->cfg),
                'erro_codigo' => $codigo, 'erro_detalhe' => $detalhe,
            ]);
            $esgotou = !$retentavel || $tentativas >= $this->cfg['max_tentativas'];
            $this->repo->registrarErroIA(
                $tipo,
                $id,
                $codigo,
                $esgotou ? null : moderacaoEsperaTentativaMin($tentativas),
                $idAnalise,
                $esgotou
            );
        } catch (Throwable $e) {
            error_log('[moderacao] Falha ao registrar erro: ' . $e->getMessage());
            $this->repo->liberarTrava($tipo, $id);
        }
        return 'ERRO_ANALISE';
    }

    /** Processa a fila (cron). */
    public function processarFila(?int $limite = null): array
    {
        $resumo = [];
        foreach ($this->repo->listarFila($limite ?? $this->cfg['max_por_execucao'], $this->cfg['max_tentativas']) as $item) {
            $status = $this->processar($item['tipo_conteudo'], (int) $item['id_conteudo']);
            $resumo[] = ['tipo' => $item['tipo_conteudo'], 'id' => (int) $item['id_conteudo'], 'status' => $status];
        }
        return $resumo;
    }

    /**
     * Decisão do administrador (aprovar/reprovar), inclusive revertendo a IA.
     * O parecer original da IA permanece intacto em moderacao_analise_ia.
     *
     * @throws DomainException (código = status HTTP sugerido)
     */
    public function registrarDecisaoAdmin(string $tipo, int $id, string $acao, ?string $justificativa, string $adminEmail): array
    {
        self::validarTipo($tipo);
        $mapa = ['aprovar' => 'APROVADO', 'reprovar' => 'REPROVADO'];
        if (!isset($mapa[$acao])) {
            throw new DomainException('Ação inválida.', 400);
        }
        $decisao = $mapa[$acao];
        $justificativa = trim((string) $justificativa);
        if (mb_strlen($justificativa) > 500) {
            throw new DomainException('A justificativa deve ter no máximo 500 caracteres.', 400);
        }
        if (!$this->repo->conteudoExiste($tipo, $id)) {
            throw new DomainException('Conteúdo não encontrado.', 404);
        }

        $resultado = $this->repo->registrarDecisaoAdm($tipo, $id, $decisao, $justificativa !== '' ? $justificativa : null, $adminEmail,
            static function (array $atual) use ($decisao, $justificativa) {
                if (!in_array($atual['status'], MODERACAO_STATUS_DECIDIVEIS, true)) {
                    throw new DomainException('Este conteúdo já foi decidido pela administração.', 409);
                }
                if (moderacaoJustificativaObrigatoria($atual['status'], $decisao) && mb_strlen($justificativa) < 5) {
                    throw new DomainException($decisao === 'REPROVADO'
                        ? 'Informe a justificativa da recusa (ela será exibida ao autor).'
                        : 'Informe a justificativa para reverter a recusa automática da IA.', 422);
                }
            });

        // Conteúdo aprovado conta para as conquistas do autor (fora da transação da decisão;
        // uma falha aqui só vai para o log). O autor vê a notificação ao abrir o site.
        if ($resultado['novo_status'] === 'APROVADO' && !$this->pdo->inTransaction()) {
            $this->verificarConquistasDoAutor($tipo, $id);
        }
        return $resultado;
    }

    private function verificarConquistasDoAutor(string $tipo, int $id): void
    {
        require_once __DIR__ . '/../conquistas/servico.php';
        try {
            if ($tipo === 'post') {
                $stmt = $this->pdo->prepare('SELECT nome_usuario_post FROM postagens_forum WHERE id = ?');
                $stmt->execute([$id]);
                $email = ServicoConquistas::emailPorNomeUsuario($this->pdo, $stmt->fetchColumn() ?: null);
                // Comentários e curtidas no post só passam a contar depois da aprovação
                ServicoConquistas::verificarSemFalhar($this->pdo, $email, ['posts_aprovados', 'curtidas_recebidas']);
            } else {
                $stmt = $this->pdo->prepare('SELECT autor_email FROM artigo WHERE id = ?');
                $stmt->execute([$id]);
                ServicoConquistas::verificarSemFalhar($this->pdo, $stmt->fetchColumn() ?: null, ['artigos_aprovados']);
            }
        } catch (Throwable $e) {
            error_log('[conquistas] falha após aprovação de ' . $tipo . '#' . $id . ': ' . $e->getMessage());
        }
    }
}
