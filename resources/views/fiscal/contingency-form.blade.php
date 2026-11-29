<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />

        <title>{{ $denomination }} {{ $formId }}</title>

        <style>
            /*
             * La HOJA del talonario de contingencia.
             *
             * No es un ticket: es una hoja que va al expediente del papel y a
             * la imprenta, asi que el papel es A4. El mecanismo de impresion
             * es el MISMO que el del Z y el del comprobante: una hoja con su
             * barra de herramientas y un `@media print` que se lleva la barra
             * fuera y deja el contenido limpio.
             */
            @page {
                size: A4;
                margin: 18mm;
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

            .toolbar button:hover,
            .toolbar a:hover {
                background: #f4f4f5;
            }

            .paper {
                width: 210mm;
                margin: 1rem auto;
                padding: 18mm;
                background: #ffffff;
                box-shadow: 0 1px 3px rgb(0 0 0 / 20%);
            }

            .contingency-form {
                font-size: 11pt;
                line-height: 1.45;
            }

            .contingency-form__denomination {
                margin: 0 0 1rem;
                font-size: 15pt;
                text-align: center;
            }

            .contingency-form__store {
                margin: 0 0 0.15rem;
                font-weight: 700;
            }

            .contingency-form__profile {
                margin: 0 0 1rem;
                color: #52525b;
                font-size: 9.5pt;
            }

            .contingency-form__cause,
            .contingency-form__range,
            .contingency-form__issued,
            .contingency-form__used,
            .contingency-form__registered,
            .contingency-form__remitted,
            .contingency-form__evidence {
                margin: 0.35rem 0;
            }

            .contingency-form__label {
                display: inline-block;
                min-width: 12rem;
                color: #52525b;
                font-size: 8.5pt;
                letter-spacing: 0.06em;
                text-transform: uppercase;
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

            <a href="{{ url('/fiscal/contingencia') }}">Back to the contingency screen</a>

            <span class="contingency-form__label">
                {{ $denomination }} &middot; {{ $storeName }}
            </span>
        </div>

        <main class="paper">
            {!! $html !!}
        </main>
    </body>
</html>
