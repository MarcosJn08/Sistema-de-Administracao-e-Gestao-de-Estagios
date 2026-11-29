<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DevolucaoConvenioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('convenio'));
    }

    public function rules(): array
    {
        return [
            'itens_pendencia' => ['sometimes', 'array', 'list', 'min:1', 'max:12'],
            'itens_pendencia.*' => ['required', 'string', 'max:160', 'distinct:ignore_case'],
            'parecer' => ['required', 'string', 'max:2000'],
        ];
    }
}
