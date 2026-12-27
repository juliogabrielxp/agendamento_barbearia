<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** O que é preciso para lembrar um cliente do horário dele */
final class Lembrete
{
    public function __construct(
        public readonly int $agendamentoId,
        public readonly int $usuarioId,
        public readonly int $estabelecimentoId,
        public readonly string $servico,
        public readonly string $profissional,
        public readonly DateTimeImmutable $inicio,
    ) {}
}
