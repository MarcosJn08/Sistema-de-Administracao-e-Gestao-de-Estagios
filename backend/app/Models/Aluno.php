<?php

namespace App\Models;

use App\Enums\StatusEstagio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Aluno extends Model
{
    use HasFactory;

    public const INSTITUICAO = 'IFNMG - Campus Almenara';

    private const SOMAS_HORAS_CURRICULARES = [
        'horas_diario_creditadas' => ['diariosComCredito', 'horas_diarias'],
        'horas_campo_creditadas' => ['frequenciasCampoComCredito', 'horas_cumpridas'],
        'horas_mensais_creditadas' => ['folhasMensaisComCredito', 'total_horas_mes'],
    ];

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

    public function getCargaHorariaCumpridaAttribute(): float
    {
        $horas = 0;
        foreach (self::SOMAS_HORAS_CURRICULARES as $alias => [$relacao, $coluna]) {
            $horas += (float) (array_key_exists($alias, $this->attributes)
                ? $this->attributes[$alias]
                : $this->{$relacao}()->sum($coluna));
        }

        return $horas;
    }

    public function scopeComHorasCurriculares(Builder $query): Builder
    {
        foreach (self::SOMAS_HORAS_CURRICULARES as $alias => [$relacao, $coluna]) {
            $query->withSum("$relacao as $alias", $coluna);
        }

        return $query;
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
