<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;

class ClienteModel extends Model
{
    protected $table = 'clientes';

    // user_id nulo = contato sem conta, que pertence a um estabelecimento
    protected $fillable = ['user_id', 'estabelecimento_id', 'nome', 'telefone', 'email', 'observacoes'];
}
