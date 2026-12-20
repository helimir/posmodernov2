{{--
    El PAPEL TERMICO: el CSS que comparten el Z y el comprobante fiscal.

    Los dos documentos salen por la MISMA impresora y, por tanto, por el mismo
    papel: 80 mm, los datos al menos a 6 puntos y la identificacion al menos a
    8. Ese papel vive AQUI, en un solo sitio, y cada documento conserva sus
    reglas propias encima (las del Z y las del comprobante).

    Y LA TIPOGRAFIA NO ES DECORATIVA: los datos de la imprenta van al menos a
    6 puntos y la identificacion del documento (y del emisor y su numero de
    control) al menos a 8. Los puntos los pone el renderer del comprobante;
    aqui solo se respeta el papel.
--}}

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

            