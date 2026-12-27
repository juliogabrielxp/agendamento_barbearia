<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Exceptions\TelefoneInvalidoException;
use App\Domain\Telefone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TelefoneTest extends TestCase
{
    #[DataProvider('validos')]
    public function test_guarda_so_os_digitos_sem_o_codigo_do_pais(string $digitado, string $esperado): void
    {
        $this->assertSame($esperado, (new Telefone($digitado))->digitos());
    }

    public static function validos(): array
    {
        return [
            'com máscara' => ['(83) 99999-0000', '83999990000'],
            'com +55' => ['+55 83 99999-0000', '83999990000'],
            'fixo' => ['83 3222-1111', '8332221111'],
            'DDD 55 não é código do país' => ['(55) 99999-0000', '55999990000'],
        ];
    }

    #[DataProvider('invalidos')]
    public function test_recusa_numero_incompleto(string $digitado): void
    {
        $this->expectException(TelefoneInvalidoException::class);

        new Telefone($digitado);
    }

    public static function invalidos(): array
    {
        return ['vazio' => [''], 'sem DDD' => ['99999-0000'], 'com dígito a mais' => ['83 99999-00001'], 'texto' => ['não sei']];
    }
}
