<?php

namespace Database\Seeders;

use App\Enums\StatusDocumento;
use App\Enums\TipoDocumento;
use App\Models\Aluno;
use App\Models\Documento;
use App\Models\Estagio;
use App\Models\User;
use Dompdf\Dompdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class DocumentoSeeder extends Seeder
{
    public function run(): void
    {
        $estagios = Estagio::with(['aluno.usuario', 'empresa', 'supervisor.usuario', 'orientador.usuario'])->get();

        if ($estagios->isEmpty()) {
            $this->command?->warn('Nenhum estágio encontrado. Execute EstagioSeeder antes.');
            return;
        }

        // Garante que o diretório documentos existe no storage local
        if (! Storage::disk('local')->exists('documentos')) {
            Storage::disk('local')->makeDirectory('documentos');
        }

        foreach ($estagios as $indice => $estagio) {
            $aluno = $estagio->aluno;
            $usuarioAluno = $aluno?->usuario;
            $nomeAluno = $usuarioAluno?->nome ?? "Aluno {$aluno?->id}";
            $empresaNome = $estagio->empresa?->razao_social ?? 'Empresa Concedente';
            $orientadorNome = $estagio->orientador?->usuario?->nome ?? 'Professor Orientador';

            // 1. Termo de Compromisso de Estágio (TCE)
            $pdfTce = $this->gerarPdf(
                'TERMO DE COMPROMISSO DE ESTÁGIO (TCE)',
                "Pelo presente instrumento, o INSTITUTO FEDERAL DO NORTE DE MINAS GERAIS (IFNMG), a empresa concedente <strong>{$empresaNome}</strong> e o(a) estudante <strong>{$nomeAluno}</strong> celebram o presente Termo de Compromisso de Estágio, nos termos da Lei nº 11.788/2008.",
                [
                    ['rotulo' => 'Estudante', 'ancora' => '/sigaluno/'],
                    ['rotulo' => 'Empresa Concedente', 'ancora' => '/sigempresa/'],
                    ['rotulo' => 'Direção / IFNMG', 'ancora' => '/sigifnmg/'],
                ]
            );

            $pathTce = "documentos/seeder_tce_estagio_{$estagio->id}.pdf";
            Storage::disk('local')->put($pathTce, $pdfTce);

            $docTce = Documento::updateOrCreate(
                [
                    'estagio_id' => $estagio->id,
                    'tipo' => TipoDocumento::TCE,
                ],
                [
                    'aluno_id' => $estagio->aluno_id,
                    'status' => StatusDocumento::EM_ANALISE,
                    'arquivo_path' => $pathTce,
                    'arquivo_nome' => "TCE_{$nomeAluno}.pdf",
                    'arquivo_mime' => 'application/pdf',
                    'arquivo_tamanho' => strlen($pdfTce),
                    'enviado_por' => $usuarioAluno?->id,
                    'observacoes' => 'Documento TCE gerado automaticamente pronto para assinaturas digitais.',
                    'docusign_envelope_id' => null,
                    'docusign_status' => null,
                ]
            );

            // 2. Plano de Atividades
            $pdfPlano = $this->gerarPdf(
                'PLANO DE ATIVIDADES DE ESTÁGIO',
                "Plano de Atividades e Desenvolvimento Profissional do(a) estagiário(a) <strong>{$nomeAluno}</strong> na empresa <strong>{$empresaNome}</strong>, sob orientação docente de <strong>{$orientadorNome}</strong>.",
                [
                    ['rotulo' => 'Estudante', 'ancora' => '/sigaluno/'],
                    ['rotulo' => 'Professor Orientador (IFNMG)', 'ancora' => '/sigifnmg/'],
                ]
            );

            $pathPlano = "documentos/seeder_plano_estagio_{$estagio->id}.pdf";
            Storage::disk('local')->put($pathPlano, $pdfPlano);

            Documento::updateOrCreate(
                [
                    'estagio_id' => $estagio->id,
                    'tipo' => TipoDocumento::PLANO_ATIVIDADES,
                ],
                [
                    'aluno_id' => $estagio->aluno_id,
                    'status' => StatusDocumento::AGUARDANDO_ORIENTADOR,
                    'arquivo_path' => $pathPlano,
                    'arquivo_nome' => "Plano_Atividades_{$nomeAluno}.pdf",
                    'arquivo_mime' => 'application/pdf',
                    'arquivo_tamanho' => strlen($pdfPlano),
                    'enviado_por' => $usuarioAluno?->id,
                    'observacoes' => 'Plano de atividades para validação e assinatura do orientador.',
                    'docusign_envelope_id' => null,
                    'docusign_status' => null,
                ]
            );

            // 3. Ficha de Matrícula
            $pdfFicha = $this->gerarPdf(
                'FICHA DE MATRÍCULA DE ESTÁGIO',
                "Comprovante de formalização de matrícula no componente curricular de Estágio Supervisionado para o discente <strong>{$nomeAluno}</strong>.",
                [
                    ['rotulo' => 'Estudante', 'ancora' => '/sigaluno/'],
                    ['rotulo' => 'Direção / Setor de Estágios', 'ancora' => '/sigifnmg/'],
                ]
            );

            $pathFicha = "documentos/seeder_ficha_estagio_{$estagio->id}.pdf";
            Storage::disk('local')->put($pathFicha, $pdfFicha);

            Documento::updateOrCreate(
                [
                    'estagio_id' => $estagio->id,
                    'tipo' => TipoDocumento::FICHA_MATRICULA,
                ],
                [
                    'aluno_id' => $estagio->aluno_id,
                    'status' => StatusDocumento::EM_ANALISE,
                    'arquivo_path' => $pathFicha,
                    'arquivo_nome' => "Ficha_Matricula_{$nomeAluno}.pdf",
                    'arquivo_mime' => 'application/pdf',
                    'arquivo_tamanho' => strlen($pdfFicha),
                    'enviado_por' => $usuarioAluno?->id,
                    'observacoes' => 'Ficha de matrícula pronta para validação.',
                    'docusign_envelope_id' => null,
                    'docusign_status' => null,
                ]
            );
        }

        // Para o primeiro estágio, se não tiver assinatura ainda, simula a do Aluno já registrada
        // para permitir testar a tela com assinaturas parciais
        $primeiroTce = Documento::where('tipo', TipoDocumento::TCE)->first();
        if ($primeiroTce && $primeiroTce->assinaturas()->count() === 0) {
            $primeiroTce->load('estagio.aluno.usuario');
            $userAluno = $primeiroTce->estagio?->aluno?->usuario;
            if ($userAluno && Storage::disk('local')->exists($primeiroTce->arquivo_path)) {
                $hash = hash_file('sha256', Storage::disk('local')->path($primeiroTce->arquivo_path));
                $primeiroTce->assinaturas()->create([
                    'user_id' => $userAluno->id,
                    'tipo_parte' => 'aluno',
                    'hash_sha256' => $hash,
                    'ip_address' => '127.0.0.1',
                    'user_agent' => 'Seeder Test Runner',
                    'assinado_em' => now()->subDay(),
                ]);
            }
        }

        $totalDocs = Documento::count();
        $this->command?->info("Documentos semeados com sucesso! Total no banco: {$totalDocs}. Todos possuem PDFs válidos e prontos para assinatura.");
    }

    private function gerarPdf(string $titulo, string $corpo, array $partes): string
    {
        $linhasAssinatura = '';
        $largura = floor(100 / max(count($partes), 1));

        foreach ($partes as $parte) {
            $linhasAssinatura .= "
                <td style=\"width: {$largura}%; text-align: center; vertical-align: bottom; padding: 20px 10px;\">
                    <div style=\"border-top: 1px solid #333; margin: 0 10px; padding-top: 5px;\">
                        <strong>{$parte['rotulo']}</strong>
                    </div>
                </td>
            ";
        }

        $html = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset=\"utf-8\">
            <style>
                body { font-family: Helvetica, Arial, sans-serif; font-size: 13px; color: #333; line-height: 1.6; margin: 35px; }
                .header { text-align: center; border-bottom: 2px solid #005a2b; padding-bottom: 15px; margin-bottom: 25px; }
                .header h1 { font-size: 16px; margin: 0; color: #005a2b; }
                .header h2 { font-size: 13px; margin: 5px 0 0 0; color: #555; font-weight: normal; }
                .titulo-doc { text-align: center; font-size: 15px; font-weight: bold; margin: 25px 0 20px; text-transform: uppercase; }
                .conteudo { text-align: justify; margin-bottom: 40px; font-size: 13px; }
                .tabela-assinaturas { width: 100%; border-collapse: collapse; margin-top: 60px; }
                .footer { position: fixed; bottom: 20px; left: 35px; right: 35px; font-size: 10px; color: #888; text-align: center; border-top: 1px solid #eee; padding-top: 5px; }
            </style>
        </head>
        <body>
            <div class=\"header\">
                <h1>INSTITUTO FEDERAL DO NORTE DE MINAS GERAIS</h1>
                <h2>SISTEMA DE ADMINISTRAÇÃO E GESTÃO DE ESTÁGIOS (SAGE)</h2>
            </div>

            <div class=\"titulo-doc\">{$titulo}</div>

            <div class=\"conteudo\">
                <p>{$corpo}</p>
                <p>O presente documento é formalizado digitalmente com validade jurídica garantida por assinatura eletrônica e registro de auditoria criptográfica.</p>
            </div>

            <table class=\"tabela-assinaturas\">
                <tr>
                    {$linhasAssinatura}
                </tr>
            </table>

            <div class=\"footer\">
                Documento emitido pelo SAGE - IFNMG em " . date('d/m/Y H:i') . "
            </div>
        </body>
        </html>
        ";

        $dompdf = new Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }
}
