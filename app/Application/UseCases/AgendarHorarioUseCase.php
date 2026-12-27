<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Agendamento;
use App\Domain\Contracts\AgendamentoRepositoryInterface;
use App\Domain\Contracts\RelogioInterface;
use App\Domain\Contracts\TransacaoInterface;
use App\Domain\Exceptions\AgendamentoInvalidoException;
use App\Domain\Exceptions\ConflitoDeHorarioException;

final class AgendarHorarioUseCase
{
    public function __construct(
        private readonly AgendamentoRepositoryInterface $repositorio,
        private readonly TransacaoInterface $transacao,
        private readonly RelogioInterface $relogio,
        private readonly VerificadorDeHorario $verificador,
    ) {}

    /**
     * @return Agendamento o agendamento gravado: "pendente" se o serviço exige confirmação da dona, senão "confirmado"
     *
     * @throws AgendamentoInvalidoException quando o pedido viola uma regra do estabelecimento
     * @throws ConflitoDeHorarioException quando o horário já está ocupado ou a agenda está fechada nele
     */
    public function executar(AgendarHorarioInput $input): Agendamento
    {
        $novoAgendamento = new Agendamento(
            profissionalId: $input->profissionalId,
            clienteId: $input->clienteId,
            servicoId: $input->servicoId,
            inicio: $input->inicio,
            duracaoEmMinutos: $input->duracaoEmMinutos,
            status: $input->requerConfirmacao ? 'pendente' : 'confirmado',
            preco: $input->preco,
        );

        if ($novoAgendamento->inicio() <= $this->relogio->agora()) {
            throw AgendamentoInvalidoException::noPassado();
        }

        // Ler a agenda, checar conflito e gravar precisam ser atômicos:
        // sem o lock, duas requisições simultâneas passariam pela checagem
        // e gravariam o mesmo horário.
        $this->transacao->executar(function () use ($input, $novoAgendamento): void {
            $this->repositorio->travarAgendaDoProfissional($input->profissionalId);

            $this->verificador->verificar($novoAgendamento, $input->podeAtravessarIntervalo);

            $this->repositorio->salvar($novoAgendamento);
        });

        return $novoAgendamento;
    }
}
