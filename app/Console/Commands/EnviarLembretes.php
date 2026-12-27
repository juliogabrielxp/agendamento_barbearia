<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\UseCases\EnviarLembretesDaVesperaUseCase;
use Illuminate\Console\Command;
use Throwable;

/** Agendado em routes/console.php. Rodar de novo no mesmo dia não repete lembrete. */
final class EnviarLembretes extends Command
{
    protected $signature = 'lembretes:enviar';

    protected $description = 'Lembra por push os clientes que têm horário confirmado amanhã';

    public function handle(EnviarLembretesDaVesperaUseCase $useCase): int
    {
        $entregues = $useCase->executar(fn (Throwable $e) => report($e));

        $this->info("Lembretes entregues: {$entregues}");

        return self::SUCCESS;
    }
}
