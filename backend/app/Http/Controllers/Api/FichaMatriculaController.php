<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusDocumento;
use App\Enums\TipoDocumento;
use App\Http\Controllers\Controller;
use App\Models\Aluno;
use App\Models\Documento;
use App\Services\CicloDocumento;
use App\Services\PerfilAlunoService;
use Dompdf\Dompdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FichaMatriculaController extends Controller
{
    public function __construct(private readonly PerfilAlunoService $service, private readonly CicloDocumento $ciclo) {}

    private function aluno(Request $request): Aluno
    {
        abort_unless($request->user()->temPerfil('ALUNO'), 403);
        return Aluno::with(['usuario', 'turma.curso'])->where('usuario_id', $request->user()->id)->firstOrFail();
    }

    private function ficha(Aluno $aluno): ?Documento
    {
        return Documento::where('aluno_id', $aluno->id)->whereNull('estagio_id')->where('tipo', TipoDocumento::FICHA_MATRICULA->value)->latest('id')->first();
    }

    public function show(Request $request): JsonResponse
    {
        $aluno = $this->aluno($request);
        return response()->json(['data' => [
            'institucional' => ['nome' => $aluno->usuario->nome, 'email' => $aluno->usuario->email, 'cpf' => $aluno->cpf, 'matricula' => $aluno->matricula,
                'instituicao' => \App\Models\Aluno::INSTITUICAO, 'curso' => $aluno->turma?->curso?->nome ?? $aluno->curso_nome, 'turma' => $aluno->turma?->nome],
            'perfil' => array_merge($aluno->dados_perfil ?? [], [
                'tipo_curso' => $aluno->turma?->curso?->modalidade === 'superior' ? 'Superior' : ($aluno->turma?->curso?->modalidade ? 'Técnico' : null),
                'serie_modulo_periodo' => (string) (($aluno->dados_perfil ?? [])['serie_modulo_periodo'] ?? $aluno->turma?->semestre ?? ''),
                'turno' => ($aluno->dados_perfil ?? [])['turno'] ?? ucfirst($aluno->turma?->turno?->value ?? ''),
            ]), 'checklist' => $this->service->checklist($aluno), 'ficha' => $this->ficha($aluno),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request): JsonResponse
    {
        $aluno = $this->aluno($request);
        $dados = $this->validarDados($request);
        DB::transaction(function () use ($aluno, $dados): void {
            $aluno = Aluno::whereKey($aluno->id)->lockForUpdate()->firstOrFail();
            abort_if($dados && $this->ficha($aluno)?->status === StatusDocumento::DEFERIDO, 422, 'Os dados da ficha aprovada estão bloqueados.');
            $aluno->dados_perfil = array_merge($aluno->dados_perfil ?? [], $dados);
            if (array_key_exists('telefone', $dados)) $aluno->telefone = $dados['telefone'];
            $aluno->save();
        });
        return $this->show($request);
    }

    private function validarDados(Request $request): array
    {
        $rules = [];
        foreach ([...array_merge(...array_values(PerfilAlunoService::CAMPOS)), 'tipo_curso', 'telefone_fixo', 'complemento'] as $campo) {
            $rules[$campo] = ['sometimes', 'nullable', 'string', 'max:255'];
        }
        $rules['telefone'] = ['sometimes', 'nullable', 'regex:/^(?:\(\d{2}\) |\d{2})\d{4,5}-?\d{4}$/'];
        $rules['telefone_fixo'] = ['sometimes', 'nullable', 'regex:/^(?:\(\d{2}\) |\d{2})\d{4}-?\d{4}$/'];
        $rules['data_nascimento'] = ['sometimes', 'nullable', 'date', 'before:today'];
        $rules['uf'] = $rules['uf_naturalidade'] = ['sometimes', 'nullable', Rule::in(explode(' ', 'AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO'))];
        $rules['cep'] = ['sometimes', 'nullable', 'regex:/^\d{5}-?\d{3}$/'];
        $rules['tipo_curso'] = ['sometimes', 'nullable', Rule::in(['Técnico', 'Superior'])];
        $rules['sexo'] = ['sometimes', 'nullable', Rule::in(['Feminino', 'Masculino', 'Intersexo', 'Não informado'])];
        $rules['estado_civil'] = ['sometimes', 'nullable', Rule::in(['Solteiro(a)', 'Casado(a)', 'Divorciado(a)', 'Viúvo(a)', 'União estável', 'Separado(a)', 'Solteiro', 'Casado', 'Divorciado', 'Viúvo', 'Separado'])];
        $rules['turno'] = ['sometimes', 'nullable', Rule::in(['Matutino', 'Vespertino', 'Noturno', 'Integral'])];
        $rules['identidade'] = ['sometimes', 'nullable', 'regex:/^[0-9Xx.\-]{1,20}$/'];
        $rules['numero'] = ['sometimes', 'nullable', 'regex:/^[0-9a-zA-Z\/ -]{1,15}$/'];
        $rules['orgao_expedidor'] = ['sometimes', 'nullable', 'regex:/^[a-zA-Z\/ -]{1,20}$/'];
        foreach (['formacao', 'curso', 'turma_id', 'matricula', 'cpf', 'email', 'nome', 'usuario_id', 'tipo_curso', 'serie_modulo_periodo', 'turno'] as $campo) $rules[$campo] = ['prohibited'];
        return $request->validate($rules);
    }

    public function pdf(Request $request): Response
    {
        $aluno = $this->aluno($request);
        $dados = $aluno->dados_perfil ?? [];
        $dados['tipo_curso'] = $aluno->turma?->curso?->modalidade === 'superior' ? 'Superior' : ($aluno->turma?->curso?->modalidade ? 'Técnico' : null);
        $dados['serie_modulo_periodo'] ??= $aluno->turma?->semestre;
        $dados['turno'] ??= ucfirst($aluno->turma?->turno?->value ?? '');
        if ($request->isMethod('post')) $dados = array_merge($dados, $this->validarDados($request));
        return $this->renderFicha($aluno, $dados, $this->ficha($aluno)?->secretaria ?? []);
    }

    private function renderFicha(Aluno $aluno, array $dados, array $secretaria): Response
    {
        $html = view('pdf.ficha-matricula', compact('aluno', 'dados', 'secretaria'))->render();
        $pdf = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $pdf->loadHtml($html);
        $pdf->setPaper('a4');
        $pdf->render();
        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="ficha-matricula-estagio.pdf"', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function upload(Request $request): JsonResponse
    {
        return $this->receberArquivo($request);
    }

    public function submeterDireto(Request $request, ?Documento $corrigido = null): JsonResponse
    {
        return $this->receberArquivo($request, true, $corrigido);
    }

    private function receberArquivo(Request $request, bool $encaminhar = false, ?Documento $corrigido = null): JsonResponse
    {
        $aluno = $this->aluno($request);
        $request->validate(['arquivo' => ['required', 'file', 'mimes:pdf', 'max:10240']]);
        $file = $request->file('arquivo');
        $path = $file->store('documentos/fichas', 'local');
        abort_unless($path, 500, 'Não foi possível armazenar o documento.');
        try {
            $documento = DB::transaction(function () use ($aluno, $file, $path, $request, $encaminhar, $corrigido) {
                Aluno::whereKey($aluno->id)->lockForUpdate()->firstOrFail();
                $anterior = $this->ficha($aluno);
                if ($corrigido && ($anterior?->id !== $corrigido->id || $anterior->status !== StatusDocumento::NECESSITA_AJUSTES)) {
                    throw ValidationException::withMessages(['documento' => 'Apenas a última ficha devolvida pode ser reenviada.']);
                }
                if (in_array($anterior?->status, [StatusDocumento::EM_ANALISE, StatusDocumento::DEFERIDO, StatusDocumento::REJEITADO], true)) {
                    throw ValidationException::withMessages(['arquivo' => 'A ficha enviada já está em análise ou tem decisão definitiva.']);
                }
                $documento = new Documento;
                $documento->forceFill(['aluno_id' => $aluno->id, 'tipo' => TipoDocumento::FICHA_MATRICULA,
                    'status' => $encaminhar ? StatusDocumento::EM_ANALISE : StatusDocumento::PENDENTE,
                    'arquivo_path' => $path, 'arquivo_nome' => $file->getClientOriginalName(), 'arquivo_mime' => 'application/pdf',
                    'arquivo_tamanho' => $file->getSize(), 'enviado_por' => $request->user()->id])->save();
                if ($encaminhar) {
                    $this->ciclo->registrar($documento, $request->user()->id,
                        $anterior?->status === StatusDocumento::NECESSITA_AJUSTES ? 'reenvio' : 'submissao');
                }
                return $documento;
            });
        } catch (\Throwable $e) { Storage::disk('local')->delete($path); throw $e; }
        return response()->json(['data' => $documento], 201);
    }

    public function submit(Request $request): JsonResponse
    {
        $aluno = $this->aluno($request);
        return DB::transaction(function () use ($aluno, $request) {
            Aluno::whereKey($aluno->id)->lockForUpdate()->firstOrFail();
            $ficha = $this->ficha($aluno);
            abort_unless($ficha && $ficha->status === StatusDocumento::PENDENTE, 422, 'Envie uma ficha pendente antes de encaminhar.');
            $ficha->status = StatusDocumento::EM_ANALISE;
            $ficha->save();
            $anterior = Documento::where('aluno_id', $aluno->id)->whereNull('estagio_id')->where('tipo', TipoDocumento::FICHA_MATRICULA)
                ->where('id', '<', $ficha->id)->where('status', '!=', StatusDocumento::PENDENTE)->latest('id')->first();
            $this->ciclo->registrar($ficha, $request->user()->id, $anterior?->status === StatusDocumento::NECESSITA_AJUSTES ? 'reenvio' : 'submissao');
            return response()->json(['data' => $ficha]);
        });
    }

    public function download(Request $request): StreamedResponse
    {
        $aluno = $this->aluno($request);
        $ficha = $this->ficha($aluno);
        $path = $ficha?->status === StatusDocumento::DEFERIDO
            ? ($ficha->arquivo_direcao_path ?? $ficha->arquivo_path)
            : $ficha?->arquivo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        return Storage::disk('local')->download($path, 'ficha-matricula-enviada.pdf', ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    public function review(Request $request, Documento $documento): JsonResponse
    {
        abort_unless($request->user()->temPerfil('DIRETOR') && $documento->aluno_id && $documento->tipo === TipoDocumento::FICHA_MATRICULA, 403);
        abort_unless($documento->estagio_id === null, 403);
        $dados = $this->ciclo->validarAnalise($request, [
            'secretaria' => ['sometimes', 'array:situacao,dependencias,data'],
            'secretaria.situacao' => ['required_with:secretaria', Rule::in(['MATRICULADO', 'INTEGRALIZADO', 'DEPENDENCIA'])],
            'secretaria.dependencias' => ['required_if:secretaria.situacao,DEPENDENCIA', 'nullable', 'string', 'max:500'],
            'secretaria.data' => ['nullable', 'date_format:Y-m-d'],
        ], ! $request->routeIs('diretor.ficha-matricula.analise'));

        return DB::transaction(function () use ($documento, $request, $dados) {
            $aluno = Aluno::whereKey($documento->aluno_id)->lockForUpdate()->firstOrFail();
            $ficha = $this->ficha($aluno);
            abort_unless($ficha?->id === $documento->id && $ficha->status === StatusDocumento::EM_ANALISE, 422);
            $ficha->forceFill($dados)->save();
            if (isset($dados['status'])) {
                $ficha->forceFill(['analisado_por' => $request->user()->id, 'analisado_em' => now()])->save();
                $this->ciclo->registrar($ficha, $request->user()->id, $this->ciclo->templateAnalise($ficha->status));
            }

            return response()->json(['data' => $ficha]);
        });
    }

    public function directorUpload(Request $request, Documento $documento): JsonResponse
    {
        abort_unless($request->user()->temPerfil('DIRETOR') && $documento->aluno_id
            && $documento->estagio_id === null && $documento->tipo === TipoDocumento::FICHA_MATRICULA, 403);
        $request->validate(['arquivo' => ['required', 'file', 'mimes:pdf', 'max:10240']]);
        $path = $request->file('arquivo')->store('documentos/fichas/direcao', 'local');
        abort_unless($path, 500, 'Não foi possível salvar o arquivo.');

        try {
            $anterior = DB::transaction(function () use ($documento, $path) {
                $aluno = Aluno::whereKey($documento->aluno_id)->lockForUpdate()->firstOrFail();
                $ficha = $this->ficha($aluno);
                abort_unless($ficha?->id === $documento->id && $ficha->status === StatusDocumento::EM_ANALISE, 422, 'A ficha não está mais em análise.');
                $anterior = $ficha->arquivo_direcao_path;
                $ficha->forceFill(['arquivo_direcao_path' => $path])->save();

                return $anterior;
            });
        } catch (\Throwable $erro) {
            Storage::disk('local')->delete($path);
            throw $erro;
        }
        if ($anterior) {
            Storage::disk('local')->delete($anterior);
        }

        return response()->json(['data' => ['tem_arquivo_direcao' => true]], 201);
    }

    public function directorDownload(Request $request, Documento $documento): Response
    {
        abort_unless($request->user()->temPerfil('DIRETOR') && $documento->aluno_id && $documento->tipo === TipoDocumento::FICHA_MATRICULA, 403);
        if ($request->boolean('gerado')) {
            $aluno = $documento->aluno()->with(['usuario', 'turma.curso'])->firstOrFail();

            return $this->renderFicha($aluno, $aluno->dados_perfil ?? [], $documento->secretaria ?? []);
        }
        $path = $request->boolean('direcao') ? $documento->arquivo_direcao_path : $documento->arquivo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        return Storage::disk('local')->download($path, 'ficha-matricula-'.$documento->id.'.pdf', ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    public function pending(Request $request): JsonResponse
    {
        abort_unless($request->user()->temPerfil('DIRETOR'), 403);
        return response()->json(['data' => Documento::with('aluno.usuario')->whereNotNull('aluno_id')->where('tipo', TipoDocumento::FICHA_MATRICULA->value)->where('status', StatusDocumento::EM_ANALISE->value)->latest('id')->get()]);
    }
}
