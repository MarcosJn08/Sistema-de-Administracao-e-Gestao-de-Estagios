<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $tituloEmail ?? $titulo }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f8f9fa;color:#29363d;font-family:Arial,sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f8f9fa;">
        <tr>
            <td align="center" style="padding:32px 16px;">
                <!--[if mso]><table role="presentation" width="560" cellspacing="0" cellpadding="0"><tr><td><![endif]-->
                <table role="presentation" align="center" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;border:1px solid #dce6dd;border-radius:12px;background-color:#ffffff;">
                    <tr>
                        <td bgcolor="#1b5e20" style="padding:24px 28px;border-radius:11px 11px 0 0;background-color:#1b5e20;color:#ffffff;">
                            <p style="margin:0;font-size:24px;line-height:30px;font-weight:bold;">SAGE</p>
                            <p style="margin:4px 0 0;font-size:14px;line-height:20px;">Sistema de Administração e Gestão de Estágios</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <h1 style="margin:0 0 16px;color:#29363d;font-size:26px;line-height:32px;">{{ $titulo }}</h1>
                            @yield('conteudo')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 28px;border-top:1px solid #dce6dd;border-radius:0 0 11px 11px;background-color:#f1f7f2;color:#1b5e20;font-size:14px;line-height:20px;">
                            IFNMG Campus Almenara
                        </td>
                    </tr>
                </table>
                <!--[if mso]></td></tr></table><![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
