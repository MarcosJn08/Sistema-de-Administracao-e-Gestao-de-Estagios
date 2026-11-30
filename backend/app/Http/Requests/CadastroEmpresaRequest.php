<?php

namespace App\Http\Requests;

use App\Rules\DocumentoFiscal;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CadastroEmpresaRequest extends DadosEmpresaRequest
{
    public function rules(): array
    {
        $pessoaFisica = $this->input('tipo') === 'fisica';

        return [
            ...$this->regrasDados(false, $pessoaFisica),
            'tipo' => ['required', Rule::in(['juridica', 'fisica'])],
            'razao_social' => ['required', 'string', 'min:3', 'max:120'],
            'cnpj_cpf' => ['bail', 'required', new DocumentoFiscal($pessoaFisica ? 11 : 14), function (string $attribute, string $value, Closure $fail) use ($pessoaFisica): void {
                $empresa = DB::table('empresas_concedentes')->whereRaw("UPPER(REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', '')) = ?", [$value])->exists();
                if ($empresa || (! $pessoaFisica && DB::table('usuarios')->where('cnpj', $value)->exists())) {
                    $fail('Não foi possível cadastrar com este documento. Se já tem cadastro, acesse sua conta ou procure o Núcleo de Estágio.');
                }
            }],
            'email' => ['required', 'email:rfc', 'max:254', Rule::unique('usuarios', 'email')],
            'password' => ['bail', 'required', 'string', 'max:1024', Password::min(8)->mixedCase()->numbers(), function (string $attribute, string $value, Closure $fail): void {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('A senha deve ter até 72 bytes e não pode conter caracteres nulos.');
                }
            }],
            'declaracao' => ['accepted'],
            'supervisor_nome' => ['required_with:supervisor_email', 'string', 'min:3', 'max:120'],
            'supervisor_cargo' => ['required_with:supervisor_email', 'string', 'min:2', 'max:100'],
            'supervisor_formacao' => ['required_with:supervisor_email', 'string', 'min:2', 'max:120'],
            'supervisor_telefone' => ['required_with:supervisor_email', 'regex:/^[0-9]{10,11}$/D'],
            'supervisor_email' => ['sometimes', 'required', 'email:rfc', 'max:254'],
            ...self::regrasDocumentos($pessoaFisica, true),
        ];
    }

    public static function regrasDocumentos(bool $pessoaFisica, bool $obrigatorio): array
    {
        $arquivo = ['file', 'max:5120', 'mimetypes:application/pdf,image/png,image/jpeg', 'extensions:pdf,png,jpg,jpeg'];
        $necessidade = $obrigatorio ? 'required' : 'sometimes';

        return [
            'contrato_social' => $pessoaFisica ? ['prohibited'] : ['sometimes', ...$arquivo],
            'certidao_receita' => $pessoaFisica ? ['prohibited'] : ['sometimes', ...$arquivo],
            'registro_profissional' => $pessoaFisica ? ['sometimes', ...$arquivo] : ['prohibited'],
            'comprovante_endereco' => ['sometimes', ...$arquivo],
            'solicitacao_assinada' => [$necessidade, 'file', 'max:5120', 'mimetypes:application/pdf', 'extensions:pdf'],
            'salubridade_assinada' => [$necessidade, 'file', 'max:5120', 'mimetypes:application/pdf', 'extensions:pdf'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'Não foi possível cadastrar com este e-mail. Se já tem conta, faça login ou recupere a senha.',
            'declaracao.accepted' => 'Confirme a autenticidade dos documentos enviados.',
            'mimetypes' => 'Envie :attribute em PDF, PNG ou JPG.',
            'extensions' => 'Use a extensão PDF, PNG ou JPG em :attribute.',
            'max.file' => 'O arquivo :attribute deve ter no máximo 5 MB.',
            'required' => 'Informe :attribute.',
        ];
    }

    public function attributes(): array
    {
        return [
            'contrato_social' => 'o contrato social',
            'certidao_receita' => 'a certidão da Receita',
            'registro_profissional' => 'o documento profissional',
            'comprovante_endereco' => 'o comprovante de endereço',
            'solicitacao_assinada' => 'a solicitação assinada',
            'salubridade_assinada' => 'o termo de salubridade assinado',
        ];
    }
}
