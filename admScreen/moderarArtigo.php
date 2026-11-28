<?php
/**
 * Moderação de artigos pelo administrador (aprovar | reprovar | reanalisar).
 * Regras e auditoria em moderacao/servico.php.
 */
require_once __DIR__ . '/adm-moderacao-acao.php';
executarAcaoModeracaoAdm('artigo');
