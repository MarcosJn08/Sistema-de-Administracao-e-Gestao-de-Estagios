<?php

namespace App\Http\Controllers;

use App\Enums\StatusEstagio;
use App\Models\DiarioFrequencia;
use App\Models\Estagio;
use App\Services\ContratoEstagioService;
use App\Services\ControleFrequenciaPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class FrequenciaController extends Controller
{
    public function index(Request $request, Estagio $estagio): JsonResponse
    {
        Gate::authorize('view', $estagio);
        $data = $request->validate(['per_page' => 'sometimes|integer|min:1|max:100']);

        return $this->successResponse(['frequencias' => $estagio->frequencias()->orderByDesc('data')->paginate($data['per_page'] ?? 20),
            'horas_cumpridas' => $estagio->horasCumpridas(), 'horas_registradas' => $estagio->horasRegistradas()]);
    }

    public function controle(Request $request, Estagio $estagio, ControleFrequenciaPdf $pdf)
    {
        Gate::authorize('view', $estagio);
        return response($pdf->gerar($estagio), 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request, Estagio $estagio): JsonResponse
    {
        return $this->save($request, $estagio, null);
    }

    public function update(Request $request, Estagio $estagio, DiarioFrequencia $frequencia): JsonResponse
    {
        abort_unless($frequencia->estagio_id === $estagio->id, 404);

        return $this->save($request, $estagio, $frequencia);
    }

    private function save(Request $request, Estagio $estagio, ?DiarioFrequencia $frequencia): JsonResponse
    {
        $empresa = $request->user()->temPerfil('EMPRESA');
        Gate::authorize($empresa ? 'sign' : 'submit', $estagio);
        $data = $request->validate([
            'data' => 'required|date_format:Y-m-d',
            'hora_entrada' => 'required|date_format:H:i',
            'hora_saida' => 'required|date_format:H:i|after:hora_entrada',
            'segunda_entrada' => 'nullable|required_with:segunda_saida|date_format:H:i|after_or_equal:hora_saida',
            'segunda_saida' => 'nullable|required_with:segunda_entrada|date_format:H:i|after:segunda_entrada',
            'horas_diarias' => 'prohibited',
            'assinado_supervisor' => 'prohibited',
        ], [
            'hora_saida.after' => 'O horário de saída deve ser posterior ao horário de entrada.',
            'segunda_entrada.after_or_equal' => 'A segunda entrada deve ser no mesmo horário da primeira saída ou depois.',
            'segunda_saida.after' => 'A segunda saída deve ser posterior à segunda entrada.',
        ]);
        return DB::transaction(function () use ($request, $empresa, $estagio, $frequencia, $data) {
            $estagio = Estagio::whereKey($estagio->id)->lockForUpdate()->firstOrFail();
            $registro = $frequencia ? DiarioFrequencia::whereKey($frequencia->id)->lockForUpdate()->firstOrFail() : new DiarioFrequencia;
            if ($estagio->status !== StatusEstagio::EM_ANDAMENTO || ($registro->assinado_supervisor && $registro->exists)) {
                throw ValidationException::withMessages(['frequencia' => 'Só estágios ativos aceitam novos lançamentos de presença.']);
            }
            if ($data['data'] < $estagio->data_inicio->format('Y-m-d') || $data['data'] > $estagio->data_termino->format('Y-m-d')) {
                throw ValidationException::withMessages(['data' => 'A data deve estar dentro do período do estágio.']);
            }
            if ($empresa && $estagio->frequenciasMensais()->where('status', 'APROVADO')
                ->where('ano_competencia', (int) substr($data['data'], 0, 4))
                ->where('mes_competencia', (int) substr($data['data'], 5, 2))->exists()) {
                throw ValidationException::withMessages(['data' => 'Este mês já possui uma folha mensal aprovada. Evite contar as mesmas horas duas vezes.']);
            }
            $minutes = function (string $hora): int {
                [$h, $m] = explode(':', $hora);

                return (int) $h * 60 + (int) $m;
            };
            $totalMinutos = $minutes($data['hora_saida']) - $minutes($data['hora_entrada']);
            if (! empty($data['segunda_entrada'])) {
                $totalMinutos += $minutes($data['segunda_saida']) - $minutes($data['segunda_entrada']);
            }
            $horas = round($totalMinutos / 60, 2);
            if ($horas <= 0 || $horas > (float) $estagio->carga_horaria_diaria) {
                throw ValidationException::withMessages(['hora_saida' => 'A duração excede a carga horária diária do estágio.']);
            }
            if ($estagio->frequencias()->whereDate('data', $data['data'])->when($registro->exists, fn ($q) => $q->where('id', '!=', $registro->id))->exists()) {
                throw ValidationException::withMessages(['data' => 'Já existe frequência neste dia.']);
            }
            app(ContratoEstagioService::class)->validarFrequencia($estagio, $data['data'], $horas, $registro->id);
            $registro->fill($data + ['estagio_id' => $estagio->id, 'horas_diarias' => $horas]);
            if ($empresa) $registro->forceFill(['assinado_supervisor' => true, 'assinado_por' => $request->user()->id, 'assinado_em' => now()]);
            $registro->save();

            return $this->successResponse($registro, 'Frequência registrada.', $frequencia ? 200 : 201);
        });
    }

    public function sign(Request $request, Estagio $estagio, DiarioFrequencia $frequencia): JsonResponse
    {
        Gate::authorize('sign', $estagio);
        abort_unless($frequencia->estagio_id === $estagio->id, 404);

        return DB::transaction(function () use ($request, $estagio, $frequencia) {
            $estagio = Estagio::whereKey($estagio->id)->lockForUpdate()->firstOrFail();
            $frequencia = DiarioFrequencia::whereKey($frequencia->id)->lockForUpdate()->firstOrFail();
            if ($estagio->status !== StatusEstagio::EM_ANDAMENTO || $frequencia->assinado_supervisor) {
                throw ValidationException::withMessages(['frequencia' => 'Frequência já assinada ou estágio não está ativo.']);
            }
            app(ContratoEstagioService::class)->validarFrequencia($estagio, $frequencia->data->toDateString(), (float) $frequencia->horas_diarias, $frequencia->id);
            $frequencia->forceFill(['assinado_supervisor' => true, 'assinado_por' => $request->user()->id, 'assinado_em' => now()])->save();

            return $this->successResponse($frequencia);
        });
    }
}
