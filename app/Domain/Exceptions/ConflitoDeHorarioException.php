<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use DomainException;

class ConflitoDeHorarioException extends DomainException
{
    public function __construct(string $mensagem = 'Já existe um agendamento nesse horário para este profissional.')
    {
        parent::__construct($mensagem);
    }

    public static function horarioBloqueado(): self
    {
        return new self('A agenda está fechada nesse horário.');
    }
}
