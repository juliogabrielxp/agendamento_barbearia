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
use RuntimeException;
use Tests\Feature\Concerns\CriaCenarioDeAgenda;
use Tests\TestCase;

/**
 * O cliente recebe push quando a dona confirma, recusa, cancela ou remarca o horário dele.
 * "Agora" é 09/01/2030 12:00; o horário é 10/01 às 10:00.
 */
class NotificacaoParaClienteTest extends TestCase
{
    use CriaCenarioDeAgenda;
    use RefreshDatabase;

    private array $estabelecimento;

    private UserModel $usuario;

    private AgendamentoModel $agendamento;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2030-01-09 12:00:00');
        $this->estabelecimento = $this->criarEstabelecimento('dona@studio.com');
        ['usuario' => $this->usuario, 'cliente' => $cliente] = $this->criarCliente('maria@email.com', 'Maria');
        $this->agendamento = $this->criarAgendamento($this->estabelecimento, $cliente, '2030-01-10 10:00:00');
    }

    public function test_avisa_quando_a_dona_confirma_o_pedido(): void
    {
        $this->agendamento->update(['status' => 'pendente']);
        $this->esperarAviso('Horário confirmado', 'Corte com João está confirmado para 10/01 às 10:00.');

        $this->mudarStatus('confirmado')->assertOk();
    }

    public function test_avisa_quando_a_dona_recusa_o_pedido(): void
    {
        $this->agendamento->update(['status' => 'pendente']);
        $this->esperarAviso('Pedido não aceito', 'Seu pedido de Corte com João, 10/01 às 10:00, não foi aceito. Escolha outro horário no app.');

        $this->mudarStatus('cancelado')->assertOk();
    }

    public function test_avisa_uma_vez_so_quando_a_dona_cancela(): void
    {
        $this->esperarAviso('Horário cancelado', 'Corte com João, 10/01 às 10:00, foi cancelado pelo estabelecimento.');

        $this->mudarStatus('cancelado')->assertOk();
        $this->mudarStatus('cancelado')->assertOk();
    }

    public function test_avisa_o_novo_horario_quando_a_dona_remarca(): void
    {
        $this->esperarAviso('Horário remarcado', 'Corte com João mudou para 11/01 às 15:00.');

        $this->remarcar('2030-01-11 15:00')->assertOk();
    }

    public function test_pedido_remarcado_avisa_que_ainda_falta_confirmar(): void
    {
        $this->agendamento->update(['status' => 'pendente']);
        $this->esperarAviso('Horário remarcado', 'Seu pedido de Corte com João mudou para 11/01 às 15:00 e ainda aguarda confirmação.');

        $this->remarcar('2030-01-11 15:00')->assertOk();
    }

    public function test_nao_avisa_se_nada_mudou_ou_se_a_mudanca_foi_recusada(): void
    {
        $this->naoEsperarAviso();

        $this->remarcar('2030-01-10 10:00')->assertOk();
        $this->remarcar('2030-01-10 03:00')->assertUnprocessable();
        $this->mudarStatus('concluido')->assertOk();
        $this->mudarStatus('cancelado')->assertUnprocessable();
    }

    public function test_nao_avisa_cancelamento_de_horario_que_ja_passou(): void
    {
        $this->travelTo('2030-01-10 18:00:00');
        $this->naoEsperarAviso();

        $this->mudarStatus('cancelado')->assertOk();
    }

    public function test_contato_sem_conta_nao_gera_aviso(): void
    {
        $contato = ClienteModel::create([
            'estabelecimento_id' => $this->estabelecimento['estabelecimento']->id,
            'nome' => 'Joana',
            'telefone' => '11987654321',
        ]);
        $this->agendamento->update(['cliente_id' => $contato->id]);
        $this->naoEsperarAviso();

        $this->mudarStatus('cancelado')->assertOk();
    }

    public function test_falha_no_push_nao_desfaz_a_mudanca(): void
    {
        $this->mock(NotificadorDePushInterface::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('enviarParaUsuario')->once()->andThrow(new RuntimeException('push fora do ar')));

        $this->mudarStatus('cancelado')->assertOk();

        $this->assertDatabaseHas('agendamentos', ['id' => $this->agendamento->id, 'status' => 'cancelado']);
    }

    private function esperarAviso(string $titulo, string $mensagem): void
    {
        $this->mock(NotificadorDePushInterface::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('enviarParaUsuario')
            ->once()
            ->with($this->usuario->id, $titulo, $mensagem, '/app/minha-conta', $this->estabelecimento['estabelecimento']->id)
            ->andReturn(1));
    }

    private function naoEsperarAviso(): void
    {
        $this->mock(NotificadorDePushInterface::class, fn (MockInterface $mock) => $mock->shouldNotReceive('enviarParaUsuario'));
    }

    private function mudarStatus(string $status): TestResponse
    {
        return $this->actingAs($this->estabelecimento['dono'])
            ->patchJson("/api/agenda/{$this->agendamento->id}/status", ['status' => $status]);
    }

    private function remarcar(string $inicio): TestResponse
    {
        return $this->actingAs($this->estabelecimento['dono'])
            ->patchJson("/api/agenda/{$this->agendamento->id}/horario", ['inicio' => $inicio]);
    }
}
