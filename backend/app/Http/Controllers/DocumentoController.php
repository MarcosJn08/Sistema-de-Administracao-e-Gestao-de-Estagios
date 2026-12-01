<?php

namespace App\Http\Controllers;

use App\Enums\StatusDocumento;
use App\Enums\StatusEstagio;
use App\Enums\TipoDocumento;
use App\Models\Documento;
use App\Models\Estagio;
use App\Services\CicloDocumento;
use App\Services\DocumentosEstagio;
use App\Services\ControleFrequenciaPdf;
use App\Services\EstagioService;
use Dompdf\Dompdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentoController extends Controller
{
    public function __construct(private readonly DocumentosEstagio $modelos, private readonly CicloDocumento $ciclo) {}

    public function catalogo(Request $request, Estagio $estagio): JsonResponse
    {
        Gate::authorize('view', $estagio);
        $versoes = $estagio->documentos()->latest('id')->get()->groupBy('tipo.value');
        $catalogo = [];
        foreach (DocumentosEstagio::NOMES as $tipo => $nome) {
            if ($tipo === 'TCE' && $request->user()->temPerfil('EMPRESA') && ! $estagio->candidatura_id) {
                continue;
            }
            $documento = $versoes->get($tipo)?->first();
            $catalogo[] = [
                'tipo' => $tipo, 'nome' => $nome, 'documento' => $documento,
                'pode_iniciar' => $tipo === 'CONTROLE_FREQUENCIA' && $request->user()->temPerfil('ALUNO')
                    && $estagio->status === StatusEstagio::EM_ANDAMENTO && $estagio->meta_horas_tce !== null
                    && $estagio->horasFrequenciaDiaria() >= (float) $estagio->meta_horas_tce
                    && (! $documento || ($documento->status === StatusDocumento::NECESSITA_AJUSTES && $documento->etapa === 'aluno')),
                'editavel' => ! ($estagio->candidatura_id && ! $estagio->professor_orientador_id)
                    && ($this->podeEditarEtapa($request, $estagio, $tipo, $documento) || $this->modelos->podeEditar($request->user(), $estagio, $tipo))
                    && (! $this->fluxoSequencial($estagio, $tipo) || $this->podeEditarEtapa($request, $estagio, $tipo, $documento))
                    && !in_array($documento?->status, [StatusDocumento::AGUARDANDO_ORIENTADOR, StatusDocumento::EM_ANALISE, StatusDocumento::DEFERIDO, StatusDocumento::REJEITADO], true),
                'etapa' => $documento?->etapa ?? ($tipo === 'RELATORIO_ESTAGIO' ? 'aluno' : ($this->fluxoSequencial($estagio, $tipo) ? 'empresa' : null)),
                'pode_encaminhar' => ! $this->fluxoSequencial($estagio, $tipo)
                    || ($documento && $documento->enviado_por === $request->user()->id && (bool) $documento->arquivo_path),
            ];
        }

        return $this->successResponse($catalogo);
    }

    public function modelo(Request $request, Estagio $estagio, string $tipo): mixed
    {
        Gate::authorize('view', $estagio);
        abort_unless(isset(DocumentosEstagio::NOMES[$tipo]), 404);
        abort_if($tipo === 'CONTROLE_FREQUENCIA', 404);
        abort_if($tipo === 'TCE' && $request->user()->temPerfil('EMPRESA') && ! $estagio->candidatura_id, 403);
        if ($request->isMethod('patch')) {
            abort_if($tipo === 'AVALIACAO_EMPRESA' && $request->user()->temPerfil('ALUNO'), 403, 'A avaliação da empresa não pode ser alterada pelo aluno.');
            return DB::transaction(function () use ($request, $estagio, $tipo) {
                $estagio = Estagio::whereKey($estagio->id)->lockForUpdate()->firstOrFail();
                $this->autorizarEdicao($request, $estagio, $tipo);
                $catalogo = $this->modelos->campos($estagio, $tipo);
                $dados = $request->validate(['campos' => 'required|array'])['campos'];
                $extras = $estagio->dados_documentais ?? [];
                $grupo = str_starts_with($tipo, 'AVALIACAO_') ? $tipo : 'compartilhado';
                foreach ($dados as $campo => $valor) {
                    $opcoes = $this->modelos->opcoes($campo);
                    $limite = $tipo === 'RELATORIO_ESTAGIO' ? 20000 : 2000;
                    $valido = is_string($valor) && trim($valor) !== '' && mb_strlen($valor) <= $limite;
                    if (in_array($campo, DocumentosEstagio::PERCENTUAIS, true)) {
                        $valido = $valido && ctype_digit($valor) && (int) $valor <= 100;
                    }
                    abort_unless(!in_array($campo, DocumentosEstagio::CAMPOS_CONCEDENTE, true) && array_key_exists($campo, $catalogo) && $catalogo[$campo] === null && $valido
                        && (!$opcoes || in_array($valor, $opcoes, true)), 422, 'Campo inválido ou já preenchido pelo cadastro.');
                    $extras[$grupo][$campo] = trim($valor);
                }
                $estagio->forceFill(['dados_documentais' => $extras])->save();

                return $this->successResponse(null, 'Campos salvos.');
            });
        }

        $campos = [];
        foreach ($this->modelos->campos($estagio, $tipo) as $rotulo => $origem) {
            $grupo = str_starts_with($tipo, 'AVALIACAO_') ? $tipo : 'compartilhado';
            $concedente = in_array($rotulo, DocumentosEstagio::CAMPOS_CONCEDENTE, true);
            $campos[] = ['rotulo' => $rotulo, 'valor' => $origem ?? ($concedente ? null : ($estagio->dados_documentais[$grupo][$rotulo] ?? null)),
                'editavel' => !$concedente && $origem === null, 'opcoes' => $this->modelos->opcoes($rotulo),
                'percentual' => in_array($rotulo, DocumentosEstagio::PERCENTUAIS, true)];
        }
        if (!$request->boolean('pdf')) {
            return $this->successResponse($campos);
        }

        $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans']);
        $pdf->loadHtml(view($tipo === 'RELATORIO_ESTAGIO' ? 'pdf.relatorio-estagio' : 'pdf.documento-estagio',
            ['nome' => DocumentosEstagio::NOMES[$tipo], 'campos' => $campos, 'tipo' => $tipo])->render());
        $pdf->setPaper('a4');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    private function autorizarEdicao(Request $request, Estagio $estagio, string $tipo, bool $encaminhando = false): void
    {
        Gate::authorize('view', $estagio);
        $this->exigirOrientador($estagio);
        $documento = $estagio->documentos()->where('tipo', $tipo)->latest('id')->first();
        $permitido = $this->fluxoSequencial($estagio, $tipo)
            ? $this->podeEditarEtapa($request, $estagio, $tipo, $documento)
            : $this->modelos->podeEditar($request->user(), $estagio, $tipo);
        abort_unless($permitido, 403, 'Este documento ainda não pode ser editado por você.');
        abort_if(in_array($documento?->status, [StatusDocumento::AGUARDANDO_ORIENTADOR, StatusDocumento::EM_ANALISE, StatusDocumento::DEFERIDO, StatusDocumento::REJEITADO], true),
            422, 'Já existe uma versão em análise ou com decisão definitiva.');
    }

    private function fluxoSequencial(Estagio $estagio, string $tipo): bool
    {
        return in_array($tipo, ['RELATORIO_ESTAGIO', 'AVALIACAO_EMPRESA', 'CONTROLE_FREQUENCIA'], true)
            || ((bool) $estagio->candidatura_id && in_array($tipo, ['TCE', 'PLANO_ATIVIDADES'], true));
    }

    private function podeEditarEtapa(Request $request, Estagio $estagio, string $tipo, ?Documento $documento): bool
    {
        if (! $this->fluxoSequencial($estagio, $tipo) || $estagio->estaFinalizado()) return false;
        if ($tipo === 'RELATORIO_ESTAGIO' && ! $this->modelos->podeEditar($request->user(), $estagio, $tipo)) return false;
        if ($tipo === 'AVALIACAO_EMPRESA' && ! $this->modelos->avaliacaoEmpresaLiberada($estagio)) return false;
        if ($tipo === 'CONTROLE_FREQUENCIA' && (! $documento || $estagio->status !== StatusEstagio::EM_ANDAMENTO
            || $estagio->meta_horas_tce === null || $estagio->horasFrequenciaDiaria() < (float) $estagio->meta_horas_tce)) return false;
        if ($tipo === 'CONTROLE_FREQUENCIA' && $request->user()->temPerfil('ALUNO')) return false;
        $etapa = $documento?->etapa ?? ($tipo === 'RELATORIO_ESTAGIO' ? 'aluno' : 'empresa');
        return match ($etapa) {
            'empresa' => $request->user()->temPerfil('EMPRESA'),
            'aluno' => $request->user()->temPerfil('ALUNO'),
            default => false,
        };
    }

    public function anexar(Request $request, Estagio $estagio): JsonResponse
    {
        return $this->gravarArquivo($request, $estagio, true);
    }

    public function iniciarControle(Request $request, Estagio $estagio, ControleFrequenciaPdf $pdf, ?int $corrigido = null): JsonResponse
    {
        abort_unless($request->user()->temPerfil('ALUNO'), 403);
        Gate::authorize('submit', $estagio);
        $path = 'documentos/controle-frequencia/'.Str::uuid().'.pdf';
        try {
            $documento = DB::transaction(function () use ($request, $estagio, $pdf, $path, $corrigido) {
                $estagio = Estagio::whereKey($estagio->id)->lockForUpdate()->firstOrFail();
                if ($estagio->status !== StatusEstagio::EM_ANDAMENTO || ! $estagio->meta_horas_tce
                    || $estagio->horasFrequenciaDiaria() < (float) $estagio->meta_horas_tce) {
                    throw ValidationException::withMessages(['horas' => 'O controle só pode ser enviado após cumprir as horas do TCE.']);
                }
                $documento = $estagio->documentos()->where('tipo', TipoDocumento::CONTROLE_FREQUENCIA)->latest('id')->first();
                abort_if($corrigido !== null && $documento?->id !== $corrigido, 422);
                if ($documento && ! ($documento->status === StatusDocumento::NECESSITA_AJUSTES && $documento->etapa === 'aluno')) {
                    throw ValidationException::withMessages(['documento' => 'O controle já foi encaminhado.']);
                }
                if (! Storage::disk('local')->put($path, $pdf->gerar($estagio))) abort(500, 'Não foi possível salvar o controle.');
                $anterior = $documento?->arquivo_path;
                $documento ??= new Documento;
                $documento->forceFill(['estagio_id' => $estagio->id, 'tipo' => TipoDocumento::CONTROLE_FREQUENCIA,
                    'status' => StatusDocumento::PENDENTE, 'etapa' => 'empresa', 'observacoes' => null, 'prazo_reenvio' => null,
                    'arquivo_path' => $path, 'arquivo_nome' => 'controle-frequencia.pdf', 'arquivo_mime' => 'application/pdf',
                    'arquivo_tamanho' => Storage::disk('local')->size($path), 'enviado_por' => $request->user()->id,
                    'arquivo_orientador_path' => null, 'arquivo_direcao_path' => null])->save();
                $this->ciclo->registrar($documento, $request->user()->id, $anterior ? 'reenvio' : 'submissao', $request->user()->id);
                if ($anterior) DB::afterCommit(fn () => Storage::disk('local')->delete($anterior));

                return $documento;
            });
        } catch (\Throwable $erro) {
            Storage::disk('local')->delete($path);
            throw $erro;
        }

        return $this->successResponse($documento, 'Controle enviado à empresa.', 201);
    }

    public function encaminhar(Request $request, Estagio $estagio, Documento $documento): JsonResponse
    {
        return DB::transaction(function () use ($request, $estagio, $documento) {
            $estagio = Estagio::whereKey($estagio->id)->lockForUpdate()->firstOrFail();
            $documento = $estagio->documentos()->findOrFail($documento->id);
            $this->autorizarEdicao($request, $estagio, $documento->tipo->value, true);
            abort_unless(in_array($documento->status, [StatusDocumento::PENDENTE, StatusDocumento::NECESSITA_AJUSTES], true)
                && $estagio->documentos()->where('tipo', $documento->tipo->value)->latest('id')->value('id') === $documento->id, 422);
            $orientadorPrimeiro = in_array($documento->tipo, [TipoDocumento::TCE, TipoDocumento::PLANO_ATIVIDADES, TipoDocumento::RELATORIO_ESTAGIO], true);
            $paraAluno = $documento->tipo !== TipoDocumento::CONTROLE_FREQUENCIA
                && $this->fluxoSequencial($estagio, $documento->tipo->value) && $documento->etapa === 'empresa';
            if ($this->fluxoSequencial($estagio, $documento->tipo->value)
                && ($documento->enviado_por !== $request->user()->id || ! $documento->arquivo_path)) {
                throw ValidationException::withMessages(['arquivo' => 'Anexe seu PDF antes de encaminhar o documento.']);
            }
            if ($orientadorPrimeiro && ! $paraAluno && ! $estagio->professor_orientador_id) {
                throw ValidationException::withMessages(['orientador' => 'Vincule um professor orientador antes de encaminhar o documento.']);
            }
            $reenvio = DB::table('historico_documentos')->where('documento_id', $documento->id)
                ->where('status', StatusDocumento::NECESSITA_AJUSTES->value)->exists();
            if (! $reenvio && ! $this->fluxoSequencial($estagio, $documento->tipo->value)) {
                $anterior = $estagio->documentos()->where('tipo', $documento->tipo)
                    ->where('id', '<', $documento->id)->where('status', '!=', StatusDocumento::PENDENTE)->latest('id')->first();
                $reenvio = $anterior?->status === StatusDocumento::NECESSITA_AJUSTES;
            }
            $documento->forceFill(['status' => $paraAluno ? StatusDocumento::PENDENTE : ($orientadorPrimeiro ? StatusDocumento::AGUARDANDO_ORIENTADOR : StatusDocumento::EM_ANALISE),
                'etapa' => $paraAluno ? 'aluno' : ($orientadorPrimeiro ? 'orientador' : (in_array($documento->tipo, [TipoDocumento::AVALIACAO_EMPRESA, TipoDocumento::CONTROLE_FREQUENCIA], true) ? 'diretor' : $documento->etapa)),
                'observacoes' => null, 'prazo_reenvio' => null])->save();
            $this->ciclo->registrar($documento, $request->user()->id, $reenvio ? 'reenvio' : 'submissao');

            return $this->successResponse($documento, $paraAluno ? 'Documento encaminhado ao aluno.' : ($orientadorPrimeiro ? 'Documento encaminhado ao professor orientador.' : 'Documento encaminhado ao diretor.'));
        });
    }

    public function recebidos(Request $request): JsonResponse
    {
        abort_unless($request->user()->temPerfil('DIRETOR'), 403);
        $filtros = $request->validate(['aluno_id' => 'sometimes|integer|min:1']);
        $documentos = Documento::query()
            ->where(fn ($query) => $query->whereNotNull('estagio_id')->orWhereNotNull('aluno_id'))
            ->where('status', '!=', StatusDocumento::AGUARDANDO_ORIENTADOR->value)
            ->where(fn ($query) => $query->whereNotIn('tipo', [TipoDocumento::AVALIACAO_EMPRESA->value, TipoDocumento::CONTROLE_FREQUENCIA->value])
                 ->orWhere('etapa', 'diretor')->orWhereIn('status', [StatusDocumento::DEFERIDO->value, StatusDocumento::REJEITADO->value])
                ->orWhere(fn ($legado) => $legado->whereNull('etapa')->where('status', StatusDocumento::EM_ANALISE->value)))
            ->when(isset($filtros['aluno_id']), fn ($query) => $query->where(function ($query) use ($filtros) {
                $query->whereHas('estagio', fn ($estagio) => $estagio->where('aluno_id', $filtros['aluno_id']))
                    ->orWhere(fn ($ficha) => $ficha->whereNull('estagio_id')->where('aluno_id', $filtros['aluno_id']));
            }))
            ->with('aluno.usuario', 'estagio.aluno.usuario', 'estagio.empresa')->latest('id')->get()
            ->map(function (Documento $doc) {
                $aluno = $doc->estagio?->aluno ?? $doc->aluno;

                return [
                    'id' => $doc->id, 'estagio_id' => $doc->estagio_id, 'aluno_id' => $aluno?->id,
                    'tipo' => $doc->tipo->value, 'status' => $doc->status, 'created_at' => $doc->created_at,
                    'nome' => DocumentosEstagio::NOMES[$doc->tipo->value] ?? match ($doc->tipo) {
                        TipoDocumento::FICHA_MATRICULA => 'Ficha de matrícula de estágio',
                        TipoDocumento::RELATORIO_PARCIAL => 'Relatório parcial',
                        TipoDocumento::RELATORIO_FINAL => 'Relatório final',
                        TipoDocumento::FOLHA_FREQUENCIA => 'Folha de frequência',
                        default => $doc->tipo->value,
                    },
                    'aluno' => $aluno?->usuario?->nome, 'matricula' => $aluno?->matricula,
                    'empresa' => $doc->estagio?->empresa?->razao_social,
                    'observacoes' => $doc->observacoes, 'secretaria' => $doc->secretaria,
                    'tem_arquivo_direcao' => (bool) $doc->arquivo_direcao_path, 'tem_arquivo' => (bool) $doc->arquivo_path,
                    'pode_analisar' => $doc->status === StatusDocumento::EM_ANALISE && (bool) $doc->arquivo_path
                        && (!$doc->estagio?->estaFinalizado() || str_starts_with($doc->tipo->value, 'AVALIACAO_')),
                ];
            });

        return $this->successResponse($documentos);
    }

    public function index(Request $request, Estagio $estagio): JsonResponse
    {
        Gate::authorize('view', $estagio);
        $data = $request->validate(['per_page' => 'sometimes|integer|min:1|max:100']);

        return $this->successResponse($estagio->documentos()->latest('id')->paginate($data['per_page'] ?? 20));
    }

    public function store(Request $request, Estagio $estagio): JsonResponse
    {
        return $this->gravarArquivo($request, $estagio, false);
    }

    public function reenviar(Request $request, Estagio $estagio, Documento $corrigido): JsonResponse
    {
        Gate::authorize('view', $estagio);
        if ($corrigido->tipo === TipoDocumento::CONTROLE_FREQUENCIA && $corrigido->etapa === 'aluno') {
            return $this->iniciarControle($request, $estagio, app(ControleFrequenciaPdf::class), $corrigido->id);
        }

        $tipo = $corrigido->tipo;
        if (! $this->fluxoSequencial($estagio, $tipo->value)) {
            $request->merge(['tipo' => $tipo->value]);

            return $this->gravarArquivo($request, $estagio, false, $corrigido);
        }

        $request->validate(['arquivo' => 'required|file|mimes:pdf|max:10240']);
        $file = $request->file('arquivo');
        $path = $file->store('documentos', 'local');
        abort_unless($path, 500, 'Não foi possível armazenar o documento.');

        try {
            [$documento, $anterior] = DB::transaction(function () use ($request, $estagio, $corrigido, $tipo, $file, $path) {
                $estagio = Estagio::whereKey($estagio->id)->lockForUpdate()->firstOrFail();
                Gate::authorize('view', $estagio);
                $documento = $estagio->documentos()->where('tipo', $tipo)->latest('id')->firstOrFail();
                abort_unless($documento->id === $corrigido->id && $documento->status === StatusDocumento::NECESSITA_AJUSTES, 422);
                abort_unless($this->ciclo->destinatario($documento, true) === $request->user()->id, 404);

                $orientador = $documento->etapa === 'orientador';
                $paraAluno = $documento->etapa === 'empresa' && $tipo !== TipoDocumento::CONTROLE_FREQUENCIA;
                $orientadorPrimeiro = in_array($tipo, [TipoDocumento::TCE, TipoDocumento::PLANO_ATIVIDADES, TipoDocumento::RELATORIO_ESTAGIO], true);
                if ($orientador) {
                    Gate::authorize('review', $estagio);
                    abort_if($estagio->estaFinalizado(), 422);
                } else {
                    $this->autorizarEdicao($request, $estagio, $tipo->value, true);
                }
                $proximaEtapa = $orientador ? 'diretor' : ($paraAluno ? 'aluno' : ($orientadorPrimeiro ? 'orientador' : 'diretor'));
                if ($proximaEtapa === 'orientador' && ! $estagio->professor_orientador_id) {
                    throw ValidationException::withMessages(['orientador' => 'Vincule um professor orientador antes de encaminhar o documento.']);
                }
                $anterior = $orientador ? $documento->arquivo_orientador_path : $documento->arquivo_path;
                $dados = $orientador ? ['arquivo_orientador_path' => $path] : [
                    'arquivo_path' => $path, 'arquivo_nome' => $file->getClientOriginalName(),
                    'arquivo_mime' => $file->getMimeType(), 'arquivo_tamanho' => $file->getSize(),
                    'enviado_por' => $request->user()->id, 'arquivo_orientador_path' => null,
                ];
                $documento->forceFill($dados + [
                    'status' => match ($proximaEtapa) {
                        'aluno' => StatusDocumento::PENDENTE,
                        'orientador' => StatusDocumento::AGUARDANDO_ORIENTADOR,
                        default => StatusDocumento::EM_ANALISE,
                    },
                    'etapa' => $proximaEtapa, 'observacoes' => null, 'prazo_reenvio' => null, 'arquivo_direcao_path' => null,
                    'analisado_por' => null, 'analisado_em' => null,
                ])->save();
                $this->ciclo->registrar($documento, $request->user()->id, 'reenvio', $request->user()->id);

                return [$documento, $anterior];
            });
        } catch (\Throwable $erro) {
            Storage::disk('local')->delete($path);
            throw $erro;
        }
        if ($anterior) {
            Storage::disk('local')->delete($anterior);
        }

        return $this->successResponse($documento, 'Documento reenviado.', 201);
    }

    private function gravarArquivo(Request $request, Estagio $estagio, bool $rascunho, ?Documento $corrigido = null): JsonResponse
    {
        Gate::authorize($rascunho ? 'view' : 'submit', $estagio);
        $this->exigirOrientador($estagio);
        if (! $rascunho && $this->fluxoSequencial($estagio, (string) $request->input('tipo'))) {
            abort(422, 'Use a área de documentos do estágio para seguir a ordem de envio.');
        }
        $data = $request->validate(['tipo' => ['required', Rule::enum(TipoDocumento::class)], 'arquivo' => 'required|file|mimes:pdf|max:10240']);
        if (!$rascunho && ! $corrigido && str_starts_with($data['tipo'], 'AVALIACAO_')) {
            abort(422, 'Use a área de documentos do estágio para enviar a avaliação.');
        }
        $file = $request->file('arquivo');
        $path = $file->store('documentos', 'local');
        abort_unless($path, 500, 'Não foi possível armazenar o documento.');
        try {
            $documento = DB::transaction(function () use ($estagio, $data, $request, $file, $path, $rascunho, $corrigido) {
                $estagio = Estagio::whereKey($estagio->id)->lockForUpdate()->firstOrFail();
                Gate::authorize($rascunho ? 'view' : 'submit', $estagio);
                if ($rascunho) {
                    $this->autorizarEdicao($request, $estagio, $data['tipo']);
                } elseif ($estagio->estaFinalizado() && $data['tipo'] !== 'RELATORIO_ESTAGIO' && ! ($corrigido && $data['tipo'] === 'AVALIACAO_ALUNO')) {
                    throw ValidationException::withMessages(['estagio' => 'Estágio finalizado não aceita documentos.']);
                }
                $ultimo = $estagio->documentos()->where('tipo', $data['tipo'])->latest('id')->first();
                if ($corrigido) {
                    abort_unless($ultimo?->id === $corrigido->id && $ultimo->status === StatusDocumento::NECESSITA_AJUSTES, 422);
                    abort_unless($this->ciclo->destinatario($ultimo, true) === $request->user()->id, 404);
                    abort_if($data['tipo'] === 'AVALIACAO_ALUNO' && ! $this->modelos->podeEditar($request->user(), $estagio, $data['tipo']), 422);
                }
                if (in_array($ultimo?->status, [StatusDocumento::AGUARDANDO_ORIENTADOR, StatusDocumento::EM_ANALISE, StatusDocumento::DEFERIDO, StatusDocumento::REJEITADO], true)) {
                    throw ValidationException::withMessages(['tipo' => 'Já existe documento deste tipo em análise ou com decisão definitiva.']);
                }
                $atual = $rascunho && $this->fluxoSequencial($estagio, $data['tipo'])
                    ? $ultimo : null;
                $documento = $atual ?? new Documento;
                $anterior = $atual?->arquivo_path;
                $orientadorPrimeiro = in_array($data['tipo'], ['TCE', 'PLANO_ATIVIDADES'], true);
                if (! $rascunho && $orientadorPrimeiro && ! $estagio->professor_orientador_id) {
                    throw ValidationException::withMessages(['orientador' => 'Vincule um professor orientador antes de enviar o documento.']);
                }
                $documento->forceFill(['estagio_id' => $estagio->id, 'tipo' => $data['tipo'], 'status' => $rascunho ? StatusDocumento::PENDENTE : ($orientadorPrimeiro ? StatusDocumento::AGUARDANDO_ORIENTADOR : StatusDocumento::EM_ANALISE),
                'etapa' => $atual?->etapa ?? ($data['tipo'] === 'RELATORIO_ESTAGIO' ? 'aluno' : ($this->fluxoSequencial($estagio, $data['tipo']) ? 'empresa' : null)),
                     'arquivo_path' => $path, 'arquivo_nome' => $file->getClientOriginalName(), 'arquivo_mime' => $file->getMimeType(), 'arquivo_tamanho' => $file->getSize(), 'enviado_por' => $request->user()->id,
                    'arquivo_orientador_path' => null, 'arquivo_direcao_path' => null])->save();
                if ($anterior) DB::afterCommit(fn () => Storage::disk('local')->delete($anterior));
                $this->ciclo->registrar($documento, $request->user()->id, $rascunho ? null
                    : ($ultimo?->status === StatusDocumento::NECESSITA_AJUSTES ? 'reenvio' : 'submissao'));

                return $documento;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return $this->successResponse($documento, $rascunho ? 'Arquivo salvo.' : 'Documento enviado para análise.', 201);
    }

    private function exigirOrientador(Estagio $estagio): void
    {
        if ($estagio->candidatura_id && ! $estagio->professor_orientador_id) {
            throw ValidationException::withMessages(['orientador' => 'Aguarde o aceite de um professor orientador antes de preparar os documentos.']);
        }
    }

    public function review(Request $request, Estagio $estagio, Documento $documento): JsonResponse
    {
        Gate::authorize('review', $estagio);
        abort_unless($documento->estagio_id === $estagio->id, 404);
        $data = $this->ciclo->validarAnalise($request, ['destinatario' => 'nullable|in:empresa,aluno,orientador']);
        if ($data['status'] === 'NECESSITA_AJUSTES' && isset($data['destinatario'])) {
            $permitidos = match ($documento->tipo) {
                TipoDocumento::TCE, TipoDocumento::PLANO_ATIVIDADES => ['empresa', 'aluno', 'orientador'],
                TipoDocumento::RELATORIO_ESTAGIO => ['aluno', 'orientador'],
                TipoDocumento::AVALIACAO_EMPRESA, TipoDocumento::CONTROLE_FREQUENCIA => ['empresa', 'aluno'],
                default => ['aluno'],
            };
            if (! in_array($data['destinatario'], $permitidos, true)) {
                throw ValidationException::withMessages(['destinatario' => 'Esta pessoa não pode corrigir este documento.']);
            }
        }

        return DB::transaction(function () use ($request, $estagio, $documento, $data) {
            $estagio = Estagio::whereKey($estagio->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('review', $estagio);
            $documento = $estagio->documentos()->whereKey($documento->id)->lockForUpdate()->firstOrFail();
            abort_unless($estagio->documentos()->where('tipo', $documento->tipo)->latest('id')->value('id') === $documento->id, 422);
            $orientadorPrimeiro = in_array($documento->tipo, [TipoDocumento::TCE, TipoDocumento::PLANO_ATIVIDADES, TipoDocumento::RELATORIO_ESTAGIO], true);
            $professor = $request->user()->temPerfil('PROFESSOR');
            abort_if($professor && $orientadorPrimeiro && $data['status'] === 'REJEITADO', 403,
                'A rejeição definitiva deste documento é de competência da Direção.');
            if (($estagio->estaFinalizado() && !str_starts_with($documento->tipo->value, 'AVALIACAO_') && $documento->tipo !== TipoDocumento::RELATORIO_ESTAGIO)
                || (in_array($documento->tipo, [TipoDocumento::AVALIACAO_EMPRESA, TipoDocumento::CONTROLE_FREQUENCIA], true)
                    && ($professor || ($documento->etapa !== 'diretor'
                        && ! ($documento->etapa === null && $documento->status === StatusDocumento::EM_ANALISE))))
                || ! ($professor && $orientadorPrimeiro && $documento->etapa === 'orientador' && $documento->status === StatusDocumento::NECESSITA_AJUSTES
                    || $documento->status === ($professor && $orientadorPrimeiro ? StatusDocumento::AGUARDANDO_ORIENTADOR : StatusDocumento::EM_ANALISE))
                || ! $documento->arquivo_path || ($orientadorPrimeiro && ! $professor && ! $request->user()->temPerfil('DIRETOR'))) {
                throw ValidationException::withMessages(['status' => 'Documento não pode ser analisado neste estado.']);
            }
            if ($professor && $orientadorPrimeiro && $data['status'] === 'DEFERIDO') {
                if (! $documento->arquivo_orientador_path) {
                    throw ValidationException::withMessages(['arquivo' => 'Anexe um PDF revisado antes de aprovar o documento.']);
                }
                $data['status'] = StatusDocumento::EM_ANALISE;
                $data['observacoes'] = null;
                if ($this->fluxoSequencial($estagio, $documento->tipo->value)) $data['etapa'] = 'diretor';
                $documento->arquivo_direcao_path = null;
            }
            if ($this->fluxoSequencial($estagio, $documento->tipo->value) && ! $professor) {
                if ($data['status'] === 'DEFERIDO' && ! in_array($documento->tipo, [TipoDocumento::RELATORIO_ESTAGIO, TipoDocumento::AVALIACAO_EMPRESA, TipoDocumento::CONTROLE_FREQUENCIA], true) && ! $documento->arquivo_direcao_path) {
                    throw ValidationException::withMessages(['arquivo' => 'Anexe um PDF revisado antes de aprovar o documento.']);
                }
                $data['etapa'] = in_array($data['status'], ['DEFERIDO', 'REJEITADO'], true) ? 'concluido'
                    : ($data['destinatario'] ?? (in_array($documento->tipo, [TipoDocumento::AVALIACAO_EMPRESA, TipoDocumento::CONTROLE_FREQUENCIA], true) ? 'empresa' : 'aluno'));
                if ($data['status'] === 'NECESSITA_AJUSTES') {
                    $documento->arquivo_orientador_path = null;
                    $documento->arquivo_direcao_path = null;
                }
            } elseif ($professor && $data['status'] === 'NECESSITA_AJUSTES' && $this->fluxoSequencial($estagio, $documento->tipo->value)) {
                $data['etapa'] = 'aluno';
            }
            unset($data['destinatario']);
            $data['prazo_reenvio'] ??= null;
            $data['observacoes'] ??= null;
            $documento->forceFill($data + ['analisado_por' => $request->user()->id, 'analisado_em' => now()]);
            if ($documento->status === StatusDocumento::NECESSITA_AJUSTES && $this->ciclo->destinatario($documento, true) === null) {
                throw ValidationException::withMessages(['destinatario' => 'Vincule um responsável pela correção antes de devolver o documento.']);
            }
            $documento->save();
            $this->ciclo->registrar($documento, $request->user()->id, $this->ciclo->templateAnalise($documento->status));
            if ($this->fluxoSequencial($estagio, $documento->tipo->value) && $documento->status === StatusDocumento::DEFERIDO
                && in_array($estagio->status, [StatusEstagio::RASCUNHO, StatusEstagio::EM_ANALISE], true)
                && $estagio->documentos()->where('status', StatusDocumento::DEFERIDO)->whereIn('tipo', ['TCE', 'PLANO_ATIVIDADES'])->distinct()->count('tipo') === 2) {
                app(EstagioService::class)->transicionar($estagio, StatusEstagio::EM_ANDAMENTO, $request->user(), null);
            }

            return $this->successResponse($documento);
        });
    }

    public function atualizarArquivoOrientador(Request $request, Estagio $estagio, Documento $documento): JsonResponse
    {
        abort_unless($request->user()->temPerfil('PROFESSOR'), 403);
        Gate::authorize('review', $estagio);
        abort_unless($documento->estagio_id === $estagio->id, 404);
        $request->validate(['arquivo' => 'required|file|mimes:pdf|max:10240']);
        $path = $request->file('arquivo')->store('documentos/orientador', 'local');
        abort_unless($path, 500, 'Não foi possível salvar o PDF.');
        try {
            $anterior = DB::transaction(function () use ($estagio, $documento, $path) {
                $estagio = Estagio::whereKey($estagio->id)->lockForUpdate()->firstOrFail();
                Gate::authorize('review', $estagio);
                $documento = $estagio->documentos()->lockForUpdate()->findOrFail($documento->id);
                abort_unless(in_array($documento->tipo, [TipoDocumento::TCE, TipoDocumento::PLANO_ATIVIDADES, TipoDocumento::RELATORIO_ESTAGIO], true)
                    && ($documento->status === StatusDocumento::AGUARDANDO_ORIENTADOR || ($documento->status === StatusDocumento::NECESSITA_AJUSTES && $documento->etapa === 'orientador')) && $documento->arquivo_path
                    && ! $estagio->estaFinalizado(), 422, 'O documento não está disponível para atualização.');
                $anterior = $documento->arquivo_orientador_path;
                $documento->forceFill(['arquivo_orientador_path' => $path])->save();

                return $anterior;
            });
        } catch (\Throwable $erro) {
            Storage::disk('local')->delete($path);
            throw $erro;
        }
        if ($anterior) Storage::disk('local')->delete($anterior);

        return $this->successResponse(null, 'PDF do orientador atualizado.');
    }

    public function atualizarArquivoDirecao(Request $request, Estagio $estagio, Documento $documento): JsonResponse
    {
        abort_unless($request->user()->temPerfil('DIRETOR'), 403);
        Gate::authorize('review', $estagio);
        abort_unless($documento->estagio_id === $estagio->id, 404);
        $request->validate(['arquivo' => 'required|file|mimes:pdf|max:10240']);
        $path = $request->file('arquivo')->store('documentos/direcao', 'local');
        abort_unless($path, 500, 'Não foi possível salvar o PDF.');
        try {
            $anterior = DB::transaction(function () use ($estagio, $documento, $path) {
                $estagio = Estagio::whereKey($estagio->id)->lockForUpdate()->firstOrFail();
                Gate::authorize('review', $estagio);
                $documento = $estagio->documentos()->lockForUpdate()->findOrFail($documento->id);
                abort_unless($documento->status === StatusDocumento::EM_ANALISE && $documento->arquivo_path
                    && (!$estagio->estaFinalizado() || str_starts_with($documento->tipo->value, 'AVALIACAO_')), 422, 'O documento não está disponível para atualização.');
                $anterior = $documento->arquivo_direcao_path;
                $documento->forceFill(['arquivo_direcao_path' => $path])->save();

                return $anterior;
            });
        } catch (\Throwable $erro) {
            Storage::disk('local')->delete($path);
            throw $erro;
        }
        if ($anterior) Storage::disk('local')->delete($anterior);

        return $this->successResponse(null, 'PDF atualizado.');
    }

    public function history(Request $request, Estagio $estagio, Documento $documento): JsonResponse
    {
        Gate::authorize('view', $estagio);
        abort_unless($documento->estagio_id === $estagio->id, 404);

        return $this->successResponse(DB::table('historico_documentos')->where('documento_id', $documento->id)->orderByDesc('id')->paginate(20));
    }

    public function download(Request $request, Estagio $estagio, Documento $documento): StreamedResponse
    {
        Gate::authorize('view', $estagio);
        abort_unless($documento->estagio_id === $estagio->id && $documento->arquivo_path, 404);
        $usarRevisado = $documento->status === StatusDocumento::DEFERIDO
            || $request->user()->can('review', $estagio)
            || $documento->etapa === 'aluno' || $documento->etapa === 'empresa';
        $path = $usarRevisado ? ($documento->arquivo_direcao_path ?? $documento->arquivo_orientador_path ?? $documento->arquivo_path) : $documento->arquivo_path;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'documento-'.$documento->id.'.pdf', [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
