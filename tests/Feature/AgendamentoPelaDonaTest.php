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
 * A dona marca para quem ligou e não tem conta. "Agora" é 09/01/2030 12:00 e o
 * estabelecimento abre das 08:00 às 19:00, com serviço de 30 min.
 */
class AgendamentoPelaDonaTest extends TestCase
{
    use CriaCenarioDeAgenda;
    use RefreshDatabase;

    private array $estabelecimento;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2030-01-09 12:00:00');
        $this->estabelecimento = $this->criarEstabelecimento('dona@studio.com');
        // A notificação de agendamento novo iria para a própria dona
        $this->mock(NotificadorDePushInterface::class, fn (MockInterface $mock) => $mock->shouldNotReceive('enviarParaUsuario'));
    }

    public function test_marca_para_cliente_sem_conta_e_aparece_na_agenda(): void
    {
        $this->marcar()->assertCreated();

        $this->getJson('/api/agenda?data=2030-01-10')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.status', 'confirmado')
            ->assertJsonPath('0.duracao_em_minutos', 30)
            ->assertJsonPath('0.preco', '40.00')
            ->assertJsonPath('0.cliente.nome', 'Maria')
            ->assertJsonPath('0.cliente.telefone', '83999990000');

        $this->assertDatabaseHas('clientes', [
            'nome' => 'Maria',
            'user_id' => null,
            'email' => null,
            'estabelecimento_id' => $this->estabelecimento['estabelecimento']->id,
        ]);
    }

    public function test_servico_com_confirmacao_manual_ja_nasce_confirmado(): void
    {
        $this->estabelecimento['servico']->update(['requer_confirmacao' => true]);

        $this->marcar()->assertCreated();

        $this->assertSame('confirmado', AgendamentoModel::sole()->status);
    }

    public function test_mesmo_nome_e_telefone_reaproveita_o_cliente(): void
    {
        $this->marcar()->assertCreated();
        $this->marcar(['cliente_nome' => 'maria', 'cliente_telefone' => '+55 83 99999-0000', 'inicio' => '2030-01-10 11:00'])->assertCreated();
        $this->assertDatabaseCount('clientes', 1);

        // Mesmo número, outra pessoa: o cadastro da primeira não muda
        $this->marcar(['cliente_nome' => 'Julia', 'inicio' => '2030-01-10 12:00'])->assertCreated();
        $this->assertDatabaseCount('clientes', 2);
    }

    public function test_cliente_sem_conta_nao_e_compartilhado_entre_estabelecimentos(): void
    {
        $outro = $this->criarEstabelecimento('outra@studio.com');
        ClienteModel::create(['estabelecimento_id' => $outro['estabelecimento']->id, 'nome' => 'Maria', 'telefone' => '83999990000']);

        $this->marcar()->assertCreated();

        $this->assertSame(
            $this->estabelecimento['estabelecimento']->id,
            ClienteModel::findOrFail(AgendamentoModel::sole()->cliente_id)->estabelecimento_id
        );
    }

    public function test_horario_ocupado_ou_bloqueado_da_409_e_nao_deixa_cliente_cadastrado(): void
    {
        $this->marcar()->assertCreated();
        BloqueioDeAgendaModel::create([
            'estabelecimento_id' => $this->estabelecimento['estabelecimento']->id,
            'inicio' => '2030-01-10 14:00:00',
            'fim' => '2030-01-10 16:00:00',
        ]);

        $this->marcar(['cliente_nome' => 'Ana'])->assertConflict();
        $this->marcar(['cliente_nome' => 'Ana', 'inicio' => '2030-01-10 15:00'])
            ->assertConflict()
            ->assertJsonPath('message', 'A agenda está fechada nesse horário.');

        $this->assertDatabaseCount('agendamentos', 1);
        $this->assertDatabaseMissing('clientes', ['nome' => 'Ana']);
    }

    public function test_o_horario_marcado_pela_dona_some_da_vitrine(): void
    {
        $this->marcar()->assertCreated();

        $horarios = $this->getJson('/api/horarios-disponiveis?'.http_build_query([
            'profissional_id' => $this->estabelecimento['profissional']->id,
            'servico_id' => $this->estabelecimento['servico']->id,
            'data' => '2030-01-10',
        ]))->assertOk()->json();

        $this->assertNotContains('10:00', $horarios);
        $this->assertContains('10:30', $horarios);
    }

    public function test_recusa_passado_fora_do_expediente_e_dados_invalidos(): void
    {
        $this->marcar(['inicio' => '2030-01-09 10:00'])->assertUnprocessable();
        $this->marcar(['inicio' => '2030-01-10 03:00'])->assertUnprocessable();
        $this->marcar(['cliente_nome' => '   '])->assertUnprocessable();
        $this->marcar(['cliente_telefone' => '99999-0000'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Informe o telefone com DDD, por exemplo (83) 99999-0000.');

        $this->assertDatabaseCount('agendamentos', 0);
        $this->assertDatabaseCount('clientes', 0);
    }

    public function test_recusa_servico_ou_profissional_de_outro_estabelecimento(): void
    {
        $outro = $this->criarEstabelecimento('outra@studio.com');

        $this->marcar(['servico_id' => $outro['servico']->id])->assertUnprocessable();
        $this->marcar(['profissional_id' => $outro['profissional']->id])->assertUnprocessable();

        $this->assertDatabaseCount('agendamentos', 0);
    }

    public function test_so_a_dona_do_host_marca(): void
    {
        ['usuario' => $cliente] = $this->criarCliente('maria@email.com');
        $outra = $this->criarEstabelecimento('outra@studio.com');

        $this->postJson('/api/agenda', $this->dados())->assertUnauthorized();
        $this->actingAs($cliente)->postJson('/api/agenda', $this->dados())->assertNotFound();
        $this->actingAs($outra['dono'])->postJson('/api/agenda', $this->dados())->assertNotFound();

        $this->assertDatabaseCount('agendamentos', 0);
    }

    private function marcar(array $dados = []): TestResponse
    {
        return $this->actingAs($this->estabelecimento['dono'])->postJson('/api/agenda', $this->dados($dados));
    }

    private function dados(array $dados = []): array
    {
        return [
            'cliente_nome' => 'Maria',
            'cliente_telefone' => '(83) 99999-0000',
            'profissional_id' => $this->estabelecimento['profissional']->id,
            'servico_id' => $this->estabelecimento['servico']->id,
            'inicio' => '2030-01-10 10:00',
            ...$dados,
        ];
    }
}
