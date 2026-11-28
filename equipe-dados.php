<?php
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
 *  - links:          [['tipo' => 'github'|'linkedin'|'site'|'email', 'rotulo' => '...', 'url' => 'https://...'], ...]
 *  - usuario_plataforma: nomeDeUsuario da conta no Espaço em Foco (os dados do perfil
 *                        são buscados no banco por api/api-equipe-perfil.php)
 */

return [
    [
        'id' => 'caua',
        'nome' => 'Cauã Costa de Camargo',
        'foto' => 'img/caua-foto.png',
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
        'foto' => 'img/felipe-foto.png',
        'cargo' => null,
        'biografia' => null,
        'contribuicoes' => [],
        'tecnologias' => [],
        'links' => [],
        'usuario_plataforma' => 'felipe.passeri',
    ],
    [
        'id' => 'lucas',
        'nome' => 'Lucas Guidetti Gonzalez',
        'foto' => 'img/lucas-foto.png',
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
        'foto' => 'img/guilherme-foto.png',
        'cargo' => null,
        'biografia' => null,
        'contribuicoes' => [],
        'tecnologias' => [],
        'links' => [],
        'usuario_plataforma' => null,
    ],
];
