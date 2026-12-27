<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

use App\Domain\Telefone;

interface ClienteRepositoryInterface
{
    public function existeParaUsuario(int $userId): bool;

    public function criarParaUsuario(int $userId, string $nome, string $email): void;

    /**
     * Id do contato sem conta deste estabelecimento com esse nome e telefone, criando se não houver.
     * Só o telefone não basta: mãe e filha marcam pelo mesmo número.
     */
    public function obterOuCriarSemConta(int $estabelecimentoId, string $nome, Telefone $telefone): int;
}
