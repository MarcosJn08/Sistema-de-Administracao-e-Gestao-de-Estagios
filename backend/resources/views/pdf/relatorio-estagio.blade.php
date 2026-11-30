<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><style>
@page { margin: 20mm 22mm; }
body { font-family: 'DejaVu Sans', sans-serif; font-size: 11pt; line-height: 1.55; }
.capa { text-align: center; page-break-after: always; }
.capa h1 { margin-top: 65mm; font-size: 16pt; }
.capa .rodape { margin-top: 65mm; }
h2 { font-size: 13pt; margin-top: 16mm; page-break-after: avoid; }
p { text-align: justify; white-space: pre-wrap; }
.pagina { page-break-before: always; }
.assinatura { width: 65%; margin: 40mm auto 0; border-top: 1px solid; text-align: center; }
</style></head><body>
@php($valores = array_column($campos, 'valor', 'rotulo'))
<div class="capa"><strong>{{ mb_strtoupper($valores['Estagiário'] ?? 'Nome do aluno') }}</strong><h1>RELATÓRIO DE ESTÁGIO SUPERVISIONADO</h1><div class="rodape">ALMENARA<br>{{ now()->year }}</div></div>
<div><h1>RELATÓRIO DE ESTÁGIO SUPERVISIONADO</h1>
<p>Relatório de Estágio Supervisionado do curso {{ $valores['Curso'] ?? '________' }} do Instituto Federal do Norte de Minas Gerais — Campus Almenara, sob a orientação de {{ $valores['Orientador'] ?? '________' }}. O estágio foi realizado em {{ $valores['Empresa concedente'] ?? '________' }} e teve duração de {{ $valores['Carga horária realizada'] ?? '0' }} horas.</p>
<div class="rodape" style="text-align:center;margin-top:80mm">ALMENARA<br>{{ now()->year }}</div></div>
<div class="pagina"><h1>RELATÓRIO DE ESTÁGIO SUPERVISIONADO</h1><p>{{ $valores['Estagiário'] ?? '' }}</p><div class="assinatura">Professor(a) orientador(a)</div><p style="text-align:center">( &nbsp; ) APROVADO &nbsp; ( &nbsp; ) REPROVADO</p></div>
<div class="pagina"><h2>SUMÁRIO</h2><ol><li>Introdução</li><li>Apresentação da empresa</li><li>Atividades desenvolvidas no estágio</li><li>Considerações finais</li><li>Cronograma de estágio</li><li>Anexos</li></ol></div>
<section class="pagina"><h2>INTRODUÇÃO</h2><p>{{ $valores['Introdução'] ?? 'A preencher.' }}</p></section>
<section class="pagina"><h2>APRESENTAÇÃO DA EMPRESA</h2>
<p><strong>Empresa:</strong> {{ $valores['Empresa concedente'] ?? '________' }}<br><strong>Endereço:</strong> {{ $valores['Endereço da empresa'] ?? '________' }}</p>
@foreach (['Histórico da empresa', 'Número aproximado de funcionários', 'Ramo de atividade', 'Principais produtos ou serviços', 'Missão da empresa', 'Visão da empresa', 'Valores da empresa'] as $campo)
<h3>{{ $campo }}</h3><p>{{ $valores[$campo] ?? 'A preencher.' }}</p>
@endforeach</section>
@foreach (['Atividades desenvolvidas no estágio', 'Considerações finais', 'Cronograma de estágio', 'Anexos (descrição opcional)'] as $secao)
<section class="pagina"><h2>{{ mb_strtoupper($secao) }}</h2><p>{{ $valores[$secao] ?? 'A preencher.' }}</p></section>
@endforeach
</body></html>
