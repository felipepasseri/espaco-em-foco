<?php
/**
 * MODELO de configuração da pré-moderação por IA.
 *
 * 1. Copie este arquivo para "ia_config.php" (na raiz do projeto).
 * 2. Preencha a chave do provedor escolhido. NUNCA versione ia_config.php (já está no
 *    .gitignore) e nunca coloque chaves em arquivos JavaScript ou HTML.
 *
 * Provedores:
 *   openai_moderacao (padrão) — classificador de moderação da OpenAI (omni-moderation), GRATUITO.
 *           Usa a chave da OpenAI (api_key_openai). Não é um modelo de chat: dá notas por categoria
 *           (sexual, ódio, assédio, ameaça, violência, autolesão, ilícito) para textos e imagens.
 *           Não detecta golpe, spam, dados pessoais nem links maliciosos (ficam para o admin).
 *   gemini  — Google AI Studio, tem NÍVEL GRATUITO. Chave em aistudio.google.com > Get API key.
 *           Atenção: no nível gratuito o Google declara que o conteúdo enviado pode ser usado para
 *           melhorar os produtos dele; ativando o faturamento isso deixa de acontecer.
 *   openai  — platform.openai.com (exige créditos de API; o plano do ChatGPT não vale para a API).
 *   claude  — console.anthropic.com (exige créditos de API).
 *
 * Alternativa: variáveis de ambiente (têm prioridade sobre este arquivo):
 *   MODERACAO_IA_PROVEDOR, GEMINI_API_KEY / OPENAI_API_KEY / ANTHROPIC_API_KEY,
 *   MODERACAO_IA_MODELO, MODERACAO_IA_ESFORCO, MODERACAO_IA_NIVEL_GRATUITO, MODERACAO_IA_TIMEOUT,
 *   MODERACAO_IA_LIMITE_DIARIO, MODERACAO_IA_MAX_POR_EXECUCAO, MODERACAO_IA_HABILITADA,
 *   MODERACAO_IA_DETALHE_IMAGEM, MODERACAO_IA_FALLBACK_RECUSA, MODERACAO_IA_LIMIAR_RECUSA,
 *   MODERACAO_IA_LIMIAR_SINALIZACAO
 * Observação: variáveis definidas via SetEnv no .htaccess não chegam ao cron (CLI);
 * por isso o arquivo ia_config.php é o caminho recomendado na HostGator.
 */

return [
    'provedor' => 'openai_moderacao',   // openai_moderacao | gemini | openai | claude

    // Uma chave por provedor: só a do provedor ativo é usada.
    'api_key_gemini' => '',             // AIza...
    'api_key_openai' => '',             // sk-proj-... (openai_moderacao e openai)
    'api_key_claude' => '',             // sk-ant-...

    // Modelo do provedor ativo (ao trocar de provedor, troque o modelo também):
    //   openai_moderacao: omni-moderation-2024-09-26 (ou omni-moderation-latest)
    //   gemini: gemini-3.5-flash-lite (gratuito, estável) | gemini-3.8-flash (gratuito, mais capaz, cota menor)
    //   openai: gpt-6.2-astra | gpt-6.2-sol      claude: claude-opus-5-5
    'modelo' => 'omni-moderation-2024-09-26',

    // (somente openai_moderacao) notas de 0 a 1: acima de limiar_recusa a publicação é recusada
    // automaticamente (só categorias graves); acima de limiar_sinalizacao vai sinalizada ao admin.
    'limiar_recusa' => 0.75,
    'limiar_sinalizacao' => 0.5,

    'nivel_gratuito' => true,           // registra custo US$ 0 (desligue se ativar o faturamento)
    'esforco' => '',                    // raciocínio: '' = padrão do modelo | minimal | low | medium | high
    'habilitada' => true,               // false = todo conteúdo aguarda apenas revisão humana
    'limite_diario' => 500,             // máximo de análises (conteúdos) por dia
    'max_por_execucao' => 10,           // itens por execução do cron
    'timeout_seg' => 90,                // timeout por requisição
    'max_tentativas' => 5,              // novas tentativas após falha (com espera crescente)
    'detalhe_imagem' => 'high',         // (somente OpenAI) nível de detalhe das imagens
    'fallback_recusa' => true,          // (somente Claude) fallback no servidor quando o modelo recusa (beta)
];
