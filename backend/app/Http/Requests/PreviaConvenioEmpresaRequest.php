<?php

namespace App\Http\Requests;

use App\Rules\DocumentoFiscal;
use Illuminate\Validation\Rule;

class PreviaConvenioEmpresaRequest extends DadosEmpresaRequest
{
    public function rules(): array
    {
        $fisica = $this->input('tipo') === 'fisica';

        return [
            ...$this->regrasDados(false, $fisica),
            'tipo' => ['required', Rule::in(['juridica', 'fisica'])],
            'razao_social' => ['required', 'string', 'min:3', 'max:120'],
            'cnpj_cpf' => ['required', new DocumentoFiscal($fisica ? 11 : 14)],
            'email' => ['required', 'email:rfc', 'max:254'],
            'password' => ['prohibited'],
            'inicio_pretendido' => ['required', 'date_format:Y-m-d'],
            'fim_pretendido' => ['required', 'date_format:Y-m-d', 'after:inicio_pretendido'],
            'supervisor_nome' => ['required', 'string', 'min:3', 'max:120'],
            'supervisor_cargo' => ['required', 'string', 'min:2', 'max:100'],
            'supervisor_email' => ['required', 'email:rfc', 'max:254'],
        ];
    }
}
