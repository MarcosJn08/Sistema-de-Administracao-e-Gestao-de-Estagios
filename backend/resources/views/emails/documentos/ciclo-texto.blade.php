SAGE — {{ $titulo }}

Olá, {{ $nome }}.

{{ $evento->categoria }} · Documento #{{ $evento->documentoId }}
@if ($evento->arquivo)
Arquivo: {{ $evento->arquivo }}
@endif

@switch($evento->template)
    @case('aprovado')
Seu documento foi aprovado em {{ $evento->data }} e está regular no SAGE.
        @break
    @case('correcao_solicitada')
Foram solicitadas correções em {{ $evento->data }}:

{!! $evento->motivo !!}

        @if ($evento->prazo)
Prazo para reenvio: {{ $evento->prazo }}.
        @endif
Corrigir e reenviar documento: {{ $url }}
        @break
    @case('rejeitado')
Seu documento não foi aceito em {{ $evento->data }}. O envio foi encerrado.

{!! $evento->motivo !!}

Se tiver dúvidas, procure o Núcleo de Estágio do IFNMG — Campus Almenara.
        @break
    @default
Seu {{ $evento->template === 'reenvio' ? 'reenvio' : 'envio' }} foi recebido em {{ $evento->data }}
e {{ $evento->emAnalise ? 'entrou na fila de análise' : 'foi encaminhado para a próxima etapa de preparação do documento' }}.
@endswitch

IFNMG Campus Almenara
