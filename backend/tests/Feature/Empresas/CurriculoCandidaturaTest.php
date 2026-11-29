<?php

namespace Tests\Feature\Empresas;

use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;

#[Group('empresa')]
class CurriculoCandidaturaTest extends CasoEmpresa
{
    public function test_vaga_opcional_aceita_candidatura_sem_curriculo_e_mantem_outros_anexos(): void
    {
        Storage::fake('local');
        $empresa = $this->empresa();
        $this->convenio($empresa);
        $curso = $this->curso();

        $this->autenticar($empresa->user);
        $vaga = $this->postJson('/api/empresa/vagas', $this->dadosVaga($curso))
            ->assertCreated()->assertJsonPath('data.curriculo_obrigatorio', false)->json('data.id');
        $this->patchJson("/api/empresa/vagas/$vaga/status", ['status' => 'ativa'])->assertOk();
        $this->getJson("/api/vagas/$vaga")->assertOk()->assertJsonPath('data.curriculo_obrigatorio', false);

        $this->autenticar($this->aluno($curso)->usuario);
        $this->getJson('/api/aluno/ficha-matricula')->assertOk()->assertJsonPath('data.checklist.completo', false);
        $id = $this->post("/api/vagas/$vaga/candidatar", [
            'carta_apresentacao' => 'Carta de apresentação.',
            'anexos' => [$this->pdf('certificado.pdf')],
        ])->assertCreated()->assertJsonPath('data.curriculo', null)
            ->assertJsonPath('data.anexos.0.nome', 'certificado.pdf')->json('data.id');
        $this->assertDatabaseHas('candidaturas', ['id' => $id, 'curriculo_path' => null]);
        $this->assertCount(1, Storage::disk('local')->allFiles('curriculos'));
        $this->getJson('/api/aluno/candidaturas')->assertOk()
            ->assertJsonPath('data.items.0.curriculo', null)->assertJsonCount(1, 'data.items.0.anexos');
        $this->getJson("/api/aluno/candidaturas/$id/curriculo")->assertNotFound();

        $this->autenticar($empresa->user);
        $detalhe = $this->getJson("/api/empresa/candidatos/$id")->assertOk()
            ->assertJsonPath('data.curriculo', null)->assertJsonCount(1, 'data.anexos');
        $this->getJson($detalhe->json('data.anexos.0.url'))->assertOk()->assertDownload('certificado.pdf');
        $this->getJson("/api/empresa/candidatos/$id/curriculo")->assertNotFound();
    }

    public function test_vaga_exige_curriculo_apenas_quando_marcado_na_criacao(): void
    {
        Storage::fake('local');
        $empresa = $this->empresa();
        $this->convenio($empresa);
        $curso = $this->curso();
        $this->autenticar($empresa->user);

        $dados = $this->dadosVaga($curso);
        $this->postJson('/api/empresa/vagas', [...$dados, 'curriculo_obrigatorio' => 'sim'])
            ->assertUnprocessable()->assertJsonValidationErrors('curriculo_obrigatorio');
        $vaga = $this->postJson('/api/empresa/vagas', [...$dados, 'curriculo_obrigatorio' => true])
            ->assertCreated()->assertJsonPath('data.curriculo_obrigatorio', true)->json('data.id');
        $this->putJson("/api/empresa/vagas/$vaga", ['curriculo_obrigatorio' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('curriculo_obrigatorio');
        $this->putJson("/api/empresa/vagas/$vaga", ['titulo' => 'Vaga atualizada'])
            ->assertOk()->assertJsonPath('data.curriculo_obrigatorio', true);
        $this->patchJson("/api/empresa/vagas/$vaga/status", ['status' => 'ativa'])->assertOk();
        $this->getJson("/api/vagas/$vaga")->assertOk()->assertJsonPath('data.curriculo_obrigatorio', true);

        $this->autenticar($this->aluno($curso)->usuario);
        $url = "/api/vagas/$vaga/candidatar";
        $dados = ['carta_apresentacao' => 'Carta de apresentação.'];
        $this->post($url, [...$dados, 'curriculo_obrigatorio' => false, 'anexos' => [$this->pdf('certificado.pdf')]])
            ->assertUnprocessable()->assertJsonValidationErrors('curriculo');
        $this->assertDatabaseEmpty('candidaturas');
        $this->assertSame([], Storage::disk('local')->allFiles('curriculos'));
        $curriculo = $this->post($url, [...$dados, 'curriculo' => $this->pdf('curriculo.pdf')])
            ->assertCreated()->json('data.curriculo.url');
        $this->getJson($curriculo)->assertOk()->assertDownload('curriculo.pdf');
    }
}
