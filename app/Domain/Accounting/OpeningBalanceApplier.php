<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Enums\AccountRole;
use App\Domain\Credit\CustomerBalanceService;
use App\Domain\Inventory\OpeningLotService;
use App\Domain\Inventory\StockInvariant;
use App\Domain\Purchasing\SupplierService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use RuntimeException;

/**
 * La APLICACION de los saldos CERTIFICADOS: el ACTA se convierte en estado
 * operativo.
 *
 * EL DEFECTO QUE ESTA CLASE CIERRA: la firma de los saldos de apertura era
 * el ACTA, no la CARGA. Las cifras se quedaban en `opening_balances` y el v2
 * se deriva de HECHOS, asi que el v2 arrancaba con los saldos certificados y
 * con el estado operativo en cero: dos verdades.
 *
 * Y LAS CUATRO FAMILIAS tienen camino al estado operativo:
 *
 *  - el STOCK: el stock del v2 es la suma de los LOTES, y un lote lo abria
 *    una compra o una transferencia. Aqui lo abre el LOTE DE APERTURA, con su
 *    origen (`opening`), su cantidad y su valor certificados;
 *  - el CREDITO A FAVOR DEL CLIENTE: el mini-libro tiene un `adjustment` que
 *    suma el valor ABSOLUTO. Aqui lo abre el MOVIMIENTO DE APERTURA, con el
 *    importe CON SU SIGNO;
 *  - la DEUDA DEL PROVEEDOR: el v2 no tenia libro de proveedores y su saldo se
 *    derivaba de las compras, las devoluciones y los pagos, asi que un saldo
 *    CERTIFICADO se perdia en la siguiente compra. Aqui lo abre el MOVIMIENTO
 *    DE APERTURA del LIBRO del proveedor (`supplier_ledger_entries`), con el
 *    importe CON SU SIGNO, y la derivacion lo SUMA;
 *  - la CUENTA DE EFECTIVO: su dinero vive en SU cuenta contable
 *    (`bank_account_stores.account_code`), y por eso su saldo certificado se
 *    asienta en esa cuenta, y no en la de la caja del plan.
 *
 * Y EL ASIENTO es el MISMO camino que el saldo de apertura de la caja
 * (`CashRegisterService`): un asiento por familia (y por cuenta de efectivo),
 * con la linea NETA, del tipo `opening_balance` que ya existe en el catalogo.
 * El detalle por producto, por cliente y por proveedor vive en los lotes y en
 * los mini-libros; el libro lleva la foto de la familia.
 *
 * REGLAS que fija esta clase:
 *
 *  1. SOLO SE APLICAN LOS SALDOS CERTIFICADOS: `certified_at` Y
 *     `certified_by`. Un saldo sin firma es un saldo que la direccion
 *     financiera todavia no ha firmado.
 *  2. LA APLICACION ES IDEMPOTENTE: un lote de apertura, un movimiento de
 *     apertura y un asiento de apertura son UNO por par (tienda, entidad), y
 *     el asiento es UNO por familia. El dia del corte se puede correr dos
 *     veces, y aplicarlos dos veces seria cargar el stock dos veces.
 *  3. LA CONTABILIDAD EXIGE SU CUENTA: como la apertura de la caja, si a la
 *     tienda le falta la cuenta donde asentar, la aplicacion falla con un
 *     mensaje util y NO se aplica nada: un saldo de apertura sin cuenta donde
 *     asentar no es un saldo.
 *  4. EL ASIENTO YA ESCRITO NO SE REESCRIBE, PERO SU DESFASE SE DICE: un
 *     asiento es un HECHO, y un hecho no se reescribe. Pero si despues se
 *     certifica un saldo mas, la linea neta de la familia deja de cuadrar con
 *     el asiento, mientras que el estado operativo (los lotes y los
 *     mini-libros) ya tiene la cifra nueva: eso son DOS VERDADES. El comando
 *     las dice, y su codigo de salida lo refleja: corregir un asiento es una
 *     DECISION del mantenedor (un asiento de correccion, o rehacer el corte),
 *     no una reescritura automatica.
 */
final readonly class OpeningBalanceApplier
{
    /** La escala de las columnas: `numeric(25,4)`. */
    private const SCALE = 4;

    /** La familia del STOCK: su camino es el LOTE de apertura. */
    public const FAMILIA_STOCK = 'stock';

    /** La familia del CLIENTE: su camino es el MOVIMIENTO de apertura. */
    public const FAMILIA_CLIENTE = 'customer_balance';

    /** La familia del PROVEEDOR: su camino es el MOVIMIENTO de apertura. */
    public const FAMILIA_PROVEEDOR = 'supplier_balance';

    /** La familia de la CUENTA DE EFECTIVO: su camino es el ASIENTO. */
    public const FAMILIA_CAJA = 'cash';

    /** El `reference_type` del asiento de apertura del STOCK. */
    public const ASIENTO_STOCK = 'opening_stock';

    /** El `reference_type` del asiento de apertura de los CLIENTES. */
    public const ASIENTO_CLIENTE = 'opening_customer_balance';

    /** El `reference_type` del asiento de apertura de los PROVEEDORES. */
    public const ASIENTO_PROVEEDOR = 'opening_supplier_balance';

    /** El `reference_type` del asiento de apertura de las CUENTAS DE EFECTIVO. */
    public const ASIENTO_CAJA = 'opening_cash';

    public function __construct(private Connection $connection) {}

    /**
     * APLICA los saldos certificados de una tienda al estado operativo.
     *
     * @param  int  $storeId  La tienda.
     * @param  int|null  $actorId  Quien aplica (quien corre el comando).
     *
     * @throws RuntimeException Cuando a la tienda le falta la cuenta donde
     *                          asentar, o cuando un saldo no se puede aplicar.
     */
    public function apply(int $storeId, ?int $actorId = null): OpeningBalanceApplication
    {
        $certificados = $this->saldos($storeId, true);
        $sinCertificar = $this->plana($this->saldos($storeId, false));

        return $this->connection->transaction(function () use ($storeId, $actorId, $certificados, $sinCertificar): OpeningBalanceApplication {
            [$aplicados, $yaAplicados] = $this->clasifica($storeId, $certificados);

            foreach ($aplicados as $saldo) {
                // 1. EL STOCK: el LOTE DE APERTURA.
                if ($saldo['kind'] === self::FAMILIA_STOCK) {
                    (new OpeningLotService($this->connection, new StockInvariant($this->connection)))->open(
                        storeId: $storeId,
                        productId: (int) $saldo['entity_id'],
                        quantity: (string) $saldo['quantity'],
                        value: (string) $saldo['amount'],
                        asOf: $this->fecha((string) $saldo['as_of']),
                    );

                    continue;
                }

                // 2. LOS CLIENTES: el MOVIMIENTO DE APERTURA del mini-libro,
                //    con el importe CON SU SIGNO.
                if ($saldo['kind'] === self::FAMILIA_CLIENTE) {
                    (new CustomerBalanceService($this->connection))->registerOpening(
                        customerId: (int) $saldo['entity_id'],
                        storeId: $storeId,
                        amount: (string) $saldo['amount'],
                        referenceNo: 'APERTURA-'.$saldo['id'],
                        entryDate: $this->fecha((string) $saldo['as_of']),
                    );

                    continue;
                }

                // 3. LOS PROVEEDORES: el MOVIMIENTO DE APERTURA del libro,
                //    con el importe CON SU SIGNO (un anticipo es un saldo a
                //    favor, y no es un error).
                if ($saldo['kind'] === self::FAMILIA_PROVEEDOR) {
                    (new SupplierService($this->connection))->registerOpening(
                        supplierId: (int) $saldo['entity_id'],
                        storeId: $storeId,
                        amount: (string) $saldo['amount'],
                        referenceNo: 'APERTURA-'.$saldo['id'],
                        entryDate: $this->fecha((string) $saldo['as_of']),
                    );

                    continue;
                }

                // 4. LA CUENTA DE EFECTIVO: su camino es el ASIENTO, en la
                //    cuenta donde vive ese dinero. No hay movimiento: el
                //    efectivo no tiene mini-libro, tiene el libro contable.
            }

            // 5. LOS ASIENTOS: uno por familia (y por cuenta de efectivo).
            $asientos = $this->escribeLosAsientos($storeId, $certificados, $actorId);

            return new OpeningBalanceApplication(
                aplicados: $aplicados,
                yaAplicados: $yaAplicados,
                sinCertificar: $sinCertificar,
                asientos: $asientos,
            );
        });
    }

    /**
     * Lo que SE APLICARIA, sin escribir NADA.
     *
     * Es la mitad de SOLO LECTURA del comando: dice QUE va a pasar, sin que
     * pase. Los saldos que ya estan en el estado operativo se distinguen de
     * los que no, porque la aplicacion es IDEMPOTENTE.
     */
    public function preview(int $storeId): OpeningBalanceApplication
    {
        $certificados = $this->saldos($storeId, true);

        [$aplicados, $yaAplicados] = $this->clasifica($storeId, $certificados);

        return new OpeningBalanceApplication(
            aplicados: $aplicados,
            yaAplicados: $yaAplicados,
            sinCertificar: $this->plana($this->saldos($storeId, false)),
            // Y LOS ASIENTOS YA ESCRITOS, con su desfase: la previsualizacion
            // no escribe, pero si DICE lo que encuentra.
            asientos: $this->revisaLosAsientos($storeId, $certificados),
        );
    }

    /**
     * CLASIFICA los saldos certificados: los que hay que aplicar y los que ya
     * estan en el estado operativo.
     *
     * REGLA que fija este metodo: *un lote de apertura y un movimiento de
     * apertura son UNO por par (tienda, entidad)*. Un saldo que ya tiene su
     * hecho en el estado operativo NO se vuelve a aplicar: aplicarlo dos veces
     * seria cargar el stock dos veces.
     *
     * @param  array<string, list<array<string, mixed>>>  $certificados
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function clasifica(int $storeId, array $certificados): array
    {
        $aplicados = [];
        $yaAplicados = [];

        foreach ($certificados[self::FAMILIA_STOCK] as $saldo) {
            // UN SALDO DE STOCK SIN UNIDADES no tiene lote: el estado
            // operativo ya es el certificado (cero unidades), asi que no hay
            // nada que aplicar. Y si el VALOR no es cero, la cifra no cuadra:
            // el valor se reparte entre las unidades, y no hay unidades.
            if (BigDecimal::of((string) $saldo['quantity'])->isZero()) {
                if (! BigDecimal::of((string) $saldo['amount'])->isZero()) {
                    throw new RuntimeException(
                        "El saldo de stock del producto {$saldo['entity_id']} tiene CERO unidades y un valor distinto de cero: "
                        .'el valor del inventario se reparte entre las unidades, y no hay unidades.'
                    );
                }

                $yaAplicados[] = $saldo;

                continue;
            }

            if ($this->loteDeApertura($storeId, (int) $saldo['entity_id']) !== null) {
                $yaAplicados[] = $saldo;

                continue;
            }

            $aplicados[] = $saldo;
        }

        foreach ($certificados[self::FAMILIA_CLIENTE] as $saldo) {
            if ($this->movimientoDeApertura($storeId, (int) $saldo['entity_id']) !== null) {
                $yaAplicados[] = $saldo;

                continue;
            }

            $aplicados[] = $saldo;
        }

        foreach ($certificados[self::FAMILIA_PROVEEDOR] as $saldo) {
            if ($this->movimientoDeAperturaDelProveedor($storeId, (int) $saldo['entity_id']) !== null) {
                $yaAplicados[] = $saldo;

                continue;
            }

            $aplicados[] = $saldo;
        }

        foreach ($certificados[self::FAMILIA_CAJA] as $saldo) {
            // UNA CUENTA DE EFECTIVO SIN DINERO no tiene nada que asentar: el
            // estado operativo ya es el certificado (cero).
            if (BigDecimal::of((string) $saldo['amount'])->isZero()) {
                $yaAplicados[] = $saldo;

                continue;
            }

            $vinculo = $this->vinculoDelEfectivo($storeId, (int) $saldo['entity_id']);

            if ($this->asientoDeApertura($storeId, self::ASIENTO_CAJA, (int) $vinculo->id) !== null) {
                $yaAplicados[] = $saldo;

                continue;
            }

            $aplicados[] = $saldo;
        }

        return [$aplicados, $yaAplicados];
    }

    /**
     * LOS ASIENTOS: uno por familia (y por cuenta de efectivo), con la linea
     * NETA.
     *
     * - el STOCK: DEBE las existencias (el rol `inventory`) y ABONA el capital
     *   (el rol `equity`). Es el mismo criterio que el saldo de partida de la
     *   caja, con las cuentas del plan de la tienda;
     * - los CLIENTES: la linea neta de la familia, con la cartera (el rol
     *   `receivable`) DEBE o HABER segun el SIGNO del neto, contra el capital.
     *   Un saldo neto NEGATIVO (credito a favor del cliente) es un HABER de la
     *   cartera: lo que la tienda le debe;
     * - los PROVEEDORES: lo mismo, con el PASIVO (el rol `liability`): lo que
     *   la tienda DEBE al proveedor es un pasivo, y un anticipo (un saldo
     *   NEGATIVO) es un HABER de ese pasivo;
     * - las CUENTAS DE EFECTIVO: una entrada POR CUENTA, en la cuenta donde
     *   vive ese dinero: la que declara su vinculo con la tienda, o la de la
     *   caja del plan si no declara ninguna.
     *
     * Y UNA LINEA NETA DE CERO NO SE ASIENTA: el libro no admite lineas a
     * cero, y sin movimiento no hay nada que asentar.
     *
     * @param  array<string, list<array<string, mixed>>>  $certificados
     * @return list<array{familia: string, entry_id: int|null, amount: string, neto: string, estado: string}>
     */
    private function escribeLosAsientos(int $storeId, array $certificados, ?int $actorId): array
    {
        $asientos = [];

        foreach ($this->asientosDeApertura($storeId, $certificados) as $descriptor) {
            $asiento = $this->escribeElAsiento($storeId, $descriptor, $actorId);

            if ($asiento !== null) {
                $asientos[] = $asiento;
            }
        }

        return $asientos;
    }

    /**
     * LOS ASIENTOS DE APERTURA que hay que escribir, con sus cuentas.
     *
     * Es la PREPARACION de los asientos, y la comparten la escritura y la
     * revision: las dos caminos tienen que mirar la MISMA linea neta, o el
     * desfase que uno ve y el otro no es un desfase: es una contradiccion.
     *
     * @param  array<string, list<array<string, mixed>>>  $certificados
     * @return list<array{familia: string, reference_type: string, reference_id: int, total: string, cargo_rol: AccountRole|null, cargo_cuenta: string|null, abono_rol: AccountRole|null, abono_cuenta: string|null, business_date: DateTimeImmutable, description: string}>
     */
    private function asientosDeApertura(int $storeId, array $certificados): array
    {
        $asientos = [];

        $stock = $certificados[self::FAMILIA_STOCK] ?? [];

        if ($stock !== []) {
            $asientos[] = [
                'familia' => self::FAMILIA_STOCK,
                'reference_type' => self::ASIENTO_STOCK,
                'reference_id' => $storeId,
                'total' => $this->suma($stock),
                'cargo_rol' => AccountRole::Inventory,
                'cargo_cuenta' => null,
                'abono_rol' => AccountRole::Equity,
                'abono_cuenta' => null,
                'business_date' => $this->fechaDe($stock),
                'description' => 'Saldo de apertura del stock certificado',
            ];
        }

        $clientes = $certificados[self::FAMILIA_CLIENTE] ?? [];

        if ($clientes !== []) {
            $neto = $this->suma($clientes);
            $esDebito = BigDecimal::of($neto)->isPositive();

            $asientos[] = [
                'familia' => self::FAMILIA_CLIENTE,
                'reference_type' => self::ASIENTO_CLIENTE,
                'reference_id' => $storeId,
                'total' => (string) BigDecimal::of($neto)->abs(),
                'cargo_rol' => $esDebito ? AccountRole::Receivable : AccountRole::Equity,
                'cargo_cuenta' => null,
                'abono_rol' => $esDebito ? AccountRole::Equity : AccountRole::Receivable,
                'abono_cuenta' => null,
                'business_date' => $this->fechaDe($clientes),
                'description' => 'Saldo de apertura del credito de los clientes',
            ];
        }

        $proveedores = $certificados[self::FAMILIA_PROVEEDOR] ?? [];

        if ($proveedores !== []) {
            $neto = $this->suma($proveedores);
            $esDebito = BigDecimal::of($neto)->isPositive();

            $asientos[] = [
                'familia' => self::FAMILIA_PROVEEDOR,
                'reference_type' => self::ASIENTO_PROVEEDOR,
                'reference_id' => $storeId,
                'total' => (string) BigDecimal::of($neto)->abs(),
                'cargo_rol' => $esDebito ? AccountRole::Liability : AccountRole::Equity,
                'cargo_cuenta' => null,
                'abono_rol' => $esDebito ? AccountRole::Equity : AccountRole::Liability,
                'abono_cuenta' => null,
                'business_date' => $this->fechaDe($proveedores),
                'description' => 'Saldo de apertura de la deuda de los proveedores',
            ];
        }

        // LAS CUENTAS DE EFECTIVO: una entrada POR CUENTA, porque el dinero de
        // cada una vive en SU cuenta contable.
        foreach ($this->cuentasDeEfectivoConSaldo($storeId, $certificados) as $cuenta) {
            $asientos[] = $cuenta;
        }

        return $asientos;
    }

    /**
     * LAS CUENTAS DE EFECTIVO CON SALDO CERTIFICADO, y la cuenta donde se
     * asienta cada una.
     *
     * REGLA que fija este metodo: *el dinero de una cuenta de efectivo vive
     * en SU cuenta*. El v2 le da a cada cuenta de efectivo su propia cuenta
     * contable (`bank_account_stores.account_code`), y el movimiento bancario
     * la mueve: si el saldo certificado se asientara en otra cuenta, el libro
     * contable y el saldo certificado serian DOS VERDADES.
     *
     * Y UNA CUENTA DE EFECTIVO QUE NO DECLARA CUENTA PROPIA es la CAJA de la
     * tienda, y su dinero es el de la cuenta de efectivo del plan: la misma
     * donde se asienta la partida del cajon.
     *
     * @param  array<string, list<array<string, mixed>>>  $certificados
     * @return list<array{familia: string, reference_type: string, reference_id: int, total: string, cargo_rol: AccountRole|null, cargo_cuenta: string|null, abono_rol: AccountRole|null, abono_cuenta: string|null, business_date: DateTimeImmutable, description: string}>
     */
    private function cuentasDeEfectivoConSaldo(int $storeId, array $certificados): array
    {
        $cuentas = [];

        foreach ($certificados[self::FAMILIA_CAJA] ?? [] as $saldo) {
            $importe = BigDecimal::of((string) $saldo['amount']);

            // UNA LINEA NETA DE CERO NO SE ASIENTA: el libro no admite lineas
            // a cero, y sin movimiento no hay nada que asentar.
            if ($importe->isZero()) {
                continue;
            }

            $vinculo = $this->vinculoDelEfectivo($storeId, (int) $saldo['entity_id']);

            $cuenta = trim((string) ($vinculo->account_code ?? ''));

            // El SIGNO decide el sentido: un saldo NEGATIVO es una cuenta de
            // efectivo en descubierto, y es un HABER de esa cuenta.
            $esDebito = $importe->isPositive();

            $cuentas[] = [
                'familia' => self::FAMILIA_CAJA,
                'reference_type' => self::ASIENTO_CAJA,
                'reference_id' => (int) $vinculo->id,
                'total' => (string) $importe->abs(),
                'cargo_rol' => $esDebito
                    ? ($cuenta === '' ? AccountRole::Cash : null)
                    : AccountRole::Equity,
                'cargo_cuenta' => $esDebito && $cuenta !== '' ? $cuenta : null,
                'abono_rol' => $esDebito
                    ? AccountRole::Equity
                    : ($cuenta === '' ? AccountRole::Cash : null),
                'abono_cuenta' => ! $esDebito && $cuenta !== '' ? $cuenta : null,
                'business_date' => $this->fecha((string) $saldo['as_of']),
                'description' => 'Saldo de apertura de la cuenta de efectivo',
            ];
        }

        return $cuentas;
    }

    /**
     * LOS ASIENTOS YA ESCRITOS, y si su importe sigue siendo la linea neta de
     * la familia.
     *
     * SOLO LECTURA: no escribe NADA. Es lo que mira la PREVISUALIZACION, para
     * que el desfase se sepa ANTES de aplicar y no despues.
     *
     * @param  array<string, list<array<string, mixed>>>  $certificados
     * @return list<array{familia: string, entry_id: int|null, amount: string, neto: string, estado: string}>
     */
    private function revisaLosAsientos(int $storeId, array $certificados): array
    {
        $asientos = [];

        foreach ($this->asientosDeApertura($storeId, $certificados) as $descriptor) {
            $existente = $this->asientoDeApertura($storeId, $descriptor['reference_type'], $descriptor['reference_id']);

            if ($existente === null) {
                continue;
            }

            $desfasado = ! BigDecimal::of((string) $existente->amount)
                ->isEqualTo(BigDecimal::of($descriptor['total']));

            $asientos[] = [
                'familia' => $descriptor['familia'],
                'entry_id' => (int) $existente->id,
                'amount' => (string) $existente->amount,
                'neto' => $descriptor['total'],
                'estado' => $desfasado ? 'desfasado' : 'ya_escrito',
            ];
        }

        return $asientos;
    }

    /**
     * ESCRIBE el asiento de una familia, si no esta escrito.
     *
     * REGLA que fija este metodo: *el asiento de apertura es UNO por tienda y
     * familia* (y UNO por cuenta de efectivo). Se reconoce por su
     * `reference_type` y su `reference_id`, y un indice unico parcial de la
     * base lo prohibe: aplicarlos dos veces no puede escribir dos asientos.
     *
     * Y EL ASIENTO YA ESCRITO NO SE REESCRIBE: un asiento es un HECHO. Pero si
     * su importe ya no es la linea neta de la familia (porque despues se
     * certifico un saldo mas), el DESFASE se DICE: el estado operativo ya
     * tiene la cifra nueva y el libro contable tiene la vieja, y eso son dos
     * verdades. Corregir el asiento es una DECISION del mantenedor, no una
     * reescritura automatica.
     *
     * @param  array{familia: string, reference_type: string, reference_id: int, total: string, cargo_rol: AccountRole|null, cargo_cuenta: string|null, abono_rol: AccountRole|null, abono_cuenta: string|null, business_date: DateTimeImmutable, description: string}  $descriptor
     * @return array{familia: string, entry_id: int|null, amount: string, neto: string, estado: string}|null
     */
    private function escribeElAsiento(int $storeId, array $descriptor, ?int $actorId): ?array
    {
        $existente = $this->asientoDeApertura($storeId, $descriptor['reference_type'], $descriptor['reference_id']);

        if ($existente !== null) {
            // EL DESFASE: el importe del asiento ya escrito contra la linea
            // neta de la familia AHORA.
            $desfasado = ! BigDecimal::of((string) $existente->amount)
                ->isEqualTo(BigDecimal::of($descriptor['total']));

            return [
                'familia' => $descriptor['familia'],
                'entry_id' => (int) $existente->id,
                'amount' => (string) $existente->amount,
                'neto' => $descriptor['total'],
                'estado' => $desfasado ? 'desfasado' : 'ya_escrito',
            ];
        }

        // UNA LINEA NETA DE CERO NO SE ASIENTA: el libro no admite lineas a
        // cero, y sin movimiento no hay nada que asentar. Y aqui NO hace
        // falta cuenta donde asentar: sin partida no hay asiento ni
        // contrapartida (es el criterio de la apertura de la caja).
        if (BigDecimal::of($descriptor['total'])->isZero()) {
            return null;
        }

        $cuentaDelCargo = $this->resuelveLaCuenta(
            $storeId,
            $descriptor['cargo_rol'],
            $descriptor['cargo_cuenta'],
            $descriptor['cargo_rol'] === null ? 'la cuenta donde vive ese dinero' : $this->paraQue($descriptor['cargo_rol'])
        );

        $cuentaDelAbono = $this->resuelveLaCuenta(
            $storeId,
            $descriptor['abono_rol'],
            $descriptor['abono_cuenta'],
            $descriptor['abono_rol'] === null ? 'la contrapartida del asiento' : $this->paraQue($descriptor['abono_rol'])
        );

        $entryId = (new LedgerWriter($this->connection))->write(
            entryType: 'opening_balance',
            storeId: $storeId,
            occurredAt: $descriptor['business_date'],
            businessDate: $descriptor['business_date'],
            lines: [
                ['account' => $cuentaDelCargo, 'debit' => $descriptor['total'], 'credit' => '0'],
                ['account' => $cuentaDelAbono, 'debit' => '0', 'credit' => $descriptor['total']],
            ],
            referenceType: $descriptor['reference_type'],
            referenceId: $descriptor['reference_id'],
            actorId: $actorId,
            description: $descriptor['description'],
        );

        return [
            'familia' => $descriptor['familia'],
            'entry_id' => $entryId,
            'amount' => $descriptor['total'],
            'neto' => $descriptor['total'],
            'estado' => 'escrito',
        ];
    }

    /**
     * EL ASIENTO DE APERTURA de una familia de una tienda, si ya esta
     * escrito.
     */
    private function asientoDeApertura(int $storeId, string $referenceType, int $referenceId): ?object
    {
        return $this->connection->table('ledger_entries')
            ->where('store_id', $storeId)
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->orderBy('id')
            ->first();
    }

    /**
     * LA CUENTA donde se asienta un lado del asiento: la que el PLAN declara
     * para un rol, o la que el DATO declara (la cuenta de una cuenta de
     * efectivo).
     *
     * @throws RuntimeException Cuando la tienda no tiene la cuenta del rol.
     */
    private function resuelveLaCuenta(int $storeId, ?AccountRole $rol, ?string $cuenta, string $paraQue): string
    {
        $codigo = trim((string) ($cuenta ?? ''));

        if ($codigo !== '') {
            return $codigo;
        }

        if ($rol === null) {
            throw new RuntimeException(
                "El asiento de apertura de la tienda {$storeId} no tiene cuenta donde asentar "
                ."({$paraQue}): un saldo de apertura sin cuenta donde asentar no es un saldo."
            );
        }

        return $this->cuenta($storeId, $rol, $paraQue);
    }

    /**
     * PARA QUE sirve cada rol, en el mensaje del fallo: la cuenta que falta
     * y el porque de esa cuenta.
     */
    private function paraQue(AccountRole $rol): string
    {
        return match ($rol) {
            AccountRole::Cash => 'la caja, donde se asienta el efectivo',
            AccountRole::Inventory => 'las existencias, donde se asienta el stock',
            AccountRole::Receivable => 'la cartera, donde se asienta lo que el cliente debe',
            AccountRole::Liability => 'el pasivo, donde se asienta lo que la tienda debe',
            AccountRole::Equity => 'el capital, la contrapartida del saldo de partida',
            default => 'el rol '.$rol->value,
        };
    }

    /**
     * La CUENTA del plan que cumple un rol, o un fallo con mensaje util.
     *
     * REGLA que fija este metodo: *la contabilidad exige su cuenta*. Es el
     * criterio de la apertura de la caja ("una caja sin cuenta donde asentar
     * no es una caja"), y aqui es el mismo: un saldo de apertura sin cuenta
     * donde asentar no es un saldo.
     *
     * @throws RuntimeException Cuando la tienda no tiene la cuenta.
     */
    private function cuenta(int $storeId, AccountRole $rol, string $paraQue): string
    {
        $roles = (new ChartOfAccounts($this->connection))->roles($storeId);

        $codigo = trim((string) ($roles[$rol->value] ?? ''));

        if ($codigo === '') {
            throw new RuntimeException(
                "La tienda {$storeId} no tiene cuenta para el rol '{$rol->value}' en su plan de cuentas "
                ."({$paraQue}): un saldo de apertura sin cuenta donde asentar no es un saldo."
            );
        }

        return $codigo;
    }

    /**
     * Los SALDOS de una tienda, por familia: los certificados o los que no lo
     * estan.
     *
     * @return array<string, list<array{id: int, kind: string, entity_id: int, entity_name: string, quantity: string|null, amount: string, as_of: string}>>
     */
    private function saldos(int $storeId, bool $certificados): array
    {
        $saldos = [];

        foreach (OpeningBalanceRequirements::familias() as $kind => $familia) {
            $columna = $familia['columna'];
            $tabla = $familia['tabla'];

            $consulta = $this->connection->table('opening_balances')
                ->join($tabla, $tabla.'.id', '=', 'opening_balances.'.$columna)
                ->where('opening_balances.store_id', $storeId)
                ->where('opening_balances.kind', $kind)
                ->orderBy('opening_balances.id');

            if ($certificados) {
                $consulta->whereNotNull('opening_balances.certified_at')
                    ->whereNotNull('opening_balances.certified_by');
            } else {
                $consulta->where(function ($sinFirma): void {
                    $sinFirma->whereNull('opening_balances.certified_at')
                        ->orWhereNull('opening_balances.certified_by');
                });
            }

            $filas = [];

            foreach ($consulta->get([
                'opening_balances.id as id',
                'opening_balances.'.$columna.' as entity_id',
                $tabla.'.name as entity_name',
                'opening_balances.amount as amount',
                'opening_balances.quantity as quantity',
                'opening_balances.as_of as as_of',
            ]) as $fila) {
                $filas[] = [
                    'id' => (int) $fila->id,
                    'kind' => $kind,
                    'entity_id' => (int) $fila->entity_id,
                    'entity_name' => (string) $fila->entity_name,
                    'quantity' => $fila->quantity === null ? null : (string) $fila->quantity,
                    'amount' => (string) $fila->amount,
                    'as_of' => (string) $fila->as_of,
                ];
            }

            $saldos[$kind] = $filas;
        }

        return $saldos;
    }

    /**
     * Los saldos de TODAS las familias, en una lista sola.
     *
     * @param  array<string, list<array<string, mixed>>>  $saldos
     * @return list<array<string, mixed>>
     */
    private function plana(array $saldos): array
    {
        $plana = [];

        foreach ($saldos as $deLaFamilia) {
            foreach ($deLaFamilia as $saldo) {
                $plana[] = $saldo;
            }
        }

        return $plana;
    }

    /**
     * El LOTE de apertura de un producto en una tienda, si ya existe.
     */
    private function loteDeApertura(int $storeId, int $productId): ?object
    {
        return $this->connection->table('inventory_lots')
            ->where('store_id', $storeId)
            ->where('product_id', $productId)
            ->where('origin', OpeningLotService::ORIGEN)
            ->orderBy('id')
            ->first();
    }

    /**
     * El MOVIMIENTO de apertura de un cliente en una tienda, si ya existe.
     */
    private function movimientoDeApertura(int $storeId, int $customerId): ?object
    {
        return $this->connection->table('customer_ledger_entries')
            ->where('store_id', $storeId)
            ->where('customer_id', $customerId)
            ->where('type', 'opening')
            ->orderBy('id')
            ->first();
    }

    /**
     * El MOVIMIENTO de apertura de un PROVEEDOR en una tienda, si ya existe.
     */
    private function movimientoDeAperturaDelProveedor(int $storeId, int $supplierId): ?object
    {
        return $this->connection->table('supplier_ledger_entries')
            ->where('store_id', $storeId)
            ->where('supplier_id', $supplierId)
            ->where('type', 'opening')
            ->orderBy('id')
            ->first();
    }

    /**
     * El VINCULO de una cuenta de efectivo con la tienda.
     *
     * @throws RuntimeException Cuando la cuenta de efectivo no es de la tienda.
     */
    private function vinculoDelEfectivo(int $storeId, int $bankAccountId): object
    {
        $vinculo = $this->connection->table('bank_account_stores')
            ->where('store_id', $storeId)
            ->where('bank_account_id', $bankAccountId)
            ->first(['id', 'account_code', 'status']);

        if ($vinculo === null) {
            throw new RuntimeException(
                "La cuenta de efectivo {$bankAccountId} no tiene vinculo con la tienda {$storeId}: "
                .'su saldo certificado no tiene donde asentar.'
            );
        }

        return $vinculo;
    }

    /**
     * La SUMA de los importes de una familia: la linea neta.
     *
     * @param  list<array<string, mixed>>  $saldos
     */
    private function suma(array $saldos): string
    {
        $suma = BigDecimal::zero()->toScale(self::SCALE, RoundingMode::HALF_UP);

        foreach ($saldos as $saldo) {
            $suma = $suma->plus(BigDecimal::of((string) $saldo['amount']))
                ->toScale(self::SCALE, RoundingMode::HALF_UP);
        }

        return (string) $suma;
    }

    /**
     * La FECHA de negocio de una familia: la MAS ANTIGUA de sus cifras
     * certificadas (el saldo es el de ese momento).
     *
     * @param  list<array<string, mixed>>  $saldos
     */
    private function fechaDe(array $saldos): DateTimeImmutable
    {
        $fechas = array_map(static fn (array $saldo): string => (string) $saldo['as_of'], $saldos);

        sort($fechas);

        return $this->fecha($fechas[0]);
    }

    /**
     * Una fecha del saldo, a la medianoche: el instante del hecho.
     */
    private function fecha(string $asOf): DateTimeImmutable
    {
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $asOf);

        if ($fecha === false) {
            throw new RuntimeException("La fecha del saldo '{$asOf}' no es una fecha valida.");
        }

        return $fecha;
    }
}
