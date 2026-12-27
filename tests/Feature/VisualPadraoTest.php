<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CriaCenarioDeAgenda;
use Tests\TestCase;

/**
 * Todos os estabelecimentos usam o mesmo visual. A coluna "tema" ainda existe no banco,
 * mas o valor gravado nela não muda mais nada na página.
 */
class VisualPadraoTest extends TestCase
{
    use CriaCenarioDeAgenda;
    use RefreshDatabase;

    public function test_estabelecimento_com_tema_antigo_usa_o_visual_padrao(): void
    {
        $this->criarEstabelecimento('lisiane@studio.com');
        DB::table('estabelecimentos')->update(['tema' => 'preto-dourado']);

        $this->withoutVite()->get('/app')
            ->assertOk()
            ->assertDontSee('data-tema', false)
            ->assertSee('content="#ffffff"', false);

        $this->get('/manifest.webmanifest')
            ->assertOk()
            ->assertJsonPath('theme_color', '#ffffff')
            ->assertJsonPath('background_color', '#ffffff');
    }
}
