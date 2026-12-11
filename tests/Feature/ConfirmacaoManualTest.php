<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Contracts\NotificadorDePushInterface;
use App\Infrastructure\Persistence\Eloquent\AgendamentoModel;
use App\Infrastructure\Persistence\Eloquent\ClienteModel;
use App\Infrastructure\Persistence\Eloquent\UserModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\Feature\Concerns\CriaCenarioDeAgenda;
use Tests\TestCase;

/**
 * Serviço com confirmação manual (ex.: mechas, que dependem de avaliação): a cliente pede,
 * o horário fica guardado como "pendente" e a dona confirma ou recusa no painel.
 * "Agora" é 09/01/2030 12:00; o pedido é para 10/01/2030 (quinta) às 10:00.
 */
class ConfirmacaoManualTest extends TestCase
{
    use CriaCenarioDeAgenda;
    use RefreshDatabase;

    private array $estabelecimento;

    private UserModel $usuario;

    private ClienteModel $cliente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2030-01-09 12:00:00');
        $this->estabelecimento = $this->criarEstabelecimento('dona@studio.com');
        $this->estabelecimento['servico']->update(['nome' => 'Mechas', 'requer_confirmacao' => true]);

        ['usuario' => $this->usuario, 'cliente' => $this->cliente] = $this->criarCliente('maria@email.com', 'Maria');

        $this->mock(NotificadorDePushInterface::class, fn (MockInterface $mock) => $mock->shouldReceive('enviarParaUsuario')->andReturn(1));
    }

    public function test_pedido_de_servico_com_confirmacao_fica_pendente(): void
    {
        $response = $this->pedir($this->usuario);

        $this->assertSame(201, $response->getStatusCode(), $response->getContent());
        $response->assertJsonPath('status', 'pendente');
        $this->assertDatabaseHas('agendamentos', ['cliente_id' => $this->cliente->id, 'status' => 'pendente']);
    }

    public function test_servico_sem_confirmacao_continua_confirmado_na_hora(): void
    {
        $this->estabelecimento['servico']->update(['requer_confirmacao' => false]);

        $this->pedir($this->usuario)->assertCreated()->assertJsonPath('status', 'confirmado');

        $this->assertDatabaseHas('agendamentos', ['cliente_id' => $this->cliente->id, 'status' => 'confirmado']);
    }

    public function test_pedido_pendente_segura_o_horario(): void
    {
        $this->pedir($this->usuario)->assertCreated();

        ['usuario' => $outra] = $this->criarCliente('joana@email.com', 'Joana');
        $this->pedir($outra)->assertStatus(409);

        $horarios = $this->getJson($this->urlDeHorarios())->assertOk()->json();
        $this->assertNotContains('10:00', $horarios);
    }

    public function test_dona_e_avisada_de_que_precisa_responder(): void
    {
        $donoId = $this->estabelecimento['dono']->id;

        $this->mock(NotificadorDePushInterface::class, function (MockInterface $mock) use ($donoId) {
            $mock->shouldReceive('enviarParaUsuario')
                ->once()
                ->withArgs(fn (int $userId, string $titulo, string $mensagem) => $userId === $donoId
                    && $titulo === 'Pedido de horário para confirmar'
                    && str_contains($mensagem, 'Maria pediu Mechas'))
                ->andReturn(1);
        });

        $this->pedir($this->usuario)->assertCreated();
    }

    public function test_dona_confirma_o_pedido(): void
    {
        $pedido = $this->pedidoPendente();

        $this->actingAs($this->estabelecimento['dono'])
            ->patchJson("/api/agenda/{$pedido->id}/status", ['status' => 'confirmado'])
            ->assertOk();

        $this->assertDatabaseHas('agendamentos', ['id' => $pedido->id, 'status' => 'confirmado']);
    }

    public function test_dona_recusa_o_pedido_e_o_horario_volta_a_ficar_livre(): void
    {
        $pedido = $this->pedidoPendente();

        $this->actingAs($this->estabelecimento['dono'])
            ->patchJson("/api/agenda/{$pedido->id}/status", ['status' => 'cancelado'])
            ->assertOk();

        $this->assertDatabaseHas('agendamentos', ['id' => $pedido->id, 'status' => 'cancelado']);
        $this->assertContains('10:00', $this->getJson($this->urlDeHorarios())->json());
    }

    public function test_dona_nao_conclui_pedido_antes_de_confirmar(): void
    {
        $pedido = $this->pedidoPendente();

        $this->actingAs($this->estabelecimento['dono'])
            ->patchJson("/api/agenda/{$pedido->id}/status", ['status' => 'concluido'])
            ->assertUnprocessable();

        $this->assertDatabaseHas('agendamentos', ['id' => $pedido->id, 'status' => 'pendente']);
    }

    public function test_nao_confirma_agendamento_que_nao_esta_pendente(): void
    {
        $agendamento = $this->criarAgendamento($this->estabelecimento, $this->cliente, '2030-01-10 10:00:00');
        $agendamento->update(['status' => 'cancelado']);

        $this->actingAs($this->estabelecimento['dono'])
            ->patchJson("/api/agenda/{$agendamento->id}/status", ['status' => 'confirmado'])
            ->assertUnprocessable();

        $this->assertDatabaseHas('agendamentos', ['id' => $agendamento->id, 'status' => 'cancelado']);
    }

    public function test_dona_nao_confirma_pedido_de_outro_estabelecimento(): void
    {
        $vizinha = $this->criarEstabelecimento('vizinha@studio.com');
        $pedido = $this->pedidoPendente();

        $this->actingAs($vizinha['dono'])->noHost($vizinha['estabelecimento']->dominio)
            ->patchJson("/api/agenda/{$pedido->id}/status", ['status' => 'confirmado'])
            ->assertNotFound();

        $this->assertDatabaseHas('agendamentos', ['id' => $pedido->id, 'status' => 'pendente']);
    }

    public function test_cliente_desiste_do_pedido(): void
    {
        $pedido = $this->pedidoPendente();

        $this->actingAs($this->usuario)
            ->deleteJson("/api/meus-agendamentos/{$pedido->id}")
            ->assertNoContent();

        $this->assertDatabaseHas('agendamentos', ['id' => $pedido->id, 'status' => 'cancelado']);
    }

    public function test_painel_lista_os_pedidos_pendentes_de_qualquer_dia_futuro(): void
    {
        $proximaSemana = $this->pedidoPendente('2030-01-17 15:00:00');
        $amanha = $this->pedidoPendente('2030-01-10 10:00:00');
        $this->criarAgendamento($this->estabelecimento, $this->cliente, '2030-01-11 10:00:00'); // confirmado: fora
        $this->pedidoPendente('2030-01-08 10:00:00'); // já passou: fora

        $response = $this->actingAs($this->estabelecimento['dono'])->getJson('/api/agenda/pendentes');

        $response->assertOk()->assertJsonCount(2);
        $this->assertSame([$amanha->id, $proximaSemana->id], array_column($response->json(), 'id'));
        $response->assertJsonPath('0.cliente.nome', 'Maria');
    }

    public function test_lista_de_pendentes_e_so_do_estabelecimento_da_dona(): void
    {
        $this->pedidoPendente();
        $vizinha = $this->criarEstabelecimento('vizinha@studio.com');

        $this->actingAs($vizinha['dono'])->noHost($vizinha['estabelecimento']->dominio)
            ->getJson('/api/agenda/pendentes')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_cliente_nao_ve_lista_de_pendentes(): void
    {
        $this->pedidoPendente();

        $this->actingAs($this->usuario)->getJson('/api/agenda/pendentes')->assertNotFound();
    }

    public function test_dona_marca_servico_com_confirmacao_e_preco_a_partir_de(): void
    {
        $response = $this->actingAs($this->estabelecimento['dono'])->postJson('/api/servicos', [
            'nome' => 'Progressiva',
            'duracao_em_minutos' => 180,
            'preco' => 150,
            'requer_confirmacao' => true,
            'preco_a_partir_de' => true,
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('servicos', ['nome' => 'Progressiva', 'requer_confirmacao' => true, 'preco_a_partir_de' => true]);
    }

    public function test_vitrine_mostra_quais_servicos_pedem_confirmacao_e_tem_preco_a_partir_de(): void
    {
        $this->estabelecimento['servico']->update(['preco_a_partir_de' => true]);

        $this->getJson('/api/estabelecimento')
            ->assertOk()
            ->assertJsonPath('servicos.0.requer_confirmacao', true)
            ->assertJsonPath('servicos.0.preco_a_partir_de', true);
    }

    private function pedir(UserModel $quem): TestResponse
    {
        return $this->actingAs($quem)->postJson('/api/agendamentos', [
            'profissional_id' => $this->estabelecimento['profissional']->id,
            'servico_id' => $this->estabelecimento['servico']->id,
            'inicio' => '2030-01-10 10:00:00',
        ]);
    }

    private function pedidoPendente(string $inicio = '2030-01-10 10:00:00'): AgendamentoModel
    {
        $pedido = $this->criarAgendamento($this->estabelecimento, $this->cliente, $inicio);
        $pedido->update(['status' => 'pendente']);

        return $pedido;
    }

    private function urlDeHorarios(): string
    {
        return '/api/horarios-disponiveis?'.http_build_query([
            'profissional_id' => $this->estabelecimento['profissional']->id,
            'servico_id' => $this->estabelecimento['servico']->id,
            'data' => '2030-01-10',
        ]);
    }
}
