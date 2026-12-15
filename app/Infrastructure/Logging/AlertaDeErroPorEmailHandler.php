<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache as CacheFacade;
use Illuminate\Support\Facades\Mail;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Throwable;

/**
 * Manda um email quando a aplicação registra um erro, sem virar enxurrada:
 *
 * - O mesmo erro (mesma classe de exceção no mesmo arquivo e linha, ou a mesma
 *   mensagem quando não há exceção) gera no máximo um email por intervalo. As
 *   repetições são contadas e aparecem no próximo email.
 * - Há um teto de emails por hora somando todos os erros, para o caso de algo
 *   grande cair (o banco, por exemplo) e cada tela quebrar de um jeito diferente.
 *
 * O controle fica no cache "file" por padrão, e não no do banco, para continuar
 * funcionando justamente quando o banco é o que caiu. Envia na hora, sem fila,
 * pelo mesmo motivo. Se o envio falhar, o erro é engolido: o alerta nunca pode
 * derrubar a requisição que já está com problema.
 */
final class AlertaDeErroPorEmailHandler extends AbstractProcessingHandler
{
    private const PREFIXO = 'alerta-de-erro:';

    /** Evita loop se o próprio envio do email registrar um erro. */
    private bool $enviando = false;

    public function __construct(
        private readonly string $destinatario,
        private readonly int $intervaloEmMinutos,
        private readonly int $maximoPorHora,
        private readonly string $cacheStore,
        int|string|Level $level = Level::Error,
    ) {
        parent::__construct($level, bubble: true);
    }

    protected function write(LogRecord $record): void
    {
        if ($this->destinatario === '' || $this->enviando) {
            return;
        }

        $this->enviando = true;

        try {
            $this->talvezEnviar($record);
        } catch (Throwable $e) {
            error_log('Falha ao enviar alerta de erro por email: '.$e->getMessage());
        } finally {
            $this->enviando = false;
        }
    }

    private function talvezEnviar(LogRecord $record): void
    {
        $cache = $this->cache();
        $impressaoDigital = $this->impressaoDigital($record);
        $chaveDoAviso = self::PREFIXO.$impressaoDigital;
        $chaveDasRepeticoes = $chaveDoAviso.':repeticoes';

        if (! $cache->add($chaveDoAviso, true, $this->intervaloEmMinutos * 60)) {
            $this->contarRepeticao($cache, $chaveDasRepeticoes);

            return;
        }

        $chaveDaHora = self::PREFIXO.'hora:'.Carbon::now()->format('YmdH');
        $cache->add($chaveDaHora, 0, 3600);

        if ((int) $cache->increment($chaveDaHora) > $this->maximoPorHora) {
            return;
        }

        $repeticoes = (int) $cache->pull($chaveDasRepeticoes, 0);

        Mail::to($this->destinatario)->send(new AlertaDeErroMail(
            DetalhesDoErro::doRegistro($record, $repeticoes, $this->intervaloEmMinutos)
        ));
    }

    private function contarRepeticao(Cache $cache, string $chave): void
    {
        // Guarda por mais tempo que o intervalo para a contagem sobreviver até o próximo aviso.
        $cache->add($chave, 0, $this->intervaloEmMinutos * 60 * 4);
        $cache->increment($chave);
    }

    private function impressaoDigital(LogRecord $record): string
    {
        $excecao = $record->context['exception'] ?? null;

        if ($excecao instanceof Throwable) {
            return sha1($excecao::class.'|'.$excecao->getFile().'|'.$excecao->getLine());
        }

        return sha1($record->level->getName().'|'.$record->message);
    }

    private function cache(): Cache
    {
        return CacheFacade::store($this->cacheStore);
    }
}
