<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Contracts\NotificadorDePushInterface;
use App\Domain\Contracts\RelogioInterface;
use App\Events\AgendamentoAlteradoPelaDona;
use App\Events\MudancaDeAgendamento;
use App\Infrastructure\Persistence\Eloquent\AgendamentoModel;
use Throwable;

final class NotificarClienteSobreMudancaNoAgendamento
{
    public function __construct(
        private readonly NotificadorDePushInterface $notificador,
        private readonly RelogioInterface $relogio
    ) {}

    public function handle(AgendamentoAlteradoPelaDona $evento): void
    {
        // Uma falha de notificação nunca pode derrubar uma mudança já gravada
        try {
            $agendamento = AgendamentoModel::with(['cliente', 'servico', 'profissional'])->find($evento->agendamentoId);
            $usuarioId = $agendamento?->cliente?->user_id;

            // Contato que a dona cadastrou, sem conta: não tem aparelho para avisar
            if ($usuarioId === null) {
                return;
            }

            // Horário que já passou é a dona acertando a agenda (ex.: cliente faltou)
            if ($agendamento->inicio <= $this->relogio->agora()) {
                return;
            }

            [$titulo, $modelo] = match ($evento->mudanca) {
                MudancaDeAgendamento::Confirmado => ['Horário confirmado', '%s com %s está confirmado para %s às %s.'],
                MudancaDeAgendamento::Recusado => ['Pedido não aceito', 'Seu pedido de %s com %s, %s às %s, não foi aceito. Escolha outro horário no app.'],
                MudancaDeAgendamento::Cancelado => ['Horário cancelado', '%s com %s, %s às %s, foi cancelado pelo estabelecimento.'],
                MudancaDeAgendamento::Remarcado => ['Horário remarcado', $agendamento->status === 'pendente'
                    ? 'Seu pedido de %s com %s mudou para %s às %s e ainda aguarda confirmação.'
                    : '%s com %s mudou para %s às %s.'],
            };

            $this->notificador->enviarParaUsuario(
                (int) $usuarioId,
                $titulo,
                sprintf(
                    $modelo,
                    $agendamento->servico->nome,
                    $agendamento->profissional->nome,
                    $agendamento->inicio->format('d/m'),
                    $agendamento->inicio->format('H:i')
                ),
                '/app/minha-conta',
                (int) $agendamento->profissional->estabelecimento_id
            );
        } catch (Throwable $e) {
            report($e);
        }
    }
}
