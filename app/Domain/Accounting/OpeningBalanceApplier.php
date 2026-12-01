<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Enums\AccountRole;
use App\Domain\Credit\CustomerBalanceService;
use App\Domain\Inventory\OpeningLotService;
use App\Domain\Inventory\StockInvariant;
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
 * con el estado operativo en cero: dos verdades. Y dos familias no tenian NI
 * SIQUIERA camino:
 *
 *  - el STOCK: el stock del v2 es la suma de los LOTES, y un lote lo abria
 *    una compra o una transferencia. Aqui lo abre el LOTE DE APERTURA, con su
 *    origen (`opening`), su cantidad y su valor certificados;
 *  - el CREDITO A FAVOR DEL CLIENTE: el mini-libro tiene un `adjustment` que
 *    suma el valor ABSOLUTO. Aqui lo abre el MOVIMIENTO DE APERTURA, con el
 *    importe CON SU SIGNO.
 *
 * Y EL ASIENTO es el MISMO camino que el saldo de apertura de la caja
 * (`CashRegisterService`): un asiento por tienda y familia, con la linea
 * NETA, del tipo `opening_balance` que ya existe en el catalogo. El detalle
 * por producto y por cliente vive en los lotes y en el mini-libro; el libro
 * lleva la foto de la familia.
 *
 * REGLAS que fija esta clase:
 *
 *  1. SOLO SE APLICAN LOS SALDOS CERTIFICADOS: `certified_at` Y
 *     `certified_by`. Un saldo sin firma es un saldo que la direccion
 *     financiera todavia no ha firmado.
 *  2. LA APLICACION ES IDEMPOTENTE: un lote de apertura y un movimiento de
 *     apertura son UNO por par (tienda, entidad), y el asiento es UNO por
 *     tienda y familia. El dia del corte se puede correr dos veces, y aplicarlos
 *     dos veces seria cargar el stock dos veces.
 *  3. LA CONTABILIDAD EXIGE SU CUENTA: como la apertura de la caja, si a la
 *     tienda le falta la cuenta donde asentar, la aplicacion falla con un
 *     mensaje util y NO se aplica nada: un saldo de apertura sin cuenta donde
 *     asentar no es un saldo.
 *  4. LAS FAMILIAS SIN CAMINO SE DICEN: no se ignoran en silencio.
 *  5. EL ASIENTO YA ESCRITO NO SE REESCRIBE, PERO SU DESFASE SE DICE: un
 *     asiento es un HECHO, y un hecho no se reescribe. Pero si despues se
 *     certifica un saldo mas, la linea neta de la familia deja de cuadrar con
 *     el asiento, mientras que el estado operativo (los lotes y el mini-libro)
 *     ya tiene la cifra nueva: eso son DOS VERDADES. El comando las dice, y
 *     su codigo de salida lo refleja: corregir un asiento es una DECISION del
 *     mantenedor (un asiento de correccion, o rehacer el corte), no una
 *     reescritura automatica.
 */
final readonly class OpeningBalanceApplier
{
    /** La escala de las columnas: `numeric(25,4)`. */
    private const SCALE = 4;

    /** La familia del STOCK: su camino es el LOTE de apertura. */
    public const FAMILIA_STOCK = 'stock';

    /** La familia del CLIENTE: su camino es el MOVIMIENTO de apertura. */
    public const FAMILIA_CLIENTE = 'customer_balance';

    /** El `reference_type` del asiento de apertura del STOCK. */
    public const ASIENTO_STOCK = 'opening_stock';

    /** El `reference_type` del asiento de apertura de los CLIENTES. */
    public const ASIENTO_CLIENTE = 'opening_customer_balance';

    /**
     * Las familias CERTIFICADAS que NO tienen camino al estado operativo.
     *
     * - `supplier_balance`: el v2 NO tiene libro de proveedores (el mini-libro
     *   que hay es el de los CLIENTES) y su saldo se deriva de las compras, las
     *   devoluciones y los pagos. Un saldo de partida de proveedor no se puede
     *   aplicar sin escribir un cache a mano, y un cache escrito a mano rompe
     *   la invariante que dice que el cache se deriva de los hechos.
     * - `cash`: el saldo certificado de la cuenta bancaria llega por su
     *   propio camino (la partida del cajon, al abrir la caja).
     */
    public const FAMILIAS_SIN_CAMINO = ['supplier_balance', 'cash'];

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

            // 1. EL STOCK: el LOTE DE APERTURA.
            foreach ($aplicados as $saldo) {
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
                (new CustomerBalanceService($this->connection))->registerOpening(
                    customerId: (int) $saldo['entity_id'],
                    storeId: $storeId,
                    amount: (string) $saldo['amount'],
                    referenceNo: 'APERTURA-'.$saldo['id'],
                    entryDate: $this->fecha((string) $saldo['as_of']),
                );
            }

            // 3. LOS ASIENTOS: uno por tienda y familia, con la linea neta.
            $asientos = $this->escribeLosAsientos($storeId, $certificados, $actorId);

            return new OpeningBalanceApplication(
                aplicados: $aplicados,
                yaAplicados: $yaAplicados,
                sinCertificar: $sinCertificar,
                sinCamino: $this->sinCamino($certificados),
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
            sinCamino: $this->sinCamino($certificados),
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

        return [$aplicados, $yaAplicados];
    }

    /**
     * LOS ASIENTOS: uno por tienda y familia, con la linea NETA.
     *
     * - el STOCK: DEBE las existencias (el rol `inventory`) y ABONA el capital
     *   (el rol `equity`). Es el mismo criterio que el saldo de partida de la
     *   caja, con las cuentas del plan de la tienda;
     * - los CLIENTES: la linea neta de la familia, con la cartera (el rol
     *   `receivable`) DEBE o HABER segun el SIGNO del neto, contra el capital.
     *   Un saldo neto NEGATIVO (credito a favor del cliente) es un HABER de la
     *   cartera: lo que la tienda le debe.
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

        foreach ($this->familiasConSaldos($certificados) as $familia) {
            $asiento = $this->escribeElAsiento(
                storeId: $storeId,
                referenceType: $familia['reference_type'],
                familia: $familia['familia'],
                total: $familia['total'],
                cargo: $familia['cargo'],
                abono: $familia['abono'],
                businessDate: $familia['business_date'],
                actorId: $actorId,
                description: $familia['description'],
            );

            if ($asiento !== null) {
                $asientos[] = $asiento;
            }
        }

        return $asientos;
    }

    /**
     * LAS FAMILIAS QUE TIENEN SALDOS CERTIFICADOS, con la linea neta de cada
     * una y las cuentas donde se asientan.
     *
     * Es la PREPARACION de los asientos, y la comparten la escritura y la
     * revision: las dos caminos tienen que mirar la MISMA linea neta, o el
     * desfase que uno ve y el otro no es un desfase: es una contradiccion.
     *
     * @param  array<string, list<array<string, mixed>>>  $certificados
     * @return list<array{familia: string, reference_type: string, total: string, cargo: AccountRole, abono: AccountRole, business_date: DateTimeImmutable, description: string}>
     */
    private function familiasConSaldos(array $certificados): array
    {
        $familias = [];

        $stock = $certificados[self::FAMILIA_STOCK] ?? [];

        if ($stock !== []) {
            $familias[] = [
                'familia' => self::FAMILIA_STOCK,
                'reference_type' => self::ASIENTO_STOCK,
                'total' => $this->suma($stock),
                'cargo' => AccountRole::Inventory,
                'abono' => AccountRole::Equity,
                'business_date' => $this->fechaDe($stock),
                'description' => 'Saldo de apertura del stock certificado',
            ];
        }

        $clientes = $certificados[self::FAMILIA_CLIENTE] ?? [];

        if ($clientes !== []) {
            $neto = $this->suma($clientes);
            $esDebito = BigDecimal::of($neto)->isPositive();

            $familias[] = [
                'familia' => self::FAMILIA_CLIENTE,
                'reference_type' => self::ASIENTO_CLIENTE,
                'total' => (string) BigDecimal::of($neto)->abs(),
                'cargo' => $esDebito ? AccountRole::Receivable : AccountRole::Equity,
                'abono' => $esDebito ? AccountRole::Equity : AccountRole::Receivable,
                'business_date' => $this->fechaDe($clientes),
                'description' => 'Saldo de apertura del credito de los clientes',
            ];
        }

        return $familias;
    }

    /**
     * LOS ASIENTOS QUE YA ESTAN ESCRITOS, y si su importe sigue siendo la
     * linea neta de la familia.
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

        foreach ($this->familiasConSaldos($certificados) as $familia) {
            $existente = $this->asientoDeApertura($storeId, $familia['reference_type']);

            if ($existente === null) {
                continue;
            }

            $desfasado = ! BigDecimal::of((string) $existente->amount)
                ->isEqualTo(BigDecimal::of($familia['total']));

            $asientos[] = [
                'familia' => $familia['familia'],
                'entry_id' => (int) $existente->id,
                'amount' => (string) $existente->amount,
                'neto' => $familia['total'],
                'estado' => $desfasado ? 'desfasado' : 'ya_escrito',
            ];
        }

        return $asientos;
    }

    /**
     * ESCRIBE el asiento de una familia, si no esta escrito.
     *
     * REGLA que fija este metodo: *el asiento de apertura es UNO por tienda y
     * familia*. Se reconoce por su `reference_type` y su `reference_id` (la
     * tienda), y un indice unico parcial de la base lo prohibe: aplicarlos dos
     * veces no puede escribir dos asientos.
     *
     * Y EL ASIENTO YA ESCRITO NO SE REESCRIBE: un asiento es un HECHO. Pero si
     * su importe ya no es la linea neta de la familia (porque despues se
     * certifico un saldo mas), el DESFASE se DICE: el estado operativo ya
     * tiene la cifra nueva y el libro contable tiene la vieja, y eso son dos
     * verdades. Corregir el asiento es una DECISION del mantenedor, no una
     * reescritura automatica.
     *
     * @return array{familia: string, entry_id: int|null, amount: string, neto: string, estado: string}|null
     */
    private function escribeElAsiento(
        int $storeId,
        string $referenceType,
        string $familia,
        string $total,
        AccountRole $cargo,
        AccountRole $abono,
        DateTimeImmutable $businessDate,
        ?int $actorId,
        string $description,
    ): ?array {
        $existente = $this->asientoDeApertura($storeId, $referenceType);

        if ($existente !== null) {
            // EL DESFASE: el importe del asiento ya escrito contra la linea
            // neta de la familia AHORA.
            $desfasado = ! BigDecimal::of((string) $existente->amount)
                ->isEqualTo(BigDecimal::of($total));

            return [
                'familia' => $familia,
                'entry_id' => (int) $existente->id,
                'amount' => (string) $existente->amount,
                'neto' => $total,
                'estado' => $desfasado ? 'desfasado' : 'ya_escrito',
            ];
        }

        // UNA LINEA NETA DE CERO NO SE ASIENTA: el libro no admite lineas a
        // cero, y sin movimiento no hay nada que asentar. Y aqui NO hace
        // falta cuenta donde asentar: sin partida no hay asiento ni
        // contrapartida (es el criterio de la apertura de la caja).
        if (BigDecimal::of($total)->isZero()) {
            return null;
        }

        $cuentaDelCargo = $this->cuenta($storeId, $cargo, $this->paraQue($cargo));
        $cuentaDelAbono = $this->cuenta($storeId, $abono, $this->paraQue($abono));

        $entryId = (new LedgerWriter($this->connection))->write(
            entryType: 'opening_balance',
            storeId: $storeId,
            occurredAt: $businessDate,
            businessDate: $businessDate,
            lines: [
                ['account' => $cuentaDelCargo, 'debit' => $total, 'credit' => '0'],
                ['account' => $cuentaDelAbono, 'debit' => '0', 'credit' => $total],
            ],
            referenceType: $referenceType,
            referenceId: $storeId,
            actorId: $actorId,
            description: $description,
        );

        return [
            'familia' => $familia,
            'entry_id' => $entryId,
            'amount' => $total,
            'neto' => $total,
            'estado' => 'escrito',
        ];
    }

    /**
     * EL ASIENTO DE APERTURA de una familia de una tienda, si ya esta
     * escrito.
     */
    private function asientoDeApertura(int $storeId, string $referenceType): ?object
    {
        return $this->connection->table('ledger_entries')
            ->where('reference_type', $referenceType)
            ->where('reference_id', $storeId)
            ->orderBy('id')
            ->first();
    }

    /**
     * PARA QUE sirve cada rol, en el mensaje del fallo: la cuenta que falta
     * y el porque de esa cuenta.
     */
    private function paraQue(AccountRole $rol): string
    {
        return match ($rol) {
            AccountRole::Inventory => 'las existencias, donde se asienta el stock',
            AccountRole::Receivable => 'la cartera, donde se asienta lo que el cliente debe',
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
     * Los saldos CERTIFICADOS de las familias que NO tienen camino.
     *
     * @param  array<string, list<array<string, mixed>>>  $certificados
     * @return list<array<string, mixed>>
     */
    private function sinCamino(array $certificados): array
    {
        $sinCamino = [];

        foreach (self::FAMILIAS_SIN_CAMINO as $kind) {
            foreach ($certificados[$kind] ?? [] as $saldo) {
                $sinCamino[] = $saldo;
            }
        }

        return $sinCamino;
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
