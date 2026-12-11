<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - dias_de_funcionamento: dias da semana em que o estabelecimento abre, em JSON com o padrão
 *   ISO-8601 (1 = segunda ... 7 = domingo). O default é todos os dias, o comportamento de antes,
 *   então os estabelecimentos que já existem continuam iguais.
 * - tema: visual da vitrine e do painel (config/temas.php). "padrao" é o visual de antes.
 *
 * O CHECK dos dias é só no MySQL, como os outros (ver 2026_11_14_110000): um valor fora do
 * formato derrubaria a vitrine, porque o Expediente recusa dia inválido.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('estabelecimentos', function (Blueprint $table) {
            $table->string('dias_de_funcionamento', 30)->default('[1,2,3,4,5,6,7]')->after('intervalo_fim');
            $table->string('tema', 30)->default('padrao')->after('dias_de_funcionamento');
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(<<<'SQL'
            ALTER TABLE estabelecimentos
                ADD CONSTRAINT chk_estabelecimentos_dias CHECK (
                    REGEXP_LIKE(dias_de_funcionamento, '^\\[[1-7](,[1-7]){0,6}\\]$', 'c')
                )
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE estabelecimentos DROP CHECK chk_estabelecimentos_dias');
        }

        Schema::table('estabelecimentos', function (Blueprint $table) {
            $table->dropColumn(['dias_de_funcionamento', 'tema']);
        });
    }
};
