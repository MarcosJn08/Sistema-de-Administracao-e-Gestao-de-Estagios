<?php

namespace App\Models;

use App\Enums\StatusCandidatura;
use App\Enums\StatusCurso;
use App\Enums\StatusVaga;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vaga extends Model
{
    use HasFactory;

    public const MODALIDADES = ['presencial', 'remoto', 'hibrido'];

    public const TIPOS_ESTAGIO = ['obrigatorio', 'nao_obrigatorio'];

    protected $fillable = [
        'empresa_id', 'curso_id', 'titulo', 'area', 'modalidade', 'tipo_estagio', 'localizacao',
        'bolsa', 'carga_horaria_semanal', 'horario', 'quantidade', 'descricao', 'requisitos', 'beneficios', 'curriculo_obrigatorio',
        'supervisor_empresa_id', 'data_inicio_prevista', 'data_termino_prevista', 'carga_horaria_diaria', 'meta_horas_tce', 'modalidade_estagio',
        'atividades_principais', 'numero_apolice', 'nome_seguradora',
        'status', 'data_publicacao',
    ];

    protected $attributes = ['status' => 'rascunho', 'curriculo_obrigatorio' => false];

    protected $casts = [
        'status' => StatusVaga::class,
        'bolsa' => 'decimal:2',
        'requisitos' => 'array',
        'beneficios' => 'array',
        'curriculo_obrigatorio' => 'boolean',
        'data_publicacao' => 'immutable_datetime',
        'data_inicio_prevista' => 'date:Y-m-d',
        'data_termino_prevista' => 'date:Y-m-d',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(EmpresaConcedente::class, 'empresa_id');
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class);
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(SupervisorEmpresa::class, 'supervisor_empresa_id');
    }

    public function candidaturas(): HasMany
    {
        return $this->hasMany(Candidatura::class);
    }

    public function candidaturasAprovadas(): HasMany
    {
        return $this->candidaturas()->where('status', StatusCandidatura::APROVADO);
    }

    public function scopePublicadas(Builder $query): Builder
    {
        return $query->where('status', StatusVaga::ATIVA)
            ->where('quantidade', '>', Candidatura::query()->selectRaw('count(*)')
                ->whereColumn('vaga_id', 'vagas.id')->where('status', StatusCandidatura::APROVADO))
            ->whereHas('empresa.convenio', fn (Builder $q) => $q->vigentes())
            ->whereHas('curso', fn (Builder $q) => $q->where('status', StatusCurso::ATIVO));
    }

    public function estaPublicada(): bool
    {
        return $this->status === StatusVaga::ATIVA
            && $this->curso->status === StatusCurso::ATIVO
            && ($this->empresa->convenio?->estaVigente() ?? false)
            && $this->lugaresDisponiveis() > 0;
    }

    public function lugaresDisponiveis(): int
    {
        return max(0, $this->quantidade - ($this->aprovados_count ?? $this->candidaturasAprovadas()->count()));
    }

    public function scopeComMetricas(Builder $query): Builder
    {
        return $query->withCount([
            'candidaturas',
            'candidaturas as em_analise_count' => fn ($q) => $q->where('status', StatusCandidatura::EM_ANALISE),
            'candidaturas as aprovados_count' => fn ($q) => $q->where('status', StatusCandidatura::APROVADO),
            'candidaturas as reprovados_count' => fn ($q) => $q->where('status', StatusCandidatura::REPROVADO),
        ]);
    }
}
