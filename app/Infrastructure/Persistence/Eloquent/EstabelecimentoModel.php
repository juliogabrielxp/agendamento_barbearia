<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use App\Domain\Expediente;
use App\Infrastructure\Persistence\Eloquent\Concerns\TemImagem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EstabelecimentoModel extends Model
{
    use TemImagem;

    protected $appends = ['imagem_url'];

    protected $hidden = ['imagem_path'];

    protected $table = 'estabelecimentos';

    protected $fillable = [
        'user_id', 'nome', 'dominio', 'telefone', 'email', 'endereco',
        'hora_abertura', 'hora_fechamento', 'intervalo_inicio', 'intervalo_fim', 'imagem_path',
        'dias_de_funcionamento', 'tema',
    ];

    // Iguais aos defaults das colunas: um model recém-criado já tem os valores que o banco gravou
    protected $attributes = [
        'dias_de_funcionamento' => '[1,2,3,4,5,6,7]',
        'tema' => 'padrao',
    ];

    protected $casts = [
        // Dias da semana em que abre, ISO-8601: 1 = segunda ... 7 = domingo
        'dias_de_funcionamento' => 'array',
    ];

    public function servicos(): HasMany
    {
        return $this->hasMany(ServicoModel::class, 'estabelecimento_id');
    }

    public function profissionais(): HasMany
    {
        return $this->hasMany(ProfissionalModel::class, 'estabelecimento_id');
    }

    /**
     * Chave do tema em config/temas.php. Um valor que não existe mais lá (tema removido)
     * cai no padrão em vez de quebrar a página.
     */
    public function temaVisual(): string
    {
        return array_key_exists($this->tema, config('temas')) ? $this->tema : 'padrao';
    }

    /** @return array{nome: string, cor_do_navegador_claro: string, cor_do_navegador_escuro: string, cor_do_app: string} */
    public function coresDoTema(): array
    {
        return config('temas.'.$this->temaVisual());
    }

    /** Horário de funcionamento como objeto de domínio ("08:00:00" do banco vira "08:00") */
    public function expediente(): Expediente
    {
        $horario = fn (?string $valor) => $valor ? substr($valor, 0, 5) : null;

        return new Expediente(
            abertura: $horario($this->hora_abertura),
            fechamento: $horario($this->hora_fechamento),
            intervaloInicio: $horario($this->intervalo_inicio),
            intervaloFim: $horario($this->intervalo_fim),
            diasDeFuncionamento: array_map('intval', $this->dias_de_funcionamento ?? Expediente::TODOS_OS_DIAS),
        );
    }
}
