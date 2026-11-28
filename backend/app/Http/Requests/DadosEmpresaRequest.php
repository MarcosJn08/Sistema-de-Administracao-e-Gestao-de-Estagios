<?php

namespace App\Http\Requests;

use App\Rules\DocumentoFiscal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

abstract class DadosEmpresaRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $normalizados = [];
        foreach (['cnpj_cpf', 'cpf_representante', 'cep', 'telefone', 'estado', 'email'] as $campo) {
            $valor = $this->input($campo);
            if (is_string($valor)) {
                $normalizados[$campo] = match ($campo) {
                    'email' => Str::lower(trim($valor)),
                    'estado' => Str::upper(trim($valor)),
                    default => Str::upper(str_replace(['.', '/', '-', '(', ')', ' '], '', $valor)),
                };
            }
        }
        $this->merge($normalizados);
    }

    protected function regrasDados(bool $parcial, bool $pessoaFisica): array
    {
        $opcional = $parcial ? ['sometimes'] : [];

        return [
            'nome_fantasia' => ['nullable', 'string', 'max:120'],
            'ramo_atividade' => [...$opcional, 'required', 'string', 'min:2', 'max:120'],
            'representante_legal' => $pessoaFisica ? ['prohibited'] : [...$opcional, 'required', 'string', 'min:3', 'max:120'],
            'cpf_representante' => $pessoaFisica ? ['prohibited'] : [...$opcional, 'required', new DocumentoFiscal(11)],
            'telefone' => [...$opcional, 'required', 'regex:/^[0-9]{10,11}$/D'],
            'endereco' => [...$opcional, 'required', 'string', 'min:5', 'max:255'],
            'cidade' => [...$opcional, 'required', 'string', 'min:2', 'max:100'],
            'estado' => [...$opcional, 'required', Rule::in(explode(' ', 'AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO'))],
            'cep' => [...$opcional, 'required', 'regex:/^[0-9]{8}$/D'],
            'user_id' => ['prohibited'],
            'role' => ['prohibited'],
            'status_convenio' => ['prohibited'],
        ];
    }
}
