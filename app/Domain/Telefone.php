<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exceptions\TelefoneInvalidoException;

/**
 * Telefone brasileiro com DDD, guardado só com dígitos ("83999990000"): o mesmo número
 * digitado com ou sem máscara, com ou sem +55, tem que ser reconhecido como o mesmo.
 */
final class Telefone
{
    private readonly string $digitos;

    public function __construct(string $valor)
    {
        $digitos = preg_replace('/\D/', '', $valor);

        // 55 também é DDD (RS): só é código do país se sobrar um número com DDD depois dele
        if (strlen($digitos) >= 12 && str_starts_with($digitos, '55')) {
            $digitos = substr($digitos, 2);
        }

        if (preg_match('/^[1-9]{2}\d{8,9}$/', $digitos) !== 1) {
            throw TelefoneInvalidoException::semDdd();
        }

        $this->digitos = $digitos;
    }

    public function digitos(): string
    {
        return $this->digitos;
    }
}
