<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <title>{{ $denomination }} {{ $documentNumber }}</title>
    </head>

    <body style="font-family: ui-sans-serif, system-ui, sans-serif; color: #18181b; margin: 0; padding: 24px;">
        <p>Hello {{ $recipientName }},</p>

        <p>
            Here is your {{ $denomination }}, number <strong>{{ $documentNumber }}</strong>.
        </p>

        <table cellpadding="4" style="border-collapse: collapse; margin: 16px 0;">
            <tr>
                <td style="border: 1px solid #e4e4e7; padding: 4px 12px;">Document</td>
                <td style="border: 1px solid #e4e4e7; padding: 4px 12px;">{{ $documentNumber }}</td>
            </tr>

            @if ($controlNumber !== null)
                <tr>
                    <td style="border: 1px solid #e4e4e7; padding: 4px 12px;">Control number</td>
                    <td style="border: 1px solid #e4e4e7; padding: 4px 12px;">{{ $controlNumber }}</td>
                </tr>
            @endif

            <tr>
                <td style="border: 1px solid #e4e4e7; padding: 4px 12px;">Total</td>
                <td style="border: 1px solid #e4e4e7; padding: 4px 12px;">
                    {{ $total }}@if ($currencyCode !== null) {{ $currencyCode }} @endif
                </td>
            </tr>
        </table>

        <p>
            You can see and print your receipt here:<br />
            <a href="{{ $consultationUrl }}">{{ $consultationUrl }}</a>
        </p>

        <p style="color: #52525b; font-size: 12px;">
            The receipt is not attached to this message: this link is the receipt.
        </p>
    </body>
</html>
