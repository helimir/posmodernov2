<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Enums\AccountRole;
use App\Domain\Credit\CustomerBalanceService;
use App\Domain\Inventory\OpeningLotService;
use App\Domain\Inventory\StockInvariant;
use App\Domain\Purchasing\SupplierService;
use Brick\Math\BigDecimal;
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
 *     los asientos de la familia, mientras que el estado operativo (los lotes
 *     y los mini-libros) ya tiene la cifra nueva: eso son DOS VERDADES. El
 *     comando las dice, y su codigo de salida lo refleja.
 *
 * Y LA COMPROBACION DEL DESFASE COMPARA LA SUMA: los asientos de la familia
 * (el de apertura y SUS correcciones) contra la linea neta de ahora. Es la
 * unica comparacion que vale: el ultimo asiento, no. Y la correccion la
 * escribe el comando aparte (`ops:correct-opening-balances`), porque una
 * correccion es un ASIENTO NUEVO con su motivo, y el aplicador no escribe
 * hechos que nadie ha pedido.
 */
final readonly class OpeningBalanceApplier
{
    public function __construct(
        private Connection $connection,
        private OpeningBalanceFamilies $families,
        private OpeningBalanceEntries $entries,
    ) {}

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
        $certificados = $this->families->saldos($storeId, true);
        $sinCertificar = $this->plana($this->families->saldos($storeId, false));

        return $this->connection->transaction(function () use ($storeId, $actorId, $certificados, $sinCertificar): OpeningBalanceApplication {
            [$aplicados, $yaAplicados] = $this->clasifica($storeId, $certificados);

            foreach ($aplicados as $saldo) {
                // 1. EL STOCK: el LOTE DE APERTURA.
                if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_STOCK) {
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
                if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_CLIENTE) {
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
                if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_PROVEEDOR) {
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
        $certificados = $this->families->saldos($storeId, true);

        [$aplicados, $yaAplicados] = $this->clasifica($storeId, $certificados);

        return new OpeningBalanceApplication(
            aplicados: $aplicados,
            yaAplicados: $yaAplicados,
            sinCertificar: $this->plana($this->families->saldos($storeId, false)),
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

        foreach ($certificados[OpeningBalanceFamilies::FAMILIA_STOCK] as $saldo) {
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

        foreach ($certificados[OpeningBalanceFamilies::FAMILIA_CLIENTE] as $saldo) {
            if ($this->movimientoDeApertura($storeId, (int) $saldo['entity_id']) !== null) {
                $yaAplicados[] = $saldo;

                continue;
            }

            $aplicados[] = $saldo;
        }

        foreach ($certificados[OpeningBalanceFamilies::FAMILIA_PROVEEDOR] as $saldo) {
            if ($this->movimientoDeAperturaDelProveedor($storeId, (int) $saldo['entity_id']) !== null) {
                $yaAplicados[] = $saldo;

                continue;
            }

            $aplicados[] = $saldo;
        }

        foreach ($certificados[OpeningBalanceFamilies::FAMILIA_CAJA] as $saldo) {
            // UNA CUENTA DE EFECTIVO SIN DINERO no tiene nada que asentar: el
            // estado operativo ya es el certificado (cero).
            if (BigDecimal::of((string) $saldo['amount'])->isZero()) {
                $yaAplicados[] = $saldo;

                continue;
            }

            $vinculo = $this->vinculoDelEfectivo($storeId, (int) $saldo['entity_id']);

            if ($this->asientoDeApertura($storeId, OpeningBalanceFamilies::ASIENTO_CAJA, (int) $vinculo->id) !== null) {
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
     * @param  array<string, list<array<string, mixed>>>  $certificados
     * @return list<array{familia: string, entry_id: int|null, amount: string, neto: string, estado: string}>
     */
    private function escribeLosAsientos(int $storeId, array $certificados, ?int $actorId): array
    {
        $asientos = [];

        foreach ($this->families->descriptores($storeId, $certificados) as $descriptor) {
            $asiento = $this->escribeElAsiento($storeId, $descriptor, $actorId);

            if ($asiento !== null) {
                $asientos[] = $asiento;
            }
        }

        return $asientos;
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

        foreach ($this->families->descriptores($storeId, $certificados) as $descriptor) {
            $existente = $this->asientoDeApertura(
                $storeId,
                (string) $descriptor['reference_type'],
                (int) $descriptor['reference_id'],
            );

            if ($existente === null) {
                continue;
            }

            $asientos[] = $this->estadoDelAsiento($storeId, $descriptor, (int) $existente->id);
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
     * los asientos de la familia ya no suman la linea neta (porque despues se
     * certifico un saldo mas), el DESFASE se DICE: el estado operativo ya
     * tiene la cifra nueva y el libro contable tiene la anterior, y eso son
     * dos verdades. Corregirlo es un ASIENTO NUEVO, y lo escribe el comando
     * de correccion, con su motivo.
     *
     * @param  array{familia: string, reference_type: string, reference_id: int, neto: string, total: string, cargo_rol: AccountRole|null, cargo_cuenta: string|null, abono_rol: AccountRole|null, abono_cuenta: string|null, ancla_rol: AccountRole|null, ancla_cuenta: string|null, business_date: DateTimeImmutable, description: string}  $descriptor
     * @return array{familia: string, entry_id: int|null, amount: string, neto: string, estado: string}|null
     */
    private function escribeElAsiento(int $storeId, array $descriptor, ?int $actorId): ?array
    {
        $existente = $this->asientoDeApertura(
            $storeId,
            (string) $descriptor['reference_type'],
            (int) $descriptor['reference_id'],
        );

        if ($existente !== null) {
            return $this->estadoDelAsiento($storeId, $descriptor, (int) $existente->id);
        }

        // UNA LINEA NETA DE CERO NO SE ASIENTA: el libro no admite lineas a
        // cero, y sin movimiento no hay nada que asentar. Y aqui NO hace
        // falta cuenta donde asentar: sin partida no hay asiento ni
        // contrapartida (es el criterio de la apertura de la caja).
        if (BigDecimal::of((string) $descriptor['total'])->isZero()) {
            return null;
        }

        $cuentaDelCargo = $this->resuelveLaCuenta(
            $storeId,
            $descriptor['cargo_rol'],
            $descriptor['cargo_cuenta'],
            $descriptor['cargo_rol'] === null ? 'la cuenta donde vive ese dinero' : $this->families->paraQue($descriptor['cargo_rol'])
        );

        $cuentaDelAbono = $this->resuelveLaCuenta(
            $storeId,
            $descriptor['abono_rol'],
            $descriptor['abono_cuenta'],
            $descriptor['abono_rol'] === null ? 'la contrapartida del asiento' : $this->families->paraQue($descriptor['abono_rol'])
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
            'amount' => (string) $descriptor['neto'],
            'neto' => (string) $descriptor['neto'],
            'estado' => 'escrito',
        ];
    }

    /**
     * EL ESTADO de una familia en el libro: la SUMA de sus asientos (el de
     * apertura y sus correcciones) contra la linea neta de ahora.
     *
     * REGLA que fija este metodo: *la familia se mide por la suma de sus
     * asientos*. Es lo que hace que la comprobacion del desfase siga valiendo
     * DESPUES de una correccion: el desfase es cero cuando la suma es la
     * linea neta.
     *
     * @param  array<string, mixed>  $descriptor
     * @return array{familia: string, entry_id: int, amount: string, neto: string, estado: string}
     */
    private function estadoDelAsiento(int $storeId, array $descriptor, int $entryId): array
    {
        $total = $this->entries->netoEnElLibro($storeId, $descriptor);
        $neto = (string) $descriptor['neto'];

        $desfasado = ! BigDecimal::of($total)->isEqualTo(BigDecimal::of($neto));

        return [
            'familia' => (string) $descriptor['familia'],
            'entry_id' => $entryId,
            'amount' => $total,
            'neto' => $neto,
            'estado' => $desfasado ? 'desfasado' : 'ya_escrito',
        ];
    }

    /**
     * EL ASIENTO DE APERTURA de una familia de una tienda, si ya esta
     * escrito.
     */
    private function asientoDeApertura(int $storeId, string $referenceType, int $referenceId): ?object
    {
        return $this->entries->original($storeId, $referenceType, $referenceId);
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
        return $this->families->resuelveLaCuenta($storeId, $rol, $cuenta, $paraQue);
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
