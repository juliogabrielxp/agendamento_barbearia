<?php

declare(strict_types=1);

namespace Tests\Unit\Application;

use App\Application\UseCases\AgendarHorarioUseCase;
use App\Application\UseCases\AgendarPelaDonaInput;
use App\Application\UseCases\AgendarPelaDonaUseCase;
use App\Application\UseCases\VerificadorDeHorario;
use App\Domain\Agendamento;
use App\Domain\Contracts\AgendamentoRepositoryInterface;
use App\Domain\Contracts\BloqueioDeAgendaRepositoryInterface;
use App\Domain\Contracts\ClienteRepositoryInterface;
use App\Domain\Contracts\RelogioInterface;
use App\Domain\Contracts\TransacaoInterface;
use App\Domain\Expediente;
use App\Domain\Telefone;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class AgendarPelaDonaUseCaseTest extends TestCase
{
    /** Procurar o cliente antes da trava deixaria a checagem de conflito ler dado velho no MySQL */
    public function test_trava_a_agenda_antes_de_qualquer_leitura(): void
    {
        $chamadas = [];

        $agendamentos = $this->createStub(AgendamentoRepositoryInterface::class);
        $agendamentos->method('buscarExpedienteDoProfissional')->willReturn(new Expediente('08:00', '19:00'));
        $agendamentos->method('profissionalRealizaServico')->willReturn(true);
        $agendamentos->method('travarAgendaDoProfissional')->willReturnCallback(function () use (&$chamadas) {
            $chamadas[] = 'travar';
        });
        $agendamentos->method('salvar')->willReturnCallback(function (Agendamento $agendamento) use (&$chamadas) {
            $chamadas[] = "salvar:cliente {$agendamento->clienteId()}";
        });

        $clientes = $this->createStub(ClienteRepositoryInterface::class);
        $clientes->method('obterOuCriarSemConta')->willReturnCallback(function () use (&$chamadas) {
            $chamadas[] = 'cliente';

            return 42;
        });

        $transacao = $this->createStub(TransacaoInterface::class);
        $transacao->method('executar')->willReturnCallback(function (callable $operacao) use (&$chamadas) {
            $chamadas[] = 'transacao';

            return $operacao();
        });

        $relogio = $this->createStub(RelogioInterface::class);
        $relogio->method('agora')->willReturn(new DateTimeImmutable('2026-08-01 09:00'));

        $agendar = new AgendarHorarioUseCase($agendamentos, $transacao, $relogio, new VerificadorDeHorario($agendamentos, $this->createStub(BloqueioDeAgendaRepositoryInterface::class)));

        (new AgendarPelaDonaUseCase($agendar, $agendamentos, $clientes, $transacao))->executar(new AgendarPelaDonaInput(
            estabelecimentoId: 1,
            nomeDoCliente: 'Maria',
            telefoneDoCliente: new Telefone('83999990000'),
            profissionalId: 1,
            servicoId: 1,
            duracaoEmMinutos: 30,
            preco: '40.00',
            inicio: new DateTimeImmutable('2026-08-10 10:00'),
        ));

        $this->assertSame(['transacao', 'travar', 'cliente', 'transacao', 'travar', 'salvar:cliente 42'], $chamadas);
    }
}
