<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;

class UpdateVagaRequest extends StoreVagaRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('update', $this->route('vaga'))->allowed();
    }

    public function rules(): array
    {
        $rules = array_map(
            fn (array $rules) => in_array('sometimes', $rules, true) ? $rules : ['sometimes', ...$rules],
            parent::rules(),
        );
        $rules['curriculo_obrigatorio'] = ['missing'];
        foreach (['nome', 'cargo', 'formacao', 'telefone', 'email'] as $campo) {
            $rules['supervisor.'.$campo] = parent::rules()['supervisor.'.$campo];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['curriculo_obrigatorio.missing' => 'A exigência de currículo é definida na criação da vaga.'];
    }
}
