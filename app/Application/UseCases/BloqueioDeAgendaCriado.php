<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Agendamento;
use App\Domain\BloqueioDeAgenda;

final class BloqueioDeAgendaCriado
{
    /** @param Agendamento[] $agendamentosAfetados marcados antes do bloqueio e que continuam de pé */
    public function __construct(
        public readonly BloqueioDeAgenda $bloqueio,
        public readonly array $agendamentosAfetados,
    ) {}
}
