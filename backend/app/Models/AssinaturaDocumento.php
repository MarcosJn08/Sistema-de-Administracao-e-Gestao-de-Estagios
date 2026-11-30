<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssinaturaDocumento extends Model
{
    protected $table = 'assinaturas_documento';

    protected $fillable = [
        'documento_id',
        'user_id',
        'tipo_parte',
        'hash_sha256',
        'ip_address',
        'user_agent',
        'assinado_em',
        'docusign_recipient_id',
        'docusign_status',
    ];

    protected $casts = [
        'assinado_em' => 'datetime',
    ];

    public function documento(): BelongsTo
    {
        return $this->belongsTo(Documento::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
