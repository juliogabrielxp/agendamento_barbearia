<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Monolog\LogRecord;
use Throwable;

/**
 * O que vai no email de alerta. De propósito não leva o corpo da requisição,
 * cookies nem cabeçalhos: só o necessário para achar o erro no código.
 */
final class DetalhesDoErro
{
    private const LINHAS_DO_TRACE = 25;

    private const TAMANHO_MAXIMO_DA_MENSAGEM = 2000;

    /**
     * @param  array<string, mixed>  $contexto
     */
    public function __construct(
        public readonly string $nivel,
        public readonly string $mensagem,
        public readonly string $quando,
        public readonly ?string $classeDaExcecao,
        public readonly ?string $local,
        public readonly ?string $trace,
        public readonly ?string $requisicao,
        public readonly ?string $host,
        public readonly array $contexto,
        public readonly int $repeticoesAnteriores,
        public readonly int $intervaloEmMinutos,
        public readonly string $ambiente,
    ) {}

    public static function doRegistro(LogRecord $record, int $repeticoesAnteriores, int $intervaloEmMinutos): self
    {
        $excecao = $record->context['exception'] ?? null;
        $excecao = $excecao instanceof Throwable ? $excecao : null;

        $contexto = $record->context;
        unset($contexto['exception']);

        [$requisicao, $host] = self::requisicaoAtual();

        return new self(
            nivel: $record->level->getName(),
            mensagem: mb_substr($record->message, 0, self::TAMANHO_MAXIMO_DA_MENSAGEM),
            quando: $record->datetime->format('d/m/Y H:i:s T'),
            classeDaExcecao: $excecao ? $excecao::class : null,
            local: $excecao ? self::caminhoRelativo($excecao->getFile()).':'.$excecao->getLine() : null,
            trace: $excecao ? self::traceResumido($excecao) : null,
            requisicao: $requisicao,
            host: $host,
            contexto: $contexto,
            repeticoesAnteriores: $repeticoesAnteriores,
            intervaloEmMinutos: $intervaloEmMinutos,
            ambiente: (string) config('app.env'),
        );
    }

    public function resumo(): string
    {
        $titulo = $this->classeDaExcecao
            ? class_basename($this->classeDaExcecao).': '.$this->mensagem
            : $this->mensagem;

        return mb_strimwidth(preg_replace('/\s+/', ' ', $titulo) ?? $titulo, 0, 120, '…');
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private static function requisicaoAtual(): array
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            $argv = $_SERVER['argv'] ?? [];

            return ['console: '.implode(' ', array_slice(is_array($argv) ? $argv : [], 1)), null];
        }

        try {
            $request = request();

            return [$request->method().' '.$request->path(), $request->getHost()];
        } catch (Throwable) {
            return [null, null];
        }
    }

    private static function traceResumido(Throwable $excecao): string
    {
        $linhas = explode("\n", $excecao->getTraceAsString());
        $resumo = array_slice($linhas, 0, self::LINHAS_DO_TRACE);

        if (count($linhas) > self::LINHAS_DO_TRACE) {
            $resumo[] = '... mais '.(count($linhas) - self::LINHAS_DO_TRACE).' linhas no log do servidor';
        }

        return str_replace(base_path().DIRECTORY_SEPARATOR, '', implode("\n", $resumo));
    }

    private static function caminhoRelativo(string $arquivo): string
    {
        return str_replace(base_path().DIRECTORY_SEPARATOR, '', $arquivo);
    }
}
