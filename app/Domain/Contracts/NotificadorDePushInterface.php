<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

interface NotificadorDePushInterface
{
    /**
     * Envia só para os aparelhos que o usuário ativou no app desse estabelecimento.
     * Retorna quantos receberam a notificação.
     */
    public function enviarParaUsuario(int $userId, string $titulo, string $mensagem, string $url, int $estabelecimentoId): int;
}
