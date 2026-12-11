<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Agendamento;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;

/**
 * Pedido de horário em serviço com confirmação manual: nasce pendente, segura o horário
 * e só vira atendimento marcado quando a dona confirma.
 */
class AgendamentoPendenteTest extends TestCase
{
    public function test_dona_confirma_pedido_pendente(): void
    {
        $pedido = $this->agendamento('pendente');

        $pedido->confirmar();

        $this->assertSame('confirmado', $pedido->status());
        $this->assertFalse($pedido->estaPendente());
    }

    public function test_nao_confirma_o_que_nao_esta_pendente(): void
    {
        $this->expectException(DomainException::class);

        $this->agendamento('cancelado')->confirmar();
    }

    public function test_nao_conclui_pedido_que_a_dona_ainda_nao_confirmou(): void
    {
        $this->expectException(DomainException::class);

        $this->agendamento('pendente')->concluir();
    }

    public function test_recusar_um_pedido_e_cancelar(): void
    {
        $pedido = $this->agendamento('pendente');

        $pedido->cancelar();

        $this->assertSame('cancelado', $pedido->status());
    }

    public function test_pedido_pendente_ocupa_o_horario_como_um_confirmado(): void
    {
        $pedido = $this->agendamento('pendente');
        $outro = new Agendamento(1, 9, 1, new DateTimeImmutable('2030-01-10 10:15'), 30);

        $this->assertTrue($outro->conflitaCom($pedido));
    }

    private function agendamento(string $status): Agendamento
    {
        return new Agendamento(
            profissionalId: 1,
            clienteId: 2,
            servicoId: 1,
            inicio: new DateTimeImmutable('2030-01-10 10:00'),
            duracaoEmMinutos: 30,
            id: 1,
            status: $status,
        );
    }
}
