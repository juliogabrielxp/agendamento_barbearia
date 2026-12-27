<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use DateTimeImmutable;

final class RemarcarAgendamentoInput
{
    public function __construct(
        public readonly int $agendamentoId,
        // Necessário antes de ler o agendamento, para travar a agenda primeiro
        public readonly int $profissionalId,
        public readonly DateTimeImmutable $novoInicio,
        public readonly bool $podeAtravessarIntervalo = false,
    ) {}
}
