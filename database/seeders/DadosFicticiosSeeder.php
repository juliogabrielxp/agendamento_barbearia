<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Infrastructure\Persistence\Eloquent\AgendamentoModel;
use App\Infrastructure\Persistence\Eloquent\ClienteModel;
use App\Infrastructure\Persistence\Eloquent\EstabelecimentoModel;
use App\Infrastructure\Persistence\Eloquent\ProfissionalModel;
use App\Infrastructure\Persistence\Eloquent\ServicoModel;
use App\Infrastructure\Persistence\Eloquent\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Povoa o banco de desenvolvimento com estabelecimentos, serviços, profissionais, clientes
 * e agendamentos fictícios (das últimas 3 semanas às próximas 2).
 *
 * É um seeder, e não uma migration, de propósito: migration roda no deploy e
 * encheria a produção de dados falsos. Rode com:
 *
 *     php artisan db:seed --class=DadosFicticiosSeeder
 *
 * Todas as contas (donas e clientes) entram com a senha "senha123".
 * Os hosts são *.localhost, que o navegador já resolve para 127.0.0.1.
 */
final class DadosFicticiosSeeder extends Seeder
{
    private const SENHA = 'senha123';

    private const GRADE_EM_MINUTOS = 30;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Dados fictícios não podem ser gravados em produção.');
        }

        $dominios = array_column($this->estabelecimentos(), 'dominio');
        if (EstabelecimentoModel::whereIn('dominio', $dominios)->exists()) {
            $this->command?->warn('Já existe estabelecimento em '.implode(', ', $dominios).'. Nada foi criado.');

            return;
        }

        // Mesma semente = mesma agenda a cada execução
        mt_srand(2026);

        DB::transaction(function (): void {
            $clientes = $this->criarClientes();

            foreach ($this->estabelecimentos() as $dados) {
                $this->criarEstabelecimento($dados, $clientes);
            }
        });

        $this->command?->info('Dados fictícios criados. Senha de todas as contas: '.self::SENHA);
        $this->command?->table(['Estabelecimento', 'Vitrine', 'Login da dona'], array_map(
            fn (array $e) => [$e['nome'], "http://{$e['dominio']}:8000/app", $e['email']],
            $this->estabelecimentos(),
        ));
    }

    /** @return list<ClienteModel> */
    private function criarClientes(): array
    {
        $nomes = [
            'Ana Beatriz Souza', 'Camila Rodrigues', 'Fernanda Lima', 'Juliana Alves', 'Larissa Martins',
            'Patrícia Gomes', 'Renata Carvalho', 'Bruna Oliveira', 'Aline Pereira', 'Débora Nascimento',
            'Tatiane Ribeiro', 'Vanessa Araújo', 'Carlos Eduardo Silva', 'Rafael Barbosa', 'Thiago Mendes',
            'Lucas Cardoso', 'Pedro Henrique Rocha', 'Mariana Teixeira',
        ];

        return array_map(function (string $nome, int $i): ClienteModel {
            $email = $this->emailFicticio($nome);
            $usuario = UserModel::create(['nome' => $nome, 'email' => $email, 'password' => self::SENHA]);

            return ClienteModel::create([
                'user_id' => $usuario->id,
                'nome' => $nome,
                'email' => $email,
                'telefone' => sprintf('(83) 9%04d-%04d', 8100 + $i * 37, 1000 + $i * 413),
            ]);
        }, $nomes, array_keys($nomes));
    }

    /** @param list<ClienteModel> $clientes */
    private function criarEstabelecimento(array $dados, array $clientes): void
    {
        $dona = UserModel::create([
            'nome' => $dados['dona'],
            'email' => $dados['email'],
            'password' => self::SENHA,
        ]);

        $estabelecimento = EstabelecimentoModel::create([
            'user_id' => $dona->id,
            ...array_intersect_key($dados, array_flip([
                'nome', 'dominio', 'email', 'telefone', 'endereco', 'tema', 'dias_de_funcionamento',
                'hora_abertura', 'hora_fechamento', 'intervalo_inicio', 'intervalo_fim',
            ])),
        ]);

        $servicos = [];
        foreach ($dados['servicos'] as $servico) {
            $servicos[$servico['nome']] = ServicoModel::create(['estabelecimento_id' => $estabelecimento->id, ...$servico]);
        }

        foreach ($dados['profissionais'] as $nome => $nomesDosServicos) {
            $profissional = ProfissionalModel::create(['estabelecimento_id' => $estabelecimento->id, 'nome' => $nome]);
            $doProfissional = $nomesDosServicos === '*'
                ? array_values($servicos)
                : array_map(fn (string $s) => $servicos[$s], $nomesDosServicos);

            $profissional->servicos()->attach(array_map(fn (ServicoModel $s) => $s->id, $doProfissional));

            $this->criarAgenda($estabelecimento, $profissional, $doProfissional, $clientes);
        }
    }

    /**
     * Anda pela grade de 30 min de cada dia de funcionamento e ocupa parte dos horários,
     * respeitando expediente, intervalo e a duração cadastrada do serviço.
     *
     * @param  list<ServicoModel>  $servicos
     * @param  list<ClienteModel>  $clientes
     */
    private function criarAgenda(EstabelecimentoModel $estabelecimento, ProfissionalModel $profissional, array $servicos, array $clientes): void
    {
        $agora = CarbonImmutable::now();
        $hoje = $agora->startOfDay();

        for ($deslocamento = -21; $deslocamento <= 14; $deslocamento++) {
            $dia = $hoje->addDays($deslocamento);
            if (! in_array($dia->dayOfWeekIso, $estabelecimento->dias_de_funcionamento, true)) {
                continue;
            }

            $abertura = $this->naHora($dia, $estabelecimento->hora_abertura);
            $fechamento = $this->naHora($dia, $estabelecimento->hora_fechamento);
            $intervaloInicio = $estabelecimento->intervalo_inicio ? $this->naHora($dia, $estabelecimento->intervalo_inicio) : null;
            $intervaloFim = $estabelecimento->intervalo_fim ? $this->naHora($dia, $estabelecimento->intervalo_fim) : null;

            // Dias passados ficaram mais cheios que os futuros, como numa agenda de verdade
            $ocupacao = $deslocamento < 0 ? 55 : 35;
            $inicio = $abertura;

            while ($inicio < $fechamento) {
                if (mt_rand(1, 100) > $ocupacao) {
                    $inicio = $inicio->addMinutes(self::GRADE_EM_MINUTOS);

                    continue;
                }

                $cabem = array_values(array_filter($servicos, function (ServicoModel $s) use ($inicio, $fechamento, $intervaloInicio, $intervaloFim): bool {
                    $fim = $inicio->addMinutes($s->duracao_em_minutos);
                    if ($fim > $fechamento) {
                        return false;
                    }
                    if ($intervaloInicio === null || $intervaloFim === null) {
                        return true;
                    }
                    $comecaNoIntervalo = $inicio >= $intervaloInicio && $inicio < $intervaloFim;
                    $cruzaIntervalo = $inicio < $intervaloFim && $fim > $intervaloInicio;

                    return ! $comecaNoIntervalo && (! $cruzaIntervalo || $s->pode_atravessar_intervalo);
                }));

                if ($cabem === []) {
                    $inicio = $inicio->addMinutes(self::GRADE_EM_MINUTOS);

                    continue;
                }

                $servico = $cabem[mt_rand(0, count($cabem) - 1)];

                AgendamentoModel::create([
                    'profissional_id' => $profissional->id,
                    'cliente_id' => $clientes[mt_rand(0, count($clientes) - 1)]->id,
                    'servico_id' => $servico->id,
                    'inicio' => $inicio,
                    'duracao_em_minutos' => $servico->duracao_em_minutos,
                    'preco' => $servico->preco,
                    'status' => $this->status($inicio < $agora, $servico),
                ]);

                // Próximo horário livre: fim do atendimento arredondado para cima na grade
                $blocos = (int) ceil($servico->duracao_em_minutos / self::GRADE_EM_MINUTOS);
                $inicio = $inicio->addMinutes($blocos * self::GRADE_EM_MINUTOS);
            }
        }
    }

    private function status(bool $passado, ServicoModel $servico): string
    {
        $sorteio = mt_rand(1, 100);

        if ($passado) {
            return $sorteio <= 12 ? 'cancelado' : 'concluido';
        }
        if ($sorteio <= 8) {
            return 'cancelado';
        }

        return $servico->requer_confirmacao && $sorteio <= 60 ? 'pendente' : 'confirmado';
    }

    private function naHora(CarbonImmutable $dia, string $hora): CarbonImmutable
    {
        [$h, $m] = array_map('intval', explode(':', $hora));

        return $dia->setTime($h, $m);
    }

    private function emailFicticio(string $nome): string
    {
        $semAcento = iconv('UTF-8', 'ASCII//TRANSLIT', $nome);

        return strtolower(preg_replace('/[^a-zA-Z]+/', '.', trim($semAcento))).'@exemplo.test';
    }

    private function estabelecimentos(): array
    {
        return [
            [
                'nome' => 'Studio Ipê Tranças & Make',
                'dominio' => 'localhost',
                'dona' => 'Helena Prado',
                'email' => 'dona.ipe@exemplo.test',
                'telefone' => '(83) 98811-2233',
                'endereco' => 'Rua das Flores, 210 - João Pessoa, PB',
                'tema' => 'padrao',
                'dias_de_funcionamento' => [2, 3, 4, 5, 6],
                'hora_abertura' => '09:00',
                'hora_fechamento' => '19:00',
                'intervalo_inicio' => '12:00',
                'intervalo_fim' => '13:00',
                'servicos' => [
                    ['nome' => 'Box Braids', 'duracao_em_minutos' => 300, 'preco' => 280.00, 'pode_atravessar_intervalo' => true, 'requer_confirmacao' => true, 'preco_a_partir_de' => true],
                    ['nome' => 'Nagô Simples', 'duracao_em_minutos' => 90, 'preco' => 90.00],
                    ['nome' => 'Twist', 'duracao_em_minutos' => 240, 'preco' => 220.00, 'pode_atravessar_intervalo' => true, 'preco_a_partir_de' => true],
                    ['nome' => 'Maquiagem Social', 'duracao_em_minutos' => 60, 'preco' => 120.00],
                    ['nome' => 'Maquiagem para Noiva', 'duracao_em_minutos' => 120, 'preco' => 450.00, 'requer_confirmacao' => true],
                    ['nome' => 'Design de Sobrancelha', 'duracao_em_minutos' => 30, 'preco' => 35.00],
                ],
                'profissionais' => [
                    'Helena Prado' => ['Box Braids', 'Nagô Simples', 'Twist'],
                    'Jéssica Moura' => ['Maquiagem Social', 'Maquiagem para Noiva', 'Design de Sobrancelha'],
                ],
            ],
            [
                'nome' => 'Barbearia Navalha de Ouro',
                'dominio' => 'barbearia.localhost',
                'dona' => 'Rogério Santana',
                'email' => 'dono.navalha@exemplo.test',
                'telefone' => '(83) 99644-1020',
                'endereco' => 'Av. Epitácio Pessoa, 1500 - João Pessoa, PB',
                'tema' => 'preto-dourado',
                'dias_de_funcionamento' => [1, 2, 3, 4, 5, 6],
                'hora_abertura' => '08:00',
                'hora_fechamento' => '20:00',
                'intervalo_inicio' => '12:00',
                'intervalo_fim' => '13:30',
                'servicos' => [
                    ['nome' => 'Corte Degradê', 'duracao_em_minutos' => 40, 'preco' => 45.00],
                    ['nome' => 'Corte Social', 'duracao_em_minutos' => 30, 'preco' => 35.00],
                    ['nome' => 'Barba Completa', 'duracao_em_minutos' => 30, 'preco' => 30.00],
                    ['nome' => 'Corte + Barba', 'duracao_em_minutos' => 60, 'preco' => 70.00],
                    ['nome' => 'Pigmentação', 'duracao_em_minutos' => 45, 'preco' => 40.00],
                ],
                'profissionais' => [
                    'Rogério Santana' => '*',
                    'Igor Fontes' => ['Corte Degradê', 'Corte Social', 'Corte + Barba'],
                    'Wesley Lins' => ['Barba Completa', 'Corte + Barba', 'Pigmentação'],
                ],
            ],
            [
                'nome' => 'Esmalteria Pétala',
                'dominio' => 'unhas.localhost',
                'dona' => 'Cláudia Ferraz',
                'email' => 'dona.petala@exemplo.test',
                'telefone' => '(83) 98720-5566',
                'endereco' => 'Rua Tabelião Stanislau Eloy, 88 - João Pessoa, PB',
                'tema' => 'padrao',
                'dias_de_funcionamento' => [1, 2, 3, 4, 5, 6],
                'hora_abertura' => '09:00',
                'hora_fechamento' => '18:00',
                'intervalo_inicio' => null,
                'intervalo_fim' => null,
                'servicos' => [
                    ['nome' => 'Manicure', 'duracao_em_minutos' => 45, 'preco' => 30.00],
                    ['nome' => 'Pedicure', 'duracao_em_minutos' => 50, 'preco' => 35.00],
                    ['nome' => 'Mão + Pé', 'duracao_em_minutos' => 90, 'preco' => 60.00],
                    ['nome' => 'Alongamento em Gel', 'duracao_em_minutos' => 150, 'preco' => 160.00, 'preco_a_partir_de' => true],
                ],
                'profissionais' => [
                    'Cláudia Ferraz' => '*',
                    'Priscila Dantas' => ['Manicure', 'Pedicure', 'Mão + Pé'],
                ],
            ],
        ];
    }
}
