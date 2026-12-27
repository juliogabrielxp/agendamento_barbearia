<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Agendamento;
use App\Domain\Contracts\AgendamentoRepositoryInterface;
use App\Domain\Contracts\BloqueioDeAgendaRepositoryInterface;
use App\Domain\Exceptions\AgendamentoInvalidoException;
use App\Domain\Exceptions\ConflitoDeHorarioException;

/**
 * Regras que um horário precisa cumprir para entrar na agenda, seja num agendamento
 * novo ou numa remarcação. Chame com a agenda do profissional já travada.
 */
final class VerificadorDeHorario
{
    public function __construct(
        private readonly AgendamentoRepositoryInterface $repositorio,
        private readonly BloqueioDeAgendaRepositoryInterface $bloqueios,
    ) {}

    /**
     * @throws AgendamentoInvalidoException quando o horário viola uma regra do estabelecimento
     * @throws ConflitoDeHorarioException quando o horário já está ocupado ou a agenda está fechada nele
     */
    public function verificar(Agendamento $agendamento, bool $podeAtravessarIntervalo): void
    {
        $this->validarRegrasDoEstabelecimento($agendamento, $podeAtravessarIntervalo);

        // Dentro da trava: o CriarBloqueioDeAgendaUseCase trava a mesma linha antes de gravar
        $bloqueios = $this->bloqueios->buscarDoProfissionalNoPeriodo(
            $agendamento->profissionalId(),
            $agendamento->inicio(),
            $agendamento->fim()
        );
        if ($bloqueios !== []) {
            throw ConflitoDeHorarioException::horarioBloqueado();
        }

        $agendamentosDoDia = $this->repositorio->buscarPorProfissionalEData(
            $agendamento->profissionalId(),
            $agendamento->inicio()
        );

        foreach ($agendamentosDoDia as $existente) {
            if (! $agendamento->ehOMesmoQue($existente) && $agendamento->conflitaCom($existente)) {
                throw new ConflitoDeHorarioException;
            }
        }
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
