<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Monolog\Logger;

/**
 * Fábrica do canal de log "email" (driver "custom" em config/logging.php).
 */
final class CriaLoggerDeAlertaPorEmail
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __invoke(array $config): Logger
    {
        return new Logger('alerta-por-email', [
            new AlertaDeErroPorEmailHandler(
                destinatario: (string) ($config['para'] ?? ''),
                intervaloEmMinutos: max(1, (int) ($config['intervalo_em_minutos'] ?? 30)),
                maximoPorHora: max(1, (int) ($config['maximo_por_hora'] ?? 20)),
                cacheStore: (string) ($config['cache_store'] ?? 'file'),
                level: $config['level'] ?? 'error',
            ),
        ]);
    }
}
