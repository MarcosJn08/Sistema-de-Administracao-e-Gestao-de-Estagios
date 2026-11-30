<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 25mm; }
        body { font: 11pt 'DejaVu Sans', sans-serif; color: #17251c; }
        header { text-align: center; padding-bottom: 12pt; border-bottom: 2pt solid #24633f; }
        h1 { font-size: 18pt; margin: 30pt 0; text-align: center; }
        p { line-height: 1.55; }
        section { margin-top: 30pt; }
    </style>
</head>
<body>
    <header>
        <strong>Instituto Federal do Norte de Minas Gerais</strong><br>
        Campus Almenara · Núcleo de Estágio
    </header>
    <h1>Certidão de Carga Horária Concluída</h1>
    <p>Certificamos que <strong>{{ $dados['discente'] }}</strong>, matrícula {{ $dados['matricula'] }},
        do curso {{ $dados['curso'] }}, concluiu o estágio na concedente {{ $dados['empresa'] }}
        @if ($dados['inicio'] && $dados['termino'])
            no período de {{ $dados['inicio'] }} a {{ $dados['termino'] }}
        @endif.
        A Direção homologou <strong>{{ number_format((float) $dados['horas_validadas'], 2, ',', '.') }} horas</strong>
        de estágio em {{ \Carbon\CarbonImmutable::parse($dados['homologado_em'])->timezone('America/Sao_Paulo')->format('d/m/Y') }}.
    </p>
    @include('pdf.estagio.carimbo', ['validacao' => $validacao])
</body>
</html>
