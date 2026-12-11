<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Infrastructure\Persistence\Eloquent\EstabelecimentoModel;
use Illuminate\Console\Command;

/**
 * Troca o visual de um estabelecimento que já existe. O tema não aparece no painel da dona:
 * é parte da identidade da marca, combinada na hora de montar o site.
 */
final class TrocarTemaDoEstabelecimento extends Command
{
    protected $signature = 'estabelecimento:tema
        {dominio : Host do estabelecimento, ex.: lisiane.juliogabrieldev.com}
        {tema? : Uma das chaves de config/temas.php; sem ela, lista os temas}';

    protected $description = 'Troca o tema visual de um estabelecimento';

    public function handle(): int
    {
        $temas = config('temas');
        $tema = $this->argument('tema');

        if ($tema === null || ! array_key_exists($tema, $temas)) {
            if ($tema !== null) {
                $this->error("Tema \"{$tema}\" não existe. Nada foi alterado.");
            }

            $this->table(['Tema', 'Descrição'], collect($temas)->map(fn (array $t, string $chave) => [$chave, $t['nome']])->values());

            return $tema === null ? self::SUCCESS : self::FAILURE;
        }

        $estabelecimento = EstabelecimentoModel::where('dominio', strtolower(trim($this->argument('dominio'))))->first();

        if ($estabelecimento === null) {
            $this->error('Nenhum estabelecimento com esse domínio. Nada foi alterado.');

            return self::FAILURE;
        }

        $estabelecimento->update(['tema' => $tema]);

        $this->info("{$estabelecimento->nome} agora usa o tema \"{$temas[$tema]['nome']}\".");

        return self::SUCCESS;
    }
}
