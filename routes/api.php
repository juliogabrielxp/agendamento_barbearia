<?php

use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AgendamentoController;
use App\Http\Controllers\Auth\MeController;
use App\Http\Controllers\BloqueioDeAgendaController;
use App\Http\Controllers\EstabelecimentoConfiguracaoController;
use App\Http\Controllers\EstabelecimentoPerfilController;
use App\Http\Controllers\EstabelecimentoPublicoController;
use App\Http\Controllers\HorarioDisponivelController;
use App\Http\Controllers\ImagemController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\MeusAgendamentosController;
use App\Http\Controllers\ProfissionalController;
use App\Http\Controllers\PushAssinaturaController;
use App\Http\Controllers\ServicoController;
use Illuminate\Support\Facades\Route;

// Vitrine: aberta sem login, no estabelecimento do host
Route::middleware(['estabelecimento', 'throttle:60,1'])->group(function () {
    Route::get('/estabelecimento', [EstabelecimentoPublicoController::class, 'show']);
    Route::get('/horarios-disponiveis', [HorarioDisponivelController::class, 'index']);
});

// Cliente logado, sempre dentro do estabelecimento do host
Route::middleware(['auth:sanctum', 'estabelecimento'])->group(function () {
    Route::post('/agendamentos', [AgendamentoController::class, 'store']);
    Route::get('/meus-agendamentos', [MeusAgendamentosController::class, 'index']);
    Route::delete('/meus-agendamentos/{id}', [MeusAgendamentosController::class, 'destroy']);
});

// Painel da dona: só abre no host do estabelecimento dela (ver Controller::estabelecimentoDoDono)
Route::middleware(['auth:sanctum', 'estabelecimento'])->group(function () {
    Route::get('/me', [MeController::class, 'show']);

    Route::apiResource('servicos', ServicoController::class)->except(['show']);
    Route::apiResource('profissionais', ProfissionalController::class)->except(['show']);

    Route::get('/agenda', [AgendaController::class, 'index']);
    Route::post('/agenda', [AgendaController::class, 'store']);

    Route::get('/bloqueios', [BloqueioDeAgendaController::class, 'index']);
    Route::post('/bloqueios', [BloqueioDeAgendaController::class, 'store']);
    Route::delete('/bloqueios/{id}', [BloqueioDeAgendaController::class, 'destroy'])->whereNumber('id');

    Route::get('/agenda/pendentes', [AgendaController::class, 'pendentes']);

    Route::get('/configuracao-estabelecimento', [EstabelecimentoConfiguracaoController::class, 'show']);

    Route::put('/configuracao-estabelecimento', [EstabelecimentoConfiguracaoController::class, 'update']);

    Route::post('/logout', [LogoutController::class, 'logout']);

    Route::patch('/agenda/{id}/status', [AgendaController::class, 'atualizarStatus']);

    Route::get('/agenda/{id}/horarios', [AgendaController::class, 'horariosParaRemarcar'])->whereNumber('id');
    Route::patch('/agenda/{id}/horario', [AgendaController::class, 'remarcar'])->whereNumber('id');

    Route::get('/perfil-estabelecimento', [EstabelecimentoPerfilController::class, 'show']);

    Route::put('/perfil-estabelecimento', [EstabelecimentoPerfilController::class, 'update']);

    Route::post('/perfil-estabelecimento/imagem', [ImagemController::class, 'perfil']);

    Route::post('/servicos/{id}/imagem', [ImagemController::class, 'servico']);

    Route::get('/push/chave-publica', [PushAssinaturaController::class, 'chavePublica']);

    Route::post('/push/assinaturas', [PushAssinaturaController::class, 'store']);

    Route::post('/push/assinaturas/consulta', [PushAssinaturaController::class, 'consultar']);

    Route::delete('/push/assinaturas', [PushAssinaturaController::class, 'destroy']);
});
