<?php
/**
 * Vocabulário da moderação: categorias de violação, decisões, status e textos
 * exibidos a administradores e usuários. Sem regras de decisão (ver regras.php).
 */

const MODERACAO_TIPOS_CONTEUDO = ['post', 'artigo'];

const MODERACAO_DECISOES = ['REJECT', 'FLAG_FOR_REVIEW', 'NO_VIOLATION_FOUND'];
const MODERACAO_CONFIANCAS = ['LOW', 'MEDIUM', 'HIGH'];
const MODERACAO_SEVERIDADES = ['NONE', 'LOW', 'MEDIUM', 'HIGH', 'CRITICAL'];
const MODERACAO_FONTES = ['TEXT', 'IMAGE', 'TEXT_IMAGE_COMBINATION', 'QUIZ'];

/**
 * Categorias de violação.
 *  - rotulo:  exibido ao administrador
 *  - usuario: trecho da justificativa exibida ao autor (respeitosa, sem detalhes internos)
 */
const MODERACAO_CATEGORIAS = [
    'SEXUAL_CONTENT' => ['rotulo' => 'Nudez / conteúdo sexual', 'usuario' => 'nudez ou conteúdo sexual inadequado para a plataforma'],
    'SEXUAL_EXPLOITATION' => ['rotulo' => 'Exploração sexual', 'usuario' => 'conteúdo relacionado à exploração sexual'],
    'HATE_SPEECH' => ['rotulo' => 'Discurso de ódio / discriminação', 'usuario' => 'discurso de ódio, racismo ou outra forma de discriminação'],
    'HARASSMENT' => ['rotulo' => 'Assédio / perseguição', 'usuario' => 'assédio, humilhação ou perseguição a pessoas'],
    'THREAT' => ['rotulo' => 'Ameaça', 'usuario' => 'ameaças a pessoas ou grupos'],
    'GRAPHIC_VIOLENCE' => ['rotulo' => 'Violência gráfica', 'usuario' => 'violência gráfica'],
    'VIOLENCE_INCITEMENT' => ['rotulo' => 'Incentivo à violência', 'usuario' => 'incentivo à violência'],
    'CRIMINAL_ACTIVITY' => ['rotulo' => 'Apologia ao crime', 'usuario' => 'apologia ou instruções para atividades criminosas'],
    'PERSONAL_DATA' => ['rotulo' => 'Exposição de dados pessoais', 'usuario' => 'exposição de informações pessoais'],
    'SPAM' => ['rotulo' => 'Spam', 'usuario' => 'spam ou divulgação indevida'],
    'SCAM_FRAUD' => ['rotulo' => 'Golpe / fraude', 'usuario' => 'golpe ou tentativa de fraude'],
    'MALICIOUS_CONTENT' => ['rotulo' => 'Conteúdo malicioso', 'usuario' => 'links ou conteúdos potencialmente maliciosos'],
    'MODERATION_MANIPULATION' => ['rotulo' => 'Tentativa de manipular a IA', 'usuario' => 'tentativa de manipular o sistema de moderação'],
    'OTHER' => ['rotulo' => 'Outra violação', 'usuario' => 'conteúdo em desacordo com as regras da comunidade'],
];

/** Status de moderação (moderacao_conteudo.status) */
const MODERACAO_STATUS = [
    'AGUARDANDO_IA' => ['adm' => 'Aguardando IA', 'usuario' => 'Aguardando análise', 'publicacao' => 'Em Analise'],
    'PENDENTE' => ['adm' => 'Pendente (ADM)', 'usuario' => 'Aguardando aprovação', 'publicacao' => 'Em Analise'],
    'REPROVADO_IA' => ['adm' => 'Recusado pela IA', 'usuario' => 'Recusado', 'publicacao' => 'Reprovado'],
    'APROVADO' => ['adm' => 'Aprovado', 'usuario' => 'Publicado', 'publicacao' => 'Aprovado'],
    'REPROVADO_ADM' => ['adm' => 'Recusado pela ADM', 'usuario' => 'Recusado', 'publicacao' => 'Reprovado'],
    'ERRO_ANALISE' => ['adm' => 'Erro na análise', 'usuario' => 'Em processamento', 'publicacao' => 'Em Analise'],
];

/** Mensagens técnicas de erro -> texto para o administrador (nunca exibidas ao usuário) */
const MODERACAO_ERROS_ADM = [
    'sdk_ausente' => 'Dependências da IA não instaladas no servidor (pasta vendor/ ausente: execute composer install).',
    'cota_esgotada' => 'Créditos ou cota da API de IA esgotados (verifique o faturamento da conta).',
    'chave_ausente' => 'Chave da API da IA não configurada.',
    'autenticacao' => 'A chave da API da IA foi recusada.',
    'permissao' => 'A chave da API não tem permissão para este modelo.',
    'modelo_invalido' => 'Modelo de IA configurado não encontrado.',
    'requisicao_invalida' => 'A requisição à IA foi rejeitada (verifique imagens e configuração).',
    'limite_taxa' => 'Limite de requisições da API atingido; nova tentativa agendada.',
    'servidor_ia' => 'Serviço de IA indisponível; nova tentativa agendada.',
    'conexao' => 'Falha de conexão ou tempo esgotado com a API de IA.',
    'saida_truncada' => 'A resposta da IA foi interrompida antes do fim.',
    'resposta_invalida' => 'A IA devolveu uma resposta fora do formato esperado.',
    'erro_interno' => 'Erro interno ao processar a análise.',
];

function moderacaoRotuloCategoria(string $codigo): string
{
    return MODERACAO_CATEGORIAS[$codigo]['rotulo'] ?? $codigo;
}

function moderacaoRotuloStatusAdm(?string $status): string
{
    return MODERACAO_STATUS[$status ?? '']['adm'] ?? 'Sem registro';
}

function moderacaoMensagemErroAdm(?string $codigo): string
{
    if ($codigo === null || $codigo === '') {
        return '';
    }
    if (strpos($codigo, 'status_') === 0) {
        return 'A API de IA respondeu com erro (' . substr($codigo, 7) . ').';
    }
    return MODERACAO_ERROS_ADM[$codigo] ?? 'Falha na análise automática.';
}

/**
 * Situação exibida ao AUTOR do conteúdo. Nunca inclui detalhes internos,
 * nomes de modelo, texto gerado pela IA ou instruções do agente.
 *
 * @param string[] $categorias categorias da análise aplicada (para recusas da IA)
 */
function moderacaoSituacaoParaUsuario(?string $status, array $categorias = [], ?string $justificativaAdm = null): array
{
    $status = $status ?: 'AGUARDANDO_IA';
    switch ($status) {
        case 'APROVADO':
            return ['rotulo' => 'Publicado', 'tom' => 'ok', 'mensagem' => 'Seu conteúdo foi aprovado e já está disponível na plataforma.'];
        case 'PENDENTE':
            return ['rotulo' => 'Aguardando aprovação', 'tom' => 'pendente', 'mensagem' => 'A verificação automática foi concluída. Agora seu conteúdo aguarda a revisão de um administrador.'];
        case 'ERRO_ANALISE':
            return ['rotulo' => 'Em processamento', 'tom' => 'pendente', 'mensagem' => 'A verificação automática está temporariamente indisponível. Seu conteúdo continua na fila e será revisado pela equipe — não é preciso reenviar.'];
        case 'REPROVADO_IA':
            $motivos = [];
            foreach ($categorias as $c) {
                if (isset(MODERACAO_CATEGORIAS[$c]) && $c !== 'MODERATION_MANIPULATION' && $c !== 'OTHER') {
                    $motivos[] = MODERACAO_CATEGORIAS[$c]['usuario'];
                }
            }
            $motivos = array_values(array_unique($motivos));
            $texto = $motivos
                ? 'Nossa verificação automática identificou possível ' . implode('; ', $motivos) . '.'
                : 'Nossa verificação automática identificou um possível desacordo com as regras da comunidade.';
            return ['rotulo' => 'Recusado', 'tom' => 'recusado', 'mensagem' => $texto . ' Esta decisão ainda pode ser revista por um administrador. Se acredita que foi um engano, aguarde a revisão.'];
        case 'REPROVADO_ADM':
            $j = trim((string) $justificativaAdm);
            return ['rotulo' => 'Recusado', 'tom' => 'recusado', 'mensagem' => $j !== ''
                ? 'Seu conteúdo foi recusado pela moderação. Motivo: ' . $j
                : 'Seu conteúdo foi recusado pela moderação por não estar de acordo com as regras da comunidade.'];
        case 'AGUARDANDO_IA':
        default:
            return ['rotulo' => 'Aguardando análise', 'tom' => 'pendente', 'mensagem' => 'Recebemos seu conteúdo. Ele está passando por uma verificação automática e depois será revisado por um administrador.'];
    }
}
