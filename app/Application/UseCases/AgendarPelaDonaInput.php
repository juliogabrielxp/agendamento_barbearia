<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Telefone;
use DateTimeImmutable;

final class AgendarPelaDonaInput
{
    /** Quem chama já conferiu que serviço e profissional são do estabelecimento */
    public function __construct(
        public readonly int $estabelecimentoId,
        public readonly string $nomeDoCliente,
        public readonly Telefone $telefoneDoCliente,
        public readonly int $profissionalId,
        public readonly int $servicoId,
        public readonly int $duracaoEmMinutos,
        public readonly string $preco,
        public readonly DateTimeImmutable $inicio,
        public readonly bool $podeAtravessarIntervalo = false,
    ) {}
}
