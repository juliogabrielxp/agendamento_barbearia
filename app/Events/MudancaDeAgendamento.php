<?php

declare(strict_types=1);

namespace App\Events;

enum MudancaDeAgendamento
{
    case Confirmado;
    case Recusado;
    case Cancelado;
    case Remarcado;
}
