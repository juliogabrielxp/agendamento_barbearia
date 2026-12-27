<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Agendamento;
use App\Domain\BloqueioDeAgenda;
use App\Domain\Exceptions\BloqueioInvalidoException;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class BloqueioDeAgendaTest extends TestCase
{
    public function test_recusa_fim_igual_ou_antes_do_inicio(): void
    {
        $this->expectException(BloqueioInvalidoException::class);

        $this->bloqueio('14:00', '14:00');
    }

    public function test_o_fim_e_exclusivo_e_o_inicio_inclusivo(): void
    {
        $bloqueio = $this->bloqueio('14:00', '16:00');

        $this->assertFalse($bloqueio->sobrepoe($this->as('13:30'), $this->as('14:00')));
        $this->assertTrue($bloqueio->sobrepoe($this->as('13:30'), $this->as('14:30')));
        $this->assertTrue($bloqueio->sobrepoe($this->as('15:30'), $this->as('16:30')));
        $this->assertFalse($bloqueio->sobrepoe($this->as('16:00'), $this->as('16:30')));
    }

    public function test_bloqueio_sem_profissional_vale_para_todos(): void
    {
        $doEstabelecimento = $this->bloqueio('14:00', '16:00');
        $daJoana = $this->bloqueio('14:00', '16:00', profissionalId: 7);

        $this->assertTrue($doEstabelecimento->valeParaProfissional(3));
        $this->assertTrue($daJoana->valeParaProfissional(7));
        $this->assertFalse($daJoana->valeParaProfissional(3));
    }

    public function test_impede_agendamento_que_entra_no_periodo_so_do_profissional_certo(): void
    {
        $daJoana = $this->bloqueio('14:00', '16:00', profissionalId: 7);

        // Trança de 2 h que começa antes do bloqueio e entra nele
        $this->assertTrue($daJoana->impede($this->agendamento(profissionalId: 7, inicio: '13:00', minutos: 120)));
        $this->assertFalse($daJoana->impede($this->agendamento(profissionalId: 3, inicio: '13:00', minutos: 120)));
        $this->assertFalse($daJoana->impede($this->agendamento(profissionalId: 7, inicio: '12:00', minutos: 120)));
    }

    public function test_cobre_so_quando_o_periodo_inteiro_esta_dentro(): void
    {
        $bloqueio = $this->bloqueio('08:00', '18:00');

        $this->assertTrue($bloqueio->cobre($this->as('08:00'), $this->as('18:00')));
        $this->assertFalse($bloqueio->cobre($this->as('08:00'), $this->as('19:00')));
    }

    private function bloqueio(string $inicio, string $fim, ?int $profissionalId = null): BloqueioDeAgenda
    {
        return new BloqueioDeAgenda(1, $profissionalId, $this->as($inicio), $this->as($fim));
    }

    private function agendamento(int $profissionalId, string $inicio, int $minutos): Agendamento
    {
        return new Agendamento($profissionalId, 1, 1, $this->as($inicio), $minutos);
    }

    private function as(string $hora): DateTimeImmutable
    {
        return new DateTimeImmutable("2030-01-10 {$hora}");
    }
}
