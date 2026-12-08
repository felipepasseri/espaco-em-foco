<?php
/**
 * Regras para criar ou trocar a senha (cadastro, redefinição e edição de perfil).
 *
 * Lista única: o servidor valida com ela, e a tela recebe as mesmas expressões para marcar cada
 * item (scripts/senha-forca.js). Por isso elas precisam funcionar em PHP e em JavaScript, ambos
 * com o modificador "u". O login não usa estas regras: senhas antigas continuam valendo.
 */

require_once __DIR__ . '/../caminhos.php';

const SENHA_REGRAS = [
    'Pelo menos 8 caracteres' => '.{8,}',
    'Uma letra maiúscula' => '\p{Lu}',
    'Uma letra minúscula' => '\p{Ll}',
    'Um número' => '[0-9]',
    'Um caractere especial (!@#$%)' => '[^\p{L}\p{M}\p{N}\p{Z}\p{C}]',
];

const SENHA_REGRAS_ERRO = 'A senha precisa cumprir todos os requisitos da lista.';

function senhaCumpreRegras(string $senha): bool
{
    foreach (SENHA_REGRAS as $regra) {
        if (preg_match('/' . $regra . '/u', $senha) !== 1) {
            return false;
        }
    }
    return true;
}

/**
 * Lista de requisitos e barra de força, para colocar logo abaixo do campo de senha.
 * $opcional: o campo pode ficar vazio (a lista só aparece quando a pessoa entra nele).
 */
function senhaForcaHtml(string $idCampo, bool $opcional = false): string
{
    $itens = '';
    foreach (SENHA_REGRAS as $texto => $regra) {
        $itens .= '<li data-regra="' . htmlspecialchars($regra, ENT_QUOTES, 'UTF-8') . '">'
            . '<svg viewBox="0 0 16 16" aria-hidden="true"><path class="senha-forca-circulo" d="M8 1.5a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13z"/><path class="senha-forca-visto" d="M4.8 8.3l2.2 2.2l4.3-4.6"/></svg>'
            . '<span>' . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '<span class="senha-forca-oculto"></span></span></li>';
    }
    return '<div class="senha-forca" id="' . $idCampo . '-forca" data-campo="' . $idCampo . '"' . ($opcional ? ' data-opcional hidden' : '') . '>'
        . '<ul class="senha-forca-lista" aria-label="Requisitos da senha">' . $itens . '</ul>'
        . '<div class="senha-forca-barra" aria-hidden="true"><span></span></div>'
        . '<div class="senha-forca-nivel" role="status">Força da senha</div>'
        . '</div>';
}

/** <script> da lista e da barra de força. */
function senhaForcaScript(): string
{
    return '<script src="' . urlEstatico('scripts/senha-forca.js') . '" defer></script>';
}
