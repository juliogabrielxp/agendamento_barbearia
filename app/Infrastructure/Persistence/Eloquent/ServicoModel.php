<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use App\Infrastructure\Persistence\Eloquent\Concerns\TemImagem;
use Illuminate\Database\Eloquent\Model;

class ServicoModel extends Model
{
    use TemImagem;

    protected $appends = ['imagem_url'];

    protected $hidden = ['imagem_path'];

    protected $table = 'servicos';

    protected $fillable = [
        'estabelecimento_id', 'nome', 'duracao_em_minutos', 'preco', 'pode_atravessar_intervalo', 'imagem_path',
        'requer_confirmacao', 'preco_a_partir_de',
    ];

    protected $attributes = [
        'pode_atravessar_intervalo' => false,
        'requer_confirmacao' => false,
        'preco_a_partir_de' => false,
    ];

    protected $casts = [
        'pode_atravessar_intervalo' => 'boolean',
        // A cliente só pede o horário; a dona confirma ou recusa no painel
        'requer_confirmacao' => 'boolean',
        // O preço cadastrado é o mínimo (ex.: cabelo cujo valor depende do comprimento)
        'preco_a_partir_de' => 'boolean',
    ];
}
