<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Contracts\ClienteRepositoryInterface;
use App\Domain\Telefone;
use App\Infrastructure\Persistence\Eloquent\ClienteModel;

class EloquentClienteRepository implements ClienteRepositoryInterface
{
    public function existeParaUsuario(int $userId): bool
    {
        return ClienteModel::where('user_id', $userId)->exists();
    }

    public function criarParaUsuario(int $userId, string $nome, string $email): void
    {
        ClienteModel::create([
            'user_id' => $userId,
            'nome' => $nome,
            'email' => $email,
            'telefone' => '',
        ]);
    }

    public function obterOuCriarSemConta(int $estabelecimentoId, string $nome, Telefone $telefone): int
    {
        // Compara o nome em PHP: o MySQL ignora maiúsculas e acentos, o SQLite dos testes não
        $existente = ClienteModel::where('estabelecimento_id', $estabelecimentoId)
            ->whereNull('user_id')
            ->where('telefone', $telefone->digitos())
            ->orderBy('id')
            ->get()
            ->first(fn (ClienteModel $cliente) => mb_strtolower($cliente->nome) === mb_strtolower($nome));

        return ($existente ?? ClienteModel::create([
            'estabelecimento_id' => $estabelecimentoId,
            'nome' => $nome,
            'telefone' => $telefone->digitos(),
        ]))->id;
    }
}
