<?php

namespace App\Models;

use App\Enums\StatusAproveitamentoProjeto;
use App\Enums\StatusEstagio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Aluno extends Model
{
    use HasFactory;

    public const INSTITUICAO = 'IFNMG - Campus Almenara';

    protected $fillable = [
        'usuario_id',
        'turma_id',
        'matricula',
        'cpf',
        'telefone',
        'curso_nome',
        'dados_perfil',
    ];

    protected $casts = ['dados_perfil' => 'array'];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class);
    }

    public function turma()
    {
        return $this->belongsTo(Turma::class);
    }

    public function estagios()
    {
        return $this->hasMany(Estagio::class);
    }

    public function curso()
    {
        return $this->hasOneThrough(Curso::class, Turma::class, 'id', 'id', 'turma_id', 'curso_id');
    }

    public function aproveitamentosProjetos(): HasManyThrough
    {
        return $this->hasManyThrough(AproveitamentoProjeto::class, Estagio::class);
    }

    public function aproveitamentosProjetosHomologados(): HasManyThrough
    {
        return $this->aproveitamentosProjetos()->where('aproveitamentos_projetos.status', StatusAproveitamentoProjeto::HOMOLOGADO);
    }

    public function horasProjetosHomologadas(): float
    {
        $horas = array_key_exists('horas_projetos_homologadas', $this->attributes)
            ? $this->attributes['horas_projetos_homologadas']
            : $this->aproveitamentosProjetosHomologados()->sum('aproveitamentos_projetos.horas_homologadas');

        return round((float) $horas, 2);
    }

    public function getCargaHorariaCumpridaAttribute(): float
    {
        $estagios = $this->relationLoaded('estagios') ? $this->estagios : $this->estagiosComSomas()->get();

        return (float) $estagios->reject(fn (Estagio $estagio) => $estagio->status === StatusEstagio::CANCELADO_DESVIO_FUNCAO)
            ->sum(fn (Estagio $estagio) => $estagio->horasCumpridas()) + $this->horasProjetosHomologadas();
    }

    public function scopeComHorasCurriculares(Builder $query): Builder
    {
        return $query->with(['estagios' => fn ($estagios) => $this->aplicarSomas($estagios->getQuery())])
            ->withSum('aproveitamentosProjetosHomologados as horas_projetos_homologadas', 'aproveitamentos_projetos.horas_homologadas');
    }

    private function estagiosComSomas(): Builder
    {
        return $this->aplicarSomas($this->estagios()->getQuery());
    }

    private function aplicarSomas(Builder $estagios): Builder
    {
        return $estagios
            ->withSum(['frequencias as horas_diario_creditadas' => fn (Builder $q) => $q->where('assinado_supervisor', true)], 'horas_diarias')
            ->withSum(['frequenciasCampo as horas_campo_creditadas' => fn (Builder $q) => $q->where('presente', true)], 'horas_cumpridas')
            ->withSum(['frequenciasMensais as horas_mensais_creditadas' => fn (Builder $q) => $q->where('status', 'APROVADO')], 'total_horas_mes');
    }

    public function diariosComCredito(): HasManyThrough
    {
        return $this->frequenciasComCredito(DiarioFrequencia::class)->where('diarios_frequencia.assinado_supervisor', true);
    }

    public function frequenciasCampoComCredito(): HasManyThrough
    {
        return $this->frequenciasComCredito(FrequenciaDiariaCampo::class)->where('frequencias_diarias_campo.presente', true);
    }

    public function folhasMensaisComCredito(): HasManyThrough
    {
        return $this->frequenciasComCredito(FrequenciaMensal::class)->where('frequencias_mensais.status', 'APROVADO');
    }

    private function frequenciasComCredito(string $modelo): HasManyThrough
    {
        return $this->hasManyThrough($modelo, Estagio::class)->where('estagios.status', '!=', StatusEstagio::CANCELADO_DESVIO_FUNCAO);
    }

    public function cargaHorariaExigida(): int
    {
        return (int) ($this->turma?->curso?->carga_horaria_estagio ?? $this->curso?->carga_horaria_estagio ?? 200);
    }

    public function cargaHorariaRestante(): float
    {
        return max(0, $this->cargaHorariaExigida() - $this->carga_horaria_cumprida);
    }
}
