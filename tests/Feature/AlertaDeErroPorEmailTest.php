<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Infrastructure\Logging\AlertaDeErroMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use LogicException;
use RuntimeException;
use Tests\TestCase;

/**
 * Erro registrado no log vira email para o dono, mas o mesmo erro repetido não
 * lota a caixa de entrada: um aviso por intervalo, com a contagem das repetições.
 */
class AlertaDeErroPorEmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'logging.default' => 'email',
            'logging.channels.email.para' => 'dono@exemplo.test',
            'logging.channels.email.cache_store' => 'array',
            'logging.channels.email.intervalo_em_minutos' => 30,
            'logging.channels.email.maximo_por_hora' => 20,
        ]);
        Log::forgetChannel('email');

        Route::get('/teste/quebra', fn () => throw new RuntimeException('Deu ruim ao montar a agenda'));
        Route::get('/teste/outro-erro', fn () => throw new LogicException('Outro problema'));

        Mail::fake();
    }

    public function test_erro_numa_rota_manda_email_com_a_excecao_e_a_requisicao(): void
    {
        $this->travelTo('2026-12-15 10:00:00');

        $this->get('/teste/quebra')->assertStatus(500);

        Mail::assertSent(AlertaDeErroMail::class, function (AlertaDeErroMail $mail) {
            $texto = $mail->render();

            return $mail->hasTo('dono@exemplo.test')
                && str_contains($mail->envelope()->subject, 'RuntimeException: Deu ruim ao montar a agenda')
                && str_contains($texto, 'Exceção: RuntimeException')
                && str_contains($texto, 'tests/Feature/AlertaDeErroPorEmailTest.php:')
                && str_contains($texto, 'Requisição: GET teste/quebra')
                && str_contains($texto, 'Host: localhost');
        });
    }

    public function test_mesmo_erro_repetido_dentro_do_intervalo_manda_um_email_so(): void
    {
        $this->travelTo('2026-12-15 10:00:00');

        $this->get('/teste/quebra');
        $this->get('/teste/quebra');
        $this->get('/teste/quebra');

        Mail::assertSentCount(1);
    }

    public function test_erros_diferentes_mandam_um_email_cada(): void
    {
        $this->travelTo('2026-12-15 10:00:00');

        $this->get('/teste/quebra');
        $this->get('/teste/outro-erro');

        Mail::assertSentCount(2);
    }

    public function test_depois_do_intervalo_avisa_de_novo_contando_as_repeticoes(): void
    {
        $this->travelTo('2026-12-15 10:00:00');
        $this->get('/teste/quebra');
        $this->get('/teste/quebra');
        $this->get('/teste/quebra');

        $this->travelTo('2026-12-15 10:31:00');
        $this->get('/teste/quebra');

        Mail::assertSentCount(2);
        $ultimo = Mail::sent(AlertaDeErroMail::class)->last();
        $this->assertSame(2, $ultimo->erro->repeticoesAnteriores);
        $this->assertStringContainsString('se repetiu 2 vezes desde o último aviso', $ultimo->render());
    }

    public function test_respeita_o_maximo_de_emails_por_hora(): void
    {
        config(['logging.channels.email.maximo_por_hora' => 3]);
        Log::forgetChannel('email');
        $this->travelTo('2026-12-15 10:00:00');

        foreach (range(1, 5) as $i) {
            Log::error("Erro distinto número {$i}");
        }

        Mail::assertSentCount(3);

        $this->travelTo('2026-12-15 11:00:00');
        Log::error('Erro da hora seguinte');

        Mail::assertSentCount(4);
    }

    public function test_aviso_abaixo_do_nivel_configurado_nao_manda_email(): void
    {
        Log::warning('Só um aviso');
        Log::info('Só uma informação');

        Mail::assertNothingSent();
    }

    public function test_sem_destinatario_configurado_nao_manda_email(): void
    {
        config(['logging.channels.email.para' => null]);
        Log::forgetChannel('email');

        $this->get('/teste/quebra')->assertStatus(500);

        Mail::assertNothingSent();
    }

    public function test_falha_ao_enviar_o_email_nao_derruba_a_aplicacao(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP fora do ar'));

        $this->get('/teste/quebra')->assertStatus(500);
        Log::error('Erro registrado à mão');

        $this->assertTrue(true, 'Chegou aqui sem a falha do envio escapar.');
    }
}
