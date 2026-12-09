<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />

        <title>{{ $campaign['name'] }}</title>

        <style>
            /*
             * LA HOJA DE CODIGOS de una campana de tarjetas de regalo.
             *
             * Y EL PAPEL es para la TIENDA: lo que sale de aqui se corta en
             * tarjetas, y cada tarjeta es la que el cliente se lleva. Por eso
             * la hoja lleva el codigo de cada tarjeta, el saldo que concede y
             * la caducidad: lo que hace falta para cortar y para saber que
             * vale.
             */
            @page {
                size: A4;
                margin: 10mm;
            }

            * {
                box-sizing: border-box;
            }

            body {
                margin: 0;
                background: #f4f4f5;
                color: #18181b;
                font-family: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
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

            .sheet {
                width: 190mm;
                margin: 1rem auto;
                padding: 10mm;
                background: #ffffff;
                box-shadow: 0 1px 3px rgb(0 0 0 / 20%);
            }

            .sheet h1 {
                margin: 0 0 0.25rem;
                font-size: 16pt;
            }

            .sheet__header {
                margin: 0 0 1rem;
                color: #52525b;
                font-size: 9pt;
            }

            .cards {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 4mm;
            }

            .card {
                border: 1px dashed #a1a1aa;
                border-radius: 0.375rem;
                padding: 3mm;
                text-align: center;
            }

            .card__code {
                font-family: ui-monospace, 'SFMono-Regular', Menlo, Consolas, monospace;
                font-size: 11pt;
                font-weight: 700;
                letter-spacing: 0.05em;
            }

            .card__value {
                margin-top: 0.5rem;
                font-size: 10pt;
            }

            /*
             * EL CODIGO DE BARRAS de cada tarjeta: lo que se corta de la hoja
             * es escaneable, y el cajero no teclea.
             */
            .card__barcode {
                margin-top: 0.25rem;
            }

            .card__barcode svg {
                width: 100%;
                height: auto;
            }

            .card__expiry {
                color: #52525b;
                font-size: 8pt;
            }

            .sheet__footer {
                margin-top: 1rem;
                color: #52525b;
                font-size: 8pt;
            }

            @media print {
                body {
                    background: #ffffff;
                }

                .toolbar {
                    display: none;
                }

                .sheet {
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

            <a href="{{ url('/campanas') }}">Back to campaigns</a>

            <span>
                {{ $campaign['name'] }}
                &middot; {{ count($codes) }} cards
            </span>
        </div>

        <main class="sheet">
            <h1>{{ $campaign['name'] }}</h1>

            <p class="sheet__header">
                Grants {{ $campaign['granted_amount'] }}
                @if ($campaign['expires_at'])
                    &middot; Expires {{ $campaign['expires_at'] }}
                @endif
                &middot; Promotion category {{ $campaign['promotion_category']['name'] }}
            </p>

            <div class="cards">
                @foreach ($codes as $codigo)
                    <div class="card">
                        <div class="card__code">{{ $codigo }}</div>

                        <div class="card__barcode">{!! $barcodes[$codigo] !!}</div>

                        <div class="card__value">{{ $campaign['granted_amount'] }}</div>
                        <div class="card__expiry">
                            @if ($campaign['expires_at'])
                                Expires {{ $campaign['expires_at'] }}
                            @else
                                No expiry
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <p class="sheet__footer">
                {{ count($codes) }} cards
                &middot; {{ $campaign['sold'] }} sold
                &middot; {{ $campaign['pending'] }} pending
            </p>
        </main>
    </body>
</html>
