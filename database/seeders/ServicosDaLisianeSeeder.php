<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Infrastructure\Persistence\Eloquent\EstabelecimentoModel;
use App\Infrastructure\Persistence\Eloquent\ProfissionalModel;
use App\Infrastructure\Persistence\Eloquent\ServicoModel;
use App\Infrastructure\Persistence\Eloquent\UserModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Serviços provisórios (inventados) do salão da Lisiane, para a vitrine não ficar vazia
 * até ela cadastrar os de verdade pelo painel.
 *
 *     php artisan db:seed --class=ServicosDaLisianeSeeder
 *
 * Pode rodar mais de uma vez: só cria o serviço que ainda não existe (pelo nome) e liga
 * todos às profissionais do salão. Em produção usa o estabelecimento já criado pelo
 * estabelecimento:criar; fora dela, cria um em lisiane.localhost se não houver.
 */
final class ServicosDaLisianeSeeder extends Seeder
{
    private const DOMINIO_PRODUCAO = 'lisiane.juliogabrieldev.com';

    private const DOMINIO_LOCAL = 'lisiane.localhost';

    private const SERVICOS = [
        ['nome' => 'Corte Feminino', 'duracao_em_minutos' => 60, 'preco' => 80.00],
        ['nome' => 'Escova Modelada', 'duracao_em_minutos' => 60, 'preco' => 60.00, 'preco_a_partir_de' => true],
        ['nome' => 'Hidratação Profunda', 'duracao_em_minutos' => 60, 'preco' => 90.00],
        ['nome' => 'Coloração', 'duracao_em_minutos' => 120, 'preco' => 180.00, 'preco_a_partir_de' => true, 'pode_atravessar_intervalo' => true],
        ['nome' => 'Progressiva', 'duracao_em_minutos' => 180, 'preco' => 250.00, 'preco_a_partir_de' => true, 'pode_atravessar_intervalo' => true, 'requer_confirmacao' => true],
        ['nome' => 'Maquiagem Social', 'duracao_em_minutos' => 60, 'preco' => 120.00],
        ['nome' => 'Design de Sobrancelha', 'duracao_em_minutos' => 30, 'preco' => 40.00],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $estabelecimento = $this->estabelecimento();
            $profissionais = $estabelecimento->profissionais()->get();

            $criados = 0;
            foreach (self::SERVICOS as $dados) {
                $servico = ServicoModel::firstOrCreate(
                    ['estabelecimento_id' => $estabelecimento->id, 'nome' => $dados['nome']],
                    $dados,
                );
                $criados += (int) $servico->wasRecentlyCreated;

                foreach ($profissionais as $profissional) {
                    $profissional->servicos()->syncWithoutDetaching([$servico->id]);
                }
            }

            $this->command?->info("{$estabelecimento->nome} ({$estabelecimento->dominio}): {$criados} serviço(s) criado(s).");
        });
    }

    private function estabelecimento(): EstabelecimentoModel
    {
        $dominio = app()->isProduction() ? self::DOMINIO_PRODUCAO : self::DOMINIO_LOCAL;
        $existente = EstabelecimentoModel::where('dominio', $dominio)->first();

        if ($existente !== null) {
            return $existente;
        }
        if (app()->isProduction()) {
            throw new \RuntimeException('Estabelecimento '.$dominio.' não existe. Crie antes com estabelecimento:criar.');
        }

        $dona = UserModel::create(['nome' => 'Lisiane', 'email' => 'lisiane@exemplo.test', 'password' => 'senha123']);
        $estabelecimento = EstabelecimentoModel::create([
            'user_id' => $dona->id,
            'nome' => 'Lisiane Costa',
            'dominio' => $dominio,
            'email' => 'lisiane@exemplo.test',
            'telefone' => '(83) 99999-0000',
            'endereco' => 'Rua das Flores, 10',
            'tema' => 'preto-dourado',
        ]);
        ProfissionalModel::create(['estabelecimento_id' => $estabelecimento->id, 'nome' => 'Lisiane']);

        return $estabelecimento;
    }
}
