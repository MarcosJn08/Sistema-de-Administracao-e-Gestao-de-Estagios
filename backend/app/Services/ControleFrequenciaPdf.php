<?php

namespace App\Services;

use App\Models\Estagio;
use Dompdf\Dompdf;

class ControleFrequenciaPdf
{
    public function gerar(Estagio $estagio): string
    {
        $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans']);
        $pdf->loadHtml(view('pdf.controle-frequencia', [
            'estagio' => $estagio->loadMissing('aluno.usuario', 'aluno.turma', 'empresa', 'supervisor'),
            'frequencias' => $estagio->frequencias()->where('assinado_supervisor', true)->orderBy('data')->get(),
        ])->render());
        $pdf->setPaper('a4');
        $pdf->render();

        return $pdf->output();
    }
}
