<?php

namespace App\Http\Requests;

use App\Enums\StatusCandidatura;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateStatusCandidaturaRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('candidatura'));

        return true;
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::enum(StatusCandidatura::class)->except(StatusCandidatura::RETIRADA)]];
    }
}
