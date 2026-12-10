<?php

namespace App\Domain\Purchasing;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Support\Pos\PosAmount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Database\Connection;

/**
 * El PROVEEDOR: su ficha, su ficha de tienda, su LIBRO y su DEUDA.
 *
 * REGLA que fija esta clase: *el maestro del proveedor guarda la IDENTIDAD y
 * su ficha de tienda guarda el ESTADO POR TIENDA* (el patron maestro/bridge
 * del repositorio). Un proveedor existe en el catalogo; el que compra a la
 * tienda es su ficha en esa tienda.
 *
 * Y LA DEUDA AL PROVEEDOR es UN SALDO DERIVADO, no un contador: sale de los
 * HECHOS que la crean y la borran, que son las compras, las devoluciones, los
 * pagos y el LIBRO. El cache (`supplier_stores.balance` y
 * `supplier_stores.due`) se refresca DESPUES de cada hecho, en la MISMA
 * transaccion: el cache se puede desfasar, la verdad no.
 *
 * Y EL LIBRO (`supplier_ledger_entries`) es el MINI-LIBRO del proveedor, con
 * la misma forma que el del cliente: el importe CON SU SIGNO (POSITIVO es lo
 * que la tienda DEBE al proveedor, y NEGATIVO es el ANTICIPO: lo que el
 * proveedor le debe a la tienda). El libro lleva los movimientos que NO se
 * derivan de las compras, las devoluciones y los pagos, y el primero es el
 * MOVIMIENTO DE APERTURA: el saldo certificado del corte con el legacy. Y el
 * segundo es su AJUSTE: una certificacion corregida deja el DELTA en el libro
 * (con su signo), en la misma transaccion que el asiento de correccion.
 *
 * POR QUE EL LIBRO ESTA EN LA DERIVACION: sin el, un saldo CERTIFICADO se
 * pierde en la siguiente compra, porque la compra se sumaba a una derivacion
 * que no sabia nada de el. Con el, la cifra certificada sobrevive.
 *
 * Y LA DEUDA es el `max(0, saldo)`: un saldo a favor del proveedor es un
 * anticipo, no una deuda. El anticipo NO es un error del dato: es un hecho, y
 * esta REGISTRADO en el libro con su signo.
 *
 * Los importes viajan como TEXTO decimal (`'120.0000'`), nunca como float.
 *
 * Y SUS FRASES SON COPY DE PANTALLA: las ve la persona en la pantalla de los
 * proveedores: el proveedor sin nombre y el que no tiene ficha en la tienda.
 *
 * El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una persona puede
 * leer en una pantalla es copy; una frase que solo ve el operador en la
 * consola o en el log es un diagnostico (y vive en el `detail` del codigo).
 *
 * @frases copy
 */
final readonly class SupplierService
{
    /** La escala de las columnas: `numeric(25,4)`. */
    private const SCALE = 4;

    public function __construct(private Connection $connection) {}

    /**
     * DA DE ALTA un proveedor y le abre ficha en la tienda.
     *
     * REGLAS que fija este metodo:
     *
     *  1. El NOMBRE es OBLIGATORIO: un proveedor sin nombre no se puede
     *     distinguir de otro.
     *  2. El proveedor nace con FICHA en la tienda: la compra es una relacion
     *     entre una tienda y un proveedor, y sin ficha no hay donde dejar la
     *     deuda.
     *
     * @param  array<string, mixed>  $datos  Los datos del maestro. Los
     *                                       importes no se aceptan aqui: el
     *                                       proveedor no tiene saldo propio.
     * @return int El id del proveedor.
     *
     * @throws DomainException Cuando el nombre no esta.
     */
    public function register(int $storeId, array $datos): int
    {
        $nombre = trim((string) ($datos['name'] ?? ''));

        if ($nombre === '') {
            throw new DomainException(DomainErrorCode::PURCHASING_PROVEEDOR_SIN_NOMBRE, []);
        }

        return $this->connection->transaction(function () use ($storeId, $datos, $nombre): int {
            $supplierId = (int) $this->connection->table('suppliers')->insertGetId([
                'name' => $nombre,
                'email' => $this->texto($datos['email'] ?? null),
                'phone' => $this->texto($datos['phone'] ?? null),
                'mobile' => $this->texto($datos['mobile'] ?? null),
                'address' => $this->texto($datos['address'] ?? null),
                'city' => $this->texto($datos['city'] ?? null),
                'zip_code' => $this->texto($datos['zip_code'] ?? null),
                'country_id' => $this->entero($datos['country_id'] ?? null),
                'state' => $this->texto($datos['state'] ?? null),
                'tax_id' => $this->texto($datos['tax_id'] ?? null),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->abreFicha($supplierId, $storeId);

            return $supplierId;
        });
    }

    /**
     * El SALDO del proveedor en una tienda: lo que la tienda le debe, CON SU
     * SIGNO.
     *
     * REGLA que fija este metodo: *el saldo del proveedor se DERIVA de sus
     * hechos*: las compras que no estan anuladas (suman), las devoluciones
     * (restan), los pagos (restan) y el LIBRO (suma, con su signo). El signo
     * va en el importe: positivo es deuda y NEGATIVO es un ANTICIPO (un saldo
     * a favor del proveedor), que no es un error: es un hecho.
     *
     * Y EL LIBRO ESTA EN LA SUMA: sin el, un saldo certificado se pierde en la
     * siguiente compra.
     *
     * @return string El saldo, como texto decimal, con su signo.
     */
    public function balance(int $supplierId, int $storeId): string
    {
        $compras = $this->connection->table('purchases')
            ->join('purchase_totals', 'purchase_totals.purchase_id', '=', 'purchases.id')
            ->where('purchases.store_id', $storeId)
            ->where('purchases.supplier_id', $supplierId)
            ->where('purchases.status', '!=', 'cancelled')
            ->sum('purchase_totals.grand_total');

        $devoluciones = $this->connection->table('purchase_returns')
            ->join('purchases', 'purchases.id', '=', 'purchase_returns.purchase_id')
            ->where('purchase_returns.store_id', $storeId)
            ->where('purchases.supplier_id', $supplierId)
            ->sum('purchase_returns.total');

        $pagos = $this->connection->table('purchase_payments')
            ->join('purchases', 'purchases.id', '=', 'purchase_payments.purchase_id')
            ->where('purchases.store_id', $storeId)
            ->where('purchases.supplier_id', $supplierId)
            ->sum('purchase_payments.amount');

        // EL LIBRO: los movimientos que NO estan en las tablas de arriba. El
        // primero es el movimiento de APERTURA (el saldo certificado del
        // corte con el legacy).
        $libro = $this->connection->table('supplier_ledger_entries')
            ->where('supplier_id', $supplierId)
            ->where('store_id', $storeId)
            ->sum('amount');

        $saldo = BigDecimal::of($this->decimal($compras ?? '0'))
            ->minus(BigDecimal::of($this->decimal($devoluciones ?? '0')))
            ->minus(BigDecimal::of($this->decimal($pagos ?? '0')))
            ->plus(BigDecimal::of($this->decimal($libro ?? '0')))
            ->toScale(self::SCALE, RoundingMode::HALF_UP);

        return (string) $saldo;
    }

    /**
     * Lo que la tienda DEBE al proveedor: el max(0, saldo).
     *
     * REGLA que fija este metodo: *un saldo NEGATIVO es un anticipo*: no se
     * debe nada, y la deuda es cero, no un numero negativo. El anticipo sigue
     * REGISTRADO en el libro (con su signo) y el saldo del bridge lo dice
     * tambien: lo que la tienda le debe al proveedor es cero, y lo que el
     * proveedor le debe a la tienda es el anticipo.
     */
    public function due(int $supplierId, int $storeId): string
    {
        return $this->deudaDe($this->balance($supplierId, $storeId));
    }

    /**
     * REGISTRA el MOVIMIENTO DE APERTURA del libro del proveedor y devuelve
     * su id.
     *
     * REGLAS que fija este metodo:
     *
     *  1. El importe CON SU SIGNO: POSITIVO es lo que la tienda DEBE al
     *     proveedor y NEGATIVO es el ANTICIPO (lo que el proveedor le debe a
     *     la tienda). El signo NO se invierte: el llamante dice en que
     *     sentido esta el saldo.
     *  2. El TIPO es `opening`, el PROPIO: un saldo de partida no es una
     *     compra, ni una devolucion, ni un pago.
     *  3. El `balance_after` es el saldo DERIVADO tras el movimiento, y el
     *     cache se refresca en la MISMA transaccion del movimiento.
     *
     * @param  string  $amount  El saldo certificado, como texto decimal, CON su signo.
     * @param  string  $referenceNo  La traza del movimiento (el saldo que lo origina).
     * @param  DateTimeImmutable  $entryDate  La fecha del saldo.
     * @param  int  $openingBalanceId  La CERTIFICACION que origina el
     *                                 movimiento: el hecho dice de que
     *                                 certificacion viene.
     *
     * @throws DomainException Cuando el proveedor no tiene ficha en la tienda.
     */
    public function registerOpening(
        int $supplierId,
        int $storeId,
        string $amount,
        string $referenceNo,
        DateTimeImmutable $entryDate,
        int $openingBalanceId,
    ): int {
        return $this->registraMovimiento(
            supplierId: $supplierId,
            storeId: $storeId,
            type: 'opening',
            amount: $amount,
            referenceNo: $referenceNo,
            entryDate: $entryDate,
            openingBalanceId: $openingBalanceId,
        );
    }

    /**
     * REGISTRA el AJUSTE DE APERTURA del libro del proveedor y devuelve su
     * id.
     *
     * REGLAS que fija este metodo:
     *
     *  1. El importe CON SU SIGNO: es el DELTA entre lo que dice la
     *     certificacion y lo que el libro tiene de esa certificacion. Un delta
     *     NEGATIVO (la carga se corrigio a la baja) RESTA: el saldo del
     *     proveedor es la SUMA CON SIGNO de sus movimientos, y un movimiento que
     *     guardara su magnitud (el `abs()`) dejaria al proveedor debiendo mas
     *     de lo que dice el acta.
     *  2. El TIPO es `opening_adjustment`, el PROPIO: un ajuste de apertura no
     *     es una compra, ni una devolucion, ni un pago (los tres se derivan de
     *     sus tablas), ni una `opening` (la apertura es UNA por par (tienda,
     *     proveedor), y el ajuste es OTRO hecho).
     *  3. La CERTIFICACION que lo origina: el hecho dice de que certificacion
     *     viene, y sin esa referencia el corrector no sabe que ya ajusto (y la
     *     correccion no seria idempotente).
     *  4. El `balance_after` es el saldo DERIVADO tras el movimiento, y el
     *     cache se refresca en la MISMA transaccion del movimiento.
     *
     * @param  string  $amount  El delta del ajuste, como texto decimal, CON su signo.
     * @param  string  $referenceNo  La traza del movimiento (la certificacion que lo origina).
     * @param  DateTimeImmutable  $entryDate  La fecha de la certificacion que se ajusta.
     * @param  int  $openingBalanceId  La CERTIFICACION que origina el ajuste.
     *
     * @throws DomainException Cuando el proveedor no tiene ficha en la tienda.
     */
    public function registerOpeningAdjustment(
        int $supplierId,
        int $storeId,
        string $amount,
        string $referenceNo,
        DateTimeImmutable $entryDate,
        int $openingBalanceId,
    ): int {
        return $this->registraMovimiento(
            supplierId: $supplierId,
            storeId: $storeId,
            type: 'opening_adjustment',
            amount: $amount,
            referenceNo: $referenceNo,
            entryDate: $entryDate,
            openingBalanceId: $openingBalanceId,
        );
    }

    /**
     * REGISTRA un MOVIMIENTO en el libro del proveedor.
     *
     * La parte COMUN de la apertura y de su ajuste: escribir el movimiento,
     * recalcular su `balance_after` desde los movimientos y refrescar el
     * cache, todo en la MISMA transaccion. Vive aqui y no duplicada en los dos
     * metodos publicos porque el codigo que se duplica DIVERGE: dos copias
     * del cache y del `balance_after` son dos verdades.
     *
     * @throws DomainException Cuando el proveedor no tiene ficha en la tienda.
     */
    private function registraMovimiento(
        int $supplierId,
        int $storeId,
        string $type,
        string $amount,
        string $referenceNo,
        DateTimeImmutable $entryDate,
        int $openingBalanceId,
    ): int {
        $importe = BigDecimal::of($this->decimal($amount))->toScale(self::SCALE, RoundingMode::HALF_UP);

        return $this->connection->transaction(function () use (
            $supplierId,
            $storeId,
            $type,
            $importe,
            $referenceNo,
            $entryDate,
            $openingBalanceId
        ): int {
            // El proveedor tiene ficha en la tienda: sin ella no hay donde
            // dejar ni el movimiento ni el cache del saldo.
            $this->exigeFicha($supplierId, $storeId);

            $entryId = (int) $this->connection->table('supplier_ledger_entries')->insertGetId([
                'supplier_id' => $supplierId,
                'store_id' => $storeId,
                'type' => $type,
                'reference_no' => $referenceNo,
                'amount' => (string) $importe,
                'entry_date' => $entryDate->format('Y-m-d'),
                // LA CERTIFICACION que lo origino: solo el movimiento de
                // apertura y su ajuste la tienen, y sin ella no se sabe que
                // se aplico.
                'opening_balance_id' => $openingBalanceId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // El `balance_after` es el saldo DERIVADO tras el movimiento: se
            // recalcula DESDE los hechos, con este ya dentro.
            $saldo = $this->balance($supplierId, $storeId);

            $this->connection->table('supplier_ledger_entries')
                ->where('id', $entryId)
                ->update([
                    'balance_after' => $saldo,
                    'updated_at' => now(),
                ]);

            // El cache se actualiza en la MISMA transaccion del movimiento.
            $this->refreshCache($supplierId, $storeId);

            return $entryId;
        });
    }

    /**
     * REFRESCA el cache del saldo del proveedor.
     *
     * Se llama DENTRO de la transaccion del hecho que lo cambia: si el hecho
     * se revierte, el cache tambien.
     *
     * Y EL CACHE LLEVA LAS DOS CIFRAS, como las del cliente: el SALDO con su
     * signo (puede ser un anticipo) y la DEUDA (el max(0, saldo)).
     */
    public function refreshCache(int $supplierId, int $storeId): void
    {
        $saldo = $this->balance($supplierId, $storeId);

        $this->connection->table('supplier_stores')
            ->where('supplier_id', $supplierId)
            ->where('store_id', $storeId)
            ->update([
                'balance' => $saldo,
                'due' => $this->deudaDe($saldo),
                'updated_at' => now(),
            ]);
    }

    /**
     * El proveedor TIENE ficha en la tienda.
     *
     * REGLA que fija este metodo: *la compra necesita la ficha del proveedor
     * en la tienda*: sin ella no hay donde dejar la deuda, ni donde derivar
     * el saldo. Y el fallo lo dice, con su mensaje.
     *
     * @throws DomainException Cuando el proveedor no tiene ficha en la
     *                         tienda.
     */
    public function exigeFicha(int $supplierId, int $storeId): void
    {
        $existe = $this->connection->table('supplier_stores')
            ->where('supplier_id', $supplierId)
            ->where('store_id', $storeId)
            ->exists();

        if ($existe) {
            return;
        }

        throw new DomainException(DomainErrorCode::PURCHASING_PROVEEDOR_FUERA_DE_TIENDA, [
            'supplier' => $supplierId,
            'store' => $storeId,
        ]);
    }

    /**
     * Abre la ficha del proveedor en la tienda, si no la tiene.
     */
    private function abreFicha(int $supplierId, int $storeId): void
    {
        $existe = $this->connection->table('supplier_stores')
            ->where('supplier_id', $supplierId)
            ->where('store_id', $storeId)
            ->exists();

        if ($existe) {
            return;
        }

        $this->connection->table('supplier_stores')->insert([
            'supplier_id' => $supplierId,
            'store_id' => $storeId,
            'balance' => '0.0000',
            'due' => '0.0000',
            'status' => 'active',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * La DEUDA que corresponde a un saldo: el max(0, saldo).
     *
     * Un saldo NEGATIVO es un ANTICIPO: no se debe nada, y la deuda es cero,
     * no un numero negativo.
     */
    private function deudaDe(string $saldo): string
    {
        $balance = BigDecimal::of($saldo);

        return $balance->isNegative()
            ? (string) BigDecimal::zero()->toScale(self::SCALE, RoundingMode::HALF_UP)
            : (string) $balance;
    }

    /**
     * Un TEXTO de la entrada, o `null` si no hay.
     */
    private function texto(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    /**
     * Un ENTERO de la entrada, o `null` si no hay.
     */
    private function entero(mixed $valor): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return (int) $valor;
    }

    /**
     * Normaliza un importe a la escala de la columna.
     */
    private function decimal(mixed $valor): string
    {
        return PosAmount::text($valor);
    }
}
