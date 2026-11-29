<!doctype html>
<html lang="pt-BR">
<meta charset="utf-8">
<title>SAGE — Atualização do convênio</title>
<body>
<h1>Atualização do convênio #{{ $registro->convenio_id }}</h1>
<p>Olá, {{ $representante }}.</p>
@switch($registro->acao)
    @case('devolucao')
        <p>A Direção solicitou correções na sua proposta:</p>
        @if ($registro->itens_pendencia)
        <ul>
        @foreach($registro->itens_pendencia as $item)
            <li>{{ $item }}</li>
        @endforeach
        </ul>
        @endif
        <p>{{ $registro->parecer }}</p>
        <p>Corrija as pendências antes de reenviar a proposta. Em caso de dúvida, procure o Núcleo de Estágio.</p>
        @break
    @case('rejeicao')
        <p>A Direção rejeitou a proposta: {{ $registro->parecer }}</p>
        @break
    @default
        <p>O convênio foi {{ $registro->acao === 'renovacao' ? 'renovado' : 'homologado' }}. Vencimento: {{ \Carbon\CarbonImmutable::parse($registro->dados['data_vencimento'])->format('d/m/Y') }}.</p>
@endswitch
<p><a href="{{ $url }}">Acessar o painel da empresa no SAGE</a></p>
<p>IFNMG — Campus Almenara</p>
</body>
</html>
