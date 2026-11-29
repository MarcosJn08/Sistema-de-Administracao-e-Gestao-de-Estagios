<?php

namespace App\Http\Requests;

use App\Models\AnexoCandidatura;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class CandidaturaRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'carta_apresentacao' => ['required', 'string', 'max:2000'],
            'curriculo' => ['bail', 'nullable', 'file', function (string $campo, UploadedFile $curriculo, Closure $falhar): void {
                if (! $curriculo->getSize()) {
                    $falhar('O currículo não pode estar vazio.');
                }
            }, 'mimes:pdf', 'extensions:pdf', 'max:5120'],
            'resumo' => ['nullable', 'string', 'max:1000'],
            'experiencia' => ['nullable', 'string', 'max:3000'],
            'habilidades' => ['sometimes', 'array', 'list', 'max:30'],
            'habilidades.*' => ['required', 'string', 'max:160', 'distinct:ignore_case'],
            'anexos' => ['sometimes', 'array', 'list', 'max:5'],
            'anexos.*' => ['bail', 'required', 'file', 'max:5120', function (string $campo, UploadedFile $anexo, Closure $falhar): void {
                if (! $anexo->getSize()) {
                    $falhar('O anexo não pode estar vazio.');

                    return;
                }
                $extensoes = AnexoCandidatura::EXTENSOES_POR_MIME[$anexo->getMimeType()] ?? [];
                if (! in_array(strtolower($anexo->getClientOriginalExtension()), $extensoes, true)) {
                    $falhar('Use arquivos PDF, PNG ou JPG com extensão correspondente ao conteúdo.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return [
            'carta_apresentacao.required' => 'Informe sua carta de apresentação.',
            'carta_apresentacao.max' => 'A carta de apresentação deve ter até 2.000 caracteres.',
            'curriculo.mimes' => 'O currículo deve ser um PDF.',
            'curriculo.extensions' => 'Use um arquivo com extensão .pdf.',
            'curriculo.max' => 'O currículo deve ter no máximo 5 MB.',
            'anexos.max' => 'Envie até 5 anexos além do currículo.',
            'anexos.*.max' => 'Cada anexo deve ter até 5 MB.',
        ];
    }
}
