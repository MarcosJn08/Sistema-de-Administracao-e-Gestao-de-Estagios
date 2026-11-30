<?php

namespace App\Services;

use App\Enums\StatusDocumento;
use App\Enums\TipoDocumento;
use App\Events\CicloDocumentoRegistrado;
use App\Models\Documento;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CicloDocumento
{
    public function validarAnalise(Request $request, array $extras = [], bool $statusObrigatorio = true): array
    {
        $status = $request->input('status');
        $normalizado = is_string($status) ? match (mb_strtolower($status)) {
            'aprovado', 'deferido' => 'DEFERIDO',
            'rejeitado' => 'REJEITADO',
            'necessita_correcao', 'correcao_solicitada', 'necessita_ajustes' => 'NECESSITA_AJUSTES',
            default => $status,
        } : $status;
        $campo = $request->routeIs('documentos.analise') ? 'motivo' : 'observacoes';
        $campos = [$campo => $request->input('motivo', $request->input('observacao', $request->input('observacoes')))];
        if ($request->exists('status')) {
            $campos['status'] = $normalizado;
        }
        $request->merge($campos);

        $dados = $request->validate([
            'status' => [$statusObrigatorio ? 'required' : 'sometimes', 'in:DEFERIDO,NECESSITA_AJUSTES,REJEITADO'],
            $campo => ['nullable', 'string', 'max:2000', 'required_if:status,NECESSITA_AJUSTES,REJEITADO',
                ...(in_array($normalizado, ['NECESSITA_AJUSTES', 'REJEITADO'], true) ? ['min:10'] : [])],
            'prazo_reenvio' => ['exclude_unless:status,NECESSITA_AJUSTES', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            ...$extras,
        ]);
        if ($campo !== 'observacoes') {
            $dados['observacoes'] = $dados[$campo] ?? null;
            unset($dados[$campo]);
        }

        return $dados;
    }

    public function categoria(Documento $documento): string
    {
        return DocumentosEstagio::NOMES[$documento->tipo->value] ?? match ($documento->tipo) {
            TipoDocumento::FICHA_MATRICULA => 'Ficha de matrícula de estágio',
            TipoDocumento::RELATORIO_PARCIAL => 'Relatório parcial',
            TipoDocumento::RELATORIO_FINAL => 'Relatório final',
            TipoDocumento::FOLHA_FREQUENCIA => 'Folha de frequência',
            default => $documento->tipo->value,
        };
    }

    public function destinatario(Documento $documento, bool $correcao = false): ?int
    {
        if ($documento->aluno_id && ! $documento->estagio_id) {
            return $documento->aluno?->usuario_id;
        }
        $estagio = $documento->estagio;
        $aluno = $estagio?->aluno?->usuario_id;

        if ($correcao) {
            switch ($documento->etapa) {
                case 'aluno': return $aluno;
                case 'empresa':
                    $vinculados = [$estagio?->empresa?->user_id, $estagio?->supervisor?->usuario_id];

                    return $documento->enviado_por && in_array($documento->enviado_por, $vinculados, true)
                        ? $documento->enviado_por
                        : ($vinculados[0] ?? $vinculados[1]);
                case 'orientador': return $estagio?->orientador?->usuario_id;
            }
        }

        $autor = $documento->enviado_por ? User::find($documento->enviado_por) : null;

        return $autor && ! $autor->temPerfil('DIRETOR') ? $autor->id : $aluno;
    }

    public function registrar(Documento $documento, int $autor, ?string $template = null, ?int $destinatario = null): void
    {
        $agora = now();
        DB::table('historico_documentos')->insert([
            'documento_id' => $documento->id, 'usuario_id' => $autor, 'status' => $documento->status->value,
            'observacoes' => $documento->observacoes, 'created_at' => $agora,
        ]);

        if ($template === null) {
            return;
        }
        $destinatario ??= $this->destinatario($documento, $template === 'correcao_solicitada');
        if ($destinatario !== null) {
            event(new CicloDocumentoRegistrado(
                $documento->id, $destinatario, $template, $this->categoria($documento), $documento->arquivo_nome,
                $agora->timezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i').' (horário de Brasília)',
                $documento->observacoes, $documento->prazo_reenvio?->format('d/m/Y'),
                $documento->status !== StatusDocumento::PENDENTE,
            ));
        }
    }

    public function templateAnalise(StatusDocumento $status): ?string
    {
        return match ($status) {
            StatusDocumento::DEFERIDO => 'aprovado',
            StatusDocumento::NECESSITA_AJUSTES => 'correcao_solicitada',
            StatusDocumento::REJEITADO => 'rejeitado',
            default => null,
        };
    }
}
