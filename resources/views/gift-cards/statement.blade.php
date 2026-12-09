<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />

        <title>Gift card {{ $statement->cardNo }}</title>

        <style>
            /*
             * EL PAPEL DEL SALDO de la tarjeta de regalo: el papelillo del
             * mostrador (80 mm), como el comprobante.
             *
             * Y EL PAPEL ES PARA QUIEN LLEVA LA TARJETA: por eso lleva el
             * codigo EN GRANDE (que es la credencial) y su CODIGO DE BARRAS
             * (que es lo que lee el escaner del mostrador).
             *
             * Y NO PARECE UN COMPROBANTE FISCAL: no lleva serie, ni numero de
             * control, ni QR fiscal. La venta de una tarjeta no emite
             * comprobante, y un papel que lo parece es un problema.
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

            .statement {
                font-size: 8pt;
                line-height: 1.35;
            }

            .statement h1 {
                margin: 0 0 0.25rem;
                font-size: 11pt;
                text-align: center;
            }

            .statement__store {
                margin: 0 0 0.5rem;
                color: #52525b;
                font-size: 7pt;
                text-align: center;
            }

            /*
             * EL CODIGO EN GRANDE: es la credencial de la tarjeta, y quien la
             * lleva tiene que leerla sin effort.
             */
            .statement__code {
                margin: 0.35rem 0;
                font-size: 13pt;
                font-weight: 700;
                letter-spacing: 0.05em;
                text-align: center;
            }

            .statement__barcode {
                margin: 0.25rem 0 0.5rem;
                text-align: center;
            }

            .statement__barcode svg {
                width: 100%;
                height: auto;
            }

            .statement__expired {
                margin: 0.25rem 0;
                padding: 0.25rem;
                border: 1px solid #a1a1aa;
                font-weight: 700;
                letter-spacing: 0.1em;
                text-align: center;
            }

            .statement__rows {
                width: 100%;
                border-collapse: collapse;
            }

            .statement__rows td {
                padding: 0.15rem 0;
                vertical-align: top;
            }

            .statement__label {
                width: 46%;
            }

            .statement__value {
                text-align: right;
                white-space: nowrap;
            }

            .statement__currency {
                color: #52525b;
            }

            .statement__note {
                margin: 0.5rem 0;
                padding: 0.35rem;
                border: 1px dashed #a1a1aa;
                color: #3f3f46;
                font-size: 6.5pt;
                text-align: center;
            }

            .statement__movements {
                width: 100%;
                margin-top: 0.5rem;
                border-collapse: collapse;
                font-size: 7pt;
            }

            .statement__movements th {
                padding: 0.1rem 0;
                border-bottom: 1px solid #d4d4d8;
                font-size: 6.5pt;
                letter-spacing: 0.05em;
                text-align: left;
                text-transform: uppercase;
            }

            .statement__movements td {
                padding: 0.1rem 0;
                vertical-align: top;
            }

            .statement__number {
                text-align: right;
                white-space: nowrap;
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

            <a href="{{ url('/caja') }}">Back to the till</a>

            <span>{{ $statement->cardNo }} &middot; {{ $statement->businessDate }}</span>
        </div>

        <main class="paper">
            <div class="statement">
                <h1>Gift card balance</h1>

                <p class="statement__store" data-field="store">{{ $statement->storeName }}</p>

                <div class="statement__code" data-field="card_no">{{ $statement->cardNo }}</div>

                <div class="statement__barcode">
                    {!! $barcode !!}
                </div>

                @if ($statement->expired)
                    <p class="statement__expired" data-field="expired">EXPIRED</p>
                @endif

                <table class="statement__rows">
                    <tbody>
                        <tr>
                            <td class="statement__label">Balance</td>
                            <td class="statement__value">
                                <span data-field="balance">{{ $statement->balance }}</span>
                                <span class="statement__currency">{{ $currency['code'] }}</span>
                            </td>
                        </tr>

                        <tr>
                            <td class="statement__label">Balance as of</td>
                            <td class="statement__value" data-field="as_of">{{ $statement->businessDate }}</td>
                        </tr>

                        <tr>
                            <td class="statement__label">Value granted</td>
                            <td class="statement__value" data-field="granted">{{ $statement->granted }}</td>
                        </tr>

                        <tr>
                            <td class="statement__label">Paid</td>
                            <td class="statement__value" data-field="paid">{{ $statement->paid }}</td>
                        </tr>

                        <tr>
                            <td class="statement__label">Promotion</td>
                            <td class="statement__value" data-field="promotion">{{ $statement->promotion }}</td>
                        </tr>

                        <tr>
                            <td class="statement__label">Expires on</td>
                            <td class="statement__value" data-field="expires_at">
                                {{ $statement->expiresAt ?? 'No expiry' }}
                            </td>
                        </tr>

                        <tr>
                            <td class="statement__label">Status</td>
                            <td class="statement__value" data-field="status">{{ $statement->status }}</td>
                        </tr>

                        @if ($statement->customerName !== null)
                            <tr>
                                <td class="statement__label">Card of</td>
                                <td class="statement__value" data-field="customer">{{ $statement->customerName }}</td>
                            </tr>
                        @endif
                    </tbody>
                </table>

                {{--
                    EL PAPEL LO DICE: el saldo es el de ESA fecha, y el papel no
                    mueve el saldo. Un papel viejo que parece vigente es un
                    engaño.
                --}}
                <p class="statement__note" data-field="note">
                    This paper shows the balance of the card as of {{ $statement->businessDate }}.
                    It does not change the balance: only the card number does.
                </p>

                <table class="statement__movements">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Movement</th>
                            <th class="statement__number">Amount</th>
                            <th class="statement__number">Balance</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach ($statement->movements as $movimiento)
                            <tr
                                data-movement="{{ $movimiento['type'] }}"
                                data-movement-date="{{ $movimiento['date'] }}"
                                data-movement-amount="{{ $movimiento['amount'] }}"
                                data-movement-balance="{{ $movimiento['balance_after'] }}"
                            >
                                <td>{{ $movimiento['date'] }}</td>
                                <td>{{ ['issued' => 'Issued', 'sold' => 'Sold', 'topup' => 'Top up', 'spent' => 'Spent', 'cancelled' => 'Cancelled'][$movimiento['type']] ?? $movimiento['type'] }}</td>
                                <td class="statement__number">{{ $movimiento['amount'] }}</td>
                                <td class="statement__number">{{ $movimiento['balance_after'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </main>
    </body>
</html>
