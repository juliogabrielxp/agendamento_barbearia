<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use DateTimeImmutable;

final class CriarBloqueioDeAgendaInput
{
    public function __construct(
        public readonly int $estabelecimentoId,
        // null = o estabelecimento inteiro. Quem chama já conferiu que o profissional é do estabelecimento
        public readonly ?int $profissionalId,
        public readonly DateTimeImmutable $inicio,
        public readonly DateTimeImmutable $fim,
        public readonly ?string $motivo = null,
    ) {}
}
