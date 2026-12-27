<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Contracts\LembreteRepositoryInterface;
use App\Domain\Contracts\NotificadorDePushInterface;
use App\Infrastructure\Persistence\Eloquent\AgendamentoModel;
use App\Infrastructure\Persistence\Eloquent\ClienteModel;
use DateTimeImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use RuntimeException;
use Tests\Feature\Concerns\CriaCenarioDeAgenda;
use Tests\TestCase;

/** O horário foi marcado em 08/01/2030 para 10/01 às 10:00; o lembrete sai em 09/01 às 18:00. */
class LembreteDaVesperaTest extends TestCase
{
    use CriaCenarioDeAgenda;
    use RefreshDatabase;

    private array $estabelecimento;

    private ClienteModel $cliente;

    private AgendamentoModel $agendamento;

    /** @var list<array{int, string, string, string, int}> */
    private array $enviados = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2030-01-08 12:00:00');
        $this->mock(NotificadorDePushInterface::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('enviarParaUsuario')
            ->andReturnUsing(function (...$dados) {
                $this->enviados[] = $dados;

                return 1;
            }));

        $this->estabelecimento = $this->criarEstabelecimento('dona@studio.com');
        $this->cliente = $this->criarCliente('maria@email.com')['cliente'];
        $this->agendamento = $this->criarAgendamento($this->estabelecimento, $this->cliente, '2030-01-10 10:00:00');
    }

    public function test_lembra_na_vespera_uma_vez_so(): void
    {
        $this->enviarLembretesEm('2030-01-09 18:00:00');
        $this->enviarLembretesEm('2030-01-09 18:15:00');

        $this->assertSame([[
            $this->cliente->user_id,
            'Seu horário é amanhã',
            'Corte com João, 10/01 às 10:00. Se não puder ir, cancele pelo app.',
            '/app/minha-conta',
            $this->estabelecimento['estabelecimento']->id,
        ]], $this->enviados);
    }

    public function test_so_lembra_os_horarios_de_amanha(): void
    {
        $this->agendamento->delete();
        foreach (['2030-01-09 18:30:00', '2030-01-10 00:00:00', '2030-01-10 23:30:00', '2030-01-11 00:00:00'] as $inicio) {
            $this->criarAgendamento($this->estabelecimento, $this->cliente, $inicio);
        }

        $this->enviarLembretesEm('2030-01-09 18:00:00');

        $this->assertCount(2, $this->enviados);
        $this->assertStringContainsString('10/01 às 00:00', $this->enviados[0][2]);
        $this->assertStringContainsString('10/01 às 23:30', $this->enviados[1][2]);
    }

    public function test_nao_lembra_pendente_cancelado_nem_concluido(): void
    {
        foreach (['pendente', 'cancelado', 'concluido'] as $status) {
            $this->agendamento->update(['status' => $status]);
            $this->enviarLembretesEm('2030-01-09 18:00:00');
        }

        $this->assertSame([], $this->enviados);
    }

    public function test_nao_lembra_contato_sem_conta(): void
    {
        $contato = ClienteModel::create([
            'estabelecimento_id' => $this->estabelecimento['estabelecimento']->id,
            'nome' => 'Joana',
            'telefone' => '11987654321',
        ]);
        $this->agendamento->update(['cliente_id' => $contato->id]);

        $this->enviarLembretesEm('2030-01-09 18:00:00');

        $this->assertSame([], $this->enviados);
    }

    public function test_nao_lembra_quem_acabou_de_marcar(): void
    {
        $this->agendamento->delete();
        $this->travelTo('2030-01-09 18:05:00');
        $this->criarAgendamento($this->estabelecimento, $this->cliente, '2030-01-10 10:00:00');

        $this->enviarLembretesEm('2030-01-09 18:15:00');

        $this->assertSame([], $this->enviados);
    }

    public function test_remarcado_depois_do_lembrete_ganha_outro_na_nova_vespera(): void
    {
        $this->enviarLembretesEm('2030-01-09 18:00:00');

        $this->actingAs($this->estabelecimento['dono'])
            ->patchJson("/api/agenda/{$this->agendamento->id}/horario", ['inicio' => '2030-01-15 15:00'])
            ->assertOk();
        $this->enviados = []; // tira o aviso de remarcação

        $this->enviarLembretesEm('2030-01-14 18:00:00');

        $this->assertCount(1, $this->enviados);
        $this->assertStringContainsString('15/01 às 15:00', $this->enviados[0][2]);
    }

    public function test_falha_em_um_envio_nao_impede_os_outros(): void
    {
        $this->criarAgendamento($this->estabelecimento, $this->cliente, '2030-01-10 14:00:00');

        $this->mock(NotificadorDePushInterface::class, function (MockInterface $mock) {
            $mock->shouldReceive('enviarParaUsuario')->once()->ordered()->andThrow(new RuntimeException('push fora do ar'));
            $mock->shouldReceive('enviarParaUsuario')->once()->ordered()->andReturn(1);
        });

        $this->travelTo('2030-01-09 18:00:00');
        $this->artisan('lembretes:enviar')->expectsOutput('Lembretes entregues: 1')->assertSuccessful();
    }

    public function test_nao_reserva_o_envio_se_o_horario_mudou_depois_da_busca(): void
    {
        $repositorio = $this->app->make(LembreteRepositoryInterface::class);
        $agora = new DateTimeImmutable('2030-01-09 18:00:00');
        $buscar = fn () => $repositorio->buscarPendentes(new DateTimeImmutable('2030-01-10'), new DateTimeImmutable('2030-01-11'), $agora)[0];

        $lembrete = $buscar();
        $this->agendamento->update(['inicio' => '2030-01-10 15:00:00']);
        $this->assertFalse($repositorio->reservarEnvio($lembrete, $agora));

        $lembrete = $buscar();
        $this->agendamento->update(['status' => 'cancelado']);
        $this->assertFalse($repositorio->reservarEnvio($lembrete, $agora));

        $this->agendamento->update(['status' => 'confirmado']);
        $this->assertTrue($repositorio->reservarEnvio($lembrete, $agora));
        $this->assertFalse($repositorio->reservarEnvio($lembrete, $agora));
    }

    public function test_esta_agendado_das_18h_as_21h(): void
    {
        $evento = collect($this->app->make(Schedule::class)->events())
            ->first(fn (Event $evento) => str_contains((string) $evento->command, 'lembretes:enviar'));

        $this->assertNotNull($evento);
        $roda = function (string $hora) use ($evento): bool {
            $this->travelTo("2030-01-09 {$hora}");

            return $evento->isDue($this->app) && $evento->filtersPass($this->app);
        };

        $this->assertFalse($roda('17:45:00'));
        $this->assertTrue($roda('18:00:00'));
        $this->assertTrue($roda('20:45:00'));
        $this->assertFalse($roda('21:15:00'));
    }

    private function enviarLembretesEm(string $quando): void
    {
        $this->travelTo($quando);
        $this->artisan('lembretes:enviar')->assertSuccessful();
    }
}
