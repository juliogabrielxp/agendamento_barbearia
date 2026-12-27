<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Contracts\AgendamentoRepositoryInterface;
use App\Domain\Contracts\ClienteRepositoryInterface;
use App\Domain\Contracts\TransacaoInterface;
use App\Domain\Exceptions\AgendamentoInvalidoException;
use App\Domain\Exceptions\ConflitoDeHorarioException;

/**
 * A dona marca para quem ligou ou mandou mensagem e não tem conta. Valem as mesmas regras
 * do agendamento feito pelo cliente; só não passa pela confirmação manual, porque quem
 * confirmaria é ela mesma.
 */
final class AgendarPelaDonaUseCase
{
    public function __construct(
        private readonly AgendarHorarioUseCase $agendarHorario,
        private readonly AgendamentoRepositoryInterface $agendamentos,
        private readonly ClienteRepositoryInterface $clientes,
        private readonly TransacaoInterface $transacao,
    ) {}

    /**
     * @throws AgendamentoInvalidoException
     * @throws ConflitoDeHorarioException
     */
    public function executar(AgendarPelaDonaInput $input): void
    {
        // Uma transação só: se o horário for recusado, o cliente não fica cadastrado à toa
        $this->transacao->executar(function () use ($input): void {
            // Tem que vir antes de procurar o cliente. No MySQL (REPEATABLE READ) o primeiro
            // SELECT comum fixa a foto do banco: feito antes da trava, a checagem de conflito
            // não veria um agendamento gravado enquanto esta transação esperava.
            $this->agendamentos->travarAgendaDoProfissional($input->profissionalId);

            $clienteId = $this->clientes->obterOuCriarSemConta(
                $input->estabelecimentoId,
                $input->nomeDoCliente,
                $input->telefoneDoCliente,
            );

            $this->agendarHorario->executar(new AgendarHorarioInput(
                profissionalId: $input->profissionalId,
                clienteId: $clienteId,
                servicoId: $input->servicoId,
                duracaoEmMinutos: $input->duracaoEmMinutos,
                preco: $input->preco,
                inicio: $input->inicio,
                podeAtravessarIntervalo: $input->podeAtravessarIntervalo,
                requerConfirmacao: false,
            ));
        });
    }
}
