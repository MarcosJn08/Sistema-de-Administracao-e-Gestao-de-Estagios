<!doctype html>
<html lang="pt-BR">
<meta charset="utf-8">
<title>SAGE — Atualização do convênio</title>
<body>
<h1>Atualização do convênio #{{ $registro->convenio_id }}</h1>
<p>Olá, {{ $representante }}.</p>
@switch($registro->acao)
    @case('devolucao')
        <p>A Direção solicitou correções na sua proposta. Entre no SAGE para consultar o parecer
        e as pendências antes de reenviar a documentação.</p>
        @break
    @case('rejeicao')
        <p>A Direção rejeitou a proposta.</p>
        <p>Entre com a mesma conta para consultar o parecer e, se desejar, iniciar uma nova tentativa enviando a documentação corrigida.</p>
        @break
    @default
        <p>O convênio foi {{ $registro->acao === 'renovacao' ? 'renovado' : 'homologado' }}. Vencimento: {{ \Carbon\CarbonImmutable::parse($registro->dados['data_vencimento'])->format('d/m/Y') }}.</p>
@endswitch
<p><a href="{{ $url }}">Conferir situação do convênio no SAGE</a></p>
<p>IFNMG — Campus Almenara</p>
</body>
</html>
