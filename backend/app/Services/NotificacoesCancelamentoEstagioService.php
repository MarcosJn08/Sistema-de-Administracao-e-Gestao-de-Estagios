<?php

namespace App\Services;

use App\Models\Estagio;
use App\Notifications\EstagioCanceladoDesvioFuncaoNotification;
use Illuminate\Support\Facades\DB;
use Throwable;

class NotificacoesCancelamentoEstagioService
{
    private const TABELA = 'notificacoes_cancelamento_estagio';

    public function registrar(int $estagioId): void
    {
        DB::table(self::TABELA)->insert(['estagio_id' => $estagioId, 'criado_em' => now()]);
    }

    public function processar(int $estagioId): bool
    {
        try {
            return DB::transaction(function () use ($estagioId): bool {
                $pendencia = DB::table(self::TABELA)->where('estagio_id', $estagioId);
                $registro = $pendencia->lockForUpdate()->first();
                if (! $registro || $registro->processado_em !== null) {
                    return false;
                }

                $estagio = Estagio::with('aluno.usuario')->findOrFail($estagioId);
                // Se a fila falhar, não marque como processada. Com a fila padrão, o job e a marca usam a mesma transação.
                $estagio->aluno->usuario?->notify((new EstagioCanceladoDesvioFuncaoNotification($estagioId))->beforeCommit());
                $pendencia->update(['processado_em' => now()]);

                return true;
            });
        } catch (Throwable $erro) {
            report($erro);

            return false;
        }
    }

    public function reprocessarPendentes(): int
    {
        $processadas = 0;
        $pendentes = DB::table(self::TABELA)->whereNull('processado_em')->select('estagio_id');
        $pendentes->chunkById(100, function ($lote) use (&$processadas): void {
            foreach ($lote as $registro) {
                $processadas += (int) $this->processar($registro->estagio_id);
            }
        }, 'estagio_id');

        return $processadas;
    }
}
