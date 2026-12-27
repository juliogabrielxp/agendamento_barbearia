<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\BloqueioDeAgenda;
use App\Domain\Contracts\BloqueioDeAgendaRepositoryInterface;
use App\Infrastructure\Persistence\Eloquent\BloqueioDeAgendaModel;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;

final class EloquentBloqueioDeAgendaRepository implements BloqueioDeAgendaRepositoryInterface
{
    public function buscarDoProfissionalNoPeriodo(int $profissionalId, DateTimeImmutable $de, DateTimeImmutable $ate): array
    {
        // Join em vez de ler o profissional antes: a consulta de horários lê profissionais uma vez só
        return $this->noPeriodo($de, $ate)
            ->select('bloqueios_de_agenda.*')
            ->join('profissionais', 'profissionais.estabelecimento_id', '=', 'bloqueios_de_agenda.estabelecimento_id')
            ->where('profissionais.id', $profissionalId)
            ->where(fn (Builder $q) => $q
                ->whereNull('bloqueios_de_agenda.profissional_id')
                ->orWhere('bloqueios_de_agenda.profissional_id', $profissionalId))
            ->get()
            ->map($this->paraDominio(...))
            ->all();
    }

    public function buscarDoEstabelecimentoNoPeriodo(int $estabelecimentoId, DateTimeImmutable $de, DateTimeImmutable $ate): array
    {
        return $this->noPeriodo($de, $ate)
            ->where('bloqueios_de_agenda.estabelecimento_id', $estabelecimentoId)
            ->get()
            ->map($this->paraDominio(...))
            ->all();
    }

    public function salvar(BloqueioDeAgenda $bloqueio): BloqueioDeAgenda
    {
        $registro = BloqueioDeAgendaModel::create([
            'estabelecimento_id' => $bloqueio->estabelecimentoId(),
            'profissional_id' => $bloqueio->profissionalId(),
            'inicio' => $bloqueio->inicio()->format('Y-m-d H:i:s'),
            'fim' => $bloqueio->fim()->format('Y-m-d H:i:s'),
            'motivo' => $bloqueio->motivo(),
        ]);

        return $this->paraDominio($registro);
    }

    /** Sobreposição com [de, ate): começa antes do fim do período e termina depois do início */
    private function noPeriodo(DateTimeImmutable $de, DateTimeImmutable $ate): Builder
    {
        return BloqueioDeAgendaModel::query()
            ->where('bloqueios_de_agenda.inicio', '<', $ate->format('Y-m-d H:i:s'))
            ->where('bloqueios_de_agenda.fim', '>', $de->format('Y-m-d H:i:s'))
            ->orderBy('bloqueios_de_agenda.inicio');
    }

    private function paraDominio(BloqueioDeAgendaModel $registro): BloqueioDeAgenda
    {
        return new BloqueioDeAgenda(
            estabelecimentoId: $registro->estabelecimento_id,
            profissionalId: $registro->profissional_id,
            inicio: new DateTimeImmutable($registro->inicio->format('Y-m-d H:i:s')),
            fim: new DateTimeImmutable($registro->fim->format('Y-m-d H:i:s')),
            motivo: $registro->motivo,
            id: $registro->id,
        );
    }
}
