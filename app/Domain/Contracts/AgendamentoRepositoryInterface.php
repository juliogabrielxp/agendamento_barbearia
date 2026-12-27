<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

use App\Domain\Agendamento;
use App\Domain\Expediente;

interface AgendamentoRepositoryInterface
{
    /**
     * Trava a agenda do profissional até o fim da transação atual,
     * serializando agendamentos concorrentes para o mesmo profissional.
     */
    public function travarAgendaDoProfissional(int $profissionalId): void;

    /** Expediente do estabelecimento do profissional, ou null se o profissional não existe */
    public function buscarExpedienteDoProfissional(int $profissionalId): ?Expediente;

    public function profissionalRealizaServico(int $profissionalId, int $servicoId): bool;

    /** Agendamentos que ocupam a agenda no dia (cancelados não entram), com o id */
    public function buscarPorProfissionalEData(int $profissionalId, \DateTimeImmutable $data): array;

    /**
     * Agendamentos que ocupam a agenda (cancelados não entram) dos profissionais
     * e encostam no período [de, ate), com o id.
     *
     * @param  int[]  $profissionaisIds
     * @return Agendamento[]
     */
    public function buscarAtivosDosProfissionaisNoPeriodo(array $profissionaisIds, \DateTimeImmutable $de, \DateTimeImmutable $ate): array;

    public function buscarPorId(int $agendamentoId): ?Agendamento;

    /**
     * Igual a buscarPorId, mas trava a linha até o fim da transação atual: quem mudar
     * o mesmo agendamento ao mesmo tempo espera esta operação terminar.
     */
    public function buscarPorIdTravando(int $agendamentoId): ?Agendamento;

    public function salvar(Agendamento $agendamento): void;

    public function atualizarInicio(int $agendamentoId, \DateTimeImmutable $inicio): void;

    public function atualizarStatus(int $agendamentoId, string $status): void;

    public function cancelar(int $agendamentoId, int $clienteId): void;
}
