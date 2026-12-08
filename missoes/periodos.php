<?php
/**
 * Relógio e períodos das missões. Tudo em America/Sao_Paulo, calculado pelo PHP:
 * nem o relógio do navegador nem o fuso do servidor (PHP ou MySQL) influenciam a renovação.
 */
const MISSOES_FUSO = 'America/Sao_Paulo';
const MISSOES_FORMATO_DATA = 'Y-m-d H:i:s';

/** Agora, em horário de Brasília. $fixar existe só para os testes automatizados (CLI). */
function missoesAgora(?DateTimeImmutable $fixar = null): DateTimeImmutable
{
    static $fixo = null;
    if ($fixar !== null && PHP_SAPI === 'cli') {
        $fixo = $fixar;
    }
    return $fixo ?? new DateTimeImmutable('now', new DateTimeZone(MISSOES_FUSO));
}

/**
 * Período que contém o instante informado: [início, fim).
 * Diária: da meia-noite à meia-noite. Semanal: de segunda, 00:00, até a segunda seguinte.
 *
 * @return array{inicio: DateTimeImmutable, fim: DateTimeImmutable}
 */
function missoesPeriodo(string $tipo, DateTimeImmutable $agora): array
{
    $hoje = $agora->setTimezone(new DateTimeZone(MISSOES_FUSO))->setTime(0, 0);
    if ($tipo === 'diaria') {
        return ['inicio' => $hoje, 'fim' => $hoje->modify('+1 day')];
    }
    // format('N'): 1 = segunda ... 7 = domingo
    $inicio = $hoje->modify('-' . ((int) $hoje->format('N') - 1) . ' days');
    return ['inicio' => $inicio, 'fim' => $inicio->modify('+7 days')];
}

/** Dias que ainda restam até o fim, contando hoje (um período semanal gerado na sexta tem 3). */
function missoesDiasRestantes(DateTimeImmutable $agora, DateTimeImmutable $fim): int
{
    $hoje = $agora->setTimezone(new DateTimeZone(MISSOES_FUSO))->setTime(0, 0);
    return max(1, (int) $hoje->diff($fim->setTimezone(new DateTimeZone(MISSOES_FUSO)))->days);
}

/** Converte uma data gravada no banco (horário de Brasília) em objeto. */
function missoesData(string $data): DateTimeImmutable
{
    return new DateTimeImmutable($data, new DateTimeZone(MISSOES_FUSO));
}
