<?php

namespace App\Services;

use App\Enums\StatusEstagio;
use App\Models\Estagio;
use App\Models\FrequenciaMensal;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class FrequenciaMensalService
{
    public function listarPorEstagio(Estagio $estagio): array
    {
        $frequencias = $estagio->frequenciasMensais()
            ->with(['validadoPor.usuario'])
            ->orderByDesc('ano_competencia')
            ->orderByDesc('mes_competencia')
            ->get();

        return [
            'estagio_id' => $estagio->id,
            'horas_cumpridas_total' => $estagio->horasCumpridas(),
            'frequencias' => $frequencias->map(fn ($f) => [
                'id' => $f->id,
                'mes_competencia' => $f->mes_competencia,
                'ano_competencia' => $f->ano_competencia,
                'competencia_formatada' => sprintf('%02d/%d', $f->mes_competencia, $f->ano_competencia),
                'total_horas_mes' => (float) $f->total_horas_mes,
                'arquivo_path' => $f->arquivo_path,
                'status' => $f->status,
                'validado_por' => $f->validadoPor?->usuario?->nome ?? $f->validadoPor?->usuario?->name,
                'validado_em' => $f->validado_em?->toIso8601String(),
                'created_at' => $f->created_at?->toIso8601String(),
            ]),
        ];
    }

    public function enviarFolhaMensal(Estagio $estagio, array $dados, UploadedFile $arquivo): FrequenciaMensal
    {
        $caminho = null;
        try {
            return DB::transaction(function () use ($estagio, $dados, $arquivo, &$caminho): FrequenciaMensal {
                $registro = $this->bloquearEstagioAtivo($estagio->id);

                return $this->salvarFolhaMensal($registro, $dados, $arquivo, $caminho);
            });
        } catch (Throwable $erro) {
            if ($caminho) {
                Storage::disk('local')->delete($caminho);
            }

            throw $erro;
        }
    }

    private function salvarFolhaMensal(Estagio $estagio, array $dados, UploadedFile $arquivo, ?string &$caminho): FrequenciaMensal
    {
        $mes = (int) $dados['mes_competencia'];
        $ano = (int) $dados['ano_competencia'];

        $inicioEstagio = $estagio->data_inicio;
        $terminoEstagio = $estagio->data_termino;

        $primeiroDiaMes = Carbon::create($ano, $mes, 1)->startOfMonth();
        $ultimoDiaMes = Carbon::create($ano, $mes, 1)->endOfMonth();

        if ($ultimoDiaMes->lt($inicioEstagio) || $primeiroDiaMes->gt($terminoEstagio)) {
            throw ValidationException::withMessages([
                'mes_competencia' => ['O mês/ano informado está fora do período de vigência do estágio.'],
            ]);
        }

        $seisMesesAtras = now()->subMonths(6)->startOfMonth();
        if ($primeiroDiaMes->lt($seisMesesAtras)) {
            throw ValidationException::withMessages([
                'mes_competencia' => ['Conforme a RN10, a periodicidade máxima para envio e validação é de até 6 meses retroativos.'],
            ]);
        }

        $jaExiste = $estagio->frequenciasMensais()
            ->where('mes_competencia', $mes)
            ->where('ano_competencia', $ano)
            ->lockForUpdate()
            ->first();

        if ($jaExiste && $jaExiste->status === 'APROVADO') {
            throw ValidationException::withMessages([
                'mes_competencia' => ['A folha de frequência desta competência já foi validada e aprovada.'],
            ]);
        }

        $caminhoArquivo = $arquivo->store("estagios/{$estagio->id}/frequencias_mensais", 'local');
        if ($caminhoArquivo === false) {
            throw new RuntimeException('Não foi possível armazenar a folha de frequência.');
        }
        $caminho = $caminhoArquivo;

        if ($jaExiste) {
            $jaExiste->update([
                'total_horas_mes' => $dados['total_horas_mes'],
                'arquivo_path' => $caminhoArquivo,
                'status' => 'PENDENTE',
                'validado_por' => null,
                'validado_em' => null,
            ]);

            return $jaExiste;
        }

        return FrequenciaMensal::create([
            'estagio_id' => $estagio->id,
            'mes_competencia' => $mes,
            'ano_competencia' => $ano,
            'total_horas_mes' => $dados['total_horas_mes'],
            'arquivo_path' => $caminhoArquivo,
            'status' => 'PENDENTE',
        ]);
    }

    public function aprovarFolha(FrequenciaMensal $frequenciaMensal, User $user): FrequenciaMensal
    {
        return DB::transaction(function () use ($frequenciaMensal, $user): FrequenciaMensal {
            $estagio = $this->bloquearEstagioAtivo($frequenciaMensal->estagio_id);
            $folha = $estagio->frequenciasMensais()->lockForUpdate()->findOrFail($frequenciaMensal->id);
            if ($folha->status === 'APROVADO') {
                throw ValidationException::withMessages([
                    'frequencia' => ['Esta folha de frequência já foi aprovada anteriormente.'],
                ]);
            }
            $inicio = Carbon::create($folha->ano_competencia, $folha->mes_competencia, 1)->startOfMonth()->toDateString();
            $fim = Carbon::create($folha->ano_competencia, $folha->mes_competencia, 1)->endOfMonth()->toDateString();
            if ($estagio->frequencias()->where('assinado_supervisor', true)->whereBetween('data', [$inicio, $fim])->exists()) {
                throw ValidationException::withMessages(['frequencia' => 'Este mês já tem presenças diárias confirmadas. As horas não podem ser contadas novamente pela folha mensal.']);
            }

            $orientadorId = $user->professor?->id;
            if ($orientadorId === null && $user->role === 'diretor') {
                $orientadorId = $estagio->professor_orientador_id ?? 1;
            }

            $folha->update([
                'status' => 'APROVADO',
                'validado_por' => $orientadorId,
                'validado_em' => now(),
            ]);

            return $folha->load(['validadoPor.usuario', 'estagio']);
        });
    }

    private function bloquearEstagioAtivo(int $estagioId): Estagio
    {
        $estagio = Estagio::query()->lockForUpdate()->findOrFail($estagioId);
        if ($estagio->status !== StatusEstagio::EM_ANDAMENTO) {
            throw ValidationException::withMessages([
                'estagio' => ['Apenas estágios em andamento permitem enviar ou aprovar folhas de frequência.'],
            ]);
        }

        return $estagio;
    }
}
