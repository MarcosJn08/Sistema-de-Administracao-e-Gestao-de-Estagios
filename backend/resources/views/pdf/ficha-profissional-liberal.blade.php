<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><style>
@page{margin:35px}body{font:10pt DejaVu Sans,sans-serif;line-height:1.45}h1{text-align:center;font-size:15pt}.linha{border-bottom:1px solid #aaa;padding:5px 0}.assinatura{margin-top:45px;text-align:center}
</style></head><body>
<h1>FICHA CADASTRAL DO PROFISSIONAL LIBERAL<br>PARA OFERECIMENTO DE ESTÁGIO</h1>
<div class="linha"><b>Nome:</b> {{ $dados['razao_social'] }} &nbsp; <b>Habilitação profissional:</b> {{ $dados['habilitacao'] }}</div>
<div class="linha"><b>CPF:</b> {{ $dados['cnpj_cpf'] }} &nbsp; <b>Conselho de classe:</b> {{ $dados['conselho_fiscalizacao'] }} &nbsp; <b>Nº registro:</b> {{ $dados['numero_registro'] }}</div>
<div class="linha"><b>Rua / Av. / Pça:</b> {{ $dados['endereco'] }} &nbsp; <b>Nº:</b> {{ $dados['numero'] }} &nbsp; <b>Bairro:</b> {{ $dados['bairro'] }}</div>
<div class="linha"><b>Cidade:</b> {{ $dados['cidade'] }} &nbsp; <b>CEP:</b> {{ $dados['cep'] }} &nbsp; <b>UF:</b> {{ $dados['estado'] }}</div>
<div class="linha"><b>Telefone:</b> {{ $dados['telefone'] }} &nbsp; <b>Fax:</b> {{ $dados['fax'] ?? '—' }} &nbsp; <b>E-mail:</b> {{ $dados['email'] }}</div>
<div class="linha"><b>Ramo de atividade:</b> {{ $dados['ramo_atividade'] }}</div>
<p><b>Poderá oferecer estágio para alunos dos seguintes cursos:</b></p>
@foreach (['Técnico em Informática', 'Tecnologia em Análise e Desenvolvimento de Sistemas', 'Técnico em Agropecuária', 'Bacharelado em Agronomia', 'Técnico em Zootecnia', 'Tecnologia em Processos Gerenciais', 'Técnico em Enfermagem', 'Técnico em Administração'] as $curso)
<div>{{ in_array($curso, $dados['cursos_ofertados']) ? '(X)' : '( )' }} {{ $curso }}</div>
@endforeach
<p><b>Nº de estagiários que poderá supervisionar (até 10):</b> {{ $dados['limite_estagiarios'] }}</p>
<p><b>Período do ano em que poderá oferecer estágio:</b> {{ $dados['periodo_oferta'] }}</p>
<p><b>Benefícios:</b> Remuneração {{ $dados['remuneracao'] ? 'Sim' : 'Não' }}; Alimentação {{ $dados['alimentacao'] ? 'Sim' : 'Não' }}; Hospedagem {{ $dados['hospedagem'] ? 'Sim' : 'Não' }}; Transporte {{ $dados['transporte'] ? 'Sim' : 'Não' }}.</p>
<p><b>Período pretendido:</b> {{ $inicio }} a {{ $fim }}</p>
<p><b>Local e data:</b> {{ $dados['cidade'] }}/{{ $dados['estado'] }}, {{ date('d/m/Y') }}</p>
<div class="assinatura">_________________________________________________<br>Assinatura do profissional liberal</div>
</body></html>
