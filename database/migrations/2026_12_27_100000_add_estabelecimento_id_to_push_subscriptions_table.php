<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O cliente vale para todos os estabelecimentos, mas cada aparelho assina o push no app de um
 * deles. Sem o estabelecimento, o aviso de um chegaria pelo app do outro, com o link errado.
 *
 * Até aqui só a dona tinha como ativar as notificações, e cada dona tem um estabelecimento só:
 * as assinaturas dela são preenchidas. As que não são de dona nunca receberam aviso e são apagadas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_subscriptions', function (Blueprint $table) {
            $table->foreignId('estabelecimento_id')->nullable()->constrained('estabelecimentos')->cascadeOnDelete();
        });

        DB::table('estabelecimentos')->whereNotNull('user_id')->orderBy('id')->get(['id', 'user_id'])
            ->each(fn (object $estabelecimento) => DB::table('push_subscriptions')
                ->where('user_id', $estabelecimento->user_id)
                ->update(['estabelecimento_id' => $estabelecimento->id]));

        DB::table('push_subscriptions')->whereNull('estabelecimento_id')->delete();

        Schema::table('push_subscriptions', function (Blueprint $table) {
            $table->unsignedBigInteger('estabelecimento_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('push_subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('estabelecimento_id');
        });
    }
};
