<?php

namespace App\Http\Requests;

use App\Enums\StatusCurso;
use App\Models\Vaga;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVagaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Vaga::class);
    }

    public function rules(): array
    {
        return [
            'curso_id' => ['required', 'integer', Rule::exists('cursos', 'id')->where('status', StatusCurso::ATIVO->value)],
            'titulo' => ['required', 'string', 'min:3', 'max:160'],
            'area' => ['required', 'string', 'max:100'],
            'modalidade' => ['required', Rule::in(Vaga::MODALIDADES)],
            'tipo_estagio' => ['required', Rule::in(Vaga::TIPOS_ESTAGIO)],
            'localizacao' => ['required', 'string', 'max:120'],
            'bolsa' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'carga_horaria_semanal' => ['required', 'integer', 'between:1,40'],
            'horario' => ['nullable', 'string', 'max:120'],
            'quantidade' => ['required', 'integer', 'between:1,1000'],
            'curriculo_obrigatorio' => ['sometimes', 'boolean'],
            'descricao' => ['required', 'string', 'max:5000'],
            'requisitos' => ['required', 'array', 'list', 'min:1', 'max:30'],
            'requisitos.*' => ['required', 'string', 'max:160', 'distinct:ignore_case'],
            'beneficios' => ['sometimes', 'array', 'list', 'max:30'],
            'beneficios.*' => ['required', 'string', 'max:160', 'distinct:ignore_case'],
            'empresa_id' => ['prohibited'],
            'status' => ['prohibited'],
            'data_publicacao' => ['prohibited'],
        ];
    }
}
