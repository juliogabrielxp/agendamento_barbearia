<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\BloqueioDeAgenda;
use App\Domain\Contracts\BloqueioDeAgendaRepositoryInterface;
use App\Domain\Contracts\EstabelecimentoRepositoryInterface;
use App\Domain\Contracts\RelogioInterface;
use App\Domain\Expediente;
use DateTimeImmutable;

/**
 * Dias, a partir de hoje, em que nenhum profissional atende o expediente inteiro por causa
 * de um bloqueio. A vitrine some com esses dias, como some com os dias em que não abre.
 * Bloqueio de parte do dia não fecha o dia: os horários que sobram continuam oferecidos.
 */
final class ListarDiasFechadosUseCase
{
    public function __construct(
        private readonly BloqueioDeAgendaRepositoryInterface $bloqueios,
        private readonly EstabelecimentoRepositoryInterface $estabelecimentos,
        private readonly RelogioInterface $relogio,
    ) {}

    /** @return string[] datas "Y-m-d" em ordem */
    public function executar(int $estabelecimentoId, Expediente $expediente, int $quantidadeDeDias): array
    {
        $profissionaisIds = $this->estabelecimentos->idsDosProfissionais($estabelecimentoId);
        if ($profissionaisIds === []) {
            return [];
        }

        $hoje = $this->relogio->agora()->setTime(0, 0);
        $bloqueios = $this->bloqueios->buscarDoEstabelecimentoNoPeriodo(
            $estabelecimentoId,
            $hoje,
            $hoje->modify("+{$quantidadeDeDias} days"),
        );

        if ($bloqueios === []) {
            return [];
        }

        $fechados = [];
        for ($i = 0; $i < $quantidadeDeDias; $i++) {
            $dia = $hoje->modify("+{$i} days");

            if ($expediente->abreNoDia($dia) && $this->todosBloqueados($dia, $expediente, $profissionaisIds, $bloqueios)) {
                $fechados[] = $dia->format('Y-m-d');
            }
        }

        return $fechados;
    }

    /**
     * @param  int[]  $profissionaisIds
     * @param  BloqueioDeAgenda[]  $bloqueios
     */
    private function todosBloqueados(DateTimeImmutable $dia, Expediente $expediente, array $profissionaisIds, array $bloqueios): bool
    {
        $abertura = $expediente->aberturaNoDia($dia);
        $fechamento = $expediente->fechamentoNoDia($dia);

        foreach ($profissionaisIds as $profissionalId) {
            $bloqueado = false;
            foreach ($bloqueios as $bloqueio) {
                if ($bloqueio->valeParaProfissional($profissionalId) && $bloqueio->cobre($abertura, $fechamento)) {
                    $bloqueado = true;
                    break;
                }
            }

            if (! $bloqueado) {
                return false;
            }
        }

        return true;
    }
}
