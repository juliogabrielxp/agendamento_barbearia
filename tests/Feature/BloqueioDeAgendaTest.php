<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Contracts\NotificadorDePushInterface;
use App\Infrastructure\Persistence\Eloquent\BloqueioDeAgendaModel;
use App\Infrastructure\Persistence\Eloquent\ProfissionalModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\Feature\Concerns\CriaCenarioDeAgenda;
use Tests\TestCase;

/**
 * Folgas e outros períodos de agenda fechada. "Agora" é 09/01/2030 (quarta) 12:00 e o
 * estabelecimento abre das 08:00 às 19:00 todos os dias, com serviço de 30 min.
 */
class BloqueioDeAgendaTest extends TestCase
{
    use CriaCenarioDeAgenda;
    use RefreshDatabase;

    private array $estabelecimento;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2030-01-09 12:00:00');
        $this->estabelecimento = $this->criarEstabelecimento('dona@studio.com');
        $this->estabelecimento['estabelecimento']->update(['hora_abertura' => '08:00', 'hora_fechamento' => '19:00']);
    }

    public function test_dia_inteiro_bloqueado_nao_oferece_horario_e_o_dia_seguinte_continua_livre(): void
    {
        $this->bloquear('2030-01-10 00:00', '2030-01-11 00:00', 'Consulta médica')->assertCreated();

        $this->getJson($this->urlDeHorarios('2030-01-10'))->assertOk()->assertJsonCount(0);
        $this->assertContains('08:00', $this->getJson($this->urlDeHorarios('2030-01-11'))->json());
    }

    public function test_bloqueio_de_parte_do_dia_tira_so_os_horarios_que_encostam_nele(): void
    {
        $this->bloquear('2030-01-10 14:00', '2030-01-10 16:00')->assertCreated();

        $horarios = $this->getJson($this->urlDeHorarios('2030-01-10'))->assertOk()->json();

        $this->assertContains('13:30', $horarios);
        $this->assertNotContains('14:00', $horarios);
        $this->assertNotContains('15:30', $horarios);
        $this->assertContains('16:00', $horarios);
    }

    public function test_recusa_agendamento_em_horario_bloqueado(): void
    {
        $this->bloquear('2030-01-10 14:00', '2030-01-10 16:00')->assertCreated();
        ['usuario' => $usuario] = $this->criarCliente('maria@email.com');
        $this->mock(NotificadorDePushInterface::class, fn (MockInterface $mock) => $mock->shouldNotReceive('enviarParaUsuario'));

        $this->actingAs($usuario)->postJson('/api/agendamentos', [
            'profissional_id' => $this->estabelecimento['profissional']->id,
            'servico_id' => $this->estabelecimento['servico']->id,
            'inicio' => '2030-01-10 15:00:00',
        ])
            ->assertConflict()
            ->assertJsonPath('erro', 'A agenda está fechada nesse horário.');

        $this->assertDatabaseCount('agendamentos', 0);
    }

    public function test_recusa_servico_longo_que_comeca_antes_e_entra_no_bloqueio(): void
    {
        $this->estabelecimento['servico']->update(['duracao_em_minutos' => 120]);
        $this->bloquear('2030-01-10 14:00', '2030-01-10 16:00')->assertCreated();
        ['usuario' => $usuario] = $this->criarCliente('maria@email.com');
        $this->mock(NotificadorDePushInterface::class, fn (MockInterface $mock) => $mock->shouldNotReceive('enviarParaUsuario'));

        $this->assertNotContains('13:00', $this->getJson($this->urlDeHorarios('2030-01-10'))->json());

        $this->actingAs($usuario)->postJson('/api/agendamentos', [
            'profissional_id' => $this->estabelecimento['profissional']->id,
            'servico_id' => $this->estabelecimento['servico']->id,
            'inicio' => '2030-01-10 13:00:00',
        ])->assertConflict();

        $this->assertDatabaseCount('agendamentos', 0);
    }

    public function test_bloqueio_de_uma_profissional_nao_fecha_a_agenda_da_outra(): void
    {
        $outra = ProfissionalModel::create(['estabelecimento_id' => $this->estabelecimento['estabelecimento']->id, 'nome' => 'Ana']);
        $outra->servicos()->attach($this->estabelecimento['servico']->id);

        $this->bloquear('2030-01-10 00:00', '2030-01-11 00:00', profissionalId: $outra->id)->assertCreated();

        $this->getJson($this->urlDeHorarios('2030-01-10', $outra->id))->assertOk()->assertJsonCount(0);
        $this->assertContains('08:00', $this->getJson($this->urlDeHorarios('2030-01-10'))->json());
    }

    public function test_criar_bloqueio_em_cima_de_agendamento_avisa_sem_cancelar(): void
    {
        ['cliente' => $maria] = $this->criarCliente('maria@email.com', 'Maria');
        ['cliente' => $joana] = $this->criarCliente('joana@email.com', 'Joana');
        $marcado = $this->criarAgendamento($this->estabelecimento, $maria, '2030-01-10 10:00:00');
        $this->criarAgendamento($this->estabelecimento, $joana, '2030-01-10 11:00:00')->update(['status' => 'cancelado']);
        $this->criarAgendamento($this->estabelecimento, $joana, '2030-01-11 10:00:00');

        $this->bloquear('2030-01-10 00:00', '2030-01-11 00:00')
            ->assertCreated()
            ->assertJsonCount(1, 'agendamentos_afetados')
            ->assertJsonPath('agendamentos_afetados.0.cliente_nome', 'Maria')
            ->assertJsonPath('agendamentos_afetados.0.inicio', '2030-01-10 10:00');

        $this->assertSame('confirmado', $marcado->fresh()->status);
    }

    public function test_agendamento_em_andamento_no_inicio_do_bloqueio_entra_nos_afetados(): void
    {
        ['cliente' => $maria] = $this->criarCliente('maria@email.com', 'Maria');
        $this->estabelecimento['servico']->update(['duracao_em_minutos' => 120]);
        $this->criarAgendamento($this->estabelecimento, $maria, '2030-01-10 13:00:00');

        $this->bloquear('2030-01-10 14:00', '2030-01-10 16:00')
            ->assertCreated()
            ->assertJsonCount(1, 'agendamentos_afetados');
    }

    public function test_recusa_fim_antes_do_inicio_e_periodo_que_ja_passou(): void
    {
        $this->bloquear('2030-01-10 16:00', '2030-01-10 14:00')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'O fim do bloqueio precisa ser depois do início.');

        $this->bloquear('2030-01-08 08:00', '2030-01-09 11:00')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Esse período já passou.');

        $this->assertDatabaseCount('bloqueios_de_agenda', 0);
    }

    public function test_bloqueio_que_ja_comecou_mas_nao_terminou_e_aceito(): void
    {
        // Imprevisto: fechar o resto do dia de hoje
        $this->bloquear('2030-01-09 00:00', '2030-01-10 00:00')->assertCreated();

        $this->getJson($this->urlDeHorarios('2030-01-09'))->assertOk()->assertJsonCount(0);
    }

    public function test_recusa_profissional_de_outro_estabelecimento(): void
    {
        $outro = $this->criarEstabelecimento('outra@studio.com');

        $this->bloquear('2030-01-10 00:00', '2030-01-11 00:00', profissionalId: $outro['profissional']->id)
            ->assertUnprocessable();

        $this->assertDatabaseCount('bloqueios_de_agenda', 0);
    }

    public function test_so_a_dona_do_host_mexe_nos_bloqueios(): void
    {
        ['usuario' => $cliente] = $this->criarCliente('maria@email.com');
        $outra = $this->criarEstabelecimento('outra@studio.com');
        $periodo = ['inicio' => '2030-01-10 00:00', 'fim' => '2030-01-11 00:00'];

        $this->postJson('/api/bloqueios', $periodo)->assertUnauthorized();
        $this->actingAs($cliente)->postJson('/api/bloqueios', $periodo)->assertNotFound();
        // Dona de outro estabelecimento, logada no host deste
        $this->actingAs($outra['dono'])->postJson('/api/bloqueios', $periodo)->assertNotFound();
        $this->actingAs($outra['dono'])->getJson('/api/bloqueios')->assertNotFound();

        $this->assertDatabaseCount('bloqueios_de_agenda', 0);
    }

    public function test_dona_nao_ve_nem_apaga_bloqueio_de_outro_estabelecimento(): void
    {
        $outra = $this->criarEstabelecimento('outra@studio.com');
        $alheio = BloqueioDeAgendaModel::create([
            'estabelecimento_id' => $outra['estabelecimento']->id,
            'inicio' => '2030-01-10 00:00:00',
            'fim' => '2030-01-11 00:00:00',
        ]);

        $this->actingAs($this->estabelecimento['dono'])->getJson('/api/bloqueios')->assertOk()->assertJsonCount(0);
        $this->actingAs($this->estabelecimento['dono'])->deleteJson("/api/bloqueios/{$alheio->id}")->assertNotFound();

        $this->assertModelExists($alheio);
    }

    public function test_apagar_o_bloqueio_devolve_os_horarios(): void
    {
        $id = $this->bloquear('2030-01-10 00:00', '2030-01-11 00:00')->json('bloqueio.id');

        $this->actingAs($this->estabelecimento['dono'])->deleteJson("/api/bloqueios/{$id}")->assertNoContent();

        $this->assertContains('08:00', $this->getJson($this->urlDeHorarios('2030-01-10'))->json());
    }

    public function test_lista_so_o_que_nao_terminou_ou_o_que_encosta_no_dia_pedido(): void
    {
        $doEstabelecimento = $this->estabelecimento['estabelecimento']->id;
        BloqueioDeAgendaModel::create(['estabelecimento_id' => $doEstabelecimento, 'inicio' => '2030-01-02 00:00:00', 'fim' => '2030-01-03 00:00:00']);
        BloqueioDeAgendaModel::create(['estabelecimento_id' => $doEstabelecimento, 'inicio' => '2030-01-15 00:00:00', 'fim' => '2030-01-20 00:00:00', 'motivo' => 'Férias']);
        BloqueioDeAgendaModel::create(['estabelecimento_id' => $doEstabelecimento, 'inicio' => '2030-01-10 14:00:00', 'fim' => '2030-01-10 16:00:00']);

        $dona = $this->actingAs($this->estabelecimento['dono']);

        $dona->getJson('/api/bloqueios')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.inicio', '2030-01-10 14:00')
            ->assertJsonPath('1.motivo', 'Férias')
            ->assertJsonPath('1.profissional_nome', null);

        $dona->getJson('/api/bloqueios?data=2030-01-17')->assertOk()->assertJsonCount(1)->assertJsonPath('0.motivo', 'Férias');
        $dona->getJson('/api/bloqueios?data=2030-01-02')->assertOk()->assertJsonCount(1);
    }

    public function test_vitrine_some_com_o_dia_todo_fechado_sem_mostrar_o_motivo(): void
    {
        $this->bloquear('2030-01-10 00:00', '2030-01-11 00:00', 'Consulta médica')->assertCreated();
        $this->bloquear('2030-01-12 14:00', '2030-01-12 16:00')->assertCreated();

        $resposta = $this->getJson('/api/estabelecimento')->assertOk()->assertJsonPath('dias_fechados', ['2030-01-10']);

        $this->assertStringNotContainsString('Consulta', $resposta->getContent());
    }

    public function test_vitrine_so_fecha_o_dia_quando_todas_as_profissionais_estao_bloqueadas(): void
    {
        $ana = ProfissionalModel::create(['estabelecimento_id' => $this->estabelecimento['estabelecimento']->id, 'nome' => 'Ana']);

        $this->bloquear('2030-01-10 00:00', '2030-01-11 00:00', profissionalId: $ana->id)->assertCreated();
        $this->getJson('/api/estabelecimento')->assertJsonPath('dias_fechados', []);

        $this->bloquear('2030-01-10 08:00', '2030-01-10 19:00', profissionalId: $this->estabelecimento['profissional']->id)->assertCreated();
        $this->getJson('/api/estabelecimento')->assertJsonPath('dias_fechados', ['2030-01-10']);
    }

    private function bloquear(string $inicio, string $fim, ?string $motivo = null, ?int $profissionalId = null)
    {
        return $this->actingAs($this->estabelecimento['dono'])->postJson('/api/bloqueios', array_filter([
            'inicio' => $inicio,
            'fim' => $fim,
            'motivo' => $motivo,
            'profissional_id' => $profissionalId,
        ], fn ($valor) => $valor !== null));
    }

    private function urlDeHorarios(string $data, ?int $profissionalId = null): string
    {
        return '/api/horarios-disponiveis?'.http_build_query([
            'profissional_id' => $profissionalId ?? $this->estabelecimento['profissional']->id,
            'servico_id' => $this->estabelecimento['servico']->id,
            'data' => $data,
        ]);
    }
}
