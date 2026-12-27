<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Contracts\LembreteRepositoryInterface;
use App\Domain\Contracts\NotificadorDePushInterface;
use App\Domain\Contracts\RelogioInterface;
use Throwable;

/** Lembra por push quem tem horário confirmado amanhã */
final class EnviarLembretesDaVesperaUseCase
{
    /** O envio começa a esta hora (ver routes/console.php) */
    public const HORA_DE_INICIO = 18;

    public function __construct(
        private readonly LembreteRepositoryInterface $lembretes,
        private readonly NotificadorDePushInterface $notificador,
        private readonly RelogioInterface $relogio
    ) {}

    /**
     * @param  callable(Throwable): void  $aoFalhar  um envio com erro não impede os próximos
     * @return int quantos lembretes chegaram a pelo menos um aparelho
     */
    public function executar(callable $aoFalhar): int
    {
        $agora = $this->relogio->agora();
        $amanha = $agora->modify('tomorrow');

        // Quem marcou depois do início do envio acabou de escolher o horário: não precisa de lembrete
        $pendentes = $this->lembretes->buscarPendentes(
            $amanha,
            $amanha->modify('+1 day'),
            $agora->setTime(self::HORA_DE_INICIO, 0)
        );

        $entregues = 0;

        foreach ($pendentes as $lembrete) {
            try {
                // Marca antes de enviar: numa falha, melhor perder um lembrete que mandar repetido
                if (! $this->lembretes->reservarEnvio($lembrete, $agora)) {
                    continue;
                }

                $aparelhos = $this->notificador->enviarParaUsuario(
                    $lembrete->usuarioId,
                    'Seu horário é amanhã',
                    // Com a data: o aviso pode chegar atrasado a um celular que estava desligado
                    sprintf(
                        '%s com %s, %s às %s. Se não puder ir, cancele pelo app.',
                        $lembrete->servico,
                        $lembrete->profissional,
                        $lembrete->inicio->format('d/m'),
                        $lembrete->inicio->format('H:i')
                    ),
                    '/app/minha-conta',
                    $lembrete->estabelecimentoId
                );

                if ($aparelhos > 0) {
                    $entregues++;
                }
            } catch (Throwable $e) {
                $aoFalhar($e);
            }
        }

        return $entregues;
    }
}
