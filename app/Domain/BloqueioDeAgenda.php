<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exceptions\BloqueioInvalidoException;
use DateTimeImmutable;

/**
 * Período em que a agenda fica fechada (folga, férias, feriado, compromisso da dona).
 * Sem profissional, vale para o estabelecimento inteiro. O fim é exclusivo: um bloqueio
 * de 14:00 a 16:00 deixa livre o horário que começa às 16:00.
 */
final class BloqueioDeAgenda
{
    public function __construct(
        private readonly int $estabelecimentoId,
        private readonly ?int $profissionalId,
        private readonly DateTimeImmutable $inicio,
        private readonly DateTimeImmutable $fim,
        private readonly ?string $motivo = null,
        private readonly ?int $id = null,
    ) {
        if ($fim <= $inicio) {
            throw BloqueioInvalidoException::fimAntesDoInicio();
        }
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function estabelecimentoId(): int
    {
        return $this->estabelecimentoId;
    }

    public function profissionalId(): ?int
    {
        return $this->profissionalId;
    }

    public function inicio(): DateTimeImmutable
    {
        return $this->inicio;
    }

    public function fim(): DateTimeImmutable
    {
        return $this->fim;
    }

    public function motivo(): ?string
    {
        return $this->motivo;
    }

    public function valeParaOEstabelecimentoInteiro(): bool
    {
        return $this->profissionalId === null;
    }

    public function valeParaProfissional(int $profissionalId): bool
    {
        return $this->profissionalId === null || $this->profissionalId === $profissionalId;
    }

    /** O período [inicio, fim) encosta em alguma parte do bloqueio? */
    public function sobrepoe(DateTimeImmutable $inicio, DateTimeImmutable $fim): bool
    {
        return $inicio < $this->fim && $fim > $this->inicio;
    }

    /** O período [inicio, fim) está todo dentro do bloqueio? */
    public function cobre(DateTimeImmutable $inicio, DateTimeImmutable $fim): bool
    {
        return $inicio >= $this->inicio && $fim <= $this->fim;
    }

    public function impede(Agendamento $agendamento): bool
    {
        return $this->valeParaProfissional($agendamento->profissionalId())
            && $this->sobrepoe($agendamento->inicio(), $agendamento->fim());
    }
}
