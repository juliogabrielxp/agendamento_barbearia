<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Contracts\AgendamentoRepositoryInterface;
use App\Domain\Contracts\TransacaoInterface;
use DomainException;
use InvalidArgumentException;

final class AtualizarStatusAgendamentoUseCase
{
    // "confirmado" aceita um pedido pendente; "cancelado" num pendente é a recusa do pedido
    private const ACOES_VALIDAS = ['confirmado', 'concluido', 'cancelado'];

    public function __construct(
        private readonly AgendamentoRepositoryInterface $repositorio,
        private readonly TransacaoInterface $transacao
    ) {}

    /** Devolve o status anterior, para quem chama saber se algo mudou e de onde veio */
    public function executar(int $agendamentoId, string $novoStatus): string
    {
        if (! in_array($novoStatus, self::ACOES_VALIDAS, true)) {
            throw new InvalidArgumentException('Status inválido.');
        }

        // Ler, decidir e gravar com a linha travada: um cancelamento do cliente ao
        // mesmo tempo espera, em vez de cancelar o que acabou de ser concluído
        return $this->transacao->executar(function () use ($agendamentoId, $novoStatus): string {
            $agendamento = $this->repositorio->buscarPorIdTravando($agendamentoId);

            if (! $agendamento) {
                throw new DomainException('Agendamento não encontrado.');
            }

            $statusAnterior = $agendamento->status();

            match ($novoStatus) {
                'confirmado' => $agendamento->confirmar(),
                'concluido' => $agendamento->concluir(),
                'cancelado' => $agendamento->cancelar(),
            };

            $this->repositorio->atualizarStatus($agendamentoId, $agendamento->status());

            return $statusAnterior;
        });
    }
}
