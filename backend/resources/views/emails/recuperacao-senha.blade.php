@extends('emails.layout', ['titulo' => 'Recuperação de senha', 'tituloEmail' => 'Recuperação de senha do SAGE'])

@section('conteudo')
    <p style="margin:0 0 20px;font-size:16px;line-height:25px;">Você solicitou a recuperação de acesso à sua conta no SAGE. Use o botão abaixo para definir uma nova senha.</p>
    @include('emails.botao', ['textoBotao' => 'Redefinir senha'])
    <p style="margin:20px 0 0;font-size:14px;line-height:22px;color:#647068;">Este link expira <strong>60 minutos</strong> após a solicitação e pode ser utilizado <strong>uma única vez</strong>.</p>
    <p style="margin:8px 0 0;font-size:14px;line-height:22px;color:#647068;">Se você não solicitou a recuperação, ignore este e-mail.</p>
@endsection
