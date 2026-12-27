<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Contracts\NotificadorDePushInterface;
use App\Infrastructure\Persistence\Eloquent\AgendamentoModel;
use App\Infrastructure\Persistence\Eloquent\BloqueioDeAgendaModel;
use App\Infrastructure\Persistence\Eloquent\ClienteModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\Feature\Concerns\CriaCenarioDeAgenda;
use Tests\TestCase;

/**
 * "Agora" é 09/01/2030 12:00 e o estabelecimento abre das 08:00 às 19:00. A reserva de
 * partida é 10/01 às 10:00, com 30 min.
 */
class RemarcarAgendamentoTest extends TestCase
{
    use CriaCenarioDeAgenda;
    use RefreshDatabase;

    private array $estabelecimento;

    private ClienteModel $cliente;

    private AgendamentoModel $agendamento;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2030-01-09 12:00:00');
        $this->mock(NotificadorDePushInterface::class, fn (MockInterface $mock) => $mock->shouldReceive('enviarParaUsuario')->andReturn(1));

        $this->estabelecimento = $this->criarEstabelecimento('dona@studio.com');
        $this->cliente = $this->criarCliente('maria@email.com')['cliente'];
        $this->agendamento = $this->criarAgendamento($this->estabelecimento, $this->cliente, '2030-01-10 10:00:00');
    }

    public function test_muda_dia_e_hora_e_libera_o_horario_antigo(): void
    {
        $this->remarcar('2030-01-11 15:00')->assertOk();

        $this->assertInicio('2030-01-11 15:00:00');
        $this->assertDatabaseCount('agendamentos', 1);
        $this->assertContains('10:00', $this->horariosDaVitrine('2030-01-10'));
        $this->assertNotContains('15:00', $this->horariosDaVitrine('2030-01-11'));
    }

    public function test_mantem_duracao_preco_e_status_da_reserva(): void
    {
        $this->agendamento->update(['status' => 'pendente']);
        $this->estabelecimento['servico']->update(['duracao_em_minutos' => 120, 'preco' => 99]);

        // 18:30 só cabe com os 30 min reservados: com os 120 do cadastro novo passaria das 19:00
        $this->remarcar('2030-01-11 18:30')->assertOk();

        $this->agendamento->refresh();
        $this->assertSame('pendente', $this->agendamento->status);
        $this->assertSame(30, $this->agendamento->duracao_em_minutos);
        $this->assertSame('40.00', $this->agendamento->preco);
    }

    public function test_pode_mudar_para_um_horario_que_encosta_nele_mesmo(): void
    {
        $this->agendamento->update(['duracao_em_minutos' => 120]);

        $this->remarcar('2030-01-10 10:30')->assertOk();

        $this->assertInicio('2030-01-10 10:30:00');
    }

    public function test_horario_ocupado_ou_bloqueado_da_409_e_nao_muda_nada(): void
    {
        $this->criarAgendamento($this->estabelecimento, $this->cliente, '2030-01-10 14:00:00');
        BloqueioDeAgendaModel::create([
            'estabelecimento_id' => $this->estabelecimento['estabelecimento']->id,
            'inicio' => '2030-01-11 00:00:00',
            'fim' => '2030-01-12 00:00:00',
        ]);

        $this->remarcar('2030-01-10 14:00')->assertConflict();
        $this->remarcar('2030-01-11 10:00')
            ->assertConflict()
            ->assertJsonPath('message', 'A agenda está fechada nesse horário.');

        $this->assertInicio('2030-01-10 10:00:00');
    }

    public function test_recusa_passado_fora_do_expediente_e_data_invalida(): void
    {
        $this->remarcar('2030-01-09 10:00')->assertUnprocessable();
        $this->remarcar('2030-01-10 03:00')->assertUnprocessable();
        $this->remarcar('amanhã')->assertUnprocessable();

        $this->assertInicio('2030-01-10 10:00:00');
    }

    public function test_nao_remarca_concluido_nem_cancelado(): void
    {
        foreach (['concluido', 'cancelado'] as $status) {
            $this->agendamento->update(['status' => $status]);

            $this->remarcar('2030-01-11 15:00')
                ->assertUnprocessable()
                ->assertJsonPath('message', 'Só dá para remarcar um agendamento pendente ou confirmado.');
        }

        $this->assertInicio('2030-01-10 10:00:00');
    }

    public function test_remarca_quem_faltou(): void
    {
        $this->travelTo('2030-01-10 18:00:00');

        $this->remarcar('2030-01-11 10:00')->assertOk();

        $this->assertInicio('2030-01-11 10:00:00');
    }

    public function test_horarios_ignoram_a_propria_reserva_e_omitem_o_horario_atual(): void
    {
        $this->agendamento->update(['duracao_em_minutos' => 60]);
        $this->criarAgendamento($this->estabelecimento, $this->cliente, '2030-01-10 14:00:00');

        $horarios = $this->actingAs($this->estabelecimento['dono'])
            ->getJson("/api/agenda/{$this->agendamento->id}/horarios?data=2030-01-10")
            ->assertOk()
            ->json();

        $this->assertContains('09:30', $horarios);
        $this->assertContains('10:30', $horarios);
        $this->assertNotContains('10:00', $horarios);
        // Dura 60 min: às 13:30 ainda estaria em andamento às 14:00
        $this->assertNotContains('13:30', $horarios);
        $this->assertNotContains('14:00', $horarios);
    }

    public function test_so_a_dona_do_agendamento_remarca(): void
    {
        $outra = $this->criarEstabelecimento('outra@studio.com');
        $outroCliente = $this->criarCliente('ana@email.com')['usuario'];
        $rota = "/api/agenda/{$this->agendamento->id}";
        $dados = ['inicio' => '2030-01-11 15:00'];

        $this->patchJson("{$rota}/horario", $dados)->assertUnauthorized();
        $this->actingAs($outroCliente)->patchJson("{$rota}/horario", $dados)->assertNotFound();

        $this->noHost($outra['estabelecimento']->dominio)->actingAs($outra['dono']);
        $this->patchJson("{$rota}/horario", $dados)->assertNotFound();
        $this->getJson("{$rota}/horarios?data=2030-01-11")->assertNotFound();

        $this->assertInicio('2030-01-10 10:00:00');
    }

    private function remarcar(string $inicio): TestResponse
    {
        return $this->actingAs($this->estabelecimento['dono'])
            ->patchJson("/api/agenda/{$this->agendamento->id}/horario", ['inicio' => $inicio]);
    }

    private function assertInicio(string $esperado): void
    {
        $this->assertSame($esperado, $this->agendamento->fresh()->inicio->format('Y-m-d H:i:s'));
    }

    private function horariosDaVitrine(string $data): array
    {
        return $this->getJson('/api/horarios-disponiveis?'.http_build_query([
            'profissional_id' => $this->estabelecimento['profissional']->id,
            'servico_id' => $this->estabelecimento['servico']->id,
            'data' => $data,
        ]))->assertOk()->json();
    }
}
