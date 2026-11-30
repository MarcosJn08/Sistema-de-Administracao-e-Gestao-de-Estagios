<?php

namespace App\Services;

use App\Enums\StatusDocumento;
use App\Enums\TipoDocumento;
use App\Models\DocumentoGerado;
use App\Models\Estagio;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;

class PdfGeneratorService
{
    public function __construct(
        private readonly QrCodeService $qr,
        private readonly DocumentosEstagio $modelos,
    ) {}

    public function certidao(Estagio $estagio): DocumentoGerado
    {
        if (! $estagio->conclusaoHomologada()) {
            throw ValidationException::withMessages([
                'estagio' => 'A certidão exige um estágio concluído e homologado pela Direção.',
            ]);
        }

        $dados = $this->dadosDiscente($estagio) + [
            'empresa' => $estagio->empresa->razao_social,
            'inicio' => $estagio->data_inicio?->format('d/m/Y'),
            'termino' => $estagio->data_termino?->format('d/m/Y'),
            'horas_validadas' => $estagio->horas_homologadas,
            'homologado_em' => $estagio->homologado_em->toIso8601String(),
        ];

        return $this->emitir($estagio, DocumentoGerado::CERTIDAO, $this->versaoComQr($dados['homologado_em']), $dados,
            fn (DocumentoGerado $registro) => $this->renderizar('pdf.certidao-estagio', [
                'dados' => $registro->dados, 'validacao' => $this->carimbo($registro),
            ]));
    }

    public function tce(Estagio $estagio): DocumentoGerado
    {
        $dados = $this->dadosDiscente($estagio);
        $aprovado = $estagio->documentos()->where('tipo', TipoDocumento::TCE)
            ->where('status', StatusDocumento::DEFERIDO)->latest('id')->first();
        if ($aprovado) {
            // Preserve o arquivo homologado byte a byte: alterar o PDF pode invalidar assinaturas.
            $caminho = $aprovado->arquivo_direcao_path ?? $aprovado->arquivo_orientador_path ?? $aprovado->arquivo_path;
            $arquivo = $caminho ? Storage::disk('local')->get($caminho) : null;
            if (! is_string($arquivo) || ! str_starts_with($arquivo, '%PDF-')) {
                throw ValidationException::withMessages(['documento' => 'O PDF do TCE deferido não está disponível.']);
            }

            return $this->emitir($estagio, DocumentoGerado::TCE_HOMOLOGADO, hash('sha256', $arquivo), $dados,
                fn () => $arquivo);
        }

        $campos = [];
        foreach ($this->modelos->campos($estagio, 'TCE') as $rotulo => $valor) {
            $campos[] = [
                'rotulo' => $rotulo,
                'valor' => $valor ?? (in_array($rotulo, DocumentosEstagio::CAMPOS_CONCEDENTE, true)
                    ? null : ($estagio->dados_documentais['compartilhado'][$rotulo] ?? null)),
            ];
        }

        return $this->emitir($estagio, DocumentoGerado::TCE_MINUTA, $this->versaoComQr(json_encode([$dados, $campos], JSON_THROW_ON_ERROR)),
            $dados, fn (DocumentoGerado $registro) => $this->renderizar('pdf.documento-estagio', [
                'nome' => DocumentosEstagio::NOMES['TCE'], 'tipo' => 'TCE',
                'campos' => $campos, 'validacao' => $this->carimbo($registro),
            ]));
    }

    public function comprovanteTce(DocumentoGerado $registro): string
    {
        return $this->renderizar('pdf.comprovante-tce', [
            'dados' => $registro->dados, 'validacao' => $this->carimbo($registro),
            'sha256' => $registro->sha256_pdf,
        ]);
    }

    private function emitir(Estagio $estagio, string $tipo, string $versao, array $dados, callable $gerar): DocumentoGerado
    {
        $registro = DocumentoGerado::query()->firstOrCreate([
            'estagio_id' => $estagio->id, 'tipo' => $tipo, 'versao' => $versao,
        ], [
            'hash' => bin2hex(random_bytes(32)), 'dados' => $dados,
        ]);

        return DB::transaction(function () use ($registro, $gerar) {
            $registro = DocumentoGerado::query()->lockForUpdate()->findOrFail($registro->id);
            $storage = Storage::disk('local');
            if ($registro->sha256_pdf !== null) {
                if (! $storage->exists($registro->caminho())) {
                    throw new LogicException('O PDF já emitido não foi encontrado no arquivo privado.');
                }

                return $registro;
            }

            $bytes = $gerar($registro);
            if (! $storage->put($registro->caminho(), $bytes)) {
                throw new LogicException('Não foi possível guardar o PDF emitido.');
            }
            $registro->update(['sha256_pdf' => hash('sha256', $bytes)]);

            return $registro;
        }, attempts: 3);
    }

    private function dadosDiscente(Estagio $estagio): array
    {
        $aluno = $estagio->aluno;

        return [
            'discente' => $aluno->usuario?->nome ?? $aluno->usuario?->name,
            'matricula' => $aluno->matricula,
            'curso' => $estagio->curso?->nome ?? $aluno->turma?->curso?->nome ?? $aluno->curso_nome,
        ];
    }

    private function carimbo(DocumentoGerado $registro): array
    {
        $url = $this->urlValidacao($registro->hash);

        return [
            'registro' => $registro->registro(),
            'emitido_em' => $registro->created_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i').' (horário de Brasília)',
            'hash' => $registro->hash, 'url' => $url, 'qr' => $this->qr->comoImagem($url),
        ];
    }

    private function versaoComQr(string $conteudo): string
    {
        // Se o endereço do validador mudar, o próximo download precisa de um QR atualizado.
        return hash('sha256', $this->urlValidacao(str_repeat('0', 64))."\n".$conteudo);
    }

    private function urlValidacao(string $hash): string
    {
        return rtrim(config('app.url'), '/').route('documentos-gerados.validar', ['hash' => $hash], absolute: false);
    }

    private function renderizar(string $view, array $dados): string
    {
        $pdf = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $pdf->loadHtml(view($view, $dados)->render());
        $pdf->setPaper('a4');
        $pdf->render();

        return $pdf->output();
    }
}
