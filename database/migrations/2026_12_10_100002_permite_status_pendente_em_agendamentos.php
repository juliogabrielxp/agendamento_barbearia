<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Agendamento de serviço com confirmação manual nasce "pendente" (ver servicos.requer_confirmacao).
 * O CHECK de status do BD-13 (C1) passa a aceitar esse valor. Só no MySQL, como o original.
 *
 * O down volta à lista antiga e falha se ainda houver agendamento pendente: é de propósito,
 * para não esconder pedido de cliente. Confirme ou recuse os pendentes antes de voltar.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(<<<'SQL'
            ALTER TABLE agendamentos
                DROP CHECK chk_agendamentos_status,
                ADD CONSTRAINT chk_agendamentos_status CHECK (status IN ('pendente', 'confirmado', 'concluido', 'cancelado'))
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(<<<'SQL'
            ALTER TABLE agendamentos
                DROP CHECK chk_agendamentos_status,
                ADD CONSTRAINT chk_agendamentos_status CHECK (status IN ('confirmado', 'concluido', 'cancelado'))
            SQL);
    }
};
