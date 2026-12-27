<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Contracts\EstabelecimentoRepositoryInterface;
use App\Infrastructure\Persistence\Eloquent\EstabelecimentoModel;
use App\Infrastructure\Persistence\Eloquent\ProfissionalModel;

class EloquentEstabelecimentoRepository implements EstabelecimentoRepositoryInterface
{
    public function existeParaUsuario(int $userId): bool
    {
        return EstabelecimentoModel::where('user_id', $userId)->exists();
    }

    public function idsDosProfissionais(int $estabelecimentoId): array
    {
        return ProfissionalModel::where('estabelecimento_id', $estabelecimentoId)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
