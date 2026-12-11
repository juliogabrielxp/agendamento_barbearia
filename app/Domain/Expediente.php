<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Horário de funcionamento do estabelecimento, com intervalo opcional e os dias da semana
 * em que ele abre. Horários no formato "HH:MM"; dias no padrão ISO-8601 (1 = segunda ... 7 = domingo).
 */
final class Expediente
{
    public const TODOS_OS_DIAS = [1, 2, 3, 4, 5, 6, 7];

    /** @var int[] */
    private readonly array $diasDeFuncionamento;

    /** @param int[] $diasDeFuncionamento */
    public function __construct(
        private readonly string $abertura,
        private readonly string $fechamento,
        private readonly ?string $intervaloInicio = null,
        private readonly ?string $intervaloFim = null,
        array $diasDeFuncionamento = self::TODOS_OS_DIAS,
    ) {
        foreach ($diasDeFuncionamento as $dia) {
            if (! is_int($dia) || $dia < 1 || $dia > 7) {
                throw new InvalidArgumentException('Dia da semana inválido: use de 1 (segunda) a 7 (domingo).');
            }
        }

        if ($diasDeFuncionamento === []) {
            throw new InvalidArgumentException('O estabelecimento precisa abrir em pelo menos um dia da semana.');
        }

        $this->diasDeFuncionamento = array_values(array_unique($diasDeFuncionamento));
    }

    /** @return int[] dias ISO-8601 em ordem (1 = segunda ... 7 = domingo) */
    public function diasDeFuncionamento(): array
    {
        $dias = $this->diasDeFuncionamento;
        sort($dias);

        return $dias;
    }

    /** O estabelecimento atende nesse dia da semana? */
    public function abreNoDia(DateTimeImmutable $dia): bool
    {
        return in_array((int) $dia->format('N'), $this->diasDeFuncionamento, true);
    }

    public function aberturaNoDia(DateTimeImmutable $dia): DateTimeImmutable
    {
        return $this->noDia($dia, $this->abertura);
    }

    public function fechamentoNoDia(DateTimeImmutable $dia): DateTimeImmutable
    {
        return $this->noDia($dia, $this->fechamento);
    }

    public function dentroDoHorarioDeFuncionamento(DateTimeImmutable $inicio, DateTimeImmutable $fim): bool
    {
        return $inicio >= $this->aberturaNoDia($inicio)
            && $fim <= $this->fechamentoNoDia($inicio);
    }

    public function cruzaIntervalo(DateTimeImmutable $inicio, DateTimeImmutable $fim): bool
    {
        if (! $this->temIntervalo()) {
            return false;
        }

        return $inicio < $this->noDia($inicio, $this->intervaloFim)
            && $fim > $this->noDia($inicio, $this->intervaloInicio);
    }

    public function comecaNoIntervalo(DateTimeImmutable $inicio): bool
    {
        if (! $this->temIntervalo()) {
            return false;
        }

        return $inicio >= $this->noDia($inicio, $this->intervaloInicio)
            && $inicio < $this->noDia($inicio, $this->intervaloFim);
    }

    /**
     * Serviço comum não pode encostar no intervalo. Serviço que pode atravessar
     * (ex.: trança de várias horas) só não pode começar dentro dele.
     */
    public function bloqueadoPeloIntervalo(
        DateTimeImmutable $inicio,
        DateTimeImmutable $fim,
        bool $podeAtravessarIntervalo
    ): bool {
        return $podeAtravessarIntervalo
            ? $this->comecaNoIntervalo($inicio)
            : $this->cruzaIntervalo($inicio, $fim);
    }

    private function temIntervalo(): bool
    {
        return $this->intervaloInicio !== null && $this->intervaloFim !== null;
    }

    private function noDia(DateTimeImmutable $dia, string $horario): DateTimeImmutable
    {
        [$hora, $minuto] = array_map('intval', explode(':', $horario));

        return $dia->setTime($hora, $minuto);
    }
}
