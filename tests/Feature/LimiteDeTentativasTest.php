<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CriaCenarioDeAgenda;
use Tests\TestCase;

/**
 * Sem prefixo, o throttle do Laravel usa um contador só por IP para todas as rotas:
 * navegar pela vitrine gastava as tentativas de login.
 */
class LimiteDeTentativasTest extends TestCase
{
    use CriaCenarioDeAgenda;
    use RefreshDatabase;

    public function test_navegar_na_vitrine_nao_gasta_as_tentativas_de_login(): void
    {
        $this->criarEstabelecimento('dona@girassol.com');

        for ($i = 0; $i < 12; $i++) {
            $this->getJson('/api/estabelecimento')->assertOk();
        }

        foreach (['/login-cliente', '/login-estabelecimento', '/cadastro-cliente', '/cadastro-cliente/confirmar', '/cadastro-cliente/reenviar-codigo'] as $rota) {
            $this->assertNotSame(429, $this->postJson($rota)->status(), $rota);
        }
    }

    public function test_login_continua_limitado_a_cinco_tentativas_por_minuto(): void
    {
        $this->criarEstabelecimento('dona@girassol.com');

        foreach (['/login-cliente', '/login-estabelecimento'] as $rota) {
            for ($i = 0; $i < 5; $i++) {
                $this->assertNotSame(429, $this->postJson($rota)->status());
            }
            $this->postJson($rota)->assertTooManyRequests();
        }
    }
}
