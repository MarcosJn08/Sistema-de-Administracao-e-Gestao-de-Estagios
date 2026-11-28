<?php

namespace App\Services;

use App\Enums\StatusConvenio;
use App\Models\Convenio;
use App\Models\EmpresaConcedente;
use App\Models\HistoricoConvenio;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConvenioService
{
    public function sincronizarCadastroLegado(EmpresaConcedente $empresa): void
    {
        $status = $empresa->status_convenio;
        $empresa->convenio()->updateOrCreate([], [
            'status' => $status === StatusConvenio::ATIVO ? StatusConvenio::PENDENTE_ANALISE : $status,
        ]);
    }

    public function consulta(User $usuario): Builder
    {
        return Convenio::query()->when($usuario->role === 'empresa', fn (Builder $q) => $q
            ->whereHas('empresa', fn (Builder $q) => $q->where('user_id', $usuario->id)));
    }

    public function filtrar(Builder $query, array $filtros): Builder
    {
        if (isset($filtros['status'])) {
            $query->comStatus(StatusConvenio::from($filtros['status']));
        }
        if (isset($filtros['busca'])) {
            $busca = Str::lower($filtros['busca']);
            $termo = $this->termoLike($busca);
            $fiscal = $this->termoLike(str_replace(['.', '/', '-', ' '], '', $busca));
            $query->where(fn (Builder $q) => $q
                ->whereRaw("LOWER(numero_processo) LIKE ? ESCAPE '!'", [$termo])
                ->orWhereHas('empresa', fn (Builder $empresa) => $empresa
                    ->whereRaw("LOWER(razao_social) LIKE ? ESCAPE '!'", [$termo])
                    ->orWhereRaw("LOWER(representante_legal) LIKE ? ESCAPE '!'", [$termo])
                    ->orWhereRaw("LOWER(REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', '')) LIKE ? ESCAPE '!'", [$fiscal])));
        }

        return $query;
    }

    public function atualizar(Convenio $convenio, User $autor, array $dados): Convenio
    {
        return DB::transaction(function () use ($convenio, $autor, $dados): Convenio {
            [, $registro] = $this->bloquear($convenio);
            $antes = $registro->numero_processo;
            $registro->update(['numero_processo' => $dados['numero_processo']]);

            if ($registro->wasChanged('numero_processo')) {
                $this->registrar($registro, $autor->id, 'edicao', $registro->statusEfetivo(), dados: [
                    'numero_processo_anterior' => $antes,
                    'numero_processo' => $registro->numero_processo,
                ]);
            }

            return $registro;
        }, attempts: 3);
    }

    /** @return array{EmpresaConcedente, Convenio} */
    public function bloquear(Convenio $convenio): array
    {
        $empresa = $convenio->empresa()->lockForUpdate()->firstOrFail();

        return [$empresa, $empresa->convenio()->lockForUpdate()->firstOrFail()];
    }

    public function registrar(
        Convenio $convenio,
        int $autor,
        string $acao,
        ?StatusConvenio $anterior = null,
        ?array $itens = null,
        ?string $parecer = null,
        ?array $dados = null,
        ?int $documentoId = null,
    ): HistoricoConvenio {
        return $convenio->historico()->create([
            'usuario_id' => $autor,
            'documento_id' => $documentoId,
            'acao' => $acao,
            'status_anterior' => $anterior?->value,
            'status_novo' => $convenio->statusEfetivo()->value,
            'itens_pendencia' => $itens,
            'parecer' => $parecer,
            'dados' => $dados,
        ]);
    }

    private function termoLike(string $termo): string
    {
        return '%'.strtr($termo, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }
}
