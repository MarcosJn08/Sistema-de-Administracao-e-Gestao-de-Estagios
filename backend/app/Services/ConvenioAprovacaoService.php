<?php

namespace App\Services;

use App\Enums\StatusConvenio;
use App\Jobs\NotificarDecisaoConvenioJob;
use App\Models\Convenio;
use App\Models\EmpresaConcedente;
use App\Models\HistoricoConvenio;
use App\Models\User;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConvenioAprovacaoService
{
    public function __construct(
        private readonly ConvenioService $convenios,
        private readonly ArquivosEmpresaService $arquivos,
    ) {}

    public function homologar(Convenio $convenio, User $autor): Convenio
    {
        return $this->decidir($convenio, $autor, function (Convenio $registro, User $autor): HistoricoConvenio {
            $ultimaSubmissao = $registro->historico()->whereIn('acao', ['cadastro', 'reenvio'])->max('id') ?? 0;
            $tiposEnviados = $registro->historico()->where('acao', 'anexo_direcao')->where('id', '>', $ultimaSubmissao)
                ->get()->pluck('dados')->map(fn (?array $dados) => $dados['tipo'] ?? null)->all();
            if (! in_array('solicitacao_direcao', $tiposEnviados, true) || ! in_array('salubridade_direcao', $tiposEnviados, true)) {
                throw ValidationException::withMessages(['documentos' => 'Anexe a ficha ou convênio e o termo de salubridade revisados antes de homologar.']);
            }
            $hoje = Convenio::hoje();
            $registro->update([
                'status' => StatusConvenio::ATIVO,
                'data_inicio' => $hoje->toDateString(),
                'data_vencimento' => $hoje->addYearsNoOverflow(5)->toDateString(),
                'homologado_por' => $autor->id,
                'homologado_em' => now(),
            ]);

            return $this->convenios->registrar($registro, $autor->id, 'homologacao', StatusConvenio::PENDENTE_ANALISE,
                dados: $this->vigencia($registro));
        });
    }

    public function devolver(Convenio $convenio, User $autor, array $itens, string $parecer): Convenio
    {
        return $this->decidir($convenio, $autor, function (Convenio $registro, User $autor) use ($itens, $parecer): HistoricoConvenio {
            $registro->update(['status' => StatusConvenio::AJUSTES_SOLICITADOS]);

            return $this->convenios->registrar($registro, $autor->id, 'devolucao', StatusConvenio::PENDENTE_ANALISE, $itens, $parecer);
        });
    }

    public function rejeitar(Convenio $convenio, User $autor, string $parecer): Convenio
    {
        return $this->decidir($convenio, $autor, function (Convenio $registro, User $autor) use ($parecer): HistoricoConvenio {
            $registro->update(['status' => StatusConvenio::REJEITADO]);

            return $this->convenios->registrar($registro, $autor->id, 'rejeicao', StatusConvenio::PENDENTE_ANALISE, parecer: $parecer);
        });
    }

    public function renovar(Convenio $convenio, User $autor, UploadedFile $termo): Convenio
    {
        [$registro, $historico] = $this->arquivos->emTransacao(function (array &$paths) use ($convenio, $autor, $termo): array {
            [$empresa, $registro] = $this->convenios->bloquear($convenio);
            $anterior = $registro->statusEfetivo();
            if ($registro->homologado_em === null || ! in_array($anterior, [StatusConvenio::ATIVO, StatusConvenio::EXPIRADO], true)) {
                throw ValidationException::withMessages(['status' => 'Apenas convênios homologados podem ser renovados.']);
            }

            if ($empresa->documentosCadastro()->where('tipo', 'termo_renovacao')
                ->where('sha256', hash_file('sha256', $termo->getPathname()))->exists()) {
                throw ValidationException::withMessages(['termo_renovacao' => 'Este termo já foi utilizado para renovar o convênio.']);
            }

            $arquivo = $this->arquivos->salvar($empresa, 'termo_renovacao', $termo, $paths);
            $vigenciaAnterior = $this->vigencia($registro);
            $hoje = Convenio::hoje();
            $base = $anterior === StatusConvenio::ATIVO ? $registro->data_vencimento : $hoje;
            $registro->update([
                'status' => StatusConvenio::ATIVO,
                'data_inicio' => $anterior === StatusConvenio::ATIVO ? $registro->data_inicio->toDateString() : $hoje->toDateString(),
                'data_vencimento' => $base->addYearsNoOverflow(5)->toDateString(),
            ]);
            $empresa->update(['status_convenio' => $registro->status]);
            $historico = $this->convenios->registrar($registro, $autor->id, 'renovacao', $anterior,
                dados: ['anterior' => $vigenciaAnterior, ...$this->vigencia($registro)], documentoId: $arquivo->id);

            return [$registro, $historico];
        });
        $this->notificar($historico);

        return $registro;
    }

    private function decidir(Convenio $convenio, User $autor, Closure $operacao): Convenio
    {
        [$registro, $historico] = DB::transaction(function () use ($convenio, $autor, $operacao): array {
            [$empresa, $registro] = $this->convenios->bloquear($convenio);
            if ($registro->status !== StatusConvenio::PENDENTE_ANALISE) {
                throw ValidationException::withMessages(['status' => 'Só é possível decidir sobre convênios pendentes de análise.']);
            }
            $historico = $operacao($registro, $autor);
            $empresa->update(['status_convenio' => $registro->status]);

            return [$registro, $historico];
        }, attempts: 3);
        $this->notificar($historico);

        return $registro;
    }

    private function vigencia(Convenio $convenio): array
    {
        return [
            'data_inicio' => $convenio->data_inicio?->toDateString(),
            'data_vencimento' => $convenio->data_vencimento?->toDateString(),
        ];
    }

    private function notificar(HistoricoConvenio $historico): void
    {
        if (EmpresaConcedente::query()->whereKey($historico->convenio->empresa_id)->whereNotNull('user_id')->exists()) {
            NotificarDecisaoConvenioJob::dispatch($historico->id)->afterCommit();
        }
    }
}
