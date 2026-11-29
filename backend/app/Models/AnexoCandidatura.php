<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnexoCandidatura extends Model
{
    public const EXTENSOES_POR_MIME = [
        'application/pdf' => ['pdf'],
        'image/png' => ['png'],
        'image/jpeg' => ['jpg', 'jpeg'],
    ];

    protected $table = 'anexos_candidatura';

    protected $fillable = ['nome', 'path', 'mime', 'tamanho'];

    protected $hidden = ['path'];
}
