<?php

use App\Http\Controllers\Auth\ClienteAuthController;
use App\Http\Controllers\Auth\EstabelecimentoLoginController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\SpaController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/app');

Route::get('/auth/google/cliente/redirect', [GoogleAuthController::class, 'redirectCliente'])->name('auth.google.cliente.redirect');
Route::get('/auth/google/cliente/callback', [GoogleAuthController::class, 'callbackCliente'])->name('auth.google.cliente.callback');

Route::get('/login', function () {
    return redirect('/app/entrar');
})->name('login');

// O terceiro valor do throttle separa o contador de cada rota: sem ele todas dividem um só por IP,
// e consultar horários na vitrine gastaria as tentativas de login
Route::post('/login-estabelecimento', [EstabelecimentoLoginController::class, 'login'])
    ->middleware(['estabelecimento', 'throttle:5,1,login-estabelecimento'])
    ->name('login.estabelecimento');

// Cadastro por e-mail em dois passos: o código vai no e-mail e a conta só nasce na confirmação.
// O estabelecimento do host dá o nome que aparece no e-mail.
Route::middleware('estabelecimento')->group(function () {
    Route::post('/cadastro-cliente', [ClienteAuthController::class, 'cadastrar'])
        ->middleware('throttle:10,1,cadastro');

    Route::post('/cadastro-cliente/reenviar-codigo', [ClienteAuthController::class, 'reenviarCodigo'])
        ->middleware('throttle:5,1,reenviar-codigo');
});

Route::post('/cadastro-cliente/confirmar', [ClienteAuthController::class, 'confirmarCadastro'])
    ->middleware('throttle:10,1,confirmar-cadastro');

Route::post('/login-cliente', [ClienteAuthController::class, 'login'])
    ->middleware('throttle:5,1,login-cliente');

// Host sem estabelecimento cadastrado responde 404
Route::middleware('estabelecimento')->group(function () {
    Route::get('/manifest.webmanifest', [SpaController::class, 'manifest']);

    Route::get('/app/{any?}', [SpaController::class, 'show'])->where('any', '.*');
});
