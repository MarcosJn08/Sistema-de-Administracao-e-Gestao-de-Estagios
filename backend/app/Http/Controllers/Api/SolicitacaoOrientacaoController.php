<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Estagio;
use App\Models\ProfessorOrientador;
use App\Models\SolicitacaoOrientacao;
use App\Enums\StatusEstagio;
use App\Services\SolicitacaoOrientacaoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SolicitacaoOrientacaoController extends Controller
{
    public function orientadores(Request $request): JsonResponse
    {
        abort_unless($request->user()->temPerfil('ALUNO'), 403);
        $orientadores = ProfessorOrientador::with('usuario')->withCount('estagiosAtivos')->orderBy('id')->get()
            ->filter(fn ($orientador) => $orientador->contaAtiva() && $orientador->podeOrientarMais())
            ->map(fn ($orientador) => ['id' => $orientador->id, 'nome' => $orientador->usuario->nome, 'departamento' => $orientador->departamento_area])
            ->values();

        return $this->successResponse($orientadores);
    }

    public function atual(Request $request, Estagio $estagio): JsonResponse
    {
        abort_unless($request->user()->temPerfil('ALUNO') && $estagio->aluno?->usuario_id === $request->user()->id, 403);
        $solicitacao = SolicitacaoOrientacao::with('orientador.usuario')->where('estagio_id', $estagio->id)->latest('id')->first();
        if ($solicitacao?->status === 'ACEITA' && ! $estagio->professor_orientador_id) $solicitacao = null;

        return $this->successResponse($solicitacao ? $this->dados($solicitacao) : null);
    }

    public function solicitar(Request $request, Estagio $estagio, SolicitacaoOrientacaoService $service): JsonResponse
    {
        $dados = $request->validate(['professor_orientador_id' => 'required|integer|exists:professores_orientadores,id']);
        $solicitacao = $service->solicitar($request->user(), $estagio, (int) $dados['professor_orientador_id']);

        return $this->successResponse($this->dados($solicitacao->load('orientador.usuario')), 'Solicitação enviada ao professor.', 201);
    }

    public function pendentes(Request $request): JsonResponse
    {
        abort_unless($request->user()->temPerfil('PROFESSOR'), 403);
        $orientador = $request->user()->professor;
        $solicitacoes = $orientador ? SolicitacaoOrientacao::with(['estagio.aluno.usuario', 'estagio.empresa'])
            ->where('professor_orientador_id', $orientador->id)->where('status', 'PENDENTE')
            ->whereHas('estagio', fn ($query) => $query->where('status', StatusEstagio::RASCUNHO)->whereNull('professor_orientador_id'))
            ->latest('id')->get()
            ->map(fn ($item) => ['id' => $item->id, 'estagio_id' => $item->estagio_id,
                'aluno' => $item->estagio->aluno->usuario?->nome, 'empresa' => $item->estagio->empresa?->razao_social,
                'criado_em' => $item->created_at?->toIso8601String()])->values() : [];

        return $this->successResponse($solicitacoes);
    }

    public function responder(Request $request, SolicitacaoOrientacao $solicitacao, SolicitacaoOrientacaoService $service): JsonResponse
    {
        $dados = $request->validate(['decisao' => 'required|in:aceitar,recusar']);
        $registro = $service->responder($request->user(), $solicitacao, $dados['decisao'] === 'aceitar');

        return $this->successResponse($this->dados($registro->load('orientador.usuario')), 'Solicitação respondida.');
    }

    private function dados(SolicitacaoOrientacao $solicitacao): array
    {
        return ['id' => $solicitacao->id, 'estagio_id' => $solicitacao->estagio_id,
            'professor_orientador_id' => $solicitacao->professor_orientador_id,
            'professor' => $solicitacao->orientador?->usuario?->nome,
            'status' => $solicitacao->status, 'criado_em' => $solicitacao->created_at?->toIso8601String()];
    }
}
