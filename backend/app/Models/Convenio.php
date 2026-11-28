<?php

namespace App\Models;

use App\Enums\StatusConvenio;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Convenio extends Model
{
    use HasFactory;

    protected $fillable = ['empresa_id', 'numero_processo', 'data_inicio', 'data_vencimento', 'status', 'homologado_por', 'homologado_em'];

    protected $attributes = ['status' => 'PENDENTE_ANALISE'];

    protected $casts = [
        'data_inicio' => 'immutable_date',
        'data_vencimento' => 'immutable_date',
        'homologado_em' => 'immutable_datetime',
        'status' => StatusConvenio::class,
    ];

    public static function hoje(): CarbonImmutable
    {
        return CarbonImmutable::today('America/Sao_Paulo');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(EmpresaConcedente::class, 'empresa_id');
    }

    public function historico(): HasMany
    {
        return $this->hasMany(HistoricoConvenio::class)->latest('id');
    }

    public function estaVigente(): bool
    {
        $hoje = self::hoje()->toDateString();

        return $this->status === StatusConvenio::ATIVO
            && $this->data_inicio !== null && $this->data_inicio->toDateString() <= $hoje
            && $this->data_vencimento !== null && $this->data_vencimento->toDateString() >= $hoje;
    }

    public function statusEfetivo(): StatusConvenio
    {
        if ($this->status === StatusConvenio::ATIVO && ! $this->estaVigente()) {
            return StatusConvenio::EXPIRADO;
        }

        return $this->status;
    }

    public function scopeVigentes(Builder $query): Builder
    {
        $hoje = self::hoje()->toDateString();

        return $query->where('status', StatusConvenio::ATIVO)
            ->whereDate('data_inicio', '<=', $hoje)->whereDate('data_vencimento', '>=', $hoje);
    }

    public function scopeComStatus(Builder $query, StatusConvenio $status): Builder
    {
        if ($status === StatusConvenio::ATIVO) {
            return $query->vigentes();
        }
        if ($status !== StatusConvenio::EXPIRADO) {
            return $query->where('status', $status);
        }

        $hoje = self::hoje()->toDateString();

        return $query->where(fn (Builder $q) => $q->where('status', StatusConvenio::EXPIRADO)
            ->orWhere(fn (Builder $q) => $q->where('status', StatusConvenio::ATIVO)->where(fn (Builder $q) => $q
                ->whereNull('data_inicio')->orWhereNull('data_vencimento')
                ->orWhereDate('data_inicio', '>', $hoje)->orWhereDate('data_vencimento', '<', $hoje))));
    }
}
