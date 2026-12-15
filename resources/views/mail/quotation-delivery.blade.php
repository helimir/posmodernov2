<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <title>Quotation {{ $referenceNo }}</title>
    </head>

    <body style="font-family: ui-sans-serif, system-ui, sans-serif; color: #18181b; margin: 0; padding: 24px;">
        <p>Hello {{ $recipientName }},</p>

        <p>
            Here is your quotation from <strong>{{ $storeName }}</strong>, number <strong>{{ $referenceNo }}</strong>.
        </p>

        <table cellpadding="4" style="border-collapse: collapse; margin: 16px 0;">
            <tr>
                <td style="border: 1px solid #e4e4e7; padding: 4px 12px;">Quotation</td>
                <td style="border: 1px solid #e4e4e7; padding: 4px 12px;">{{ $referenceNo }}</td>
            </tr>

            <tr>
                <td style="border: 1px solid #e4e4e7; padding: 4px 12px;">Total</td>
                <td style="border: 1px solid #e4e4e7; padding: 4px 12px;">
                    {{ $total }}@if ($currencyCode !== null) {{ $currencyCode }} @endif
                </td>
            </tr>

            <tr>
                <td style="border: 1px solid #e4e4e7; padding: 4px 12px;">Valid until</td>
                <td style="border: 1px solid #e4e4e7; padding: 4px 12px;">{{ $validUntil }}</td>
            </tr>
        </table>

        <p>
            You can see and print your quotation here:<br />
            <a href="{{ $documentUrl }}">{{ $documentUrl }}</a>
        </p>

        <p style="color: #52525b; font-size: 12px;">
            The quotation is not attached to this message: this link is the quotation, and it expires.
        </p>
    </body>
</html>
