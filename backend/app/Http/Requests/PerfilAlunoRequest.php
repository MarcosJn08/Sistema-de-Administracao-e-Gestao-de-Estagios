<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class PerfilAlunoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'telefone' => ['bail', 'nullable', 'string', 'max:25', 'regex:/^\+?[0-9 ().-]+$/D', function (string $campo, string $valor, Closure $falhar): void {
                if (! preg_match('/^\d{10,15}$/D', preg_replace('/\D/', '', $valor))) {
                    $falhar('Informe um telefone válido, com DDD.');
                }
            }],
            'foto' => ['bail', 'nullable', 'string', 'max:700000', function (string $campo, string $valor, Closure $falhar): void {
                $partes = explode(',', $valor, 2);
                $formatos = [
                    'data:image/png;base64' => IMAGETYPE_PNG,
                    'data:image/jpeg;base64' => IMAGETYPE_JPEG,
                    'data:image/webp;base64' => IMAGETYPE_WEBP,
                ];
                $tipo = $formatos[$partes[0]] ?? null;
                $bytes = isset($partes[1]) ? base64_decode($partes[1], true) : false;
                if ($tipo === null || ! $bytes || strlen($bytes) > 500 * 1024
                    || base64_encode($bytes) !== $partes[1] || (@getimagesizefromstring($bytes)[2] ?? null) !== $tipo) {
                    $falhar('Envie uma foto PNG, JPG ou WebP válida de até 500 KB.');
                }
            }],
            'endereco' => ['nullable', 'string', 'max:300'],
            'cep' => ['nullable', 'string', 'regex:/^\d{5}-?\d{3}$/D'],
            'resumo' => ['nullable', 'string', 'max:1000'],
            'habilidades' => ['sometimes', 'array', 'list', 'max:30'],
            'habilidades.*' => ['required', 'string', 'max:160', 'distinct:ignore_case'],
            'experiencia' => ['nullable', 'string', 'max:3000'],
        ];
    }

    public function messages(): array
    {
        return [
            'telefone.regex' => 'Informe um telefone válido, com DDD.',
            'foto.max' => 'A foto deve ter até 500 KB.',
            'cep.regex' => 'Informe um CEP válido com 8 dígitos.',
        ];
    }
}
