<?php

declare(strict_types=1);

namespace Tests\Unit\Application;

use App\Application\UseCases\AgendarHorarioInput;
use App\Application\UseCases\AgendarHorarioUseCase;
use App\Application\UseCases\VerificadorDeHorario;
use App\Domain\Agendamento;
use App\Domain\BloqueioDeAgenda;
use App\Domain\Contracts\AgendamentoRepositoryInterface;
use App\Domain\Contracts\BloqueioDeAgendaRepositoryInterface;
use App\Domain\Contracts\RelogioInterface;
use App\Domain\Contracts\TransacaoInterface;
use App\Domain\Exceptions\AgendamentoInvalidoException;
use App\Domain\Exceptions\ConflitoDeHorarioException;
use App\Domain\Expediente;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class AgendarHorarioUseCaseTest extends TestCase
{
    /** Registra a ordem das chamadas para provar que tudo acontece dentro da transação */
    private array $chamadas = [];

    public function test_deve_agendar_quando_nao_ha_conflito(): void
    {
        // Arrange
        $repositorio = $this->repositorioQueRegistra(agendamentosDoDia: []);

        $repositorio->expects($this->once())
            ->method('salvar')
            ->willReturnCallback(function () {
                $this->chamadas[] = 'salvar';
            });

        $useCase = new AgendarHorarioUseCase($repositorio, $this->transacaoQueRegistra(), $this->relogioParado(), new VerificadorDeHorario($repositorio, $this->bloqueiosQueRegistra()));

        // Act
        $useCase->executar($this->input('2026-08-10 10:00'));

        // Assert: trava antes de ler (bloqueios e agenda), e ler/gravar dentro da mesma transação
        $this->assertSame(
            ['inicio_transacao', 'travar', 'bloqueios', 'buscar', 'salvar', 'fim_transacao'],
            $this->chamadas
        );
    }

    public function test_nao_deve_agendar_quando_ha_conflito(): void
    {
        // Arrange
        $agendamentoExistente = new Agendamento(
            profissionalId: 1,
            clienteId: 50,
            servicoId: 1,
            inicio: new DateTimeImmutable('2026-08-10 10:00'),
            duracaoEmMinutos: 30
        );

        $repositorio = $this->repositorioQueRegistra(agendamentosDoDia: [$agendamentoExistente]);

        $repositorio->expects($this->never())
            ->method('salvar');

        $useCase = new AgendarHorarioUseCase($repositorio, $this->transacaoQueRegistra(), $this->relogioParado(), new VerificadorDeHorario($repositorio, $this->bloqueiosQueRegistra()));

        // Assert
        $this->expectException(ConflitoDeHorarioException::class);

        // Act
        $useCase->executar($this->input('2026-08-10 10:15')); // conflita
    }

    public function test_servico_com_confirmacao_manual_grava_o_agendamento_como_pendente(): void
    {
        $repositorio = $this->repositorioQueRegistra(agendamentosDoDia: []);

        $repositorio->expects($this->once())
            ->method('salvar')
            ->with($this->callback(fn (Agendamento $agendamento) => $agendamento->status() === 'pendente'));

        $useCase = new AgendarHorarioUseCase($repositorio, $this->transacaoQueRegistra(), $this->relogioParado(), new VerificadorDeHorario($repositorio, $this->bloqueiosQueRegistra()));

        $agendamento = $useCase->executar($this->input('2026-08-10 10:00', requerConfirmacao: true));

        $this->assertTrue($agendamento->estaPendente());
    }

    public function test_servico_comum_continua_nascendo_confirmado(): void
    {
        $repositorio = $this->repositorioQueRegistra(agendamentosDoDia: []);

        $repositorio->expects($this->once())
            ->method('salvar')
            ->with($this->callback(fn (Agendamento $agendamento) => $agendamento->status() === 'confirmado'));

        $useCase = new AgendarHorarioUseCase($repositorio, $this->transacaoQueRegistra(), $this->relogioParado(), new VerificadorDeHorario($repositorio, $this->bloqueiosQueRegistra()));

        $this->assertSame('confirmado', $useCase->executar($this->input('2026-08-10 10:00'))->status());
    }

    public function test_nao_agenda_em_dia_que_o_estabelecimento_nao_abre(): void
    {
        $segundaASabado = new Expediente('08:00', '19:00', diasDeFuncionamento: [1, 2, 3, 4, 5, 6]);
        $repositorio = $this->repositorioQueRegistra(agendamentosDoDia: [], expediente: $segundaASabado);

        $repositorio->expects($this->never())->method('salvar');

        $useCase = new AgendarHorarioUseCase($repositorio, $this->transacaoQueRegistra(), $this->relogioParado(), new VerificadorDeHorario($repositorio, $this->bloqueiosQueRegistra()));

        $this->expectException(AgendamentoInvalidoException::class);
        $this->expectExceptionMessage('não atende nesse dia');

        $useCase->executar($this->input('2026-08-09 10:00')); // domingo
    }

    public function test_nao_agenda_em_horario_bloqueado_e_confere_o_bloqueio_depois_de_travar(): void
    {
        $folga = new BloqueioDeAgenda(
            estabelecimentoId: 1,
            profissionalId: null,
            inicio: new DateTimeImmutable('2026-08-10 09:00'),
            fim: new DateTimeImmutable('2026-08-10 12:00'),
        );
        $repositorio = $this->repositorioQueRegistra(agendamentosDoDia: []);
        $repositorio->expects($this->never())->method('salvar');

        $useCase = new AgendarHorarioUseCase($repositorio, $this->transacaoQueRegistra(), $this->relogioParado(), new VerificadorDeHorario($repositorio, $this->bloqueiosQueRegistra([$folga])));

        try {
            $useCase->executar($this->input('2026-08-10 10:00'));
            $this->fail('Deveria recusar o horário bloqueado.');
        } catch (ConflitoDeHorarioException $e) {
            $this->assertSame('A agenda está fechada nesse horário.', $e->getMessage());
        }

        $this->assertSame(['inicio_transacao', 'travar', 'bloqueios'], $this->chamadas);
    }

    /** @param BloqueioDeAgenda[] $bloqueios */
    private function bloqueiosQueRegistra(array $bloqueios = []): BloqueioDeAgendaRepositoryInterface
    {
        $repositorio = $this->createStub(BloqueioDeAgendaRepositoryInterface::class);
        $repositorio->method('buscarDoProfissionalNoPeriodo')->willReturnCallback(function () use ($bloqueios) {
            $this->chamadas[] = 'bloqueios';

            return $bloqueios;
        });

        return $repositorio;
    }

    private function repositorioQueRegistra(array $agendamentosDoDia, ?Expediente $expediente = null): AgendamentoRepositoryInterface
    {
        $repositorio = $this->createMock(AgendamentoRepositoryInterface::class);

        $repositorio->expects($this->once())
            ->method('travarAgendaDoProfissional')
            ->with(1)
            ->willReturnCallback(function () {
                $this->chamadas[] = 'travar';
            });

        // Regras do estabelecimento satisfeitas: o foco destes testes é o conflito
        $repositorio->method('buscarExpedienteDoProfissional')->willReturn($expediente ?? new Expediente('08:00', '19:00'));
        $repositorio->method('profissionalRealizaServico')->willReturn(true);

        $repositorio->method('buscarPorProfissionalEData')
            ->willReturnCallback(function () use ($agendamentosDoDia) {
                $this->chamadas[] = 'buscar';

                return $agendamentosDoDia;
            });

        return $repositorio;
    }

    private function transacaoQueRegistra(): TransacaoInterface
    {
        return new class($this->chamadas) implements TransacaoInterface
        {
            public function __construct(private array &$chamadas) {}

            public function executar(callable $operacao): mixed
            {
                $this->chamadas[] = 'inicio_transacao';
                $resultado = $operacao();
                $this->chamadas[] = 'fim_transacao';

                return $resultado;
            }
        };
    }

    private function relogioParado(): RelogioInterface
    {
        return new class implements RelogioInterface
        {
            public function agora(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-08-01 09:00');
            }
        };
    }

    private function input(string $inicio, bool $requerConfirmacao = false): AgendarHorarioInput
    {
        return new AgendarHorarioInput(
            profissionalId: 1,
            clienteId: 2,
            servicoId: 1,
            duracaoEmMinutos: 30,
            preco: '40.00',
            inicio: new DateTimeImmutable($inicio),
            requerConfirmacao: $requerConfirmacao
        );
    }
}
