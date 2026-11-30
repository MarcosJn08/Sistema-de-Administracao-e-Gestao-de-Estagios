@extends('emails.layout')

@section('conteudo')
<p style="margin:0 0 16px;font-size:16px;line-height:25px;">Olá, {{ $nome }}.</p>
<p style="margin:0 0 20px;font-size:16px;line-height:25px;"><strong>{{ $evento->categoria }}</strong> · Documento #{{ $evento->documentoId }}
    @if ($evento->arquivo)
        <br>Arquivo: {{ $evento->arquivo }}
    @endif
</p>
@switch($evento->template)
    @case('aprovado')
        <p style="margin:0;font-size:16px;line-height:25px;">Seu documento foi aprovado em {{ $evento->data }} e está regular no SAGE.</p>
        @break
    @case('correcao_solicitada')
        <p style="margin:0 0 8px;font-size:16px;line-height:25px;">Foram solicitadas correções em {{ $evento->data }}:</p>
        <p style="margin:0 0 20px;font-size:16px;line-height:25px;white-space:pre-wrap;">{{ $evento->motivo }}</p>
        @if ($evento->prazo)
            <p style="margin:0 0 20px;font-size:16px;line-height:25px;"><strong>Prazo para reenvio:</strong> {{ $evento->prazo }}.</p>
        @endif
        @include('emails.botao', ['textoBotao' => 'Corrigir e reenviar documento'])
        @break
    @case('rejeitado')
        <p style="margin:0 0 8px;font-size:16px;line-height:25px;">Seu documento não foi aceito em {{ $evento->data }}. O envio foi encerrado.</p>
        <p style="margin:0 0 20px;font-size:16px;line-height:25px;white-space:pre-wrap;">{{ $evento->motivo }}</p>
        <p style="margin:0;font-size:14px;line-height:22px;color:#647068;">Se tiver dúvidas, procure o Núcleo de Estágio do IFNMG — Campus Almenara.</p>
        @break
    @default
        <p style="margin:0;font-size:16px;line-height:25px;">Seu {{ $evento->template === 'reenvio' ? 'reenvio' : 'envio' }} foi recebido em {{ $evento->data }}
            e {{ $evento->emAnalise ? 'entrou na fila de análise' : 'foi encaminhado para a próxima etapa de preparação do documento' }}.</p>
@endswitch
@endsection
