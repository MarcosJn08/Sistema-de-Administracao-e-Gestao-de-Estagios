<?php

namespace App\Services;

use App\Models\DocumentoEmpresa;
use App\Models\EmpresaConcedente;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ArquivosEmpresaService
{
    public function emTransacao(callable $operacao): mixed
    {
        $gravados = [];

        try {
            return DB::transaction(function () use ($operacao, &$gravados): mixed {
                return $operacao($gravados);
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($gravados);

            throw $error;
        }
    }

    /** @param list<string> $gravados */
    public function salvar(EmpresaConcedente $empresa, string $tipo, UploadedFile $arquivo, array &$gravados): DocumentoEmpresa
    {
        $mime = $arquivo->getMimeType();
        $sha256 = hash_file('sha256', $arquivo->getPathname());
        if ($mime === null || $sha256 === false) {
            throw new RuntimeException('Não foi possível ler o documento da empresa.');
        }
        $path = $arquivo->store("documentos_empresa/{$empresa->id}", 'local');

        if (! $path) {
            throw new RuntimeException('Não foi possível armazenar o documento da empresa.');
        }
        $gravados[] = $path;

        return $empresa->documentosCadastro()->create([
            'tipo' => $tipo,
            'path' => $path,
            'mime' => $mime,
            'tamanho' => $arquivo->getSize(),
            'sha256' => $sha256,
        ]);
    }
}
