<?php
/**
 * Moderação de posts pelo administrador (aprovar | reprovar | reanalisar).
 * Regras e auditoria em moderacao/servico.php.
 */
require_once __DIR__ . '/adm-moderacao-acao.php';
executarAcaoModeracaoAdm('post');
