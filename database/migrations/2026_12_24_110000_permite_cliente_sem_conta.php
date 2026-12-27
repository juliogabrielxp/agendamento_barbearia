<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A dona marca horário para quem não tem conta, só com nome e telefone. Substitui a regra
 * N2 do BD-13 ("todo cliente tem conta") por: ou tem conta e e-mail, ou é um contato de um
 * estabelecimento e tem telefone. O contato pertence ao estabelecimento que o cadastrou;
 * o cliente com conta continua valendo para todos (estabelecimento_id nulo).
 *
 * O down falha se houver cliente sem conta: é de propósito, para não apagar agendamento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->string('email')->nullable()->change();
            $table->foreignId('estabelecimento_id')->nullable()->constrained('estabelecimentos')->restrictOnDelete();
            $table->index(['estabelecimento_id', 'telefone']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement(<<<'SQL'
                ALTER TABLE clientes ADD CONSTRAINT chk_clientes_conta_ou_contato CHECK (
                    (user_id IS NOT NULL AND email IS NOT NULL AND estabelecimento_id IS NULL)
                    OR (user_id IS NULL AND email IS NULL AND estabelecimento_id IS NOT NULL AND telefone <> '')
                )
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::table('clientes')->whereNull('user_id')->exists()) {
            throw new RuntimeException('Há clientes sem conta. Resolva esses registros antes de voltar esta migration.');
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE clientes DROP CHECK chk_clientes_conta_ou_contato');
        }

        Schema::table('clientes', function (Blueprint $table) {
            $table->dropForeign(['estabelecimento_id']);
            $table->dropIndex(['estabelecimento_id', 'telefone']);
            $table->dropColumn('estabelecimento_id');
        });
        Schema::table('clientes', function (Blueprint $table) {
            // No SQLite a coluna nunca foi NOT NULL (a M4 do BD-13 só roda no MySQL)
            $table->unsignedBigInteger('user_id')->nullable(DB::getDriverName() !== 'mysql')->change();
            $table->string('email')->nullable(false)->change();
        });
    }
};
