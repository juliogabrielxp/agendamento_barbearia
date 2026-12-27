<?php

declare(strict_types=1);

namespace Tests\Unit\Application;

use App\Application\UseCases\RemarcarAgendamentoInput;
use App\Application\UseCases\RemarcarAgendamentoUseCase;
use App\Application\UseCases\VerificadorDeHorario;
use App\Domain\Agendamento;
use App\Domain\Contracts\AgendamentoRepositoryInterface;
use App\Domain\Contracts\BloqueioDeAgendaRepositoryInterface;
use App\Domain\Contracts\RelogioInterface;
use App\Domain\Contracts\TransacaoInterface;
use App\Domain\Expediente;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class RemarcarAgendamentoUseCaseTest extends TestCase
{
    /** Ler o agendamento antes da trava deixaria a checagem de conflito ler dado velho no MySQL */
    public function test_trava_a_agenda_antes_de_qualquer_leitura(): void
    {
        $chamadas = [];
        $registrar = function (string $nome, mixed $retorno = null) use (&$chamadas): callable {
            return function () use (&$chamadas, $nome, $retorno) {
                $chamadas[] = $nome;

                return $retorno;
            };
        };

        $reserva = new Agendamento(1, 50, 1, new DateTimeImmutable('2026-08-10 10:00'), 60, id: 7);

        $repositorio = $this->createStub(AgendamentoRepositoryInterface::class);
        $repositorio->method('travarAgendaDoProfissional')->willReturnCallback($registrar('travar agenda'));
        $repositorio->method('buscarPorIdTravando')->willReturnCallback($registrar('travar agendamento', $reserva));
        $repositorio->method('buscarExpedienteDoProfissional')->willReturn(new Expediente('08:00', '19:00'));
        $repositorio->method('profissionalRealizaServico')->willReturn(true);
        // A própria reserva está na agenda do dia e não pode contar como conflito
        $repositorio->method('buscarPorProfissionalEData')->willReturnCallback($registrar('ler agenda', [$reserva]));
        $repositorio->method('atualizarInicio')->willReturnCallback($registrar('gravar'));

        $transacao = $this->createStub(TransacaoInterface::class);
        $transacao->method('executar')->willReturnCallback(function (callable $operacao) use (&$chamadas) {
            $chamadas[] = 'transacao';

            return $operacao();
        });

        $relogio = $this->createStub(RelogioInterface::class);
        $relogio->method('agora')->willReturn(new DateTimeImmutable('2026-08-01 09:00'));

        $verificador = new VerificadorDeHorario($repositorio, $this->createStub(BloqueioDeAgendaRepositoryInterface::class));

        (new RemarcarAgendamentoUseCase($repositorio, $transacao, $relogio, $verificador))->executar(
            new RemarcarAgendamentoInput(agendamentoId: 7, profissionalId: 1, novoInicio: new DateTimeImmutable('2026-08-10 10:30'))
        );

        $this->assertSame(['transacao', 'travar agenda', 'travar agendamento', 'ler agenda', 'gravar'], $chamadas);
    }
}
