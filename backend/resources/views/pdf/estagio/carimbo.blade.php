<section style="margin: 14pt 0; padding: 10pt; border: 1pt solid #24633f; page-break-inside: avoid;">
    <table style="width: 100%; font-size: 8pt;">
        <tr>
            <td style="width: 72pt; vertical-align: middle;">
                <img src="{{ $validacao['qr'] }}" alt="QR Code para validação" width="84" height="84">
            </td>
            <td>
                <strong>Carimbo eletrônico de emissão · SAGE</strong><br>
                Registro: {{ $validacao['registro'] }}<br>
                Emitido em: {{ $validacao['emitido_em'] }}<br>
                Código de verificação: {{ $validacao['hash'] }}<br>
                <a href="{{ $validacao['url'] }}">Consultar no validador público</a>
            </td>
        </tr>
    </table>
</section>
