<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Solicitação de convênio de estágio</title>
    <style>
        @page { margin: 42px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #172033; line-height: 1.45; }
        h1 { font-size: 17pt; margin: 4px 0 16px; }
        h2 { font-size: 12pt; margin: 20px 0 5px; }
        p { margin: 5px 0; overflow-wrap: break-word; }
        .instituicao { color: #176639; font-weight: bold; }
        .aviso { border: 1px solid #d6e6da; padding: 10px; margin: 20px 0; }
        .assinatura { margin: 52px auto 0; width: 75%; text-align: center; border-top: 1px solid #334155; padding-top: 6px; }
    </style>
</head>
<body>
    <p class="instituicao">IFNMG – Campus Almenara · SAGE</p>
    <h1>Solicitação de convênio de estágio</h1>
    <p>Ao Núcleo de Estágio,</p>
    <p>Solicito a análise do cadastro abaixo para formalização de convênio de estágio.</p>
    <h2>Concedente</h2>
    <p><strong>{{ $dados['tipo'] === 'fisica' ? 'Nome' : 'Razão social' }}:</strong> {{ $dados['razao_social'] }}</p>
    @if (!empty($dados['nome_fantasia']))
        <p><strong>Nome fantasia:</strong> {{ $dados['nome_fantasia'] }}</p>
    @endif
    <p><strong>{{ $dados['tipo'] === 'fisica' ? 'CPF' : 'CNPJ' }}:</strong> {{ $dados['cnpj_cpf'] }}</p>
    <p><strong>Atividade:</strong> {{ $dados['ramo_atividade'] }}</p>
    <p><strong>Endereço:</strong> {{ $dados['endereco'] }} – {{ $dados['cidade'] }}/{{ $dados['estado'] }} – CEP {{ $dados['cep'] }}</p>
    <p><strong>Contato:</strong> {{ $dados['email'] }} · {{ $dados['telefone'] }}</p>
    <p><strong>Período pretendido:</strong> {{ $inicio }} a {{ $fim }}</p>
    @if ($dados['tipo'] === 'juridica')
        <p><strong>Representante legal:</strong> {{ $dados['representante_legal'] }}</p>
    @endif
    <h2>Supervisor indicado</h2>
    <p><strong>Nome e cargo:</strong> {{ $dados['supervisor_nome'] }} – {{ $dados['supervisor_cargo'] }}</p>
    <p><strong>E-mail:</strong> {{ $dados['supervisor_email'] }}</p>
    <p class="aviso">Este documento é uma solicitação para análise e não formaliza nem comprova a vigência de um convênio.</p>
    <p>Local e data: _____________________________________________</p>
    <p class="assinatura">{{ $dados['representante_legal'] ?? $dados['razao_social'] }}<br>Assinatura da concedente ou de seu representante legal</p>
</body>
</html>
