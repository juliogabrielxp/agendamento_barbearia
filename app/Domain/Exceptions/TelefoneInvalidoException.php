<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use DomainException;

class TelefoneInvalidoException extends DomainException
{
    public static function semDdd(): self
    {
        return new self('Informe o telefone com DDD, por exemplo (83) 99999-0000.');
    }
}
