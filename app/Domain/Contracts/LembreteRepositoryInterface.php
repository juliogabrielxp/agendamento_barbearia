<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

use App\Domain\Lembrete;
use DateTimeImmutable;

interface LembreteRepositoryInterface
{
    /**
     * Agendamentos confirmados que começam em [de, ate), de cliente com conta, criados
     * antes de $criadosAntesDe e ainda sem lembrete.
     *
     * @return Lembrete[]
     */
    public function buscarPendentes(DateTimeImmutable $de, DateTimeImmutable $ate, DateTimeImmutable $criadosAntesDe): array;

    /**
     * Marca o lembrete como enviado. Devolve false se outra execução já marcou, ou se o
     * agendamento foi cancelado ou remarcado depois da busca: aí não é para enviar.
     */
    public function reservarEnvio(Lembrete $lembrete, DateTimeImmutable $agora): bool;
}
