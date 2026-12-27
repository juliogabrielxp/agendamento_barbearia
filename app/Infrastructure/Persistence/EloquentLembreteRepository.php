<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Contracts\LembreteRepositoryInterface;
use App\Domain\Lembrete;
use App\Infrastructure\Persistence\Eloquent\AgendamentoModel;
use DateTimeImmutable;

final class EloquentLembreteRepository implements LembreteRepositoryInterface
{
    public function buscarPendentes(DateTimeImmutable $de, DateTimeImmutable $ate, DateTimeImmutable $criadosAntesDe): array
    {
        return AgendamentoModel::query()
            ->where('status', 'confirmado')
            ->whereNull('lembrete_enviado_em')
            ->where('inicio', '>=', $de->format('Y-m-d H:i:s'))
            ->where('inicio', '<', $ate->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $criadosAntesDe->format('Y-m-d H:i:s'))
            ->whereHas('cliente', fn ($cliente) => $cliente->whereNotNull('user_id'))
            ->with(['cliente', 'servico', 'profissional'])
            ->orderBy('inicio')
            ->get()
            ->map(fn (AgendamentoModel $agendamento) => new Lembrete(
                agendamentoId: $agendamento->id,
                usuarioId: (int) $agendamento->cliente->user_id,
                estabelecimentoId: (int) $agendamento->profissional->estabelecimento_id,
                servico: $agendamento->servico->nome,
                profissional: $agendamento->profissional->nome,
                inicio: $agendamento->inicio->toDateTimeImmutable(),
            ))
            ->all();
    }

    public function reservarEnvio(Lembrete $lembrete, DateTimeImmutable $agora): bool
    {
        // Conferir e marcar num UPDATE só: de duas execuções ao mesmo tempo, uma afeta 0 linhas
        return AgendamentoModel::whereKey($lembrete->agendamentoId)
            ->whereNull('lembrete_enviado_em')
            ->where('status', 'confirmado')
            ->where('inicio', $lembrete->inicio->format('Y-m-d H:i:s'))
            ->update(['lembrete_enviado_em' => $agora->format('Y-m-d H:i:s')]) === 1;
    }
}
