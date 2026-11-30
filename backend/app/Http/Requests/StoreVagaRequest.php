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
            'carga_horaria_semanal' => ['required', 'numeric', 'between:1,40', 'decimal:0,2'],
            'horario' => ['nullable', 'string', 'max:120'],
            'data_inicio_prevista' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'data_termino_prevista' => ['required_with:data_inicio_prevista', 'date_format:Y-m-d', 'after_or_equal:data_inicio_prevista'],
            'carga_horaria_diaria' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:8', 'decimal:0,2', function (string $attribute, mixed $value, \Closure $fail): void {
                $semanal = $this->input('carga_horaria_semanal') ?? $this->route('vaga')?->carga_horaria_semanal;
                if (is_numeric($value) && is_numeric($semanal) && (float) $value > (float) $semanal) {
                    $fail('A carga diária não pode exceder a carga semanal.');
                }
            }],
            'meta_horas_tce' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:999999.99', 'decimal:0,2'],
            'modalidade_estagio' => ['sometimes', 'required', Rule::in(['ORIENTADO', 'SUPERVISIONADO_CAMPO'])],
            'supervisor' => ['sometimes', 'required', 'array'],
            'supervisor_empresa_id' => ['sometimes', 'required', 'integer', 'exists:supervisores_empresa,id'],
            'supervisor.nome' => ['required_with:supervisor', 'string', 'max:120'],
            'supervisor.cargo' => ['required_with:supervisor', 'string', 'max:100'],
            'supervisor.formacao' => ['required_with:supervisor', 'string', 'max:120'],
            'supervisor.telefone' => ['required_with:supervisor', 'string', 'max:30'],
            'supervisor.email' => ['required_with:supervisor', 'email', 'max:255'],
            'quantidade' => ['required', 'integer', 'between:1,1000'],
            'curriculo_obrigatorio' => ['sometimes', 'boolean'],
            'descricao' => ['required', 'string', 'max:5000'],
            'atividades_principais' => ['required', 'string', 'max:2000'],
            'numero_apolice' => ['required', 'string', 'max:255'],
            'nome_seguradora' => ['required', 'string', 'max:255'],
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
