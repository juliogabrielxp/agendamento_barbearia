<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - requer_confirmacao: o agendamento desse serviço nasce "pendente" e a dona confirma ou recusa
 *   no painel (ex.: mechas e progressiva, que dependem de avaliação).
 * - preco_a_partir_de: o preço cadastrado é o mínimo, e a vitrine mostra "a partir de".
 *
 * Os dois nascem false: os serviços que já existem continuam como antes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('servicos', function (Blueprint $table) {
            $table->boolean('requer_confirmacao')->default(false)->after('pode_atravessar_intervalo');
            $table->boolean('preco_a_partir_de')->default(false)->after('requer_confirmacao');
        });
    }

    public function down(): void
    {
        Schema::table('servicos', function (Blueprint $table) {
            $table->dropColumn(['requer_confirmacao', 'preco_a_partir_de']);
        });
    }
};
