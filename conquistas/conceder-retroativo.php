<?php
/**
 * Concessão retroativa de conquistas — somente CLI.
 *
 * Concede as conquistas ativas a todos os usuários verificados que JÁ cumprem os requisitos
 * (ex.: logo depois de aplicar migracao-conquistas-2026-12-02.sql). Pode ser executado várias
 * vezes: quem já tem a conquista não a recebe de novo. A data de desbloqueio é a da concessão
 * e o registro fica marcado como retroativo (nenhuma data é inventada).
 *
 * Uso:
 *   php conquistas/conceder-retroativo.php            (todas as conquistas ativas)
 *   php conquistas/conceder-retroativo.php --id=12    (uma conquista)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acesso negado.');
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/servico.php';

$opcoes = getopt('', ['id::']);
$id = isset($opcoes['id']) ? (int) $opcoes['id'] : null;

try {
    $r = ServicoConquistas::com(getDB())->concederRetroativo($id);
    printf("Conquistas verificadas: %d\nDesbloqueios concedidos agora: %d\n", $r['conquistas'], $r['concessoes']);
} catch (Throwable $e) {
    fwrite(STDERR, 'Falha na concessão retroativa: ' . $e->getMessage() . "\n");
    exit(1);
}
