<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BloqueioDeAgendaModel extends Model
{
    protected $table = 'bloqueios_de_agenda';

    protected $fillable = ['estabelecimento_id', 'profissional_id', 'inicio', 'fim', 'motivo'];

    protected $casts = [
        'inicio' => 'datetime',
        'fim' => 'datetime',
    ];

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(ProfissionalModel::class, 'profissional_id');
    }
}
