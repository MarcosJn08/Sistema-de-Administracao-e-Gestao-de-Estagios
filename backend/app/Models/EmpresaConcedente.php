<?php

namespace App\Models;

use App\Enums\StatusConvenio;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EmpresaConcedente extends Model
{
    use HasFactory;

    protected $table = 'empresas_concedentes';

    protected $fillable = ['cnpj', 'razao_social', 'endereco_completo', 'representante_legal', 'status_convenio',
        'user_id', 'tipo', 'nome_fantasia', 'ramo_atividade', 'cpf_representante', 'telefone', 'cidade', 'estado', 'cep',
        'uf', 'fax', 'email', 'cargo_representante', 'numero', 'bairro', 'numero_registro', 'conselho_fiscalizacao', 'dados_documentais'];

    protected $hidden = ['cpf_representante'];

    protected $casts = [
        'status_convenio' => StatusConvenio::class,
        'dados_documentais' => 'array',
    ];

    public function supervisores(): HasMany
    {
        return $this->hasMany(SupervisorEmpresa::class);
    }

    public function estagios(): HasMany
    {
        return $this->hasMany(Estagio::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function convenio(): HasOne
    {
        return $this->hasOne(Convenio::class, 'empresa_id');
    }

    public function vagas(): HasMany
    {
        return $this->hasMany(Vaga::class, 'empresa_id');
    }

    public function documentosCadastro(): HasMany
    {
        return $this->hasMany(DocumentoEmpresa::class, 'empresa_id')->latest('id');
    }

    public function convenioAtivo(): bool
    {
        if ($this->convenio?->homologado_em !== null || $this->user_id !== null) {
            return $this->convenio?->estaVigente() ?? false;
        }

        // Mantém o comportamento dos estágios legados até a homologação no novo fluxo.
        return $this->status_convenio === StatusConvenio::ATIVO;
    }
}
