<?php

namespace App\Domain\GiftCard;

use App\Domain\Accounting\CashRegisterService;
use App\Domain\Accounting\LedgerWriter;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Support\Pos\PosAmount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Database\Connection;

/**
 * La TARJETA DE REGALO: su libro, su pasivo y su dinero.
 *
 * REGLA que fija esta clase: *la verdad de una tarjeta es su LIBRO de
 * movimientos, y `gift_cards.balance` es su CACHE*. El saldo NO es un
 * contador: es la SUMA de los movimientos de la tarjeta
 * (`gift_card_ledger_entries`). El legacy lo guardaba en la tarjeta y lo
 * actualizaba con un `UPDATE ... SET balance = balance + ?`: dos copias del
 * mismo dato, y la segunda se desincronizaba.
 *
 * Y LA TARJETA ES SU PROPIO LIBRO, y no el del cliente: el saldo de una
 * tarjeta NO es el credito del cliente, y si compartieran libro el titular
 * podria gastarlo como credito. Una tarjeta puede ser ANONIMA (sin cliente):
 * su libro es el suyo.
 *
 * LAS TRES OPERACIONES, Y LO QUE ES CADA UNA:
 *
 *  - VENDER una tarjeta es una VENTA: el dinero entra en la caja (el DEBE del
 *    asiento es de la caja) y lo que la tarjeta concede es un PASIVO (la
 *    tienda lo debe hasta que se gaste). El ingreso NO se reconoce aqui: se
 *    reconoce cuando la tarjeta PAGA una venta (un pasivo que se convierte en
 *    ingreso), y si la tarjeta se cancela, en el ingreso de la rotura.
 *  - RECARGAR una tarjeta es OTRA VENTA: entra dinero y el pasivo sube.
 *  - PAGAR con una tarjeta es un PAGO de la venta: el pasivo baja, la caja NO
 *    se mueve (el dinero estaba en la gaveta desde que la tarjeta se vendio) y
 *    el ingreso de la venta aparece.
 *
 * Y LA PROMOCION: el valor concedido puede ser MAYOR que el pagado (una
 * campana que da mas de lo que cobra), y esa diferencia es un GASTO de
 * marketing de la tienda, NO un descuento. Un desconto bajaria el ingreso y
 * descuadraria el pasivo de la tarjeta. El gasto se carga en la cuenta que
 * DECLARA la categoria de promocion (`expense_categories`), que es DATO.
 *
 * Y LA CANCELACION: una tarjeta NO se borra, se cancela. Su libro se queda, y
 * el destino de su saldo queda ESCRITO (el movimiento `cancelled` y su
 * asiento). El defecto del legacy (al borrar una tarjeta se generaban DOS
 * retiros y se borraban las recargas, y el saldo en caja no reconciliaba con
 * la tarjeta) es estructuralmente IMPOSIBLE aqui: aqui no hay borrado.
 *
 * Y LOS IMPORTES viajan como TEXTO decimal (`'40.0000'`), nunca como `float`.
 *
 * Y SUS FRASES SON COPY DE PANTALLA: las ve la persona en la caja (la tarjeta
 * caducada, la tarjeta sin saldo, la tarjeta que no existe). El CRITERIO es el
 * de QUIEN LEE EL TEXTO: una frase que una persona puede leer en una pantalla
 * es copy; una frase que solo ve el operador en la consola o en el log es un
 * diagnostico.
 *
 * @frases copy
 */
final readonly class GiftCardService
{
    /**
     * La CATEGORIA de gasto donde se carga la PROMOCION.
     *
     * Y POR QUE UNA CATEGORIA Y NO UNA CUENTA: la cuenta en la que se carga
     * un gasto es un DATO del negocio (`expense_categories.account_code`), y
     * el negocio la cambia en la fila. El dominio no inventa un plan de
     * cuentas.
     */
    public const CATEGORIA_DE_PROMOCION = 'GASTO-PROMOCION-TARJETAS';

    public function __construct(private Connection $connection) {}

    /**
     * EMITE una tarjeta: la nace, y todavia NO concede valor.
     *
     * REGLA que fija este metodo: *emitir una tarjeta NO es venderla*. La
     * tarjeta existe, tiene su numero y su libro (con su movimiento `issued`),
     * pero NO entra dinero, NO nace ningun pasivo y su saldo es CERO: la
     * promesa de la tienda empieza cuando la tarjeta se VENDE.
     *
     * Y POR QUE LA TARJETA TIENE UN ESTADO PROPIO (`issued`): su estado dice
     * que todavia no se vendio, y asi no se puede usar como forma de pago.
     * Una tarjeta sin vender es un papel con un numero, no un pasivo.
     *
     * @return array<string, mixed> El resumen de la tarjeta emitida.
     */
    public function issue(GiftCardIssueInput $input): array
    {
        $cero = BigDecimal::zero()->toScale(4, RoundingMode::HALF_UP);

        return $this->connection->transaction(function () use ($input, $cero): array {
            $cardNo = $this->generaElNumero();

            $cardId = (int) $this->connection->table('gift_cards')->insertGetId([
                'store_id' => $input->storeId,
                'card_no' => $cardNo,
                'customer_id' => null,
                'campaign_id' => $input->campaignId,
                // El CACHE: lo escribe el libro, no la mano. Se escribe en
                // cero porque la tarjeta todavia no concede nada.
                'value' => '0.0000',
                'balance' => '0.0000',
                'created_by' => $input->actorId,
                'expires_at' => $input->expiresAt,
                'status' => 'issued',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Y SU LIBRO: el movimiento `issued`, con todo a cero. El valor
            // concedido lo concede la VENTA, no la emision.
            $this->escribeElMovimiento(
                giftCardId: $cardId,
                storeId: $input->storeId,
                movement: GiftCardMovement::Issued,
                amount: $cero,
                paidAmount: $cero,
                promotionAmount: $cero,
                balanceAfter: $cero,
                entryDate: $input->businessDate,
                referenceNo: null,
                saleId: null,
                reason: null,
                actorId: $input->actorId,
            );

            return [
                'id' => $cardId,
                'card_no' => $cardNo,
                'store_id' => $input->storeId,
                'campaign_id' => $input->campaignId,
                'value' => '0.0000',
                'balance' => '0.0000',
                'expires_at' => $input->expiresAt,
                'status' => 'issued',
            ];
        });
    }

    /**
     * VENDE una tarjeta que YA ESTA EMITIDA: la de una campana.
     *
     * REGLA que fija este metodo: *vender una tarjeta ya emitida es la misma
     * venta que la de la F3-34*. El dinero entra en la caja, lo que la tarjeta
     * concede es un PASIVO y la PROMOCION (lo concedido menos lo pagado) es
     * un GASTO de marketing.
     *
     * Y LA PROMOCION se carga en la categoria que DECLARA la llamada
     * (`promotionCategoryCode`), no en la constante global: dos campanas
     * cargan su promocion en cuentas distintas.
     *
     * Y LA TARJETA SE BLOQUEA: dos cajas que venden la misma tarjeta a la vez
     * se serializan, y la segunda ve que ya esta vendida.
     *
     * @return array<string, mixed> El resumen de la tarjeta vendida.
     *
     * @throws DomainException Cuando los importes no valen, la tarjeta no
     *                         existe, ya se vendio, esta cancelada o ha
     *                         caducado, la caja del dia no esta abierta o al
     *                         plan le falta la cuenta del pasivo.
     */
    public function sellIssued(GiftCardSellIssuedInput $input): array
    {
        $paid = $this->importePositivo($input->paidAmount, 'paid');
        $granted = $this->importePositivo($input->grantedAmount, 'granted');

        // LA PROMOCION no puede ser negativa: conceder menos de lo que se
        // cobra no es una promocion, es una tarjeta con descuento, y el
        // descuento es del carrito.
        if ($granted->isLessThan($paid)) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_PROMOCION_NEGATIVA, [
                'paid' => (string) $paid,
                'granted' => (string) $granted,
            ]);
        }

        // EL DINERO ENTRA EN LA CAJA: la caja del dia tiene que estar ABIERTA,
        // como en un gasto en efectivo.
        (new CashRegisterService($this->connection))
            ->registerFor($input->storeId, $input->businessDate);

        return $this->connection->transaction(function () use ($input, $paid, $granted): array {
            $tarjeta = $this->tarjetaParaEscribir($input->storeId, $input->cardNo);

            $this->exigeLaTarjetaViva($tarjeta, $input->businessDate);

            // EL LIBRO LO DICE: una tarjeta con su movimiento de venta ya
            // salio de la tienda, y no se vende dos veces.
            if ($this->yaSeVdio((int) $tarjeta->id)) {
                throw new DomainException(DomainErrorCode::GIFT_CARD_YA_VENDIDA, [
                    'card' => (string) $tarjeta->card_no,
                ]);
            }

            $antes = $this->balanceDe((int) $tarjeta->id);

            $balance = $this->escribeElMovimiento(
                giftCardId: (int) $tarjeta->id,
                storeId: $input->storeId,
                movement: GiftCardMovement::Sold,
                amount: $granted,
                paidAmount: $paid,
                promotionAmount: $granted->minus($paid),
                balanceAfter: $antes->plus($granted),
                entryDate: $input->businessDate,
                referenceNo: null,
                saleId: null,
                reason: null,
                actorId: $input->actorId,
            );

            $this->escribeElAsiento(
                input: $input,
                giftCardId: (int) $tarjeta->id,
                paid: $paid,
                promotion: $granted->minus($paid),
                granted: $granted,
                description: 'Venta de la tarjeta de regalo '.$input->cardNo,
                promotionCategoryCode: $input->promotionCategoryCode,
            );

            // La tarjeta deja de decir que no se vendio.
            $this->connection->table('gift_cards')->where('id', (int) $tarjeta->id)->update([
                'status' => 'active',
                'updated_at' => now(),
            ]);

            return $this->resumen($this->tarjeta((int) $tarjeta->id, $input->storeId), $balance);
        });
    }

    /**
     * VENDE una tarjeta: la emision, con su numero y su valor concedido.
     *
     * REGLA que fija este metodo: *vender una tarjeta es una VENTA*. El dinero
     * entra en la caja y la tienda queda debiendo el valor concedido.
     *
     * Y LA PROMOCION: lo concedido puede ser mayor que lo pagado, y la
     * diferencia es un GASTO de marketing, no un descuento.
     *
     * @return array<string, mixed> El resumen de la tarjeta emitida.
     *
     * @throws DomainException Cuando los importes no valen, la caducidad no
     *                         es una fecha, la caja del dia no esta abierta o
     *                         al plan le falta la cuenta del pasivo.
     */
    public function sell(GiftCardSellInput $input): array
    {
        $paid = $this->importePositivo($input->paidAmount, 'paid');
        $granted = $this->importePositivo($input->grantedAmount, 'granted');

        // LA PROMOCION no puede ser negativa: conceder menos de lo que se
        // cobra no es una promocion, es una tarjeta con descuento, y el
        // descuento es del carrito.
        if ($granted->isLessThan($paid)) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_PROMOCION_NEGATIVA, [
                'paid' => (string) $paid,
                'granted' => (string) $granted,
            ]);
        }

        $expiry = $this->caducidadValida($input->expiresAt, $input->businessDate);

        // EL DINERO ENTRA EN LA CAJA: la caja del dia tiene que estar ABIERTA,
        // como en un gasto en efectivo. Vender una tarjeta sin caja abierta
        // moveria un saldo que no existe.
        (new CashRegisterService($this->connection))
            ->registerFor($input->storeId, $input->businessDate);

        return $this->connection->transaction(function () use ($input, $paid, $granted, $expiry): array {
            $cardNo = $this->generaElNumero();

            $cardId = (int) $this->connection->table('gift_cards')->insertGetId([
                'store_id' => $input->storeId,
                'card_no' => $cardNo,
                'customer_id' => $input->customerId,
                // El CACHE: lo escribe el libro, no la mano. Se escribe en
                // cero y se refresca con el movimiento.
                'value' => '0.0000',
                'balance' => '0.0000',
                'created_by' => $input->actorId,
                'expires_at' => $expiry,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $balance = $this->escribeElMovimiento(
                giftCardId: $cardId,
                storeId: $input->storeId,
                movement: GiftCardMovement::Issued,
                amount: $granted,
                paidAmount: $paid,
                promotionAmount: $granted->minus($paid),
                balanceAfter: $granted,
                entryDate: $input->businessDate,
                referenceNo: null,
                saleId: null,
                reason: null,
                actorId: $input->actorId,
            );

            $this->escribeElAsiento(
                input: $input,
                giftCardId: $cardId,
                paid: $paid,
                promotion: $granted->minus($paid),
                granted: $granted,
                description: 'Venta de la tarjeta de regalo '.$cardNo,
            );

            return $this->resumen($this->tarjeta($cardId, $input->storeId), $balance);
        });
    }

    /**
     * RECARGA una tarjeta: mas valor para la misma tarjeta.
     *
     * REGLA que fija este metodo: *recargar es otra VENTA*. El dinero entra en
     * la caja, el pasivo sube y la tarjeta es la misma.
     *
     * @return array<string, mixed> El resumen de la tarjeta recargada.
     *
     * @throws DomainException Cuando la tarjeta no existe, esta cancelada o
     *                         ha caducado, o los importes no valen.
     */
    public function topUp(GiftCardTopUpInput $input): array
    {
        $paid = $this->importePositivo($input->paidAmount, 'paid');
        $granted = $this->importePositivo($input->grantedAmount, 'granted');

        if ($granted->isLessThan($paid)) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_PROMOCION_NEGATIVA, [
                'paid' => (string) $paid,
                'granted' => (string) $granted,
            ]);
        }

        (new CashRegisterService($this->connection))
            ->registerFor($input->storeId, $input->businessDate);

        return $this->connection->transaction(function () use ($input, $paid, $granted): array {
            $tarjeta = $this->tarjetaParaEscribir($input->storeId, $input->cardNo);

            $this->exigeLaTarjetaUsable($tarjeta, $input->businessDate);

            $antes = $this->balanceDe((int) $tarjeta->id);

            $balance = $this->escribeElMovimiento(
                giftCardId: (int) $tarjeta->id,
                storeId: $input->storeId,
                movement: GiftCardMovement::TopUp,
                amount: $granted,
                paidAmount: $paid,
                promotionAmount: $granted->minus($paid),
                balanceAfter: $antes->plus($granted),
                entryDate: $input->businessDate,
                referenceNo: null,
                saleId: null,
                reason: null,
                actorId: $input->actorId,
            );

            $this->escribeElAsiento(
                input: $input,
                giftCardId: (int) $tarjeta->id,
                paid: $paid,
                promotion: $granted->minus($paid),
                granted: $granted,
                description: 'Recarga de la tarjeta de regalo '.$input->cardNo,
            );

            return $this->resumen($this->tarjeta((int) $tarjeta->id, $input->storeId), $balance);
        });
    }

    /**
     * CANCELA una tarjeta: no se borra, se cancela, y el destino de su saldo
     * queda escrito.
     *
     * REGLA que fija este metodo: *el destino del saldo de una tarjeta
     * cancelada se ESCRIBE*. El saldo NO se devuelve al cliente (el dinero
     * estaba en la gaveta desde que la tarjeta se vendio) y NO se pierde en
     * silencio: se extingue el pasivo y se reconoce el ingreso de la rotura.
     *
     * Y POR QUE EL INGRESO: el valor concedido de una tarjeta es un ingreso
     * DIFERIDO, y se reconoce cuando el cliente lo gasta o cuando su derecho
     * a gastarlo se extingue. Las dos cosas son el mismo hecho economico: el
     * dinero se quedo en la gaveta. Sin este asiento, el pasivo de la tienda
     * seguiria diciendo que debe un dinero que ya no debe nadie.
     *
     * @return array<string, mixed> El resumen de la tarjeta cancelada.
     *
     * @throws DomainException Cuando la tarjeta no existe, ya esta cancelada,
     *                         el motivo falta o al plan le falta la cuenta.
     */
    public function cancel(GiftCardCancelInput $input): array
    {
        $motivo = trim($input->reason);

        if ($motivo === '') {
            throw new DomainException(DomainErrorCode::GIFT_CARD_CANCELACION_SIN_MOTIVO, []);
        }

        return $this->connection->transaction(function () use ($input, $motivo): array {
            $tarjeta = $this->tarjetaParaEscribir($input->storeId, $input->cardNo);

            if ((string) $tarjeta->status === 'cancelled') {
                throw new DomainException(DomainErrorCode::GIFT_CARD_YA_CANCELADA, [
                    'card' => $input->cardNo,
                ]);
            }

            $antes = $this->balanceDe((int) $tarjeta->id);

            $balance = $this->escribeElMovimiento(
                giftCardId: (int) $tarjeta->id,
                storeId: $input->storeId,
                movement: GiftCardMovement::Cancelled,
                amount: $antes,
                paidAmount: BigDecimal::zero()->toScale(4, RoundingMode::HALF_UP),
                promotionAmount: BigDecimal::zero()->toScale(4, RoundingMode::HALF_UP),
                balanceAfter: BigDecimal::zero()->toScale(4, RoundingMode::HALF_UP),
                entryDate: $input->businessDate,
                referenceNo: null,
                saleId: null,
                reason: $motivo,
                actorId: $input->actorId,
            );

            // La tarjeta queda CANCELADA: no se borra, se marca. Su libro se
            // queda, y con el su historial.
            $this->connection->table('gift_cards')->where('id', (int) $tarjeta->id)->update([
                'status' => 'cancelled',
                'updated_at' => now(),
            ]);

            // EL ASIENTO: el pasivo se extingue y el ingreso de la rotura
            // aparece. Solo hay asiento si hay saldo: una tarjeta sin saldo no
            // mueve nada, y el libro no admite una linea a cero.
            if ($antes->isPositive()) {
                (new LedgerWriter($this->connection))->write(
                    entryType: 'gift_card',
                    storeId: $input->storeId,
                    occurredAt: $input->issuedAt,
                    businessDate: $input->businessDate,
                    lines: [
                        [
                            'account' => $this->cuentaDelRol($input->accounts, 'gift_card_liability'),
                            'debit' => (string) $antes,
                            'credit' => '0',
                        ],
                        [
                            'account' => $this->cuentaDelRol($input->accounts, 'revenue'),
                            'debit' => '0',
                            'credit' => (string) $antes,
                        ],
                    ],
                    referenceType: 'gift_card',
                    referenceId: (int) $tarjeta->id,
                    actorId: $input->actorId,
                    description: 'Cancelacion de la tarjeta de regalo '.$input->cardNo,
                );
            }

            return $this->resumen($this->tarjeta((int) $tarjeta->id, $input->storeId), $balance);
        });
    }

    /**
     * PAGA con una tarjeta: la tarjeta cubre una venta y su pasivo baja.
     *
     * REGLA que fija este metodo: *el saldo de una tarjeta es un PASIVO, no
     * efectivo*. Pagar con una tarjeta NO mete dinero en la caja: el dinero
     * esta en la gaveta desde que la tarjeta se vendio, y aqui se convierte en
     * ingreso de la venta (el DEBE del asiento de la venta es del pasivo de
     * las tarjetas, no de la caja).
     *
     * Y LAS REGLAS DEL LEGACY, que son la referencia: una tarjeta se puede
     * usar si su saldo COBRE lo que se paga y NO ha caducado. Y si no, el
     * error LO DICE: una tarjeta caducada y una tarjeta sin saldo son fallos
     * DISTINTOS, con su motivo cada uno.
     *
     * Y LA TRAZA se escribe con el movimiento: el libro de la tarjeta sabe
     * que venta pago.
     *
     * @return array<string, mixed> Lo que el cobro necesita saber de la
     *                              tarjeta: su id, su numero y su saldo.
     *
     * @throws DomainException Cuando la tarjeta no existe, esta cancelada, ha
     *                         caducado o su saldo no cubre el importe.
     */
    public function apply(GiftCardPaymentInput $input): array
    {
        $amount = $this->importePositivo($input->amount, 'amount');

        return $this->connection->transaction(function () use ($input, $amount): array {
            // La tarjeta se BLOQUEA: dos cajas que cobran con la misma tarjeta
            // a la vez se serializan, y la segunda ve el saldo ya reducido.
            $tarjeta = $this->tarjetaParaEscribir($input->storeId, $input->cardNo);

            $this->exigeLaTarjetaUsable($tarjeta, $input->businessDate);

            $antes = $this->balanceDe((int) $tarjeta->id);

            if ($antes->isLessThan($amount)) {
                throw new DomainException(DomainErrorCode::GIFT_CARD_SIN_SALDO, [
                    'card' => $input->cardNo,
                    'balance' => (string) $antes,
                    'amount' => (string) $amount,
                ]);
            }

            $balance = $this->escribeElMovimiento(
                giftCardId: (int) $tarjeta->id,
                storeId: $input->storeId,
                movement: GiftCardMovement::Spent,
                amount: $amount,
                paidAmount: BigDecimal::zero()->toScale(4, RoundingMode::HALF_UP),
                promotionAmount: BigDecimal::zero()->toScale(4, RoundingMode::HALF_UP),
                balanceAfter: $antes->minus($amount),
                entryDate: $input->businessDate,
                referenceNo: $input->referenceNo,
                saleId: $input->saleId,
                reason: null,
                actorId: $input->actorId,
            );

            return [
                'gift_card_id' => (int) $tarjeta->id,
                'card_no' => (string) $tarjeta->card_no,
                'balance_before' => (string) $antes,
                'balance_after' => $balance,
            ];
        });
    }

    /**
     * El PAPEL de la tarjeta: lo que dice, con el saldo de SU LIBRO.
     *
     * REGLA que fija este metodo: *el saldo del papel es la SUMA de los
     * movimientos del libro*. El cache (`gift_cards.balance`) NO sale: puede
     * desfasarse, y un papel que dice un saldo desfasado es un papel que
     * miente.
     *
     * Y EL DIA ES EL DE LA TIENDA: el papel dice el saldo a la fecha de
     * negocio de la tienda, y los movimientos de DESPUES no salen en el
     * papel. Un papel que dice un saldo que todavia no es verdad es un
     * papel que miente.
     *
     * Y NO MUEVE NADA: este metodo solo LEE. El saldo de una tarjeta lo
     * mueve el codigo de la tarjeta (venderla, recargarla, cancelarla o
     * pagar con ella), y el papel es una foto.
     *
     * @return GiftCardStatement|null El papel, o `null` si la tarjeta no
     *                                existe.
     */
    public function statement(int $giftCardId, DateTimeImmutable $businessDate): ?GiftCardStatement
    {
        $tarjeta = $this->connection->table('gift_cards')
            ->join('stores', 'stores.id', '=', 'gift_cards.store_id')
            ->leftJoin('customers', 'customers.id', '=', 'gift_cards.customer_id')
            ->where('gift_cards.id', $giftCardId)
            ->first([
                'gift_cards.id',
                'gift_cards.card_no',
                'gift_cards.expires_at',
                'gift_cards.status',
                'stores.name as store_name',
                'customers.name as customer_name',
            ]);

        if ($tarjeta === null) {
            return null;
        }

        $fecha = $businessDate->format('Y-m-d');

        // EL LIBRO: los movimientos HASTA el dia de la tienda. Los de
        // despues todavia no son parte de la foto.
        $movimientos = $this->connection->table('gift_card_ledger_entries')
            ->where('gift_card_id', $giftCardId)
            ->where('entry_date', '<=', $fecha)
            ->orderBy('id')
            ->get();

        $saldo = BigDecimal::zero()->toScale(4, RoundingMode::HALF_UP);
        $concedido = BigDecimal::zero()->toScale(4, RoundingMode::HALF_UP);
        $pagado = BigDecimal::zero()->toScale(4, RoundingMode::HALF_UP);
        $promocion = BigDecimal::zero()->toScale(4, RoundingMode::HALF_UP);

        $lineas = [];

        foreach ($movimientos as $movimiento) {
            $importe = BigDecimal::of($this->escala($movimiento->amount));

            $saldo = $saldo->plus($importe);

            // LO CONCEDIDO: la suma de los movimientos que CONCEDEN valor (la
            // emision, la recarga y la venta). El gasto y la cancelacion lo
            // EXIGEN, y no conceden nada.
            $tipo = GiftCardMovement::tryFrom((string) $movimiento->type);

            if ($tipo !== null && $tipo->concede()) {
                $concedido = $concedido->plus($importe);
            }

            $pagado = $pagado->plus(BigDecimal::of($this->escala($movimiento->paid_amount)));
            $promocion = $promocion->plus(BigDecimal::of($this->escala($movimiento->promotion_amount)));

            $lineas[] = [
                'type' => (string) $movimiento->type,
                'date' => (string) $movimiento->entry_date,
                'amount' => $this->escala($movimiento->amount),
                'balance_after' => $movimiento->balance_after === null
                    ? '0.0000'
                    : $this->escala($movimiento->balance_after),
                'paid_amount' => $this->escala($movimiento->paid_amount),
                'promotion_amount' => $this->escala($movimiento->promotion_amount),
            ];
        }

        $caducidad = $tarjeta->expires_at === null ? null : (string) $tarjeta->expires_at;

        return new GiftCardStatement(
            cardNo: (string) $tarjeta->card_no,
            balance: (string) $saldo,
            granted: (string) $concedido,
            paid: (string) $pagado,
            promotion: (string) $promocion,
            expiresAt: $caducidad,
            // LA CADUCIDAD es una FECHA, y se mide con el dia de la TIENDA:
            // la misma regla con la que el dominio rechaza una tarjeta
            // caducada. Y NO es un estado: una tarjeta caducada conserva su
            // saldo hasta que alguien la cancela.
            expired: $caducidad !== null && $caducidad < $fecha,
            status: (string) $tarjeta->status,
            businessDate: $fecha,
            storeName: (string) $tarjeta->store_name,
            // Y EL CLIENTE: una tarjeta ANONIMA no nombra a nadie, porque la
            // tienda no lo sabe.
            customerName: $tarjeta->customer_name === null ? null : (string) $tarjeta->customer_name,
            movements: $lineas,
        );
    }

    /**
     * El SALDO de la tarjeta: la SUMA de sus movimientos.
     *
     * REGLA que fija este metodo: *el saldo se DERIVA del libro*. El cache
     * (`gift_cards.balance`) puede desfasarse (un movimiento escrito fuera del
     * servicio no lo refresca); la verdad no.
     */
    public function balance(int $giftCardId): string
    {
        return (string) $this->balanceDe($giftCardId);
    }

    /**
     * El VALOR PAGADO de la tarjeta: la SUMA de lo que se ha pagado por ella.
     *
     * Es la otra mitad de la verdad de la tarjeta: lo que la tienda ha
     * cobrado por ella (el precio de la emision mas el de las recargas). Y el
     * cache (`gift_cards.value`) es su copia.
     */
    public function paid(int $giftCardId): string
    {
        $suma = $this->connection->table('gift_card_ledger_entries')
            ->where('gift_card_id', $giftCardId)
            ->sum('paid_amount');

        return $this->escala($suma ?? '0');
    }

    /**
     * La TARJETA por su numero, de una tienda.
     *
     * Y POR QUE LA TIENDA ENTRA EN LA BUSQUEDA: una tarjeta es de una tienda,
     * y el cajero de otra no la ve. Para el que pregunta, una tarjeta de otra
     * tienda NO EXISTE.
     */
    public function find(int $storeId, string $cardNo): ?object
    {
        return $this->connection->table('gift_cards')
            ->where('card_no', $this->normalizaElNumero($cardNo))
            ->where('store_id', $storeId)
            ->first();
    }

    /**
     * Las TARJETAS de una tienda, con su saldo DERIVADO.
     *
     * @return list<array<string, mixed>>
     */
    public function cardsOf(int $storeId): array
    {
        $filas = $this->connection->table('gift_cards')
            ->where('store_id', $storeId)
            ->orderByDesc('id')
            ->get();

        $tarjetas = [];

        foreach ($filas as $fila) {
            $tarjetas[] = $this->resumen($fila, $this->balanceDe((int) $fila->id));
        }

        return $tarjetas;
    }

    /**
     * EL ASIENTO de la venta o de la recarga de una tarjeta: el dinero entra
     * en la caja, la promocion se carga en su categoria y el pasivo de la
     * tienda sube.
     *
     * Y LAS TRES LINEAS: la caja (lo que paga el cliente), el marketing (la
     * promocion, solo si la hay) y el pasivo (lo que la tarjeta concede). La
     * PROMOCION es la diferencia entre lo pagado y lo concedido, y por eso
     * el asiento CUADRA: lo que entra en la caja mas lo que se gasta en
     * marketing es exactamente lo que la tienda debe.
     *
     * Y LA CATEGORIA DE LA PROMOCION: la que DECLARA la llamada, o la global
     * si la llamada no declara ninguna (una tarjeta que se vende en el
     * mostrador no pertenece a ninguna campana).
     */
    private function escribeElAsiento(
        GiftCardSellInput|GiftCardTopUpInput|GiftCardSellIssuedInput $input,
        int $giftCardId,
        BigDecimal $paid,
        BigDecimal $promotion,
        BigDecimal $granted,
        string $description,
        ?string $promotionCategoryCode = null,
    ): void {
        $lines = [
            [
                'account' => $this->cuentaDelRol($input->accounts, 'cash'),
                'debit' => (string) $paid,
                'credit' => '0',
            ],
        ];

        if ($promotion->isPositive()) {
            $lines[] = [
                'account' => $this->cuentaDeLaPromocion($promotionCategoryCode),
                'debit' => (string) $promotion,
                'credit' => '0',
            ];
        }

        $lines[] = [
            'account' => $this->cuentaDelRol($input->accounts, 'gift_card_liability'),
            'debit' => '0',
            'credit' => (string) $granted,
        ];

        (new LedgerWriter($this->connection))->write(
            entryType: 'gift_card',
            storeId: $input->storeId,
            occurredAt: $input->issuedAt,
            businessDate: $input->businessDate,
            lines: $lines,
            referenceType: 'gift_card',
            referenceId: $giftCardId,
            actorId: $input->actorId,
            description: $description,
        );
    }

    /**
     * ESCRIBE un movimiento del LIBRO de la tarjeta y refresca su CACHE.
     *
     * Y EL SIGNO LO PONE EL MOVIMIENTO, no el llamante: un tipo con el signo
     * dentro multiplica los casos por dos y ninguna verdad. El importe que
     * llega aqui es la MAGNITUD, y el libro guarda el signo.
     *
     * Y EL CACHE se refresca DESPUES del movimiento, en la misma transaccion: el
     * cache puede desfasarse, la verdad no.
     */
    private function escribeElMovimiento(
        int $giftCardId,
        int $storeId,
        GiftCardMovement $movement,
        BigDecimal $amount,
        BigDecimal $paidAmount,
        BigDecimal $promotionAmount,
        BigDecimal $balanceAfter,
        DateTimeImmutable $entryDate,
        ?string $referenceNo,
        ?int $saleId,
        ?string $reason,
        ?int $actorId,
    ): string {
        $importe = $movement->concede()
            ? $amount
            : $amount->multipliedBy('-1');

        $entryId = (int) $this->connection->table('gift_card_ledger_entries')->insertGetId([
            'gift_card_id' => $giftCardId,
            'store_id' => $storeId,
            'type' => $movement->value,
            'amount' => (string) $importe,
            'paid_amount' => (string) $paidAmount,
            'promotion_amount' => (string) $promotionAmount,
            'balance_after' => (string) $balanceAfter,
            'entry_date' => $entryDate->format('Y-m-d'),
            'reference_no' => $referenceNo,
            'sale_id' => $saleId,
            'reason' => $reason,
            'created_by' => $actorId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // EL CACHE: lo pagado y el saldo. Los dos salen del libro, y los dos
        // se refrescan en la MISMA transaccion del movimiento.
        $this->connection->table('gift_cards')->where('id', $giftCardId)->update([
            'value' => $this->paid($giftCardId),
            'balance' => (string) $balanceAfter,
            'updated_at' => now(),
        ]);

        return (string) $balanceAfter;
    }

    /**
     * La TARJETA, BLOQUEADA para escribir.
     *
     * Y POR SE BLOQUEA: el saldo de la tarjeta se gasta y se recarga a la
     * vez, y dos cajas que cobran con la misma tarjeta tienen que serializarse.
     * Sin el bloqueo, las dos leen el mismo saldo y las dos lo gastan.
     */
    private function tarjetaParaEscribir(int $storeId, string $cardNo): object
    {
        $tarjeta = $this->connection->table('gift_cards')
            ->where('card_no', $this->normalizaElNumero($cardNo))
            ->where('store_id', $storeId)
            ->lockForUpdate()
            ->first();

        if ($tarjeta === null) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_INEXISTENTE, [
                'card' => $this->normalizaElNumero($cardNo),
            ]);
        }

        return $tarjeta;
    }

    /**
     * La TARJETA, sin bloquear: la que se lee para ensenarla.
     */
    private function tarjeta(int $giftCardId, int $storeId): ?object
    {
        return $this->connection->table('gift_cards')
            ->where('id', $giftCardId)
            ->where('store_id', $storeId)
            ->first();
    }

    /**
     * EXIGE que la tarjeta este VIVA: ni cancelada ni caducada.
     *
     * Y LOS MOTIVOS SON DISTINTOS: una tarjeta cancelada es un hecho de la
     * tienda, y una caducada es una fecha. El que cobra tiene que saber cual
     * de las dos es, y el error se lo dice.
     *
     * @throws DomainException Cuando la tarjeta esta cancelada o ha caducado.
     */
    private function exigeLaTarjetaViva(object $tarjeta, DateTimeImmutable $businessDate): void
    {
        if ((string) $tarjeta->status === 'cancelled') {
            throw new DomainException(DomainErrorCode::GIFT_CARD_CANCELADA, [
                'card' => (string) $tarjeta->card_no,
            ]);
        }

        $expiresAt = $tarjeta->expires_at === null ? null : (string) $tarjeta->expires_at;

        if ($expiresAt !== null && $expiresAt < $businessDate->format('Y-m-d')) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_CADUCADA, [
                'card' => (string) $tarjeta->card_no,
                'expires_at' => $expiresAt,
            ]);
        }
    }

    /**
     * EXIGE que la tarjeta este USABLE: ni cancelada, ni caducada, ni sin
     * vender.
     *
     * Y LA TERCERA RAZON ES LA DE UNA CAMPANA: una tarjeta emitida por una
     * campana que todavia no se vendio es un PAPEL con un numero, no un
     * pasivo. Sin este aviso se podria pagar con ella, y su saldo es cero:
     * un pasivo que no existe no se puede extinguir.
     *
     * @throws DomainException Cuando la tarjeta esta cancelada, ha caducado o
     *                         todavia no se ha vendido.
     */
    private function exigeLaTarjetaUsable(object $tarjeta, DateTimeImmutable $businessDate): void
    {
        $this->exigeLaTarjetaViva($tarjeta, $businessDate);

        if ((string) $tarjeta->status === 'issued') {
            throw new DomainException(DomainErrorCode::GIFT_CARD_NO_VENDIDA, [
                'card' => (string) $tarjeta->card_no,
            ]);
        }
    }

    /**
     * ¿La tarjeta YA SE VENDIO?
     *
     * Y POR QUE LO DICE EL LIBRO: la verdad de una tarjeta es su libro de
     * movimientos, y el movimiento de venta es lo que prueba que la tarjeta
     * salio de la tienda. Una tarjeta con su movimiento de venta no se vende
     * otra vez, y el estado (`active`) es solo la sombra de ese movimiento.
     */
    private function yaSeVdio(int $giftCardId): bool
    {
        return $this->connection->table('gift_card_ledger_entries')
            ->where('gift_card_id', $giftCardId)
            ->where('type', GiftCardMovement::Sold->value)
            ->exists();
    }

    /**
     * El SALDO DERIVADO de la tarjeta: la suma de sus movimientos.
     */
    private function balanceDe(int $giftCardId): BigDecimal
    {
        $suma = $this->connection->table('gift_card_ledger_entries')
            ->where('gift_card_id', $giftCardId)
            ->sum('amount');

        return BigDecimal::of($this->escala($suma ?? '0'));
    }

    /**
     * LAS TARJETAS de una tienda, con su saldo DERIVADO y el NOMBRE de su
     * titular.
     *
     * REGLA que fija este metodo: *el backoffice ve las tarjetas sueltas de
     * la tienda, y una tarjeta ANONIMA no nombra a nadie*.
     *
     * Y EL SALDO es el DERIVADO (la suma de los movimientos del libro, que es
     * lo que dice `cardsOf`): el cache de la fila es una copia, y una copia
     * que dice la verdad no distingue una cosa de la otra.
     *
     * @return list<array<string, mixed>>
     */
    public function cardsWithOwnerOf(int $storeId): array
    {
        $tarjetas = $this->cardsOf($storeId);

        if ($tarjetas === []) {
            return [];
        }

        $nombres = $this->nombresDeLosTitulares($tarjetas);

        $conTitular = [];

        foreach ($tarjetas as $tarjeta) {
            $titular = $tarjeta['customer_id'];

            // Y UNA TARJETA ANONIMA NO NOMBRA A NADIE: sin titular no hay
            // nombre, y el nombre de un tercero en el papel de otra persona
            // seria un dato que la tienda no tiene.
            $tarjeta['owner_name'] = $titular === null ? null : ($nombres[(int) $titular] ?? null);

            $conTitular[] = $tarjeta;
        }

        return $conTitular;
    }

    /**
     * Los NOMBRES de los titulares de unas tarjetas, en UNA consulta.
     *
     * @param  list<array<string, mixed>>  $tarjetas
     * @return array<int, string>
     */
    private function nombresDeLosTitulares(array $tarjetas): array
    {
        $ids = [];

        foreach ($tarjetas as $tarjeta) {
            if ($tarjeta['customer_id'] !== null) {
                $ids[(int) $tarjeta['customer_id']] = true;
            }
        }

        if ($ids === []) {
            return [];
        }

        $nombres = [];

        foreach ($this->connection->table('customers')->whereIn('id', array_keys($ids))->get(['id', 'name']) as $fila) {
            $nombres[(int) $fila->id] = (string) $fila->name;
        }

        return $nombres;
    }

    /**
     * El NUMERO de la tarjeta.
     *
     * Y POR QUE ES ALEATORIO: el numero de la tarjeta ES su credencial (quien
     * lo tiene, lo gasta). Un numero consecutivo es un numero que se puede
     * adivinar, y adivinar el numero de otra tarjeta es robarle el saldo a
     * alguien. Y EL FORMATO es el de `GiftCardNumber`: el numero es UNA
     * credencial, y una credencial tiene un solo formato.
     *
     * @throws DomainException Cuando no se encuentra un numero libre.
     */
    private function generaElNumero(): string
    {
        return (new GiftCardNumber($this->connection))->generate();
    }

    /**
     * El NUMERO de la tarjeta, NORMALIZADO.
     *
     * Y POR QUE EN MAYUSCULAS: el numero de la tarjeta se teclea, y el
     * cajero lo teclea en mayusculas aunque el papel lo traiga en minusculas
     * (un teclado sin shift, un movil que lo pone solo). El numero es la
     * CREDENCIAL de la tarjeta, y una credencial que hay que teclear bien no
     * es una credencial.
     */
    private function normalizaElNumero(string $cardNo): string
    {
        return GiftCardNumber::normalize($cardNo);
    }

    /**
     * La CADUCIDAD: una fecha, y no antes del dia de negocio.
     *
     * @throws DomainException Cuando la caducidad no es una fecha o ya paso.
     */
    private function caducidadValida(?string $expiresAt, DateTimeImmutable $businessDate): ?string
    {
        if ($expiresAt === null || trim($expiresAt) === '') {
            return null;
        }

        $fecha = trim($expiresAt);

        $valida = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);

        if ($valida === false || $valida->format('Y-m-d') !== $fecha) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_CADUCIDAD_INVALIDA, [
                'expires_at' => $fecha,
            ]);
        }

        if ($fecha < $businessDate->format('Y-m-d')) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_CADUCIDAD_INVALIDA, [
                'expires_at' => $fecha,
            ]);
        }

        return $fecha;
    }

    /**
     * La CUENTA del pasivo de las tarjetas, o la del plan que la pide.
     *
     * @param  array<string, string>  $accounts
     *
     * @throws DomainException Cuando el plan no tiene ese rol.
     */
    private function cuentaDelRol(array $accounts, string $rol): string
    {
        $codigo = $accounts[$rol] ?? null;

        if ($codigo === null || trim($codigo) === '') {
            throw new DomainException(DomainErrorCode::GIFT_CARD_SIN_CUENTA_ROL, [
                'role' => $rol,
            ]);
        }

        return trim($codigo);
    }

    /**
     * La CUENTA donde se carga la PROMOCION: la que declara la categoria.
     *
     * Y LA CATEGORIA es la que DECLARA la llamada, o la global si la llamada
     * no declara ninguna: una campana carga su promocion en su propia
     * categoria, y una tarjeta que se vende en el mostrador (que no es de
     * ninguna campana) carga la suya en la categoria global.
     *
     * @throws DomainException Cuando la categoria no existe o no tiene cuenta.
     */
    private function cuentaDeLaPromocion(?string $codigo = null): string
    {
        $codigo = $codigo === null || trim($codigo) === ''
            ? self::CATEGORIA_DE_PROMOCION
            : trim($codigo);

        $categoria = $this->connection->table('expense_categories')
            ->where('code', $codigo)
            ->first();

        if ($categoria === null) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_SIN_CUENTA_PROMOCION, [
                'category' => $codigo,
            ]);
        }

        $cuenta = trim((string) ($categoria->account_code ?? ''));

        if ($cuenta === '') {
            throw new DomainException(DomainErrorCode::GIFT_CARD_SIN_CUENTA_PROMOCION, [
                'category' => $codigo,
            ]);
        }

        return $cuenta;
    }

    /**
     * Un IMPORTE POSITIVO, como texto decimal.
     *
     * @throws DomainException Cuando el importe no es positivo.
     */
    private function importePositivo(mixed $value, string $label): BigDecimal
    {
        $importe = BigDecimal::of(PosAmount::declare($value, $label));

        if ($importe->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_IMPORTE_NO_POSITIVO, [
                'amount' => (string) $importe,
            ]);
        }

        return $importe->toScale(4, RoundingMode::HALF_UP);
    }

    /**
     * Normaliza un importe a la escala de la columna.
     */
    private function escala(mixed $value): string
    {
        return (string) BigDecimal::of(PosAmount::text($value))
            ->toScale(4, RoundingMode::HALF_UP);
    }

    /**
     * El RESUMEN de la tarjeta: lo que la pantalla necesita.
     *
     * @return array<string, mixed>
     */
    private function resumen(?object $tarjeta, string $balance): array
    {
        if ($tarjeta === null) {
            return [];
        }

        return [
            'id' => (int) $tarjeta->id,
            'card_no' => (string) $tarjeta->card_no,
            'store_id' => (int) $tarjeta->store_id,
            'customer_id' => $tarjeta->customer_id === null ? null : (int) $tarjeta->customer_id,
            'campaign_id' => $tarjeta->campaign_id === null ? null : (int) $tarjeta->campaign_id,
            'value' => $this->escala($tarjeta->value),
            'balance' => $balance,
            'expires_at' => $tarjeta->expires_at === null ? null : (string) $tarjeta->expires_at,
            'status' => (string) $tarjeta->status,
            'created_at' => (string) $tarjeta->created_at,
        ];
    }
}
