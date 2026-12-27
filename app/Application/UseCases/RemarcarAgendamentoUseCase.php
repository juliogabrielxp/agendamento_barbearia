<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Contracts\AgendamentoRepositoryInterface;
use App\Domain\Contracts\RelogioInterface;
use App\Domain\Contracts\TransacaoInterface;
use App\Domain\Exceptions\AgendamentoInvalidoException;
use App\Domain\Exceptions\ConflitoDeHorarioException;

/**
 * A dona muda o dia ou a hora de um agendamento. Profissional, serviço, duração, preço
 * e status continuam os da reserva: um pedido pendente segue esperando a confirmação.
 */
final class RemarcarAgendamentoUseCase
{
    public function __construct(
        private readonly AgendamentoRepositoryInterface $repositorio,
        private readonly TransacaoInterface $transacao,
        private readonly RelogioInterface $relogio,
        private readonly VerificadorDeHorario $verificador,
    ) {}

    /**
     * @throws AgendamentoInvalidoException
     * @throws ConflitoDeHorarioException
     */
    public function executar(RemarcarAgendamentoInput $input): void
    {
        if ($input->novoInicio <= $this->relogio->agora()) {
            throw AgendamentoInvalidoException::noPassado();
        }

        $this->transacao->executar(function () use ($input): void {
            // Primeira leitura da transação, para a checagem de conflito não usar foto velha
            // do banco no MySQL (ver AgendarPelaDonaUseCase)
            $this->repositorio->travarAgendaDoProfissional($input->profissionalId);

            // Trava também o agendamento: um cancelamento do cliente ao mesmo tempo espera
            $agendamento = $this->repositorio->buscarPorIdTravando($input->agendamentoId);
            if ($agendamento === null) {
                throw AgendamentoInvalidoException::agendamentoInexistente();
            }

            $remarcado = $agendamento->remarcarPara($input->novoInicio);
            $this->verificador->verificar($remarcado, $input->podeAtravessarIntervalo);

            $this->repositorio->atualizarInicio($input->agendamentoId, $remarcado->inicio());
        });
    }
}
