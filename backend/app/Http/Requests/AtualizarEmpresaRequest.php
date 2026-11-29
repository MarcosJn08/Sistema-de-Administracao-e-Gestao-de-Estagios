<?php

namespace App\Http\Requests;

class AtualizarEmpresaRequest extends DadosEmpresaRequest
{
    public function rules(): array
    {
        $empresa = $this->user()->empresaConcedente;
        abort_if($empresa === null, 404);

        return [
            ...$this->regrasDados(true, $empresa->tipo === 'fisica'),
            'tipo' => ['prohibited'],
            'cnpj_cpf' => ['prohibited'],
            'razao_social' => ['prohibited'],
            'email' => ['prohibited'],
            'password' => ['prohibited'],
        ];
    }
}
