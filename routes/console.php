<?php

use App\Application\UseCases\EnviarLembretesDaVesperaUseCase;
use App\Infrastructure\Persistence\Eloquent\CadastroPendenteModel;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sem --model, o model:prune só procura em app/Models; os models daqui ficam em Infrastructure.
// Precisa do cron "* * * * * php artisan schedule:run" no servidor.
Schedule::command('model:prune', ['--model' => [CadastroPendenteModel::class]])->dailyAt('03:30');

// A cada 15 min, das 18:00 às 20:45, para uma queda do servidor às 18h não custar os lembretes do dia;
// cada agendamento é marcado ao enviar, então ninguém recebe duas vezes
Schedule::command('lembretes:enviar')
    ->cron('*/15 '.EnviarLembretesDaVesperaUseCase::HORA_DE_INICIO.'-20 * * *');
