<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

use App\Domain\BloqueioDeAgenda;
use DateTimeImmutable;

interface BloqueioDeAgendaRepositoryInterface
{
    /**
     * Bloqueios que valem para o profissional (os dele e os do estabelecimento inteiro)
     * e encostam no período [de, ate).
     *
     * @return BloqueioDeAgenda[]
     */
    public function buscarDoProfissionalNoPeriodo(int $profissionalId, DateTimeImmutable $de, DateTimeImmutable $ate): array;

    /**
     * Todos os bloqueios do estabelecimento (de qualquer profissional) que encostam em [de, ate).
     *
     * @return BloqueioDeAgenda[]
     */
    public function buscarDoEstabelecimentoNoPeriodo(int $estabelecimentoId, DateTimeImmutable $de, DateTimeImmutable $ate): array;

    /** Grava e devolve o bloqueio com o id */
    public function salvar(BloqueioDeAgenda $bloqueio): BloqueioDeAgenda;
}
