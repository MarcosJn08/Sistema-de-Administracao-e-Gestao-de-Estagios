<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 22mm; }
        body { font: 11pt 'DejaVu Sans', sans-serif; color: #17251c; }
    </style>
</head>
<body>
    <p><strong>IFNMG · Campus Almenara · Núcleo de Estágio</strong></p>
    <h1>Comprovante de autenticidade do TCE</h1>
    <p>Discente: <strong>{{ $dados['discente'] }}</strong> · {{ $dados['curso'] }}</p>
    <p>Este comprovante identifica a via do Termo de Compromisso de Estágio arquivada pelo SAGE.
        Não substitui o termo nem suas assinaturas.</p>
    <p>SHA-256 do PDF original: {{ $sha256 }}</p>
    @include('pdf.estagio.carimbo', ['validacao' => $validacao])
</body>
</html>
