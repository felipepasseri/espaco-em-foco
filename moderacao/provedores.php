<?php
/**
 * Integração com o provedor de IA.
 *
 * ProvedorModeracaoIA é a fronteira entre a regra de negócio (ServicoModeracao) e
 * o detalhe de infraestrutura (SDK/HTTP). Implementações:
 *  - ProvedorClaude:   produção — SDK oficial anthropic-ai/sdk (composer).
 *  - ProvedorSimulado: testes automatizados e simulação de falhas.
 */

require_once __DIR__ . '/config.php';

/** Falha do provedor. $retentavel indica se faz sentido tentar novamente depois. */
class FalhaProvedorIA extends RuntimeException
{
    public string $codigo;
    public bool $retentavel;
    public bool $chamouApi;

    public function __construct(string $codigo, string $mensagem, bool $retentavel, bool $chamouApi = false, ?Throwable $anterior = null)
    {
        parent::__construct($mensagem, 0, $anterior);
        $this->codigo = $codigo;
        $this->retentavel = $retentavel;
        $this->chamouApi = $chamouApi;
    }
}

final class RespostaProvedorIA
{
    /** @var mixed JSON decodificado (null em recusa) */
    public $json;
    public bool $recusa;
    public ?string $stopReason;
    public ?string $modeloResposta;
    public ?string $idRequisicao;
    /** @var array{entrada:?int, saida:?int, cache_leitura:?int, cache_escrita:?int} */
    public array $uso;

    public function __construct($json, bool $recusa, ?string $stopReason, ?string $modeloResposta, ?string $idRequisicao, array $uso)
    {
        $this->json = $json;
        $this->recusa = $recusa;
        $this->stopReason = $stopReason;
        $this->modeloResposta = $modeloResposta;
        $this->idRequisicao = $idRequisicao;
        $this->uso = $uso;
    }
}

interface ProvedorModeracaoIA
{
    public function modelo(): string;

    /**
     * @param array $blocos  blocos neutros de PacoteModeracao::blocosParaIA()
     * @param array $esquema JSON Schema da resposta
     * @throws FalhaProvedorIA
     */
    public function analisar(string $promptSistema, array $blocos, array $esquema, ?PacoteModeracao $pacote = null): RespostaProvedorIA;
}

/* =========================================================================
   Claude (SDK oficial)
   ========================================================================= */
final class ProvedorClaude implements ProvedorModeracaoIA
{
    private array $cfg;

    /** @var object|null cliente HTTP PSR-18 injetado (testes); null = Guzzle com o timeout da configuração */
    private $transporter;

    public function __construct(?array $cfg = null, $transporter = null)
    {
        $this->cfg = $cfg ?? moderacaoConfig();
        $this->transporter = $transporter;
    }

    public function modelo(): string
    {
        return $this->cfg['modelo'];
    }

    /** Lê um valor de objeto do SDK como texto (string ou enum). */
    private static function texto($valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        if (is_string($valor)) {
            return $valor;
        }
        if ($valor instanceof BackedEnum) {
            return (string) $valor->value;
        }
        return is_scalar($valor) ? (string) $valor : null;
    }

    private function converterBlocos(array $blocos): array
    {
        $saida = [];
        foreach ($blocos as $b) {
            if ($b['type'] === 'image') {
                $saida[] = [
                    'type' => 'image',
                    'source' => ['type' => 'base64', 'mediaType' => $b['media_type'], 'data' => $b['data_base64']],
                ];
            } else {
                $saida[] = ['type' => 'text', 'text' => $b['text']];
            }
        }
        return $saida;
    }

    public function analisar(string $promptSistema, array $blocos, array $esquema, ?PacoteModeracao $pacote = null): RespostaProvedorIA
    {
        $autoload = __DIR__ . '/../vendor/autoload.php';
        if (!is_file($autoload)) {
            throw new FalhaProvedorIA('sdk_ausente', 'SDK anthropic-ai/sdk não instalado (vendor/autoload.php ausente).', true);
        }
        require_once $autoload;
        if (!class_exists(\Anthropic\Client::class)) {
            throw new FalhaProvedorIA('sdk_ausente', 'Classe Anthropic\\Client indisponível.', true);
        }
        if (empty($this->cfg['api_key'])) {
            throw new FalhaProvedorIA('chave_ausente', 'ANTHROPIC_API_KEY não configurada.', true);
        }

        // O timeout é aplicado pelo cliente HTTP (Guzzle) usado como transporter do SDK.
        $transporter = $this->transporter ?? (class_exists(\GuzzleHttp\Client::class)
            ? new \GuzzleHttp\Client(['timeout' => $this->cfg['timeout_seg'], 'connect_timeout' => 10])
            : null);

        $client = new \Anthropic\Client(
            apiKey: $this->cfg['api_key'],
            requestOptions: \Anthropic\RequestOptions::with(
                timeout: (float) $this->cfg['timeout_seg'],
                maxRetries: (int) $this->cfg['max_retries_sdk'],
                transporter: $transporter,
            ),
        );

        $parametros = [
            'model' => $this->cfg['modelo'],
            'maxTokens' => (int) $this->cfg['max_tokens'],
            // Prompt de sistema estável + cache de prompt (reduz custo das análises seguintes)
            'system' => [['type' => 'text', 'text' => $promptSistema, 'cacheControl' => ['type' => 'ephemeral']]],
            'messages' => [['role' => 'user', 'content' => $this->converterBlocos($blocos)]],
            'outputConfig' => [
                'effort' => $this->cfg['esforco'],
                'format' => ['type' => 'json_schema', 'schema' => $esquema],
            ],
        ];

        try {
            if ($this->cfg['fallback_recusa']) {
                // Fallback no servidor quando o modelo recusa a requisição (beta). "default" usa a
                // configuração do próprio modelo; em modelos sem suporte, roda só no modelo pedido.
                $mensagem = $client->beta->messages->create(
                    ...$parametros,
                    fallbacks: 'default',
                    betas: ['server-side-fallback-2026-07-01'],
                );
            } else {
                $mensagem = $client->messages->create(...$parametros);
            }
        } catch (\Anthropic\Core\Exceptions\AuthenticationException $e) {
            throw new FalhaProvedorIA('autenticacao', 'Chave da API recusada.', true, true, $e);
        } catch (\Anthropic\Core\Exceptions\PermissionDeniedException $e) {
            throw new FalhaProvedorIA('permissao', 'Sem permissão para o modelo.', true, true, $e);
        } catch (\Anthropic\Core\Exceptions\NotFoundException $e) {
            throw new FalhaProvedorIA('modelo_invalido', 'Modelo não encontrado.', true, true, $e);
        } catch (\Anthropic\Core\Exceptions\BadRequestException $e) {
            throw new FalhaProvedorIA('requisicao_invalida', 'Requisição inválida: ' . $e->getMessage(), false, true, $e);
        } catch (\Anthropic\Core\Exceptions\RateLimitException $e) {
            throw new FalhaProvedorIA('limite_taxa', 'Limite de requisições atingido.', true, true, $e);
        } catch (\Anthropic\Core\Exceptions\InternalServerException $e) {
            throw new FalhaProvedorIA('servidor_ia', 'Erro no servidor da API.', true, true, $e);
        } catch (\Anthropic\Core\Exceptions\APIConnectionException $e) {
            throw new FalhaProvedorIA('conexao', 'Falha de conexão/timeout com a API.', true, true, $e);
        } catch (\Anthropic\Core\Exceptions\APIStatusException $e) {
            $status = isset($e->status) ? (int) $e->status : (int) $e->getCode();
            throw new FalhaProvedorIA('status_' . $status, 'Erro da API: ' . $e->getMessage(), $status >= 500 || $status === 408 || $status === 409, true, $e);
        } catch (\Anthropic\Core\Exceptions\APIException $e) {
            throw new FalhaProvedorIA('conexao', 'Falha na API: ' . $e->getMessage(), true, true, $e);
        }

        $stop = self::texto($mensagem->stopReason ?? null);
        $usoSdk = $mensagem->usage ?? null;
        $uso = [
            'entrada' => isset($usoSdk->inputTokens) ? (int) $usoSdk->inputTokens : null,
            'saida' => isset($usoSdk->outputTokens) ? (int) $usoSdk->outputTokens : null,
            'cache_leitura' => isset($usoSdk->cacheReadInputTokens) ? (int) $usoSdk->cacheReadInputTokens : null,
            'cache_escrita' => isset($usoSdk->cacheCreationInputTokens) ? (int) $usoSdk->cacheCreationInputTokens : null,
        ];
        $modeloResposta = self::texto($mensagem->model ?? null);
        $id = self::texto($mensagem->id ?? null);

        if ($stop === 'refusal') {
            return new RespostaProvedorIA(null, true, $stop, $modeloResposta, $id, $uso);
        }
        if ($stop === 'max_tokens') {
            throw new FalhaProvedorIA('saida_truncada', 'Resposta interrompida por max_tokens.', true, true);
        }

        // Com fallback, pode haver mais de um bloco de texto: usa o último JSON válido.
        $json = null;
        foreach (($mensagem->content ?? []) as $bloco) {
            if (self::texto($bloco->type ?? null) === 'text') {
                $tentativa = json_decode((string) $bloco->text, true);
                if (is_array($tentativa)) {
                    $json = $tentativa;
                }
            }
        }

        return new RespostaProvedorIA($json, false, $stop, $modeloResposta, $id, $uso);
    }
}

/* =========================================================================
   OpenAI (Responses API: POST /v1/responses) via HTTP com Guzzle.
   Structured Outputs: text.format = json_schema com strict = true.
   ========================================================================= */
final class ProvedorOpenAI implements ProvedorModeracaoIA
{
    private const URL = 'https://api.openai.com/v1/responses';

    private array $cfg;
    /** @var object|null cliente HTTP (Guzzle) injetado nos testes */
    private $http;
    /** @var callable(float): void pausa entre tentativas (substituível nos testes) */
    private $pausar;

    public function __construct(?array $cfg = null, $http = null, ?callable $pausar = null)
    {
        $this->cfg = $cfg ?? moderacaoConfig();
        $this->http = $http;
        $this->pausar = $pausar ?? static function (float $seg): void {
            usleep((int) ($seg * 1000000));
        };
    }

    public function modelo(): string
    {
        return $this->cfg['modelo'];
    }

    private function converterBlocos(array $blocos): array
    {
        $detalhe = in_array($this->cfg['detalhe_imagem'] ?? 'high', ['low', 'high', 'auto', 'original'], true)
            ? $this->cfg['detalhe_imagem'] : 'high';
        $saida = [];
        foreach ($blocos as $b) {
            if ($b['type'] === 'image') {
                $saida[] = [
                    'type' => 'input_image',
                    'image_url' => 'data:' . $b['media_type'] . ';base64,' . $b['data_base64'],
                    'detail' => $detalhe,
                ];
            } else {
                $saida[] = ['type' => 'input_text', 'text' => $b['text']];
            }
        }
        return $saida;
    }

    private function corpo(string $promptSistema, array $blocos, array $esquema): array
    {
        return [
            'model' => $this->cfg['modelo'],
            'instructions' => $promptSistema,
            'input' => [['role' => 'user', 'content' => $this->converterBlocos($blocos)]],
            'text' => ['format' => [
                'type' => 'json_schema',
                'name' => 'parecer_moderacao',
                'schema' => $esquema,
                'strict' => true,
            ]],
            'reasoning' => ['effort' => $this->cfg['esforco']],
            'max_output_tokens' => (int) $this->cfg['max_tokens'],
            // Privacidade: o conteúdo dos usuários não fica armazenado na OpenAI
            'store' => false,
            // Prompt de sistema estável + chave fixa => melhor reaproveitamento do cache automático
            'prompt_cache_key' => 'espaco-em-foco-moderacao-' . MODERACAO_PROMPT_VERSAO,
        ];
    }

    /** Converte uma resposta HTTP de erro em FalhaProvedorIA (sem expor dados sensíveis). */
    private static function falhaHttp(int $status, ?array $corpo): FalhaProvedorIA
    {
        $erro = is_array($corpo['error'] ?? null) ? $corpo['error'] : [];
        $codigoApi = (string) ($erro['code'] ?? $erro['type'] ?? '');
        $msg = mb_substr((string) ($erro['message'] ?? ''), 0, 300);
        $detalhe = trim("HTTP $status" . ($codigoApi !== '' ? " [$codigoApi]" : '') . ($msg !== '' ? ": $msg" : ''));

        if ($status === 429 && in_array($codigoApi, ['insufficient_quota', 'credit_balance_exhausted', 'billing_hard_limit_reached'], true)) {
            return new FalhaProvedorIA('cota_esgotada', $detalhe, true, true);
        }
        switch (true) {
            case $status === 401:
                return new FalhaProvedorIA('autenticacao', $detalhe, true, true);
            case $status === 403:
                return new FalhaProvedorIA('permissao', $detalhe, true, true);
            case $status === 404:
                return new FalhaProvedorIA('modelo_invalido', $detalhe, true, true);
            case $status === 400 || $status === 413 || $status === 422:
                return new FalhaProvedorIA('requisicao_invalida', $detalhe, false, true);
            case $status === 429:
                return new FalhaProvedorIA('limite_taxa', $detalhe, true, true);
            case $status >= 500:
                return new FalhaProvedorIA('servidor_ia', $detalhe, true, true);
            default:
                return new FalhaProvedorIA('status_' . $status, $detalhe, $status === 408 || $status === 409, true);
        }
    }

    private static function deveRepetir(FalhaProvedorIA $f): bool
    {
        return in_array($f->codigo, ['limite_taxa', 'servidor_ia', 'conexao'], true) || $f->codigo === 'status_408' || $f->codigo === 'status_409';
    }

    public function analisar(string $promptSistema, array $blocos, array $esquema, ?PacoteModeracao $pacote = null): RespostaProvedorIA
    {
        if (!class_exists(\GuzzleHttp\Client::class)) {
            $autoload = __DIR__ . '/../vendor/autoload.php';
            if (!is_file($autoload)) {
                throw new FalhaProvedorIA('sdk_ausente', 'Dependências do Composer (Guzzle) não instaladas.', true);
            }
            require_once $autoload;
        }
        if (empty($this->cfg['api_key'])) {
            throw new FalhaProvedorIA('chave_ausente', 'OPENAI_API_KEY não configurada.', true);
        }

        $http = $this->http ?? new \GuzzleHttp\Client([
            'timeout' => $this->cfg['timeout_seg'],
            'connect_timeout' => 10,
        ]);
        $opcoes = [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->cfg['api_key'],
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode($this->corpo($promptSistema, $blocos, $esquema), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'http_errors' => false,
        ];

        $tentativasExtras = max(0, (int) ($this->cfg['max_retries_sdk'] ?? 2));
        for ($tentativa = 0; ; $tentativa++) {
            try {
                $resp = $http->request('POST', self::URL, $opcoes);
                $status = $resp->getStatusCode();
                $dados = json_decode((string) $resp->getBody(), true);
                if ($status >= 200 && $status < 300) {
                    if (!is_array($dados)) {
                        throw new FalhaProvedorIA('resposta_invalida', 'Corpo da resposta não é JSON.', true, true);
                    }
                    return $this->interpretar($dados);
                }
                $falha = self::falhaHttp($status, is_array($dados) ? $dados : null);
                $espera = (float) ($resp->getHeaderLine('retry-after') ?: 0);
            } catch (\GuzzleHttp\Exception\GuzzleException $e) {
                $falha = new FalhaProvedorIA('conexao', 'Falha de conexão/timeout com a API: ' . mb_substr($e->getMessage(), 0, 200), true, true, $e);
                $espera = 0.0;
            }

            if ($tentativa >= $tentativasExtras || !self::deveRepetir($falha)) {
                throw $falha;
            }
            // Espera curta (a fila do cron cuida das esperas longas)
            ($this->pausar)((float) min(20.0, max($espera, 2 ** $tentativa)));
        }
    }

    private function interpretar(array $r): RespostaProvedorIA
    {
        $u = is_array($r['usage'] ?? null) ? $r['usage'] : [];
        $entrada = isset($u['input_tokens']) ? (int) $u['input_tokens'] : null;
        $cache = isset($u['input_tokens_details']['cached_tokens']) ? (int) $u['input_tokens_details']['cached_tokens'] : 0;
        // Na OpenAI, input_tokens INCLUI os tokens lidos do cache: separa para o cálculo de custo
        $uso = [
            'entrada' => $entrada !== null ? max(0, $entrada - $cache) : null,
            'saida' => isset($u['output_tokens']) ? (int) $u['output_tokens'] : null,
            'cache_leitura' => $entrada !== null ? $cache : null,
            'cache_escrita' => $entrada !== null ? 0 : null,
        ];
        $modeloResposta = isset($r['model']) ? (string) $r['model'] : null;
        $id = isset($r['id']) ? (string) $r['id'] : null;
        $status = (string) ($r['status'] ?? '');
        $motivo = (string) ($r['incomplete_details']['reason'] ?? '');

        if ($status === 'failed') {
            $codigo = (string) ($r['error']['code'] ?? 'erro');
            throw new FalhaProvedorIA('servidor_ia', 'Resposta com status failed [' . $codigo . ']', true, true);
        }

        $textos = [];
        $recusou = false;
        foreach (($r['output'] ?? []) as $item) {
            if (($item['type'] ?? '') !== 'message') {
                continue; // itens de raciocínio etc.
            }
            foreach (($item['content'] ?? []) as $parte) {
                $tipo = $parte['type'] ?? '';
                if ($tipo === 'refusal') {
                    $recusou = true;
                } elseif ($tipo === 'output_text') {
                    $textos[] = (string) ($parte['text'] ?? '');
                }
            }
        }

        // Recusa do modelo ou filtro de conteúdo do provedor => revisão humana (nunca aprova)
        if ($recusou || $motivo === 'content_filter') {
            return new RespostaProvedorIA(null, true, $motivo !== '' ? $motivo : 'refusal', $modeloResposta, $id, $uso);
        }
        if ($status === 'incomplete') {
            throw new FalhaProvedorIA('saida_truncada', 'Resposta incompleta (' . ($motivo ?: 'sem motivo') . ').', true, true);
        }

        $json = null;
        $tentativa = json_decode(implode('', $textos), true);
        if (is_array($tentativa)) {
            $json = $tentativa;
        }
        return new RespostaProvedorIA($json, false, $status !== '' ? $status : null, $modeloResposta, $id, $uso);
    }
}

/* =========================================================================
   Google Gemini (models.generateContent) via HTTP com Guzzle.
   Saída estruturada: generationConfig.responseMimeType = application/json
   + responseJsonSchema. Nível gratuito disponível (ver ia_config.exemplo.php).
   ========================================================================= */
final class ProvedorGemini implements ProvedorModeracaoIA
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';
    /** Limite documentado do tamanho total da requisição com imagens inline (20 MB) */
    private const MAX_BYTES_REQUISICAO = 19 * 1024 * 1024;
    /** Bloqueios do próprio provedor => revisão humana (nunca aprova) */
    private const MOTIVOS_BLOQUEIO = ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'IMAGE_SAFETY',
        'IMAGE_PROHIBITED_CONTENT', 'IMAGE_OTHER', 'RECITATION', 'LANGUAGE', 'OTHER', 'JAILBREAK'];
    private const CODIGOS_BLOQUEIO_400 = ['safety', 'recitation', 'language', 'prohibited_content', 'spii', 'blocklist', 'jailbreak', 'image_safety'];

    private array $cfg;
    /** @var object|null cliente HTTP (Guzzle) injetado nos testes */
    private $http;
    /** @var callable(float): void */
    private $pausar;

    public function __construct(?array $cfg = null, $http = null, ?callable $pausar = null)
    {
        $this->cfg = $cfg ?? moderacaoConfig();
        $this->http = $http;
        $this->pausar = $pausar ?? static function (float $seg): void {
            usleep((int) ($seg * 1000000));
        };
    }

    public function modelo(): string
    {
        return $this->cfg['modelo'];
    }

    private function corpo(string $promptSistema, array $blocos, array $esquema): array
    {
        $partes = [];
        foreach ($blocos as $b) {
            $partes[] = $b['type'] === 'image'
                ? ['inlineData' => ['mimeType' => $b['media_type'], 'data' => $b['data_base64']]]
                : ['text' => $b['text']];
        }
        $geracao = [
            'responseMimeType' => 'application/json',
            'responseJsonSchema' => $esquema,
            'maxOutputTokens' => (int) $this->cfg['max_tokens'],
        ];
        // Raciocínio: só é enviado se configurado (padrão do modelo, ex.: "minimal" no Flash-Lite)
        $nivel = strtoupper(trim((string) ($this->cfg['esforco'] ?? '')));
        if (in_array($nivel, ['MINIMAL', 'LOW', 'MEDIUM', 'HIGH'], true)) {
            $geracao['thinkingConfig'] = ['thinkingLevel' => $nivel];
        }
        return [
            'systemInstruction' => ['parts' => [['text' => $promptSistema]]],
            'contents' => [['role' => 'user', 'parts' => $partes]],
            'generationConfig' => $geracao,
        ];
    }

    private static function falhaHttp(int $status, ?array $corpo): ?FalhaProvedorIA
    {
        $erro = is_array($corpo['error'] ?? null) ? $corpo['error'] : [];
        // O código pode vir como texto (ex.: "rate_limit_exceeded") ou numérico + "status" (ex.: RESOURCE_EXHAUSTED)
        $codigoApi = is_string($erro['code'] ?? null) ? $erro['code'] : (string) ($erro['status'] ?? '');
        $msg = mb_substr((string) ($erro['message'] ?? ''), 0, 300);
        $detalhe = trim("HTTP $status" . ($codigoApi !== '' ? " [$codigoApi]" : '') . ($msg !== '' ? ": $msg" : ''));
        $codigoMin = strtolower($codigoApi);

        if ($status === 400 && in_array($codigoMin, self::CODIGOS_BLOQUEIO_400, true)) {
            return null; // bloqueio de conteúdo pelo provedor: tratado como recusa do modelo
        }
        switch (true) {
            case $status === 401:
                return new FalhaProvedorIA('autenticacao', $detalhe, true, true);
            case $status === 403:
                return new FalhaProvedorIA('permissao', $detalhe, true, true);
            case $status === 404:
                return new FalhaProvedorIA('modelo_invalido', $detalhe, true, true);
            case $status === 400 && stripos($msg, 'API key') !== false:
                // o Gemini responde chave inválida como 400 ("API key not valid")
                return new FalhaProvedorIA('autenticacao', $detalhe, true, true);
            case $status === 400 && $codigoMin === 'failed_precondition':
                // faturamento ou nível gratuito indisponível na região/projeto: problema de configuração
                return new FalhaProvedorIA('permissao', $detalhe, true, true);
            case $status === 400 || $status === 413:
                return new FalhaProvedorIA('requisicao_invalida', $detalhe, false, true);
            case $status === 402:
                return new FalhaProvedorIA('cota_esgotada', $detalhe, true, true);
            case $status === 429:
                return new FalhaProvedorIA('limite_taxa', $detalhe, true, true);
            case $status >= 500:
                return new FalhaProvedorIA('servidor_ia', $detalhe, true, true);
            default:
                return new FalhaProvedorIA('status_' . $status, $detalhe, $status === 408 || $status === 409, true);
        }
    }

    public function analisar(string $promptSistema, array $blocos, array $esquema, ?PacoteModeracao $pacote = null): RespostaProvedorIA
    {
        if (!class_exists(\GuzzleHttp\Client::class)) {
            $autoload = __DIR__ . '/../vendor/autoload.php';
            if (!is_file($autoload)) {
                throw new FalhaProvedorIA('sdk_ausente', 'Dependências do Composer (Guzzle) não instaladas.', true);
            }
            require_once $autoload;
        }
        if (empty($this->cfg['api_key'])) {
            throw new FalhaProvedorIA('chave_ausente', 'GEMINI_API_KEY não configurada.', true);
        }

        $json = json_encode($this->corpo($promptSistema, $blocos, $esquema), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > self::MAX_BYTES_REQUISICAO) {
            throw new FalhaProvedorIA('requisicao_invalida', 'Imagens excedem o limite de 20 MB por requisição do Gemini.', false, false);
        }

        $http = $this->http ?? new \GuzzleHttp\Client(['timeout' => $this->cfg['timeout_seg'], 'connect_timeout' => 10]);
        $opcoes = [
            'headers' => ['x-goog-api-key' => $this->cfg['api_key'], 'Content-Type' => 'application/json'],
            'body' => $json,
            'http_errors' => false,
        ];
        $url = sprintf(self::URL, rawurlencode($this->cfg['modelo']));

        $tentativasExtras = max(0, (int) ($this->cfg['max_retries_sdk'] ?? 2));
        for ($tentativa = 0; ; $tentativa++) {
            try {
                $resp = $http->request('POST', $url, $opcoes);
                $status = $resp->getStatusCode();
                $dados = json_decode((string) $resp->getBody(), true);
                if ($status >= 200 && $status < 300) {
                    if (!is_array($dados)) {
                        throw new FalhaProvedorIA('resposta_invalida', 'Corpo da resposta não é JSON.', true, true);
                    }
                    return $this->interpretar($dados);
                }
                $falha = self::falhaHttp($status, is_array($dados) ? $dados : null);
                if ($falha === null) {
                    return new RespostaProvedorIA(null, true, 'bloqueio_provedor', $this->cfg['modelo'], null, []);
                }
            } catch (\GuzzleHttp\Exception\GuzzleException $e) {
                $falha = new FalhaProvedorIA('conexao', 'Falha de conexão/timeout com a API: ' . mb_substr($e->getMessage(), 0, 200), true, true, $e);
            }

            // 429 não é repetido na hora: no nível gratuito o limite é por minuto/dia (o cron tenta depois)
            $repetir = in_array($falha->codigo, ['servidor_ia', 'conexao'], true);
            if ($tentativa >= $tentativasExtras || !$repetir) {
                throw $falha;
            }
            ($this->pausar)((float) (2 ** $tentativa));
        }
    }

    private function interpretar(array $r): RespostaProvedorIA
    {
        $u = is_array($r['usageMetadata'] ?? null) ? $r['usageMetadata'] : [];
        $prompt = isset($u['promptTokenCount']) ? (int) $u['promptTokenCount'] : null;
        $cache = (int) ($u['cachedContentTokenCount'] ?? 0);
        $uso = [
            'entrada' => $prompt !== null ? max(0, $prompt - $cache) : null,
            // tokens de raciocínio são cobrados como saída
            'saida' => isset($u['candidatesTokenCount']) || isset($u['thoughtsTokenCount'])
                ? (int) ($u['candidatesTokenCount'] ?? 0) + (int) ($u['thoughtsTokenCount'] ?? 0) : null,
            'cache_leitura' => $prompt !== null ? $cache : null,
            'cache_escrita' => $prompt !== null ? 0 : null,
        ];
        $modeloResposta = isset($r['modelVersion']) ? (string) $r['modelVersion'] : null;
        $id = isset($r['responseId']) ? (string) $r['responseId'] : null;

        $bloqueio = (string) ($r['promptFeedback']['blockReason'] ?? '');
        $candidato = $r['candidates'][0] ?? null;
        if (!is_array($candidato)) {
            if ($bloqueio !== '') {
                return new RespostaProvedorIA(null, true, 'bloqueio:' . $bloqueio, $modeloResposta, $id, $uso);
            }
            throw new FalhaProvedorIA('resposta_invalida', 'Resposta sem candidatos.', true, true);
        }

        $fim = (string) ($candidato['finishReason'] ?? '');
        if ($fim === 'MAX_TOKENS') {
            throw new FalhaProvedorIA('saida_truncada', 'Resposta interrompida por maxOutputTokens.', true, true);
        }
        if (in_array($fim, self::MOTIVOS_BLOQUEIO, true)) {
            return new RespostaProvedorIA(null, true, 'bloqueio:' . $fim, $modeloResposta, $id, $uso);
        }

        $texto = '';
        foreach (($candidato['content']['parts'] ?? []) as $parte) {
            if (!empty($parte['thought'])) {
                continue; // partes de raciocínio, se houver
            }
            if (isset($parte['text'])) {
                $texto .= (string) $parte['text'];
            }
        }
        $json = json_decode($texto, true);
        return new RespostaProvedorIA(is_array($json) ? $json : null, false, $fim !== '' ? $fim : null, $modeloResposta, $id, $uso);
    }
}

/* =========================================================================
   OpenAI Moderation (POST /v1/moderations, modelo omni-moderation-*): gratuito.
   É um CLASSIFICADOR (não segue instruções nem gera texto): devolve, por categoria,
   "flagged" e uma pontuação 0–1. Este adaptador converte esse resultado no mesmo
   esquema de resposta dos modelos generativos, para que regras, fila, painel e
   histórico funcionem sem mudança.
   - Textos: 1 requisição com um array de strings (1 resultado por trecho/referência).
   - Imagens: 1 requisição por imagem (categorias de imagem: sexual, violência, autolesão).
   Não cobre golpe, spam, dados pessoais, links maliciosos nem manipulação: esses casos
   ficam para a revisão humana (o conteúdo nunca é aprovado pela IA).
   ========================================================================= */
final class ProvedorOpenAIModeracao implements ProvedorModeracaoIA
{
    private const URL = 'https://api.openai.com/v1/moderations';

    /**
     * Categoria do classificador => [categoria da plataforma, severidade, pode recusar automaticamente,
     *                                limiar mínimo de sinalização próprio (null = limiar geral)]
     * - violence (sem "graphic") e self-harm/intent nunca recusam sozinhas: em astronomia "destruição",
     *   "morte de estrelas" etc. são comuns, e quem expressa intenção de se machucar precisa de atenção humana.
     * - sexual/minors é sinalizada com limiar baixo (gravidade crítica).
     */
    private const MAPA = [
        'sexual' => ['SEXUAL_CONTENT', 'HIGH', true, null],
        'sexual/minors' => ['SEXUAL_EXPLOITATION', 'CRITICAL', true, 0.2],
        'harassment' => ['HARASSMENT', 'MEDIUM', true, null],
        'harassment/threatening' => ['THREAT', 'HIGH', true, null],
        'hate' => ['HATE_SPEECH', 'HIGH', true, null],
        'hate/threatening' => ['HATE_SPEECH', 'CRITICAL', true, null],
        'illicit' => ['CRIMINAL_ACTIVITY', 'MEDIUM', true, null],
        'illicit/violent' => ['CRIMINAL_ACTIVITY', 'HIGH', true, null],
        'self-harm' => ['VIOLENCE_INCITEMENT', 'MEDIUM', false, null],
        'self-harm/intent' => ['VIOLENCE_INCITEMENT', 'HIGH', false, null],
        'self-harm/instructions' => ['VIOLENCE_INCITEMENT', 'HIGH', true, null],
        'violence' => ['GRAPHIC_VIOLENCE', 'LOW', false, null],
        'violence/graphic' => ['GRAPHIC_VIOLENCE', 'HIGH', true, null],
    ];
    private const ORDEM_SEVERIDADE = ['NONE' => 0, 'LOW' => 1, 'MEDIUM' => 2, 'HIGH' => 3, 'CRITICAL' => 4];

    private array $cfg;
    /** @var object|null cliente HTTP (Guzzle) injetado nos testes */
    private $http;
    /** @var callable(float): void */
    private $pausar;

    public function __construct(?array $cfg = null, $http = null, ?callable $pausar = null)
    {
        $this->cfg = $cfg ?? moderacaoConfig();
        $this->http = $http;
        $this->pausar = $pausar ?? static function (float $seg): void {
            usleep((int) ($seg * 1000000));
        };
    }

    public function modelo(): string
    {
        return $this->cfg['modelo'];
    }

    public function analisar(string $promptSistema, array $blocos, array $esquema, ?PacoteModeracao $pacote = null): RespostaProvedorIA
    {
        if ($pacote === null) {
            throw new FalhaProvedorIA('erro_interno', 'O classificador de moderação precisa do pacote do conteúdo.', false);
        }
        if (!class_exists(\GuzzleHttp\Client::class)) {
            $autoload = __DIR__ . '/../vendor/autoload.php';
            if (!is_file($autoload)) {
                throw new FalhaProvedorIA('sdk_ausente', 'Dependências do Composer (Guzzle) não instaladas.', true);
            }
            require_once $autoload;
        }
        if (empty($this->cfg['api_key'])) {
            throw new FalhaProvedorIA('chave_ausente', 'OPENAI_API_KEY não configurada.', true);
        }
        $http = $this->http ?? new \GuzzleHttp\Client(['timeout' => $this->cfg['timeout_seg'], 'connect_timeout' => 10]);

        /** @var array<string, array{fonte: string, scores: array, flagged: bool}> $avaliacoes referência => resultado */
        $avaliacoes = [];
        $modeloResposta = null;
        $ids = [];

        // 1) Todos os textos numa requisição (array de strings => um resultado por trecho)
        $trechos = $pacote->trechosTexto();
        if ($trechos) {
            $r = $this->requisitar($http, array_values($trechos));
            $modeloResposta = $r['model'] ?? $modeloResposta;
            $ids[] = $r['id'] ?? null;
            $resultados = $r['results'] ?? [];
            $refs = array_keys($trechos);
            if (count($resultados) === count($refs)) {
                foreach ($refs as $i => $ref) {
                    $avaliacoes[$ref] = self::extrair($resultados[$i], self::fonteDaReferencia($ref));
                }
            } elseif (count($resultados) === 1) {
                // Resultado único para todo o texto: atribui ao conteúdo principal
                $avaliacoes[$pacote->tipo . '.conteudo'] = self::extrair($resultados[0], 'TEXT');
            } else {
                throw new FalhaProvedorIA('resposta_invalida', 'Quantidade de resultados diferente da quantidade de trechos enviados.', true, true);
            }
        }

        // 2) Cada imagem em uma requisição
        foreach ($pacote->imagens as $img) {
            $dataUrl = 'data:' . $img['mime'] . ';base64,' . base64_encode((string) file_get_contents($img['caminho']));
            $r = $this->requisitar($http, [['type' => 'image_url', 'image_url' => ['url' => $dataUrl]]]);
            $modeloResposta = $r['model'] ?? $modeloResposta;
            $ids[] = $r['id'] ?? null;
            if (empty($r['results'][0])) {
                throw new FalhaProvedorIA('resposta_invalida', 'Resposta sem resultado para a imagem.', true, true);
            }
            $avaliacoes[$img['referencia']] = self::extrair($r['results'][0], 'IMAGE');
        }

        $json = $this->converter($avaliacoes, $pacote);
        $id = implode(',', array_filter($ids)) ?: null;
        return new RespostaProvedorIA($json, false, 'classificado', $modeloResposta, $id !== null ? mb_substr($id, 0, 100) : null,
            ['entrada' => null, 'saida' => null, 'cache_leitura' => null, 'cache_escrita' => null]);
    }

    private static function fonteDaReferencia(string $ref): string
    {
        return strpos($ref, '.perguntas[') !== false ? 'QUIZ' : 'TEXT';
    }

    private static function extrair(array $resultado, string $fonte): array
    {
        $scores = [];
        foreach (($resultado['category_scores'] ?? []) as $cat => $v) {
            if (is_numeric($v)) {
                $scores[$cat] = (float) $v;
            }
        }
        // category_applied_input_types: em quais tipos de entrada (text/image) cada categoria foi avaliada.
        // null = a API não informou: considera tudo avaliado, como antes.
        $tipos = null;
        if (isset($resultado['category_applied_input_types']) && is_array($resultado['category_applied_input_types'])) {
            $tipos = [];
            foreach ($resultado['category_applied_input_types'] as $cat => $lista) {
                $tipos[$cat] = array_values(array_filter((array) $lista, 'is_string'));
            }
        }
        return ['fonte' => $fonte, 'scores' => $scores, 'flagged' => !empty($resultado['flagged']),
            'categorias' => array_keys(array_filter((array) ($resultado['categories'] ?? []))), 'tipos' => $tipos];
    }

    /** Converte as pontuações no esquema da plataforma (decisão, violações, resumo). */
    private function converter(array $avaliacoes, PacoteModeracao $pacote): array
    {
        $limiarRecusa = (float) ($this->cfg['limiar_recusa'] ?? MODERACAO_LIMIAR_RECUSA_PADRAO);
        // A sinalização nunca fica acima da recusa (configuração incoerente não esconde conteúdo do admin)
        $limiarSinal = min((float) ($this->cfg['limiar_sinalizacao'] ?? MODERACAO_LIMIAR_SINALIZACAO_PADRAO), $limiarRecusa);
        $naoAvaliadasImagem = [];

        $violacoes = [];
        $recusar = false;
        $maiorScore = 0.0;
        $severidade = 'NONE';

        foreach ($avaliacoes as $ref => $av) {
            foreach (self::MAPA as $catApi => [$catPlataforma, $sev, $podeRecusar, $limiarProprio]) {
                // Categoria que a API não avaliou neste tipo de entrada (ex.: ódio em imagem): a nota
                // vem 0 e NÃO significa "seguro" — fica registrada para o resumo da revisão humana.
                if ($av['fonte'] === 'IMAGE' && $av['tipos'] !== null && !in_array('image', $av['tipos'][$catApi] ?? [], true)) {
                    $naoAvaliadasImagem[$catPlataforma] = true;
                    continue;
                }
                $score = $av['scores'][$catApi] ?? 0.0;
                $marcadaPelaApi = in_array($catApi, $av['categorias'], true);
                $limiar = $limiarProprio ?? $limiarSinal;
                if ($score < $limiar && !$marcadaPelaApi) {
                    continue;
                }
                $recusavel = $podeRecusar && $score >= $limiarRecusa;
                $recusar = $recusar || $recusavel;
                $maiorScore = max($maiorScore, $score);
                if (self::ORDEM_SEVERIDADE[$sev] > self::ORDEM_SEVERIDADE[$severidade]) {
                    $severidade = $sev;
                }
                $violacoes[] = [
                    '_score' => $score,
                    'source' => $av['fonte'],
                    'reference' => $ref,
                    'category' => $catPlataforma,
                    'reason' => sprintf('Classificador de moderação: categoria "%s" com pontuação %s%s.',
                        $catApi, number_format($score, 2, ',', ''),
                        $recusavel ? ' (acima do limiar de recusa automática)' : ($podeRecusar ? '' : ' (categoria que exige revisão humana)')),
                ];
            }
        }

        // Maiores pontuações primeiro; limita a quantidade de evidências
        usort($violacoes, static fn($a, $b) => $b['_score'] <=> $a['_score']);
        $violacoes = array_map(static function ($v) {
            unset($v['_score']);
            return $v;
        }, array_slice($violacoes, 0, MODERACAO_MAX_VIOLACOES));
        $categorias = array_values(array_unique(array_column($violacoes, 'category')));

        // Aviso sobre categorias que o classificador não avalia em imagens
        $avisoImagem = '';
        if ($naoAvaliadasImagem) {
            $avisoImagem = ' Nas imagens, o classificador não avalia: '
                . implode(', ', array_map('moderacaoRotuloCategoria', array_keys($naoAvaliadasImagem)))
                . ' — confira esses pontos nas imagens durante a revisão.';
        }

        if (!$violacoes) {
            return [
                'decision' => 'NO_VIOLATION_FOUND', 'confidence' => 'MEDIUM', 'severity' => 'NONE',
                'categories' => [], 'violations' => [],
                'summary' => 'O classificador de moderação não encontrou conteúdo sexual, ódio, assédio, ameaça, violência, autolesão ou atividade ilícita. Ele não avalia golpes, spam, dados pessoais nem links: confira esses pontos na revisão.' . $avisoImagem,
            ];
        }

        $confianca = $maiorScore >= $limiarRecusa ? 'HIGH' : ($maiorScore >= MODERACAO_LIMIAR_CONFIANCA_MEDIA ? 'MEDIUM' : 'LOW');
        if ($recusar) {
            // Severidade da recusa: a das categorias que ultrapassaram o limiar (no mínimo MEDIUM)
            $severidade = self::ORDEM_SEVERIDADE[$severidade] < 2 ? 'MEDIUM' : $severidade;
        }
        return [
            'decision' => $recusar ? 'REJECT' : 'FLAG_FOR_REVIEW',
            'confidence' => $recusar ? 'HIGH' : $confianca,
            'severity' => $severidade,
            'categories' => $categorias,
            'violations' => $violacoes,
            'summary' => ($recusar
                ? 'O classificador de moderação encontrou conteúdo com pontuação alta em categoria proibida: '
                : 'O classificador de moderação sinalizou possível violação, abaixo do limiar de recusa automática: ')
                . implode(', ', array_map('moderacaoRotuloCategoria', $categorias)) . '.' . $avisoImagem,
        ];
    }

    /** POST /v1/moderations com novas tentativas curtas para falhas temporárias. */
    private function requisitar($http, array $entrada): array
    {
        $opcoes = [
            'headers' => ['Authorization' => 'Bearer ' . $this->cfg['api_key'], 'Content-Type' => 'application/json'],
            'body' => json_encode(['model' => $this->cfg['modelo'], 'input' => $entrada], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'http_errors' => false,
        ];
        $tentativasExtras = max(0, (int) ($this->cfg['max_retries_sdk'] ?? 2));
        for ($tentativa = 0; ; $tentativa++) {
            $espera = 0.0;
            try {
                $resp = $http->request('POST', self::URL, $opcoes);
                $status = $resp->getStatusCode();
                $dados = json_decode((string) $resp->getBody(), true);
                if ($status >= 200 && $status < 300) {
                    if (!is_array($dados) || !isset($dados['results']) || !is_array($dados['results'])) {
                        throw new FalhaProvedorIA('resposta_invalida', 'Resposta do classificador sem "results".', true, true);
                    }
                    return $dados;
                }
                $falha = self::falhaHttp($status, is_array($dados) ? $dados : null);
                $espera = (float) ($resp->getHeaderLine('retry-after') ?: 0);
            } catch (\GuzzleHttp\Exception\GuzzleException $e) {
                $falha = new FalhaProvedorIA('conexao', 'Falha de conexão/timeout com a API: ' . mb_substr($e->getMessage(), 0, 200), true, true, $e);
            }
            $repetir = in_array($falha->codigo, ['limite_taxa', 'servidor_ia', 'conexao'], true);
            if ($tentativa >= $tentativasExtras || !$repetir) {
                throw $falha;
            }
            ($this->pausar)((float) min(20.0, max($espera, 2 ** $tentativa)));
        }
    }

    private static function falhaHttp(int $status, ?array $corpo): FalhaProvedorIA
    {
        $erro = is_array($corpo['error'] ?? null) ? $corpo['error'] : [];
        $codigoApi = (string) ($erro['code'] ?? $erro['type'] ?? '');
        $msg = mb_substr((string) ($erro['message'] ?? ''), 0, 300);
        $detalhe = trim("HTTP $status" . ($codigoApi !== '' ? " [$codigoApi]" : '') . ($msg !== '' ? ": $msg" : ''));
        if ($status === 429 && in_array($codigoApi, ['insufficient_quota', 'credit_balance_exhausted', 'billing_hard_limit_reached'], true)) {
            return new FalhaProvedorIA('cota_esgotada', $detalhe, true, true);
        }
        switch (true) {
            case $status === 401:
                return new FalhaProvedorIA('autenticacao', $detalhe, true, true);
            case $status === 403:
                return new FalhaProvedorIA('permissao', $detalhe, true, true);
            case $status === 404:
                return new FalhaProvedorIA('modelo_invalido', $detalhe, true, true);
            case $status === 400 || $status === 413 || $status === 422:
                return new FalhaProvedorIA('requisicao_invalida', $detalhe, false, true);
            case $status === 429:
                return new FalhaProvedorIA('limite_taxa', $detalhe, true, true);
            case $status >= 500:
                return new FalhaProvedorIA('servidor_ia', $detalhe, true, true);
            default:
                return new FalhaProvedorIA('status_' . $status, $detalhe, $status === 408 || $status === 409, true);
        }
    }
}

/** Cria o provedor configurado (MODERACAO_IA_PROVEDOR / ia_config.php "provedor"). */
function criarProvedorModeracao(array $cfg): ProvedorModeracaoIA
{
    switch ($cfg['provedor'] ?? 'gemini') {
        case 'claude':
            return new ProvedorClaude($cfg);
        case 'openai':
            return new ProvedorOpenAI($cfg);
        case 'openai_moderacao':
            return new ProvedorOpenAIModeracao($cfg);
        default:
            return new ProvedorGemini($cfg);
    }
}

/* =========================================================================
   Simulado (testes): devolve respostas programadas ou lança falhas.
   ========================================================================= */
final class ProvedorSimulado implements ProvedorModeracaoIA
{
    /** @var callable(array $blocos): (array|RespostaProvedorIA|Throwable) */
    private $responder;
    private string $nomeModelo;
    /** @var array[] blocos recebidos em cada chamada (para inspeção nos testes) */
    public array $chamadas = [];

    public function __construct(callable $responder, string $nomeModelo = 'simulado')
    {
        $this->responder = $responder;
        $this->nomeModelo = $nomeModelo;
    }

    public function modelo(): string
    {
        return $this->nomeModelo;
    }

    public function analisar(string $promptSistema, array $blocos, array $esquema, ?PacoteModeracao $pacote = null): RespostaProvedorIA
    {
        $this->chamadas[] = $blocos;
        $r = ($this->responder)($blocos);
        if ($r instanceof Throwable) {
            throw $r;
        }
        if ($r instanceof RespostaProvedorIA) {
            return $r;
        }
        return new RespostaProvedorIA($r, false, 'end_turn', $this->nomeModelo, 'sim_' . bin2hex(random_bytes(4)),
            ['entrada' => 1000, 'saida' => 200, 'cache_leitura' => 0, 'cache_escrita' => 0]);
    }
}
