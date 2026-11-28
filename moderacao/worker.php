<?php
/**
 * Worker da fila de pré-moderação — executado pelo cron (somente CLI).
 *
 * cPanel (HostGator) > Cron Jobs, a cada 5 minutos:
 *   php /home/SEU_USUARIO/public_html/moderacao/worker.php >/dev/null 2>&1
 *
 * Opções:
 *   --limite=N   máximo de itens nesta execução (padrão: MODERACAO_IA_MAX_POR_EXECUCAO)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acesso negado.');
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/servico.php';

// Evita execuções sobrepostas do cron
$trava = fopen(sys_get_temp_dir() . '/espaco-em-foco-moderacao.lock', 'c');
if (!$trava || !flock($trava, LOCK_EX | LOCK_NB)) {
    echo "Outra execução do worker está em andamento.\n";
    exit(0);
}

$opcoes = getopt('', ['limite::']);
$limite = isset($opcoes['limite']) ? max(1, (int) $opcoes['limite']) : null;

try {
    $resultado = (new ServicoModeracao(getDB()))->processarFila($limite);
    echo date('c') . ' - itens processados: ' . count($resultado) . "\n";
    foreach ($resultado as $r) {
        echo "  {$r['tipo']}#{$r['id']} -> {$r['status']}\n";
    }
} catch (Throwable $e) {
    error_log('[moderacao-worker] ' . $e->getMessage());
    echo "Erro: falha ao processar a fila (detalhes no log do PHP).\n";
    exit(1);
} finally {
    flock($trava, LOCK_UN);
    fclose($trava);
}
