<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Infrastructure\Persistence\Eloquent\EstabelecimentoModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CriaCenarioDeAgenda;
use Tests\TestCase;

/**
 * Cada estabelecimento tem o próprio visual (config/temas.php), escolhido por quem monta o site.
 */
class TemaDoEstabelecimentoTest extends TestCase
{
    use CriaCenarioDeAgenda;
    use RefreshDatabase;

    public function test_estabelecimento_sem_tema_usa_o_padrao(): void
    {
        $this->criarEstabelecimento('dona@girassol.com');

        $this->withoutVite()->get('/app')
            ->assertOk()
            ->assertSee('data-tema="padrao"', false)
            ->assertSee('content="#f2f2f7"', false);
    }

    public function test_site_e_app_instalado_usam_as_cores_do_tema(): void
    {
        $estabelecimento = $this->criarEstabelecimento('lisiane@studio.com');
        $estabelecimento['estabelecimento']->update(['tema' => 'preto-dourado']);

        $this->withoutVite()->get('/app')
            ->assertOk()
            ->assertSee('data-tema="preto-dourado"', false)
            ->assertSee('content="#0b0b0b"', false);

        $this->get('/manifest.webmanifest')
            ->assertOk()
            ->assertJsonPath('theme_color', '#0b0b0b')
            ->assertJsonPath('background_color', '#0b0b0b');
    }

    public function test_tema_que_nao_existe_mais_cai_no_padrao(): void
    {
        $estabelecimento = $this->criarEstabelecimento('dona@studio.com');
        $estabelecimento['estabelecimento']->update(['tema' => 'tema-removido']);

        $this->withoutVite()->get('/app')->assertOk()->assertSee('data-tema="padrao"', false);
    }

    public function test_comando_troca_o_tema(): void
    {
        $estabelecimento = $this->criarEstabelecimento('lisiane@studio.com', 'lisiane.test');

        $this->artisan('estabelecimento:tema', ['dominio' => 'lisiane.test', 'tema' => 'preto-dourado'])
            ->assertSuccessful();

        $this->assertSame('preto-dourado', $estabelecimento['estabelecimento']->fresh()->tema);
    }

    public function test_comando_recusa_tema_inexistente_e_nao_muda_nada(): void
    {
        $estabelecimento = $this->criarEstabelecimento('lisiane@studio.com', 'lisiane.test');

        $this->artisan('estabelecimento:tema', ['dominio' => 'lisiane.test', 'tema' => 'rosa-neon'])
            ->assertFailed();

        $this->assertSame('padrao', $estabelecimento['estabelecimento']->fresh()->tema);
    }

    public function test_comando_recusa_dominio_desconhecido(): void
    {
        $this->artisan('estabelecimento:tema', ['dominio' => 'ninguem.test', 'tema' => 'preto-dourado'])
            ->assertFailed();
    }

    public function test_criar_estabelecimento_ja_com_o_tema(): void
    {
        $this->artisan('estabelecimento:criar', [
            '--nome' => 'Lisiane Costa',
            '--dominio' => 'lisiane.juliogabrieldev.com',
            '--email' => 'contato@lisianecosta.com',
            '--profissional' => 'Lisiane',
            '--telefone' => '(83) 99999-0000',
            '--endereco' => 'Rua das Flores, 10',
            '--tema' => 'preto-dourado',
        ])
            ->expectsQuestion('Senha de acesso da dona (mínimo 8 caracteres)', 'senha-segura-123')
            ->expectsQuestion('Repita a senha', 'senha-segura-123')
            ->assertSuccessful();

        $this->assertSame('preto-dourado', EstabelecimentoModel::where('dominio', 'lisiane.juliogabrieldev.com')->value('tema'));
    }

    public function test_criar_estabelecimento_recusa_tema_inexistente(): void
    {
        $this->artisan('estabelecimento:criar', [
            '--nome' => 'Lisiane Costa',
            '--dominio' => 'lisiane.juliogabrieldev.com',
            '--email' => 'contato@lisianecosta.com',
            '--profissional' => 'Lisiane',
            '--telefone' => '(83) 99999-0000',
            '--endereco' => 'Rua das Flores, 10',
            '--tema' => 'rosa-neon',
        ])
            ->expectsQuestion('Senha de acesso da dona (mínimo 8 caracteres)', 'senha-segura-123')
            ->expectsQuestion('Repita a senha', 'senha-segura-123')
            ->assertFailed();

        $this->assertSame(0, EstabelecimentoModel::count());
    }
}
