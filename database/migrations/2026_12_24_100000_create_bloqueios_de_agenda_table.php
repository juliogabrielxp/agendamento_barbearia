<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Períodos em que a agenda fica fechada (folga, férias, feriado). profissional_id nulo
 * vale para o estabelecimento inteiro. Que o profissional seja do mesmo estabelecimento
 * é garantido no controller, como em profissional_servico (ver M5 do BD-13).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bloqueios_de_agenda', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estabelecimento_id')->constrained('estabelecimentos')->cascadeOnDelete();
            $table->foreignId('profissional_id')->nullable()->constrained('profissionais')->cascadeOnDelete();
            $table->dateTime('inicio');
            $table->dateTime('fim');
            $table->string('motivo', 120)->nullable();
            $table->timestamps();

            // A agenda e a vitrine procuram os bloqueios que ainda não terminaram
            $table->index(['estabelecimento_id', 'fim']);
        });

        // Só no MySQL, como os outros CHECK (o SQLite não aceita ADD CONSTRAINT)
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE bloqueios_de_agenda ADD CONSTRAINT chk_bloqueios_periodo CHECK (fim > inicio)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bloqueios_de_agenda');
    }
};
