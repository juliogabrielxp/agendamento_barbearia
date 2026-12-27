<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

final class AgendamentoAlteradoPelaDona
{
    use Dispatchable;

    public function __construct(
        public readonly int $agendamentoId,
        public readonly MudancaDeAgendamento $mudanca
    ) {}
}
