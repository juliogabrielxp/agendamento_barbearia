<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exceptions\AgendamentoInvalidoException;
use DateTimeImmutable;
use DomainException;

class Agendamento
{
    public function __construct(
        private readonly int $profissionalId,
        private readonly int $clienteId,
        private readonly int $servicoId,
        private readonly DateTimeImmutable $inicio,
        private readonly int $duracaoEmMinutos,
        private readonly ?int $id = null,
        // pendente (aguardando a dona) | confirmado | concluido | cancelado
        private string $status = 'confirmado',
        // Preço do serviço no momento da reserva ("250.00"); null em agendamento só calculado
        private readonly ?string $preco = null,
    ) {}

    public function id(): ?int
    {
        return $this->id;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function profissionalId(): int
    {
        return $this->profissionalId;
    }

    public function clienteId(): int
    {
        return $this->clienteId;
    }

    public function servicoId(): int
    {
        return $this->servicoId;
    }

    public function inicio(): DateTimeImmutable
    {
        return $this->inicio;
    }

    public function duracaoEmMinutos(): int
    {
        return $this->duracaoEmMinutos;
    }

    public function preco(): ?string
    {
        return $this->preco;
    }

    public function fim(): DateTimeImmutable
    {
        return $this->inicio->modify("+{$this->duracaoEmMinutos} minutes");
    }

    public function conflitaCom(Agendamento $outro): bool
    {
        if ($this->profissionalId !== $outro->profissionalId) {
            return false;
        }

        return $this->inicio < $outro->fim() && $this->fim() > $outro->inicio;
    }

    /** Reservas gravadas e com o mesmo id; um agendamento ainda sem id nunca é o mesmo que outro */
    public function ehOMesmoQue(Agendamento $outro): bool
    {
        return $this->id !== null && $this->id === $outro->id;
    }

    /** A mesma reserva em outro horário: duração, preço e status não mudam */
    public function remarcarPara(DateTimeImmutable $novoInicio): self
    {
        if (! in_array($this->status, ['pendente', 'confirmado'], true)) {
            throw AgendamentoInvalidoException::naoPodeSerRemarcado();
        }

        return new self(
            profissionalId: $this->profissionalId,
            clienteId: $this->clienteId,
            servicoId: $this->servicoId,
            inicio: $novoInicio,
            duracaoEmMinutos: $this->duracaoEmMinutos,
            id: $this->id,
            status: $this->status,
            preco: $this->preco,
        );
    }

    /**
     * Pedido de horário em serviço que a dona confirma à mão: já segura o horário na
     * agenda, mas só vira atendimento marcado depois que ela confirmar.
     */
    public function estaPendente(): bool
    {
        return $this->status === 'pendente';
    }

    public function confirmar(): void
    {
        if (! $this->estaPendente()) {
            throw new DomainException('Só um pedido aguardando confirmação pode ser confirmado.');
        }

        $this->status = 'confirmado';
    }

    public function concluir(): void
    {
        if ($this->status === 'cancelado') {
            throw new DomainException('Não é possível concluir um agendamento cancelado.');
        }

        if ($this->estaPendente()) {
            throw new DomainException('Confirme o pedido antes de concluir o atendimento.');
        }

        $this->status = 'concluido';
    }

    public function cancelar(): void
    {
        if ($this->status === 'concluido') {
            throw new DomainException('Não é possível cancelar um agendamento já concluído.');
        }

        $this->status = 'cancelado';
    }

    /**
     * O cliente só cancela antes do horário começar. Depois disso quem decide o que
     * aconteceu é a dona (concluído ou cancelado), para o histórico não perder atendimento.
     */
    public function cancelarPeloCliente(DateTimeImmutable $agora): void
    {
        if ($this->status === 'confirmado' && $this->inicio <= $agora) {
            throw new DomainException('Não é possível cancelar um horário que já começou.');
        }

        $this->cancelar();
    }
}
