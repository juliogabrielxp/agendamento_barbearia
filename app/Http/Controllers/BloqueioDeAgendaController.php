<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\CriarBloqueioDeAgendaInput;
use App\Application\UseCases\CriarBloqueioDeAgendaUseCase;
use App\Domain\Agendamento;
use App\Domain\Exceptions\BloqueioInvalidoException;
use App\Infrastructure\Persistence\Eloquent\AgendamentoModel;
use App\Infrastructure\Persistence\Eloquent\BloqueioDeAgendaModel;
use App\Infrastructure\Persistence\Eloquent\ProfissionalModel;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/** Folgas, férias e outros períodos em que a agenda fica fechada (painel da dona) */
final class BloqueioDeAgendaController extends Controller
{
    /** Bloqueios que ainda não terminaram, ou os que encostam no dia de "data" */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['data' => 'nullable|date_format:Y-m-d']);

        $estabelecimento = $this->estabelecimentoDoDono($request);
        $consulta = BloqueioDeAgendaModel::where('estabelecimento_id', $estabelecimento->id)
            ->with('profissional')
            ->orderBy('inicio');

        if ($request->filled('data')) {
            $dia = Carbon::createFromFormat('!Y-m-d', $request->query('data'));
            $consulta->where('inicio', '<', $dia->copy()->addDay()->format('Y-m-d H:i:s'))
                ->where('fim', '>', $dia->format('Y-m-d H:i:s'));
        } else {
            $consulta->where('fim', '>', now()->format('Y-m-d H:i:s'));
        }

        return response()->json($consulta->get()->map($this->paraJson(...))->values());
    }

    public function store(Request $request, CriarBloqueioDeAgendaUseCase $useCase): JsonResponse
    {
        $dados = $request->validate([
            'profissional_id' => 'nullable|integer',
            'inicio' => 'required|date_format:Y-m-d H:i',
            'fim' => 'required|date_format:Y-m-d H:i',
            'motivo' => 'nullable|string|max:120',
        ]);

        $estabelecimento = $this->estabelecimentoDoDono($request);

        $profissionalId = $dados['profissional_id'] ?? null;
        if ($profissionalId !== null) {
            $doEstabelecimento = ProfissionalModel::where('estabelecimento_id', $estabelecimento->id)
                ->whereKey($profissionalId)
                ->exists();

            if (! $doEstabelecimento) {
                return response()->json(['message' => BloqueioInvalidoException::profissionalInexistente()->getMessage()], 422);
            }
        }

        try {
            $resultado = $useCase->executar(new CriarBloqueioDeAgendaInput(
                estabelecimentoId: $estabelecimento->id,
                profissionalId: $profissionalId,
                inicio: new DateTimeImmutable($dados['inicio']),
                fim: new DateTimeImmutable($dados['fim']),
                motivo: trim($dados['motivo'] ?? '') ?: null,
            ));
        } catch (BloqueioInvalidoException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $bloqueio = BloqueioDeAgendaModel::with('profissional')->findOrFail($resultado->bloqueio->id());

        $idsAfetados = array_map(fn (Agendamento $agendamento) => $agendamento->id(), $resultado->agendamentosAfetados);
        $afetados = AgendamentoModel::whereIn('id', $idsAfetados)
            ->with(['cliente', 'servico', 'profissional'])
            ->orderBy('inicio')
            ->get()
            ->map(fn (AgendamentoModel $agendamento) => [
                'id' => $agendamento->id,
                'inicio' => $agendamento->inicio->format('Y-m-d H:i'),
                'status' => $agendamento->status,
                'cliente_nome' => $agendamento->cliente?->nome,
                'servico_nome' => $agendamento->servico?->nome,
                'profissional_nome' => $agendamento->profissional?->nome,
            ]);

        return response()->json([
            'bloqueio' => $this->paraJson($bloqueio),
            'agendamentos_afetados' => $afetados->values(),
        ], 201);
    }

    public function destroy(Request $request, int $id): Response
    {
        $estabelecimento = $this->estabelecimentoDoDono($request);

        BloqueioDeAgendaModel::where('estabelecimento_id', $estabelecimento->id)->findOrFail($id)->delete();

        return response()->noContent();
    }

    private function paraJson(BloqueioDeAgendaModel $bloqueio): array
    {
        return [
            'id' => $bloqueio->id,
            'profissional_id' => $bloqueio->profissional_id,
            'profissional_nome' => $bloqueio->profissional?->nome,
            'inicio' => $bloqueio->inicio->format('Y-m-d H:i'),
            'fim' => $bloqueio->fim->format('Y-m-d H:i'),
            'motivo' => $bloqueio->motivo,
        ];
    }
}
