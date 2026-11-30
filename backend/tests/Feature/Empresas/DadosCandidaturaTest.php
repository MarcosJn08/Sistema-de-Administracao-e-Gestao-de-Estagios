<?php

namespace Tests\Feature\Empresas;

use App\Models\AnexoCandidatura;
use App\Models\Candidatura;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;

#[Group('empresa')]
class DadosCandidaturaTest extends CasoEmpresa
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_preserva_perfil_da_inscricao_e_autoriza_download_so_para_aluno_e_empresa_titular(): void
    {
        $empresa = $this->empresa();
        $this->convenio($empresa);
        $curso = $this->curso();
        $vaga = $this->vaga($empresa, $curso);
        $aluno = $this->aluno($curso);
        $outroAluno = $this->aluno($curso);
        $this->autenticar($aluno->usuario);

        $dados = [
            'carta_apresentacao' => 'Carta original.', 'curriculo' => $this->pdf('cv.pdf', 'Currículo original'),
            'habilidades' => ['Java', 'Spring Boot'], 'resumo' => 'Resumo original.',
            'experiencia' => 'Projeto de extensão.', 'anexos' => [
                $this->pdf('certificado.pdf', 'Certificado original'),
                UploadedFile::fake()->image('comprovante.png'),
            ],
        ];
        $id = $this->post("/api/vagas/{$vaga->id}/candidatar", $dados)->assertCreated()
            ->assertJsonPath('data.habilidades', ['Java', 'Spring Boot'])
            ->assertJsonPath('data.resumo', $dados['resumo'])->assertJsonPath('data.experiencia', $dados['experiencia'])
            ->assertJsonPath('data.anexos.0.nome', 'certificado.pdf')->assertJsonPath('data.anexos.1.tipo', 'image/png')
            ->assertJsonMissingPath('data.anexos.0.path')->assertJsonMissingPath('data.curriculo_path')->json('data.id');
        $anexo = Candidatura::findOrFail($id)->anexos()->firstOrFail();
        Storage::disk('local')->assertExists($anexo->path);
        $this->assertStringStartsWith("curriculos/anexos/$id/", $anexo->path);
        $this->assertCount(3, Storage::disk('local')->allFiles('curriculos'));
        $urlAluno = "/api/aluno/candidaturas/$id";
        $urlEmpresa = "/api/empresa/candidatos/$id";
        $sufixo = "/anexos/{$anexo->id}/download";

        $this->getJson('/api/aluno/candidaturas')->assertOk()
            ->assertJsonPath('data.items.0.anexos.0.url', $urlAluno.$sufixo)
            ->assertJsonPath('data.items.0.curriculo.url', "$urlAluno/curriculo");
        $this->getJson("$urlAluno/curriculo")->assertOk()->assertDownload('curriculo.pdf');
        $alunoDownload = $this->getJson($urlAluno.$sufixo)->assertOk()->assertDownload('certificado.pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(self::pdfBytes('Certificado original'), $alunoDownload->streamedContent());
        $this->assertStringContainsString('no-store', $alunoDownload->headers->get('Cache-Control'));

        $this->autenticar($outroAluno->usuario);
        $this->getJson($urlAluno.$sufixo)->assertNotFound();
        $this->getJson("$urlAluno/curriculo")->assertNotFound();
        $this->getJson($urlEmpresa.$sufixo)->assertForbidden();

        $this->autenticar($this->empresaVigente()->user);
        $this->getJson($urlEmpresa.$sufixo)->assertNotFound();
        $this->autenticar($empresa->user);
        $this->getJson($urlEmpresa)->assertOk()->assertJsonPath('data.anexos.0.url', $urlEmpresa.$sufixo)
            ->assertJsonPath('data.habilidades.0', 'Java')->assertJsonPath('data.experiencia', 'Projeto de extensão.');
        $this->getJson($urlEmpresa.$sufixo)->assertOk()->assertDownload('certificado.pdf');
        $outraInscricao = $this->candidatura($vaga, $outroAluno);
        $this->getJson("/api/empresa/candidatos/{$outraInscricao->id}$sufixo")->assertNotFound();
        $this->getJson("/api/empresa/vagas/{$vaga->id}/candidatos")->assertOk()
            ->assertJsonMissingPath('data.items.0.habilidades')->assertJsonMissingPath('data.items.0.anexos');

        $this->patchJson("/api/empresa/candidaturas/$id/status", [
            'status' => 'aprovado', 'habilidades' => ['Outro valor'], 'experiencia' => 'Outro texto',
        ])->assertOk()->assertJsonPath('data.habilidades', $dados['habilidades'])
            ->assertJsonPath('data.experiencia', $dados['experiencia'])->assertJsonCount(2, 'data.anexos');
    }

    public static function dadosInvalidos(): iterable
    {
        yield 'resumo acima de mil caracteres' => ['resumo', str_repeat('á', 1001), 'resumo'];
        yield 'experiência acima de três mil' => ['experiencia', str_repeat('á', 3001), 'experiencia'];
        yield 'habilidades associativas' => ['habilidades', ['principal' => 'Java'], 'habilidades'];
        yield 'habilidade acima de 160 caracteres' => ['habilidades', [str_repeat('a', 161)], 'habilidades.0'];
        yield 'habilidades duplicadas' => ['habilidades', ['Java', 'java'], 'habilidades.0'];
        yield 'anexo não corresponde ao MIME' => ['anexos', 'extensão', 'anexos.0'];
        yield 'anexo vazio' => ['anexos', 'vazio', 'anexos.0'];
        yield 'anexo muito grande' => ['anexos', 'grande', 'anexos.0'];
        yield 'mais de cinco anexos' => ['anexos', 'quantidade', 'anexos'];
    }

    #[DataProvider('dadosInvalidos')]
    public function test_rejeita_perfil_ou_anexo_invalido_sem_gravacao_parcial(string $campo, mixed $valor, string $erro): void
    {
        $empresa = $this->empresa();
        $this->convenio($empresa);
        $curso = $this->curso();
        $vaga = $this->vaga($empresa, $curso);
        $this->autenticar($this->aluno($curso)->usuario);
        $valor = match ($valor) {
            'extensão' => [$this->pdf('anexo.png')],
            'vazio' => [$this->arquivoComConteudo('vazio.pdf', '')],
            'grande' => [UploadedFile::fake()->create('grande.pdf', 5121, 'application/pdf')],
            'quantidade' => array_map(fn ($i) => $this->pdf("$i.pdf"), range(1, 6)),
            default => $valor,
        };
        $this->post("/api/vagas/{$vaga->id}/candidatar", [
            'carta_apresentacao' => 'Carta de teste.', 'curriculo' => $this->pdf(), $campo => $valor,
        ])->assertUnprocessable()->assertJsonValidationErrors($erro);
        $this->assertDatabaseEmpty('candidaturas');
        $this->assertDatabaseEmpty('anexos_candidatura');
        $this->assertSame([], Storage::disk('local')->allFiles('curriculos'));
    }

    public function test_falha_no_segundo_anexo_reverte_candidatura_e_remove_todos_os_arquivos(): void
    {
        $empresa = $this->empresa();
        $this->convenio($empresa);
        $curso = $this->curso();
        $vaga = $this->vaga($empresa, $curso);
        $this->autenticar($this->aluno($curso)->usuario);
        $gravados = 0;
        AnexoCandidatura::creating(static function () use (&$gravados): void {
            if (++$gravados === 2) {
                throw new RuntimeException('Falha simulada no segundo anexo.');
            }
        });
        $this->post("/api/vagas/{$vaga->id}/candidatar", [
            'carta_apresentacao' => 'Carta de teste.', 'curriculo' => $this->pdf(),
            'anexos' => [$this->pdf('um.pdf'), $this->pdf('dois.pdf')],
        ])->assertServerError();
        $this->assertDatabaseEmpty('candidaturas');
        $this->assertDatabaseEmpty('anexos_candidatura');
        $this->assertSame([], Storage::disk('local')->allFiles('curriculos'));
    }

    public function test_curriculos_anteriores_em_subpastas_continuam_disponiveis(): void
    {
        $empresa = $this->empresaVigente();
        $curso = $this->curso();
        $candidatura = $this->candidatura($this->vaga($empresa, $curso), $this->aluno($curso));
        $path = 'curriculos/empresa-demo-existente/curriculo-demo.pdf';
        Storage::disk('local')->move($candidatura->curriculo_path, $path);
        $candidatura->update(['curriculo_path' => $path]);
        $this->autenticar($empresa->user);

        $this->getJson("/api/empresa/candidatos/{$candidatura->id}/curriculo")->assertOk()->assertDownload('curriculo.pdf');
    }
}
