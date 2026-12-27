<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

interface EstabelecimentoRepositoryInterface
{
    public function existeParaUsuario(int $userId): bool;

    /** @return int[] ids dos profissionais do estabelecimento, em ordem crescente */
    public function idsDosProfissionais(int $estabelecimentoId): array;
}
