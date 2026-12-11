<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Contracts\NotificadorDePushInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\Feature\Concerns\CriaCenarioDeAgenda;
use Tests\TestCase;

/**
 * Estabelecimento que atende de segunda a sábado. "Agora" é 09/01/2030 (quarta) 12:00;
 * 12/01/2030 é sábado e 13/01/2030 é domingo.
 */
class DiasDeFuncionamentoTest extends TestCase
{
    use CriaCenarioDeAgenda;
    use RefreshDatabase;

    private const SEGUNDA_A_SABADO = [1, 2, 3, 4, 5, 6];

    private array $estabelecimento;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2030-01-09 12:00:00');
        $this->estabelecimento = $this->criarEstabelecimento('dona@studio.com');
        $this->estabelecimento['estabelecimento']->update(['dias_de_funcionamento' => self::SEGUNDA_A_SABADO]);
    }

    public function test_estabelecimento_que_ja_existia_continua_abrindo_todos_os_dias(): void
    {
        $outro = $this->criarEstabelecimento('antigo@studio.com');

        $this->noHost($outro['estabelecimento']->dominio)
            ->getJson('/api/estabelecimento')
            ->assertOk()
            ->assertJsonPath('dias_de_funcionamento', [1, 2, 3, 4, 5, 6, 7]);
    }

    public function test_vitrine_informa_os_dias_de_atendimento(): void
    {
        $this->getJson('/api/estabelecimento')
            ->assertOk()
            ->assertJsonPath('dias_de_funcionamento', self::SEGUNDA_A_SABADO);
    }

    public function test_nao_oferece_horario_no_dia_em_que_nao_abre(): void
    {
        $this->getJson($this->urlDeHorarios('2030-01-13'))->assertOk()->assertJsonCount(0);
        $this->assertNotEmpty($this->getJson($this->urlDeHorarios('2030-01-12'))->json());
    }

    public function test_recusa_agendamento_no_dia_em_que_nao_abre(): void
    {
        ['usuario' => $usuario] = $this->criarCliente('maria@email.com');
        $this->mock(NotificadorDePushInterface::class, fn (MockInterface $mock) => $mock->shouldNotReceive('enviarParaUsuario'));

        $this->actingAs($usuario)->postJson('/api/agendamentos', [
            'profissional_id' => $this->estabelecimento['profissional']->id,
            'servico_id' => $this->estabelecimento['servico']->id,
            'inicio' => '2030-01-13 10:00:00',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('erro', 'O estabelecimento não atende nesse dia da semana.');

        $this->assertDatabaseCount('agendamentos', 0);
    }

    public function test_dona_salva_os_dias_em_ordem(): void
    {
        $this->actingAs($this->estabelecimento['dono'])
            ->putJson('/api/configuracao-estabelecimento', [...$this->expediente(), 'dias_de_funcionamento' => [6, 2, 4]])
            ->assertOk()
            ->assertJsonPath('dias_de_funcionamento', [2, 4, 6]);
    }

    public function test_salvar_o_horario_sem_mandar_os_dias_mantem_os_dias_atuais(): void
    {
        $this->actingAs($this->estabelecimento['dono'])
            ->putJson('/api/configuracao-estabelecimento', $this->expediente())
            ->assertOk()
            ->assertJsonPath('dias_de_funcionamento', self::SEGUNDA_A_SABADO);
    }

    public function test_recusa_ficar_sem_nenhum_dia_de_atendimento(): void
    {
        $this->actingAs($this->estabelecimento['dono'])
            ->putJson('/api/configuracao-estabelecimento', [...$this->expediente(), 'dias_de_funcionamento' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('dias_de_funcionamento');
    }

    public function test_recusa_dia_da_semana_inexistente_ou_repetido(): void
    {
        $dona = $this->actingAs($this->estabelecimento['dono']);

        $dona->putJson('/api/configuracao-estabelecimento', [...$this->expediente(), 'dias_de_funcionamento' => [1, 8]])
            ->assertUnprocessable();
        $dona->putJson('/api/configuracao-estabelecimento', [...$this->expediente(), 'dias_de_funcionamento' => [1, 1]])
            ->assertUnprocessable();

        $this->assertSame(self::SEGUNDA_A_SABADO, $this->estabelecimento['estabelecimento']->fresh()->dias_de_funcionamento);
    }

    private function expediente(): array
    {
        return ['hora_abertura' => '08:00', 'hora_fechamento' => '18:00'];
    }

    private function urlDeHorarios(string $data): string
    {
        return '/api/horarios-disponiveis?'.http_build_query([
            'profissional_id' => $this->estabelecimento['profissional']->id,
            'servico_id' => $this->estabelecimento['servico']->id,
            'data' => $data,
        ]);
    }
}
