<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Docs\Aluno\PerfilAlunoDocs;
use App\Http\Requests\PerfilAlunoRequest;
use App\Http\Resources\FormacaoAlunoResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PerfilAlunoController extends Controller
{
    use PerfilAlunoDocs;

    public function show(Request $request): JsonResponse
    {
        return $this->resposta($request->user());
    }

    public function update(PerfilAlunoRequest $request): JsonResponse
    {
        $usuario = $request->user();
        $perfil = $usuario->perfilAluno()->updateOrCreate([], $request->validated());

        return $this->resposta($usuario->setRelation('perfilAluno', $perfil));
    }

    private function resposta(User $usuario): JsonResponse
    {
        $usuario->loadMissing(['aluno.turma.curso', 'perfilAluno']);

        return $this->successResponse([
            'nome' => $usuario->nome,
            'formacao' => FormacaoAlunoResource::dados($usuario, $usuario->aluno),
            'perfil' => $usuario->perfilAluno?->only(['telefone', 'foto', 'endereco', 'cep', 'resumo', 'habilidades', 'experiencia']),
        ])->header('Cache-Control', 'private, no-store');
    }
}
