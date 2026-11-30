<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssinarDocumentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            // Podem ser passados dados adicionais de confirmação ou termos caso desejado, ou deixar vazio para assinar com os dados do usuário autenticado.
            'termo_aceite' => 'nullable|boolean',
        ];
    }
}
