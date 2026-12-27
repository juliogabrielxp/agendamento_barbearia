<?php

declare(strict_types=1);

namespace Tests\Unit\Application;

use App\Application\UseCases\CriarBloqueioDeAgendaInput;
use App\Application\UseCases\CriarBloqueioDeAgendaUseCase;
use App\Domain\BloqueioDeAgenda;
use App\Domain\Contracts\AgendamentoRepositoryInterface;
use App\Domain\Contracts\BloqueioDeAgendaRepositoryInterface;
use App\Domain\Contracts\EstabelecimentoRepositoryInterface;
use App\Domain\Contracts\RelogioInterface;
use App\Domain\Contracts\TransacaoInterface;
use App\Domain\Exceptions\BloqueioInvalidoException;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class CriarBloqueioDeAgendaUseCaseTest extends TestCase
{
    private array $chamadas = [];

    public function test_bloqueio_do_estabelecimento_trava_todas_as_profissionais_em_ordem_antes_de_gravar(): void
    {
        $useCase = $this->useCase(profissionaisDoEstabelecimento: [9, 4]);

        $useCase->executar($this->input(profissionalId: null));

        $this->assertSame(
            ['inicio_transacao', 'travar:4', 'travar:9', 'salvar', 'afetados:4,9', 'fim_transacao'],
            $this->chamadas
        );
    }

    public function test_bloqueio_de_uma_profissional_trava_so_ela(): void
    {
        $useCase = $this->useCase(profissionaisDoEstabelecimento: [9, 4]);

        $useCase->executar($this->input(profissionalId: 9));

        $this->assertSame(['inicio_transacao', 'travar:9', 'salvar', 'afetados:9', 'fim_transacao'], $this->chamadas);
    }

    public function test_periodo_que_ja_terminou_nem_abre_transacao(): void
    {
        $useCase = $this->useCase(profissionaisDoEstabelecimento: [4]);

        try {
            $useCase->executar(new CriarBloqueioDeAgendaInput(
                estabelecimentoId: 1,
                profissionalId: null,
                inicio: new DateTimeImmutable('2026-07-30 08:00'),
                fim: new DateTimeImmutable('2026-08-01 09:00'), // igual a "agora"
            ));
            $this->fail('Deveria recusar o período que já passou.');
        } catch (BloqueioInvalidoException) {
            $this->assertSame([], $this->chamadas);
        }
    }

    /** @param int[] $profissionaisDoEstabelecimento */
    private function useCase(array $profissionaisDoEstabelecimento): CriarBloqueioDeAgendaUseCase
    {
        $bloqueios = $this->createStub(BloqueioDeAgendaRepositoryInterface::class);
        $bloqueios->method('salvar')->willReturnCallback(function (BloqueioDeAgenda $bloqueio) {
            $this->chamadas[] = 'salvar';

            return $bloqueio;
        });

        $agendamentos = $this->createStub(AgendamentoRepositoryInterface::class);
        $agendamentos->method('travarAgendaDoProfissional')->willReturnCallback(function (int $id) {
            $this->chamadas[] = "travar:{$id}";
        });
        $agendamentos->method('buscarAtivosDosProfissionaisNoPeriodo')->willReturnCallback(function (array $ids) {
            $this->chamadas[] = 'afetados:'.implode(',', $ids);

            return [];
        });

        $estabelecimentos = $this->createStub(EstabelecimentoRepositoryInterface::class);
        $estabelecimentos->method('idsDosProfissionais')->willReturn($profissionaisDoEstabelecimento);

        $transacao = new class($this->chamadas) implements TransacaoInterface
        {
            public function __construct(private array &$chamadas) {}

            public function executar(callable $operacao): mixed
            {
                $this->chamadas[] = 'inicio_transacao';
                $resultado = $operacao();
                $this->chamadas[] = 'fim_transacao';

                return $resultado;
            }
        };

        $relogio = new class implements RelogioInterface
        {
            public function agora(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-08-01 09:00');
            }
        };

        return new CriarBloqueioDeAgendaUseCase($bloqueios, $agendamentos, $estabelecimentos, $transacao, $relogio);
    }

    private function input(?int $profissionalId): CriarBloqueioDeAgendaInput
    {
        return new CriarBloqueioDeAgendaInput(
            estabelecimentoId: 1,
            profissionalId: $profissionalId,
            inicio: new DateTimeImmutable('2026-08-10 00:00'),
            fim: new DateTimeImmutable('2026-08-11 00:00'),
        );
    }
}
