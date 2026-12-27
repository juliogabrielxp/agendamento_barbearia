<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\BloqueioDeAgenda;
use App\Domain\Contracts\AgendamentoRepositoryInterface;
use App\Domain\Contracts\BloqueioDeAgendaRepositoryInterface;
use App\Domain\Contracts\EstabelecimentoRepositoryInterface;
use App\Domain\Contracts\RelogioInterface;
use App\Domain\Contracts\TransacaoInterface;
use App\Domain\Exceptions\BloqueioInvalidoException;

/**
 * Fecha a agenda num período. Agendamentos que já existem nele não são cancelados
 * (o cliente não seria avisado): voltam na resposta para a dona resolver um a um.
 */
final class CriarBloqueioDeAgendaUseCase
{
    public function __construct(
        private readonly BloqueioDeAgendaRepositoryInterface $bloqueios,
        private readonly AgendamentoRepositoryInterface $agendamentos,
        private readonly EstabelecimentoRepositoryInterface $estabelecimentos,
        private readonly TransacaoInterface $transacao,
        private readonly RelogioInterface $relogio,
    ) {}

    /** @throws BloqueioInvalidoException */
    public function executar(CriarBloqueioDeAgendaInput $input): BloqueioDeAgendaCriado
    {
        $bloqueio = new BloqueioDeAgenda(
            estabelecimentoId: $input->estabelecimentoId,
            profissionalId: $input->profissionalId,
            inicio: $input->inicio,
            fim: $input->fim,
            motivo: $input->motivo,
        );

        if ($bloqueio->fim() <= $this->relogio->agora()) {
            throw BloqueioInvalidoException::noPassado();
        }

        $profissionaisIds = $input->profissionalId !== null
            ? [$input->profissionalId]
            : $this->estabelecimentos->idsDosProfissionais($input->estabelecimentoId);

        // Trava a mesma linha que o AgendarHorarioUseCase trava. Sem isso, um cliente
        // agendando no mesmo instante passaria pela checagem de bloqueio (ainda não gravado)
        // e o agendamento dele não apareceria na lista de afetados (ainda não gravado).
        return $this->transacao->executar(function () use ($bloqueio, $profissionaisIds): BloqueioDeAgendaCriado {
            // Sempre na mesma ordem, para dois bloqueios simultâneos não travarem um ao outro
            sort($profissionaisIds);
            foreach ($profissionaisIds as $profissionalId) {
                $this->agendamentos->travarAgendaDoProfissional($profissionalId);
            }

            $gravado = $this->bloqueios->salvar($bloqueio);

            $afetados = $profissionaisIds === [] ? [] : $this->agendamentos->buscarAtivosDosProfissionaisNoPeriodo(
                $profissionaisIds,
                $gravado->inicio(),
                $gravado->fim(),
            );

            return new BloqueioDeAgendaCriado($gravado, $afetados);
        });
    }
}
