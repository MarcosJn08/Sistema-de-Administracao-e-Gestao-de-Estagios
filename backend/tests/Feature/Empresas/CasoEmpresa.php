<?php

namespace Tests\Feature\Empresas;

use App\Enums\StatusCandidatura;
use App\Enums\StatusConvenio;
use App\Enums\StatusCurso;
use App\Enums\StatusVaga;
use App\Models\Aluno;
use App\Models\Candidatura;
use App\Models\Convenio;
use App\Models\Curso;
use App\Models\DocumentoEmpresa;
use App\Models\EmpresaConcedente;
use App\Models\User;
use App\Models\Vaga;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

abstract class CasoEmpresa extends TestCase
{
    use RefreshDatabase;

    private array $arquivosTemporarios = [];

    protected function empresa(array $atributos = []): EmpresaConcedente
    {
        $usuario = User::factory()->empresa()->create();

        return $usuario->empresaConcedente()->create([
            'cnpj' => $usuario->cnpj,
            'razao_social' => 'Concedente Integração',
            'endereco_completo' => 'Rua de Testes, 12',
            'representante_legal' => 'Representante Teste',
            ...$atributos,
        ]);
    }

    protected function empresaVigente(): EmpresaConcedente
    {
        $empresa = $this->empresa();
        $this->convenio($empresa);

        return $empresa;
    }

    protected function convenio(EmpresaConcedente $empresa, string $situacao = 'vigente'): ?Convenio
    {
        if ($situacao === 'ausente') {
            return null;
        }

        $hoje = Convenio::hoje();
        $dados = match ($situacao) {
            'vigente' => [
                'status' => StatusConvenio::ATIVO, 'data_inicio' => $hoje->subYear(),
                'data_vencimento' => $hoje->addYear(), 'homologado_em' => $hoje->subYear(),
            ],
            'vencido' => [
                'status' => StatusConvenio::ATIVO, 'data_inicio' => $hoje->subYears(5),
                'data_vencimento' => $hoje->subDay(), 'homologado_em' => $hoje->subYears(5),
            ],
            'futuro' => [
                'status' => StatusConvenio::ATIVO, 'data_inicio' => $hoje->addDay(),
                'data_vencimento' => $hoje->addYear(), 'homologado_em' => now(),
            ],
            'sem datas' => ['status' => StatusConvenio::ATIVO],
            'ajustes' => ['status' => StatusConvenio::AJUSTES_SOLICITADOS],
            'rejeitado' => ['status' => StatusConvenio::REJEITADO],
            'pendente' => ['status' => StatusConvenio::PENDENTE_ANALISE],
        };
        $empresa->update(['status_convenio' => $dados['status']]);

        return $empresa->convenio()->create($dados);
    }

    protected function curso(string $nome = 'Sistemas de Informação', StatusCurso $status = StatusCurso::ATIVO): Curso
    {
        return Curso::create(['nome' => $nome, 'status' => $status, 'carga_horaria_estagio' => 400]);
    }

    protected function aluno(Curso $curso, string $nome = 'Aluno Teste'): Aluno
    {
        $usuario = User::factory()->create(['name' => $nome]);
        $turma = $curso->turmas()->firstOrCreate(['nome' => 'Turma 1', 'ano' => 2026, 'semestre' => 1], ['turno' => 'noturno']);

        $aluno = $usuario->aluno()->create([
            'turma_id' => $turma->id, 'matricula' => $usuario->matricula, 'cpf' => fake()->unique()->numerify('###########'),
        ]);
        $aluno->forceFill(['dados_perfil' => array_fill_keys(array_merge(...array_values(\App\Services\PerfilAlunoService::CAMPOS)), 'Teste')])->save();
        $aluno->hasMany(\App\Models\Documento::class)->create(['tipo' => 'FICHA_MATRICULA', 'status' => 'DEFERIDO']);
        return $aluno;
    }

    protected function dadosVaga(Curso $curso): array
    {
        return [
            'curso_id' => $curso->id, 'titulo' => 'Desenvolvimento Web', 'area' => 'Tecnologia',
            'modalidade' => 'hibrido', 'tipo_estagio' => 'nao_obrigatorio', 'localizacao' => 'Almenara - MG',
            'bolsa' => '987.50', 'carga_horaria_semanal' => 20, 'horario' => '14h às 18h', 'quantidade' => 2,
            'descricao' => 'Apoio ao desenvolvimento web.', 'atividades_principais' => 'Desenvolver sistemas web.',
            'numero_apolice' => 'AP-123', 'nome_seguradora' => 'Seguradora Teste',
            'requisitos' => ['PHP', 'SQL'], 'beneficios' => ['Seguro de vida'],
        ];
    }

    protected function vaga(EmpresaConcedente $empresa, Curso $curso, StatusVaga $status = StatusVaga::ATIVA, array $dados = []): Vaga
    {
        $vaga = $empresa->vagas()->create([...$this->dadosVaga($curso), ...$dados]);
        $vaga->forceFill([
            'status' => $status,
            'data_publicacao' => in_array($status, [StatusVaga::ATIVA, StatusVaga::PAUSADA], true) ? now()->subDay() : null,
        ])->save();

        return $vaga;
    }

    protected function candidatura(Vaga $vaga, Aluno $aluno, StatusCandidatura $status = StatusCandidatura::EM_ANALISE): Candidatura
    {
        $path = "curriculos/{$vaga->id}-{$aluno->id}.pdf";
        Storage::disk('local')->put($path, self::pdfBytes('Currículo de teste'));

        return $vaga->candidaturas()->create([
            'aluno_id' => $aluno->id, 'status' => $status, 'carta_apresentacao' => 'Carta de teste',
            'curriculo_path' => $path, 'data_candidatura' => now(),
        ]);
    }

    protected function documento(EmpresaConcedente $empresa): DocumentoEmpresa
    {
        $path = "documentos_empresa/{$empresa->id}/contrato.pdf";
        $bytes = self::pdfBytes('Contrato de teste');
        Storage::disk('local')->put($path, $bytes);

        return $empresa->documentosCadastro()->create([
            'tipo' => 'contrato_social', 'path' => $path, 'mime' => 'application/pdf',
            'tamanho' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
        ]);
    }

    protected function autenticar(User $usuario): string
    {
        Auth::forgetGuards();
        $token = $usuario->createToken('teste-empresa');
        $this->withToken($token->plainTextToken);

        return (string) $token->accessToken->getKey();
    }

    protected static function pdfBytes(string $texto = 'Documento de teste'): string
    {
        return "%PDF-1.4\n% ".$texto."\n%%EOF\n";
    }

    protected function pdf(string $nome = 'prova.pdf', string $texto = 'Documento de teste'): UploadedFile
    {
        return $this->arquivoComConteudo($nome, self::pdfBytes($texto));
    }

    protected function arquivoComConteudo(string $nome, string $conteudo): UploadedFile
    {
        $arquivo = UploadedFile::fake()->createWithContent($nome, $conteudo);
        $this->arquivosTemporarios[] = $arquivo;

        // Ao contrário do fake com MIME declarado, força a detecção pelo conteúdo do arquivo.
        return new UploadedFile($arquivo->getPathname(), $nome, 'application/octet-stream', UPLOAD_ERR_OK, true);
    }

    protected function tearDown(): void
    {
        $this->arquivosTemporarios = [];
        parent::tearDown();
    }
}
