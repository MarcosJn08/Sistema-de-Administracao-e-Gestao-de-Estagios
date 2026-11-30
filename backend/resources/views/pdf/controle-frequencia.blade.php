<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><style>
@page { margin: 15mm 16mm 19mm; }
body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #222; }
h1 { text-align: center; font-size: 13pt; margin: 14px 0; }
header, footer { text-align: center; font-size: 8pt; }
header { border-bottom: 2px solid #287549; padding-bottom: 7px; }
footer { position: fixed; bottom: -12mm; left: 0; right: 0; border-top: 1px solid #aaa; padding-top: 5px; }
p { margin: 5px 0; }
table { width: 100%; border-collapse: collapse; margin-top: 12px; }
th, td { border: 1px solid #777; padding: 4px; text-align: center; }
th { background: #e8f1eb; }
tr { page-break-inside: avoid; }
.assinatura { margin: 35px auto 0; width: 60%; border-top: 1px solid #222; text-align: center; padding-top: 5px; }
</style></head><body>
<header><strong>INSTITUTO FEDERAL DO NORTE DE MINAS GERAIS</strong><br>Campus Almenara</header>
<h1>CONTROLE DE FREQUÊNCIA</h1>
<p><strong>Estagiário(a):</strong> {{ $estagio->aluno?->usuario?->nome }} &nbsp; <strong>Turma:</strong> {{ $estagio->aluno?->turma?->nome }}</p>
<p><strong>Local do estágio:</strong> {{ $estagio->empresa?->razao_social }} — {{ $estagio->empresa?->endereco_completo }}</p>
<p><strong>Supervisor do estágio (concedente):</strong> {{ $estagio->supervisor?->nome }}</p>
<table><thead><tr><th>Nº</th><th>Data</th><th>Entrada</th><th>Saída</th><th>Entrada</th><th>Saída</th><th>Total</th></tr></thead><tbody>
@for ($i = 0; $i < max(40, $frequencias->count()); $i++)
@php($item = $frequencias->get($i))
<tr><td>{{ $i + 1 }}</td><td>{{ $item?->data?->format('d/m/Y') ?? '___/___/____' }}</td>
<td>{{ $item?->hora_entrada ? substr($item->hora_entrada, 0, 5) : '__:__' }}</td>
<td>{{ $item?->hora_saida ? substr($item->hora_saida, 0, 5) : '__:__' }}</td>
<td>{{ $item?->segunda_entrada ? substr($item->segunda_entrada, 0, 5) : '__:__' }}</td>
<td>{{ $item?->segunda_saida ? substr($item->segunda_saida, 0, 5) : '__:__' }}</td>
<td>{{ $item ? number_format((float) $item->horas_diarias, 2, ',', '.') . ' h' : '____' }}</td></tr>
@endfor
</tbody></table>
<p><strong>Total:</strong> {{ number_format((float) $frequencias->sum('horas_diarias'), 2, ',', '.') }} horas.</p>
<p>Almenara, ____ de __________________ de ________.</p>
<div class="assinatura">Assinatura do Supervisor do Estágio</div>
<footer>Rodovia BR 367 Almenara/Jequitinhonha, km 111, Zona Rural, Almenara-MG - CEP: 39900-000<br>Fone: (038) 3201-3090 - E-mail: comunicacao.almenara@ifnmg.edu.br</footer>
</body></html>
