{{--
    El PAPEL AL IMPRIMIR: la pantalla de la impresora y el margen del papel se
    van, y el papel ocupa todo el ancho. Va DESPUES de las reglas de cada
    documento, y por eso es un partial aparte.
--}}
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
        