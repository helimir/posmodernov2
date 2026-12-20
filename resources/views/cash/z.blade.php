<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />

        <title>{{ $denomination }} {{ $businessDate }}</title>

        <style>
            @include('partials.thermal-paper')
.z {
                font-size: 8pt;
                line-height: 1.35;
            }

            .z__denomination {
                margin: 0 0 0.5rem;
                font-size: 11pt;
                text-align: center;
            }

            .z__rows {
                width: 100%;
                border-collapse: collapse;
            }

            .z__cell {
                padding: 0.05rem 0;
                vertical-align: top;
            }

            .z__cell--label {
                text-align: left;
            }

            .z__cell--value {
                text-align: right;
                white-space: nowrap;
            }

            .z__cell--number {
                text-align: right;
                white-space: nowrap;
            }

            /*
             * La SECCION: el bloque de filas que viene. No es decoracion:
             * divide el Z en las partes que un lector busca.
             */
            .z__section .z__cell {
                padding-top: 0.4rem;
                border-bottom: 1px solid #d4d4d8;
                font-weight: 700;
                letter-spacing: 0.04em;
                text-transform: uppercase;
                font-size: 6.5pt;
            }

            .z__row--strong .z__cell {
                font-weight: 700;
            }

            /*
             * La FIRMA del Z: el hash partido en varias lineas, porque no
             * cabe en el ancho del papel.
             */
            .z__cell--hash {
                font-family: ui-monospace, 'SFMono-Regular', Menlo, Consolas, monospace;
                font-size: 6pt;
                word-break: break-all;
            }

            .z__warning {
                margin: 0.5rem 0 0;
                padding: 0.35rem;
                border: 1px solid #b91c1c;
                color: #b91c1c;
                font-size: 7pt;
            }

            
            @include('partials.thermal-print')
</style>
    </head>

    <body>
        <div class="toolbar">
            <button type="button" onclick="window.print()">Print</button>

            <a href="{{ url('/caja/dia') }}">Back to the cash day</a>

            <span class="z__cell--label">
                {{ $denomination }} {{ $businessDate }}
                &middot; {{ $storeName }}
            </span>
        </div>

        <main class="paper">
            {!! $html !!}
        </main>
    </body>
</html>
