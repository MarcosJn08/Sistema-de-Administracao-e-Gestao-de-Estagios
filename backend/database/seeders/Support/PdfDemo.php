<?php

namespace Database\Seeders\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class PdfDemo
{
    public static function conteudo(string $rotulo): string
    {
        $texto = strtr($rotulo, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
        $stream = "BT /F1 15 Tf 48 750 Td ({$texto}) Tj ET\n";
        $objetos = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}endstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $referencias = "0000000000 65535 f \n";
        foreach ($objetos as $indice => $objeto) {
            $referencias .= sprintf("%010d 00000 n \n", strlen($pdf));
            $numero = $indice + 1;
            $pdf .= "{$numero} 0 obj\n{$objeto}\nendobj\n";
        }
        $inicioXref = strlen($pdf);

        return $pdf."xref\n0 6\n{$referencias}trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$inicioXref}\n%%EOF\n";
    }

    /** @param list<string> $gravados */
    public static function gravar(string $diretorio, string $conteudo, array &$gravados): string
    {
        $path = $diretorio.'/'.Str::uuid().'.pdf';
        $gravados[] = $path;
        if (! Storage::disk('local')->put($path, $conteudo)) {
            throw new RuntimeException('Não foi possível gravar um PDF de demonstração no disco privado.');
        }

        return $path;
    }
}
