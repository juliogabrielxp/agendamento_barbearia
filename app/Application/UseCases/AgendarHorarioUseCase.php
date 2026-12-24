<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Agendamento;
use App\Domain\Contracts\AgendamentoRepositoryInterface;
use App\Domain\Contracts\BloqueioDeAgendaRepositoryInterface;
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
        private readonly BloqueioDeAgendaRepositoryInterface $bloqueios,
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

            $this->validarRegrasDoEstabelecimento($novoAgendamento, $input->podeAtravessarIntervalo);

            // Dentro da trava: o CriarBloqueioDeAgendaUseCase trava a mesma linha antes de gravar
            $bloqueios = $this->bloqueios->buscarDoProfissionalNoPeriodo(
                $input->profissionalId,
                $novoAgendamento->inicio(),
                $novoAgendamento->fim()
            );
            if ($bloqueios !== []) {
                throw ConflitoDeHorarioException::horarioBloqueado();
            }

            $agendamentosDoDia = $this->repositorio->buscarPorProfissionalEData(
                $input->profissionalId,
                $input->inicio
            );

            foreach ($agendamentosDoDia as $agendamentoExistente) {
                if ($novoAgendamento->conflitaCom($agendamentoExistente)) {
                    throw new ConflitoDeHorarioException;
                }
            }

            $this->repositorio->salvar($novoAgendamento);
        });

        return $novoAgendamento;
    }

    private function validarRegrasDoEstabelecimento(Agendamento $agendamento, bool $podeAtravessarIntervalo): void
    {
        $expediente = $this->repositorio->buscarExpedienteDoProfissional($agendamento->profissionalId());

        if ($expediente === null) {
            throw AgendamentoInvalidoException::profissionalInexistente();
        }

        if (! $this->repositorio->profissionalRealizaServico($agendamento->profissionalId(), $agendamento->servicoId())) {
            throw AgendamentoInvalidoException::servicoNaoRealizadoPeloProfissional();
        }

        if (! $expediente->abreNoDia($agendamento->inicio())) {
            throw AgendamentoInvalidoException::diaSemAtendimento();
        }

        if (! $expediente->dentroDoHorarioDeFuncionamento($agendamento->inicio(), $agendamento->fim())) {
            throw AgendamentoInvalidoException::foraDoExpediente();
        }

        if ($expediente->bloqueadoPeloIntervalo($agendamento->inicio(), $agendamento->fim(), $podeAtravessarIntervalo)) {
            throw AgendamentoInvalidoException::noIntervalo();
        }
    }
}
