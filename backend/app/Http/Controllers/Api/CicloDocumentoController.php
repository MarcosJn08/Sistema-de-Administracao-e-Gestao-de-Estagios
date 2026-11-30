<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusDocumento;
use App\Enums\TipoDocumento;
use App\Http\Controllers\DocumentoController;
use App\Models\Documento;
use App\Models\Estagio;
use App\Services\CicloDocumento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CicloDocumentoController
{
    public function __construct(
        private readonly DocumentoController $estagios,
        private readonly FichaMatriculaController $fichas,
        private readonly CicloDocumento $ciclo,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate(['estagio_id' => 'nullable|integer', 'tipo' => 'required|string']);
        if (! isset($dados['estagio_id'])) {
            abort_unless($dados['tipo'] === TipoDocumento::FICHA_MATRICULA->value, 422, 'Informe o estágio do documento.');

            return $this->fichas->submeterDireto($request);
        }

        return $this->estagios->store($request, Estagio::findOrFail($dados['estagio_id']));
    }

    public function review(Request $request, Documento $documento): JsonResponse
    {
        return $documento->estagio_id
            ? $this->estagios->review($request, $documento->estagio()->firstOrFail(), $documento)
            : $this->fichas->review($request, $documento);
    }

    public function correcao(Request $request, Documento $documento): JsonResponse
    {
        $this->autorizarCorrecao($request, $documento);

        return response()->json(['data' => [
            'id' => $documento->id,
            'nome' => $this->ciclo->categoria($documento),
            'motivo' => $documento->observacoes,
            'prazo_reenvio' => $documento->prazo_reenvio?->format('Y-m-d'),
            'gerar_controle' => $documento->tipo === TipoDocumento::CONTROLE_FREQUENCIA && $documento->etapa === 'aluno',
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function reenvio(Request $request, Documento $documento): JsonResponse
    {
        $this->autorizarCorrecao($request, $documento);

        return $documento->estagio_id
            ? $this->estagios->reenviar($request, $documento->estagio()->firstOrFail(), $documento)
            : $this->fichas->submeterDireto($request, $documento);
    }

    private function autorizarCorrecao(Request $request, Documento $documento): void
    {
        $dono = $this->ciclo->destinatario($documento, $documento->status === StatusDocumento::NECESSITA_AJUSTES);
        abort_unless($dono === $request->user()->id, 404);
        abort_if($documento->estagio_id && $request->user()->cannot('view', $documento->estagio), 404);

        $versoes = $documento->estagio_id
            ? $documento->estagio->documentos()
            : Documento::whereNull('estagio_id')->where('aluno_id', $documento->aluno_id);
        abort_unless($documento->status === StatusDocumento::NECESSITA_AJUSTES
            && $versoes->where('tipo', $documento->tipo)->latest('id')->value('id') === $documento->id, 422);
    }
}
