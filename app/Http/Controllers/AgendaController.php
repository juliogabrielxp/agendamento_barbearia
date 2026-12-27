<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\AgendarPelaDonaInput;
use App\Application\UseCases\AgendarPelaDonaUseCase;
use App\Application\UseCases\AtualizarStatusAgendamentoUseCase;
use App\Application\UseCases\ListarHorariosDisponiveisInput;
use App\Application\UseCases\ListarHorariosDisponiveisUseCase;
use App\Application\UseCases\RemarcarAgendamentoInput;
use App\Application\UseCases\RemarcarAgendamentoUseCase;
use App\Domain\Agendamento;
use App\Domain\Exceptions\AgendamentoInvalidoException;
use App\Domain\Exceptions\ConflitoDeHorarioException;
use App\Domain\Exceptions\TelefoneInvalidoException;
use App\Domain\Telefone;
use App\Events\AgendamentoAlteradoPelaDona;
use App\Events\MudancaDeAgendamento;
use App\Infrastructure\Persistence\Eloquent\AgendamentoModel;
use App\Infrastructure\Persistence\Eloquent\ProfissionalModel;
use App\Infrastructure\Persistence\Eloquent\ServicoModel;
use DateTimeImmutable;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class AgendaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'data' => 'nullable|date_format:Y-m-d',
        ]);

        $estabelecimento = $this->estabelecimentoDoDono($request);
        $dia = Carbon::createFromFormat('!Y-m-d', $request->query('data') ?? now()->format('Y-m-d'));
        $profissionaisIds = ProfissionalModel::where('estabelecimento_id', $estabelecimento->id)->pluck('id');

        // Intervalo em vez de whereDate: DATE(inicio) impediria o índice (profissional_id, inicio)
        $agendamentos = AgendamentoModel::whereIn('profissional_id', $profissionaisIds)
            ->where('inicio', '>=', $dia->format('Y-m-d H:i:s'))
            ->where('inicio', '<', $dia->copy()->addDay()->format('Y-m-d H:i:s'))
            ->with(['profissional', 'cliente', 'servico'])
            ->orderBy('inicio')
            ->get();

        return response()->json($agendamentos);
    }

    /**
     * Pedidos que ainda esperam a dona confirmar ou recusar, de qualquer dia futuro.
     * A agenda é por dia: sem esta lista, um pedido para a semana que vem passaria despercebido.
     */
    public function pendentes(Request $request): JsonResponse
    {
        $estabelecimento = $this->estabelecimentoDoDono($request);
        $profissionaisIds = ProfissionalModel::where('estabelecimento_id', $estabelecimento->id)->pluck('id');

        $pendentes = AgendamentoModel::whereIn('profissional_id', $profissionaisIds)
            ->where('status', 'pendente')
            ->where('inicio', '>=', now()->format('Y-m-d H:i:s'))
            ->with(['profissional', 'cliente', 'servico'])
            ->orderBy('inicio')
            ->limit(50)
            ->get();

        return response()->json($pendentes);
    }

    /** A dona marca para um cliente sem conta. Não gera push: a notificação seria para ela mesma */
    public function store(Request $request, AgendarPelaDonaUseCase $useCase): JsonResponse
    {
        $estabelecimento = $this->estabelecimentoDoDono($request);

        $dados = $request->validate([
            'cliente_nome' => 'required|string|max:255',
            'cliente_telefone' => 'required|string|max:30',
            'profissional_id' => 'required|integer',
            'servico_id' => 'required|integer',
            'inicio' => 'required|date_format:Y-m-d H:i',
        ]);

        // Serviço e profissional precisam ser do estabelecimento da dona
        $servico = ServicoModel::where('estabelecimento_id', $estabelecimento->id)->find($dados['servico_id']);
        if ($servico === null) {
            return response()->json(['message' => AgendamentoInvalidoException::servicoInexistente()->getMessage()], 422);
        }

        $profissional = ProfissionalModel::where('estabelecimento_id', $estabelecimento->id)->find($dados['profissional_id']);
        if ($profissional === null) {
            return response()->json(['message' => AgendamentoInvalidoException::profissionalInexistente()->getMessage()], 422);
        }

        try {
            $useCase->executar(new AgendarPelaDonaInput(
                estabelecimentoId: $estabelecimento->id,
                nomeDoCliente: $dados['cliente_nome'],
                telefoneDoCliente: new Telefone($dados['cliente_telefone']),
                profissionalId: $profissional->id,
                servicoId: $servico->id,
                duracaoEmMinutos: $servico->duracao_em_minutos,
                preco: (string) $servico->preco,
                inicio: new DateTimeImmutable($dados['inicio']),
                podeAtravessarIntervalo: $servico->pode_atravessar_intervalo,
            ));
        } catch (ConflitoDeHorarioException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (AgendamentoInvalidoException|TelefoneInvalidoException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Horário marcado'], 201);
    }

    public function atualizarStatus(Request $request, int $id, AtualizarStatusAgendamentoUseCase $useCase): JsonResponse
    {
        $request->validate([
            // confirmado: aceita um pedido pendente; cancelado num pendente: recusa o pedido
            'status' => 'required|in:confirmado,concluido,cancelado',
        ]);

        $estabelecimento = $this->estabelecimentoDoDono($request);
        $profissionaisIds = ProfissionalModel::where('estabelecimento_id', $estabelecimento->id)->pluck('id');

        $agendamento = AgendamentoModel::whereIn('profissional_id', $profissionaisIds)->findOrFail($id);

        try {
            $statusAnterior = $useCase->executar($id, $request->input('status'));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Concluir não avisa ninguém, e cancelar de novo o que já estava cancelado também não
        $mudanca = match ([$statusAnterior, $request->input('status')]) {
            ['pendente', 'confirmado'] => MudancaDeAgendamento::Confirmado,
            ['pendente', 'cancelado'] => MudancaDeAgendamento::Recusado,
            ['confirmado', 'cancelado'] => MudancaDeAgendamento::Cancelado,
            default => null,
        };

        if ($mudanca !== null) {
            AgendamentoAlteradoPelaDona::dispatch($agendamento->id, $mudanca);
        }

        return response()->json(['message' => 'Status atualizado com sucesso']);
    }

    /** Horários em que a reserva cabe, com a duração reservada e sem contar ela mesma como ocupada */
    public function horariosParaRemarcar(Request $request, int $id, ListarHorariosDisponiveisUseCase $useCase): JsonResponse
    {
        $dados = $request->validate(['data' => 'required|date_format:Y-m-d']);

        $agendamento = $this->agendamentoDaDona($request, $id);

        $horarios = $useCase->executar(new ListarHorariosDisponiveisInput(
            profissionalId: $agendamento->profissional_id,
            servicoId: $agendamento->servico_id,
            duracaoEmMinutos: $agendamento->duracao_em_minutos,
            podeAtravessarIntervalo: $agendamento->servico->pode_atravessar_intervalo,
            data: new DateTimeImmutable($dados['data']),
            expediente: $this->estabelecimentoDoDono($request)->expediente(),
            ignorarAgendamentoId: $agendamento->id,
        ));

        // O horário atual não é uma opção de mudança
        $atual = $agendamento->inicio->format('Y-m-d H:i');
        $livres = array_filter($horarios, fn (Agendamento $horario) => $horario->inicio()->format('Y-m-d H:i') !== $atual);

        return response()->json(
            array_map(fn (Agendamento $horario) => $horario->inicio()->format('H:i'), array_values($livres))
        );
    }

    public function remarcar(Request $request, int $id, RemarcarAgendamentoUseCase $useCase): JsonResponse
    {
        $dados = $request->validate(['inicio' => 'required|date_format:Y-m-d H:i']);

        $agendamento = $this->agendamentoDaDona($request, $id);

        $novoInicio = new DateTimeImmutable($dados['inicio']);

        try {
            $useCase->executar(new RemarcarAgendamentoInput(
                agendamentoId: $agendamento->id,
                profissionalId: $agendamento->profissional_id,
                novoInicio: $novoInicio,
                podeAtravessarIntervalo: $agendamento->servico->pode_atravessar_intervalo,
            ));
        } catch (ConflitoDeHorarioException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (AgendamentoInvalidoException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if ($agendamento->inicio != $novoInicio) {
            AgendamentoAlteradoPelaDona::dispatch($agendamento->id, MudancaDeAgendamento::Remarcado);
        }

        return response()->json(['message' => 'Horário remarcado']);
    }

    private function agendamentoDaDona(Request $request, int $id): AgendamentoModel
    {
        $estabelecimento = $this->estabelecimentoDoDono($request);
        $profissionaisIds = ProfissionalModel::where('estabelecimento_id', $estabelecimento->id)->pluck('id');

        return AgendamentoModel::whereIn('profissional_id', $profissionaisIds)->with('servico')->findOrFail($id);
    }
}
