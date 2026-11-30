<?php

namespace App\Http\Requests;

use App\Enums\StatusAproveitamentoProjeto;
use App\Models\AproveitamentoProjeto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AnalisarAproveitamentoProjetoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('analisar', AproveitamentoProjeto::class);
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(StatusAproveitamentoProjeto::class)->only([
                StatusAproveitamentoProjeto::HOMOLOGADO, StatusAproveitamentoProjeto::INDEFERIDO,
            ])],
            'parecer' => ['required', 'string', 'max:2000'],
            'horas_homologadas' => [
                'required_if:status,HOMOLOGADO', 'prohibited_if:status,INDEFERIDO', 'numeric', 'decimal:0,2', 'gt:0',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'parecer.required' => 'Informe o parecer com a justificativa da análise.',
            'horas_homologadas.required_if' => 'Informe quantas horas deseja homologar.',
        ];
    }
}
