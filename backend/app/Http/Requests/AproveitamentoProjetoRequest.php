<?php

namespace App\Http\Requests;

use App\Enums\TipoProjeto;
use App\Models\AproveitamentoProjeto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AproveitamentoProjetoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', [AproveitamentoProjeto::class, $this->route('estagio')]);
    }

    public function rules(): array
    {
        $arquivoPdf = ['required', 'file', 'mimes:pdf', 'max:10240'];

        return [
            'titulo' => ['required', 'string', 'max:255'],
            'tipo' => ['required', Rule::enum(TipoProjeto::class)],
            'horas_solicitadas' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.AproveitamentoProjeto::LIMITE_HORAS],
            'certificado' => $arquivoPdf,
            'declaracao_horas' => $arquivoPdf,
        ];
    }
}
