<?php

namespace App\Services;

use App\Enums\StatusConvenio;
use App\Models\DocumentoEmpresa;
use App\Models\EmpresaConcedente;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmpresaService
{
    public function __construct(
        private readonly ArquivosEmpresaService $arquivos,
        private readonly ConvenioService $convenios,
    ) {}

    public function cadastrar(array $dados): EmpresaConcedente
    {
        return $this->arquivos->emTransacao(function (array &$paths) use ($dados): EmpresaConcedente {
            $fisica = $dados['tipo'] === 'fisica';
            $usuario = User::create([
                'nome' => $dados['nome_fantasia'] ?? $dados['razao_social'],
                'email' => $dados['email'],
                'password' => $dados['password'],
                'perfil' => 'EMPRESA',
                'status' => 'ativo',
                'cnpj' => $fisica ? null : $dados['cnpj_cpf'],
            ]);

            $empresa = $usuario->empresaConcedente()->create([
                ...$this->dadosCadastrais($dados),
                'cnpj' => $dados['cnpj_cpf'],
                'razao_social' => $dados['razao_social'],
                'tipo' => $dados['tipo'],
                'representante_legal' => $fisica ? $dados['razao_social'] : $dados['representante_legal'],
                'cpf_representante' => $fisica ? $dados['cnpj_cpf'] : $dados['cpf_representante'],
                'status_convenio' => StatusConvenio::PENDENTE_ANALISE,
            ]);
            if (isset($dados['supervisor_email'])) {
                $empresa->supervisores()->create([
                    'nome' => $dados['supervisor_nome'],
                    'cargo' => $dados['supervisor_cargo'],
                    'formacao' => $dados['supervisor_formacao'],
                    'telefone' => $dados['supervisor_telefone'],
                    'email' => $dados['supervisor_email'],
                ]);
            }

            $convenio = $empresa->convenio()->create();
            $ids = $this->salvarDocumentos($empresa, $dados, $paths);
            $this->convenios->registrar($convenio, $usuario->id, 'cadastro', dados: ['documentos' => $ids]);

            return $empresa->load(['convenio', 'user']);
        });
    }

    public function atualizar(User $usuario, array $dados): EmpresaConcedente
    {
        return DB::transaction(function () use ($usuario, $dados): EmpresaConcedente {
            $empresa = $usuario->empresaConcedente()->lockForUpdate()->firstOrFail();
            $empresa->update($this->dadosCadastrais($dados));

            return $empresa->load(['convenio', 'user']);
        }, attempts: 3);
    }

    public function reenviar(User $usuario, array $dados): EmpresaConcedente
    {
        return $this->arquivos->emTransacao(function (array &$paths) use ($usuario, $dados): EmpresaConcedente {
            $empresa = $usuario->empresaConcedente()->lockForUpdate()->firstOrFail();
            $convenio = $empresa->convenio()->lockForUpdate()->firstOrFail();

            if (! in_array($convenio->status, [StatusConvenio::AJUSTES_SOLICITADOS, StatusConvenio::REJEITADO], true)) {
                throw ValidationException::withMessages(['status' => 'Só é possível reenviar uma proposta devolvida ou rejeitada.']);
            }

            if (empty($dados['solicitacao_assinada']) && empty($dados['salubridade_assinada'])) {
                throw ValidationException::withMessages(['documentos' => 'Envie ao menos um dos documentos corrigidos.']);
            }

            $ids = $this->salvarDocumentos($empresa, $dados, $paths);
            $anterior = $convenio->status;
            $convenio->update(['status' => StatusConvenio::PENDENTE_ANALISE]);
            $empresa->update(['status_convenio' => $convenio->status]);
            $this->convenios->registrar($convenio, $usuario->id, 'reenvio', $anterior, dados: ['documentos' => $ids]);

            return $empresa->load(['convenio', 'user']);
        });
    }

    private function dadosCadastrais(array $dados): array
    {
        $campos = Arr::only($dados, ['nome_fantasia', 'ramo_atividade', 'representante_legal', 'cpf_representante', 'telefone', 'cidade', 'estado', 'cep', 'numero', 'bairro', 'fax', 'cargo_representante', 'numero_registro', 'conselho_fiscalizacao']);
        $documentais = Arr::only($dados, ['complemento', 'identidade_responsavel', 'habilitacao', 'cursos_ofertados', 'limite_estagiarios', 'periodo_oferta', 'remuneracao', 'alimentacao', 'hospedagem', 'transporte', 'inicio_pretendido', 'fim_pretendido']);
        if ($documentais) $campos['dados_documentais'] = $documentais;
        if (array_key_exists('endereco', $dados)) {
            $campos['endereco_completo'] = $dados['endereco'];
        }

        return $campos;
    }

    private function salvarDocumentos(EmpresaConcedente $empresa, array $dados, array &$paths): array
    {
        $ids = [];
        foreach (DocumentoEmpresa::TIPOS_CADASTRO as $tipo) {
            if (($dados[$tipo] ?? null) instanceof UploadedFile) {
                $ids[] = $this->arquivos->salvar($empresa, $tipo, $dados[$tipo], $paths)->id;
            }
        }

        return $ids;
    }
}
