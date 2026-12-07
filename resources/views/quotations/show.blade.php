<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />

        <title>{{ $denomination }} {{ $documentNumber }}</title>

        <style>
            /*
             * El PAPEL de la impresora TERMICA: 80 mm.
             *
             * Y EL DOCUMENTO ES PARA EL CLIENTE: lo que sale de la tienda se
             * lo lleva el cliente, y por eso el papel lleva su numero, su
             * cliente, su fecha de validez, sus lineas y sus totales.
             */
            @page {
                size: 80mm auto;
                margin: 0;
            }

            * {
                box-sizing: border-box;
            }

            body {
                margin: 0;
                background: #f4f4f5;
                color: #18181b;
                font-family: ui-monospace, 'SFMono-Regular', Menlo, Consolas, monospace;
            }

            .toolbar {
                display: flex;
                gap: 0.5rem;
                align-items: center;
                padding: 0.75rem 1rem;
                background: #ffffff;
                border-bottom: 1px solid #e4e4e7;
            }

            .toolbar button,
            .toolbar a {
                padding: 0.4rem 0.8rem;
                border: 1px solid #d4d4d8;
                border-radius: 0.375rem;
                background: #ffffff;
                color: #18181b;
                font: inherit;
                font-size: 0.875rem;
                text-decoration: none;
                cursor: pointer;
            }

            .toolbar button:hover,
            .toolbar a:hover {
                background: #f4f4f5;
            }

            .paper {
                width: 80mm;
                margin: 1rem auto;
                padding: 4mm 3mm;
                background: #ffffff;
                box-shadow: 0 1px 3px rgb(0 0 0 / 20%);
            }

            .quotation {
                font-size: 8pt;
                line-height: 1.35;
            }

            .quotation h1 {
                margin: 0 0 0.5rem;
                font-size: 11pt;
                text-align: center;
            }

            .quotation__rows {
                width: 100%;
                border-collapse: collapse;
            }

            .quotation__section td {
                padding: 0.3rem 0 0.1rem;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.05em;
            }

            .quotation__cell--label {
                width: 34%;
                vertical-align: top;
            }

            .quotation__cell--value {
                vertical-align: top;
            }

            .quotation__cell--number {
                text-align: right;
                white-space: nowrap;
            }

            .quotation__row--line .quotation__cell--name {
                padding-right: 0.2rem;
            }

            .quotation__row--strong {
                font-weight: 700;
            }

            .quotation__warning {
                margin-top: 0.5rem;
                padding: 0.35rem;
                border: 1px dashed #a1a1aa;
                text-align: center;
                word-break: break-word;
            }

            @media print {
                body {
                    background: #ffffff;
                }

                .toolbar {
                    display: none;
                }

                .paper {
                    width: auto;
                    margin: 0;
                    padding: 0;
                    box-shadow: none;
                }
            }
        </style>
    </head>

    <body>
        <div class="toolbar">
            <button type="button" onclick="window.print()">Print</button>

            @if ($backToQuotations ?? true)
                <a href="{{ url('/cotizaciones') }}">Back to quotations</a>
            @endif

            <span class="quotation__cell--label">
                {{ $denomination }} {{ $documentNumber }}
                &middot; {{ $customerName }}
                &middot; {{ $total }} {{ $currency }}
            </span>
        </div>

        <main class="paper">
            {!! $html !!}
        </main>
    </body>
</html>
