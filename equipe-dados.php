<?php
require_once __DIR__ . '/caminhos.php';
/**
 * Dados da seção "Conheça nossa equipe" (index.php).
 *
 * Fonte única para os cards e para o modal de cada criador. Campos ainda não
 * fornecidos ficam vazios (null / []) e a interface mostra "em breve" — nenhuma
 * informação pessoal foi inventada. Para preencher, edite apenas este arquivo:
 *
 *  - cargo:          string   ex.: 'Desenvolvedor full-stack'
 *  - biografia:      string
 *  - contribuicoes:  string[] principais contribuições no projeto
 *  - tecnologias:    string[] tecnologias / áreas de atuação
 *  - links:          [['tipo' => 'github'|'linkedin'|'instagram'|'site'|'email', 'rotulo' => '...', 'url' => 'https://...'], ...]
 *  - usuario_plataforma: nomeDeUsuario da conta no Espaço em Foco (os dados do perfil
 *                        são buscados no banco por api/api-equipe-perfil.php)
 */

return [
    [
        'id' => 'caua',
        'nome' => 'Cauã Costa de Camargo',
        'foto' => URL_BASE . '/img/caua-foto.png',
        'cargo' => null,
        'biografia' => null,
        'contribuicoes' => [],
        'tecnologias' => [],
        'links' => [],
        'usuario_plataforma' => null,
    ],
    [
        'id' => 'felipe',
        'nome' => 'Felipe Passeri Reis',
        'foto' => URL_BASE . '/img/felipe-foto.png',
        'cargo' => 'Desenvolvedor Full Stack',
        'biografia' => "Natural de Piracicaba (SP), Felipe é desenvolvedor Full Stack, com formação técnica pela Etec, e divulgador científico. O interesse pelo universo começou em 2018, numa visita ao Observatório Municipal de Piracicaba, e o levou a grupos de estudo, a competições de astronomia e à criação do perfil @astronomia_absoluta, que passou de 100 mil seguidores no Instagram.\n\n"
            . "Em 2024, aos 16 anos, participou da Campanha de Caça Asteroides do MCTI, em parceria com a NASA e a IASC. Analisando imagens reais de observatórios no Havaí, identificou preliminarmente um possível asteroide e foi o único representante de Piracicaba premiado com medalha na cerimônia oficial do MCTI, em Brasília. Se o objeto for confirmado após o período de monitoramento, de três a cinco anos, ele poderá escolher o nome do asteroide.\n\n"
            . "No Espaço em Foco, une as duas paixões: usa a programação para tornar o aprendizado de astronomia mais acessível e envolvente. Seu objetivo é seguir carreira em ciência de dados e inteligência artificial.",
        'contribuicoes' => [
            'Desenvolvimento de grande parte da plataforma, do cadastro e login (com verificação de e-mail e recuperação de senha) à tela inicial do usuário.',
            'Sistema de XP, níveis, camadas e ranking dos usuários.',
            'Perfil de usuário: edição de perfil e foto, hover card e página pública com artigos concluídos, posts e artigos publicados.',
            'Sistema de seguidores e seguindo.',
            'Comunidade: fórum com posts, comentários, likes, deslikes, reposts e denúncias.',
            'Artigos com quizzes de múltipla escolha e de lacunas, envio de artigos pelos usuários e validação das respostas.',
            'Estruturação do painel administrativo: aprovação de posts e artigos, denúncias, gestão de conteúdo e métricas.',
            'Agente de IA para a pré-moderação de posts e artigos, com a decisão final do administrador.',
            'Sistema de conquistas com notificações e envio de e-mails da plataforma.',
        ],
        'tecnologias' => [
            'Desenvolvimento Full Stack',
            'HTML5',
            'CSS3',
            'JavaScript',
            'PHP',
            'MySQL',
            'Java',
            'C#',
            'Git e GitHub',
            'Integração com IA',
            'Astronomia',
            'Divulgação científica',
        ],
        'links' => [
            ['tipo' => 'github', 'rotulo' => 'GitHub', 'url' => 'https://github.com/felipepasseri'],
            ['tipo' => 'instagram', 'rotulo' => 'Instagram pessoal', 'url' => 'https://www.instagram.com/felipe.passeri/'],
            ['tipo' => 'instagram', 'rotulo' => '@astronomia_absoluta', 'url' => 'https://www.instagram.com/astronomia_absoluta/'],
            ['tipo' => 'site', 'rotulo' => 'felipepasseri.com', 'url' => 'http://felipepasseri.com/'],
        ],
        'usuario_plataforma' => 'felipe.passeri',
    ],
    [
        'id' => 'lucas',
        'nome' => 'Lucas Guidetti Gonzalez',
        'foto' => URL_BASE . '/img/lucas-foto.png',
        'cargo' => null,
        'biografia' => null,
        'contribuicoes' => [],
        'tecnologias' => [],
        'links' => [],
        'usuario_plataforma' => null,
    ],
    [
        'id' => 'guilherme',
        'nome' => 'Guilherme Moura Gmeiner',
        'foto' => URL_BASE . '/img/guilherme-foto.png',
        'cargo' => null,
        'biografia' => null,
        'contribuicoes' => [],
        'tecnologias' => [],
        'links' => [],
        'usuario_plataforma' => null,
    ],
];
