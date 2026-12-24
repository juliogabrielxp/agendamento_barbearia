<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use DomainException;

class BloqueioInvalidoException extends DomainException
{
    public static function fimAntesDoInicio(): self
    {
        return new self('O fim do bloqueio precisa ser depois do início.');
    }

    public static function noPassado(): self
    {
        return new self('Esse período já passou.');
    }

    public static function profissionalInexistente(): self
    {
        return new self('Profissional não encontrado neste estabelecimento.');
    }
}
