<?php

namespace App\Models;

use App\Enums\StatusCandidatura;
use App\Enums\StatusEstagio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Candidatura extends Model
{
    use HasFactory;

    protected $fillable = [
        'vaga_id', 'aluno_id', 'status', 'carta_apresentacao', 'curriculo_path', 'data_candidatura',
        'habilidades', 'resumo', 'experiencia',
    ];

    protected $hidden = ['curriculo_path'];

    protected $casts = [
        'status' => StatusCandidatura::class, 'data_candidatura' => 'immutable_datetime', 'habilidades' => 'array',
    ];

    public function scopeComAprovacaoVigente(Builder $query, int $alunoId): Builder
    {
        return $query->where('aluno_id', $alunoId)->where('status', StatusCandidatura::APROVADO)
            ->whereDoesntHave('estagio', fn ($estagio) => $estagio->whereIn('status', [
                StatusEstagio::CONCLUIDO, StatusEstagio::ENCERRADO, StatusEstagio::CANCELADO_DESVIO_FUNCAO,
            ]));
    }

    public function vaga(): BelongsTo
    {
        return $this->belongsTo(Vaga::class);
    }

    public function aluno(): BelongsTo
    {
        return $this->belongsTo(Aluno::class);
    }

    public function estagio()
    {
        return $this->hasOne(Estagio::class);
    }

    public function anexos(): HasMany
    {
        return $this->hasMany(AnexoCandidatura::class)->orderBy('id');
    }
}
