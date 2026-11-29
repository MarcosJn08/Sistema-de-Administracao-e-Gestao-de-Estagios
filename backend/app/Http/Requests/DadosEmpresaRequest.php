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
            'numero' => [...$opcional, 'required', 'string', 'max:30'],
            'bairro' => [...$opcional, 'required', 'string', 'max:100'],
            'complemento' => ['nullable', 'string', 'max:120'],
            'fax' => ['nullable', 'string', 'max:30'],
            'identidade_responsavel' => [...$opcional, 'required', 'string', 'max:40'],
            'cargo_representante' => $pessoaFisica ? ['prohibited'] : [...$opcional, 'required', 'string', 'max:100'],
            'habilitacao' => $pessoaFisica ? [...$opcional, 'required', 'string', 'max:120'] : ['prohibited'],
            'conselho_fiscalizacao' => $pessoaFisica ? [...$opcional, 'required', 'string', 'max:100'] : ['prohibited'],
            'numero_registro' => $pessoaFisica ? [...$opcional, 'required', 'string', 'max:100'] : ['prohibited'],
            'cursos_ofertados' => $pessoaFisica ? [...$opcional, 'required', 'array', 'min:1'] : ['prohibited'],
            'cursos_ofertados.*' => $pessoaFisica ? ['string', Rule::in(['Técnico em Informática', 'Tecnologia em Análise e Desenvolvimento de Sistemas', 'Técnico em Agropecuária', 'Bacharelado em Agronomia', 'Técnico em Zootecnia', 'Tecnologia em Processos Gerenciais', 'Técnico em Enfermagem', 'Técnico em Administração'])] : ['prohibited'],
            'limite_estagiarios' => $pessoaFisica ? [...$opcional, 'required', 'integer', 'between:1,10'] : ['prohibited'],
            'periodo_oferta' => $pessoaFisica ? [...$opcional, 'required', 'string', 'max:120'] : ['prohibited'],
            'remuneracao' => [...$opcional, 'required', 'boolean'], 'alimentacao' => [...$opcional, 'required', 'boolean'],
            'hospedagem' => [...$opcional, 'required', 'boolean'], 'transporte' => [...$opcional, 'required', 'boolean'],
            'inicio_pretendido' => [...$opcional, 'required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'fim_pretendido' => [...$opcional, 'required', 'date_format:Y-m-d', 'after:inicio_pretendido', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->filled('inicio_pretendido') && \Carbon\CarbonImmutable::hasFormat($value, 'Y-m-d') && \Carbon\CarbonImmutable::parse($value)->greaterThan(\Carbon\CarbonImmutable::parse($this->input('inicio_pretendido'))->addYears(5))) $fail('O término não pode ultrapassar 5 anos após o início.');
            }],
            'user_id' => ['prohibited'],
            'role' => ['prohibited'],
            'status_convenio' => ['prohibited'],
        ];
    }
}
