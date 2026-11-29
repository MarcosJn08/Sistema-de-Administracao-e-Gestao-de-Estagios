<?php

namespace App\Services;

use App\Models\Candidatura;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArquivosCandidaturaService
{
    public function salvarCurriculo(UploadedFile $curriculo, array &$gravados): string
    {
        return $this->salvar($curriculo, 'curriculos', 'pdf', $gravados);
    }

    public function salvarAnexo(Candidatura $candidatura, UploadedFile $arquivo, array &$gravados): void
    {
        $extensao = strtolower($arquivo->getClientOriginalExtension());
        $path = $this->salvar($arquivo, "curriculos/anexos/{$candidatura->id}", $extensao, $gravados);
        $nome = pathinfo(basename(str_replace('\\', '/', $arquivo->getClientOriginalName())), PATHINFO_FILENAME);
        $nome = trim(preg_replace('/[[:cntrl:]:%]/u', '_', $nome) ?? '');

        $candidatura->anexos()->create([
            'nome' => Str::limit($nome ?: 'anexo', 220, '').'.'.$extensao,
            'path' => $path,
            'mime' => $arquivo->getMimeType(),
            'tamanho' => $arquivo->getSize(),
        ]);
    }

    public function baixarCurriculo(Candidatura $candidatura): StreamedResponse
    {
        $path = $candidatura->curriculo_path;
        abort_unless($path !== null && str_starts_with($path, 'curriculos/') && ! str_starts_with($path, 'curriculos/anexos/')
            && ! str_contains($path, '\\') && ! in_array('..', explode('/', $path), true), 404);

        return $this->baixar($path, 'curriculo.pdf', 'application/pdf');
    }

    public function baixarAnexo(Candidatura $candidatura, string $id): StreamedResponse
    {
        $anexo = $candidatura->anexos()->findOrFail($id);
        abort_unless(dirname($anexo->path) === "curriculos/anexos/{$candidatura->id}", 404);

        return $this->baixar($anexo->path, $anexo->nome, $anexo->mime);
    }

    private function salvar(UploadedFile $arquivo, string $pasta, string $extensao, array &$gravados): string
    {
        $nome = Str::uuid().'.'.$extensao;
        $gravados[] = "$pasta/$nome";
        $path = $arquivo->storeAs($pasta, $nome, 'local');
        if (! $path) {
            throw new RuntimeException('Não foi possível armazenar um arquivo da candidatura.');
        }

        return $path;
    }

    private function baixar(string $path, string $nome, string $mime): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, $nome, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
