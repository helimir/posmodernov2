<?php

namespace App\Domain\Accounting;

use App\Domain\Credit\CustomerBalanceService;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Inventory\OpeningLotService;
use App\Domain\Inventory\StockInvariant;
use App\Domain\Purchasing\SupplierService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Database\Connection;

/**
 * Los HECHOS del ESTADO OPERATIVO de los saldos certificados: el LOTE de
 * apertura y los MOVIMIENTOS de los mini-libros.
 *
 * EL HUECO QUE ESTA CLASE CIERRA: el lote de apertura y el movimiento del
 * mini-libro son UNO por par (tienda, entidad), y sin saber DE QUE
 * CERTIFICACION vinieron, el aplicador no sabe QUE ha aplicado. Una
 * certificacion TARDE (una entidad que aun no tiene su hecho, o una que se
 * firma despues de la primera aplicacion) se perdia: el estado operativo se
 * quedaba corto y el cliente no podia vender lo que tenia.
 *
 * REGLA que fija esta clase: *cada hecho dice de que CERTIFICACION vino*. El
 * lote y el movimiento llevan la referencia a la fila de `opening_balances` que
 * los origino, y la idempotencia se apoya en la base con un indice unico por
 * (tienda, entidad, certificacion).
 *
 * Y UN HECHO NO SE TOCA: el lote es lo que el FIFO consume, y el valor de un
 * lote ya consumido no se reescribe. Un saldo certificado TARDE produce SU
 * propio hecho, con su propia cantidad y su propio valor; nunca modifica el
 * que ya existe.
 *
 * Y LA FAMILIA DE LA CAJA no tiene hecho: su camino es el ASIENTO, en la
 * cuenta donde vive ese dinero. El efectivo no tiene mini-libro.
 *
 * Y SUS FRASES SON DIAGNOSTICOS DE OPERADOR: el hecho del saldo de apertura
 * se aplica desde la consola, y su fallo no lo ve ninguna pantalla.
 *
 * El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una persona puede
 * leer en una pantalla es copy; una frase que solo ve el operador en la
 * consola o en el log es un diagnostico (y vive en el `detail` del codigo).
 *
 * @frases diagnostico
 */
final readonly class OpeningBalanceFacts
{
    /** La escala de las columnas: `numeric(25,4)`. */
    private const SCALE = 4;

    /**
     * La TOLERANCIA del valor de un lote: el redondeo del coste unitario.
     *
     * El coste unitario del lote sale de dividir el VALOR certificado entre la
     * CANTIDAD, y el redondeo a escala 4 lo aparta del valor certificado en
     * una fraccion por unidad. El LOTE se compara por su CANTIDAD, que es
     * exacta, y su valor con esta tolerancia: una diferencia mayor SI es un
     * desfase.
     */
    private const TOLERANCIA_DEL_COSTE = '0.00005';

    public function __construct(private Connection $connection) {}

    /**
     * EL ESTADO de las certificaciones de una tienda: el HECHO de cada una.
     *
     * REGLA que fija este metodo: *el estado de una certificacion es el estado
     * de su hecho*. Sin hecho, la certificacion esta PENDIENTE de llegar al
     * estado operativo; con hecho, la certificacion esta aplicada; y con hecho
     * que NO dice lo mismo que la certificacion, la certificacion esta
     * DESFASADA (y eso no lo arregla un comando: una certificacion no se
     * re-certifica, y la carga no sobrescribe).
     *
     * Y EL DESFASE DEL ESTADO OPERATIVO solo cuenta las certificaciones SIN
     * hecho de las familias YA APLICADAS: antes de la primera aplicacion, una
     * certificacion sin hecho no es un desplazamiento, es PENDIENTE (y el
     * aplicador la lleva). Un desplazamiento es cuando la familia ya esta
     * abierta y aun asi falta un hecho.
     *
     * @param  array<string, list<array<string, mixed>>>  $certificados
     * @param  list<string>  $aplicadas  Las familias que ya tienen asiento de
     *                                   apertura.
     */
    public function estado(int $storeId, array $certificados, array $aplicadas): OpeningBalanceState
    {
        $certificaciones = [];
        $desplazadas = [];
        $desfase = BigDecimal::zero()->toScale(self::SCALE, RoundingMode::HALF_UP);

        foreach ($certificados as $deLaFamilia) {
            foreach ($deLaFamilia as $saldo) {
                // LA FAMILIA DE LA CAJA no tiene hecho en el estado
                // operativo: su camino es el ASIENTO, en la cuenta donde vive
                // ese dinero. El efectivo no tiene mini-libro, y su
                // desplazamiento lo ve el libro.
                if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_CAJA) {
                    continue;
                }

                $hecho = $this->hechoDe($storeId, $saldo);
                $estado = $this->estadoDe($saldo, $hecho);

                // EL DESFASE DEL ESTADO OPERATIVO: lo que las certificaciones
                // SIN hecho valen, y solo de las familias YA APLICADAS.
                if ($estado === 'sin_aplicar' && in_array((string) $saldo['kind'], $aplicadas, true)) {
                    $desfase = $desfase
                        ->plus(BigDecimal::of((string) $saldo['amount']))
                        ->toScale(self::SCALE, RoundingMode::HALF_UP);
                }

                $certificaciones[] = [
                    'id' => (int) $saldo['id'],
                    'kind' => (string) $saldo['kind'],
                    'entity_id' => (int) $saldo['entity_id'],
                    'entity_name' => (string) $saldo['entity_name'],
                    'quantity' => $saldo['quantity'] === null ? null : (string) $saldo['quantity'],
                    'amount' => (string) $saldo['amount'],
                    'as_of' => (string) $saldo['as_of'],
                    'estado' => $estado,
                    'hecho_id' => $hecho === null ? null : (int) $hecho->id,
                    'hecho_cantidad' => $hecho === null ? null : $this->cantidadDelHecho($hecho),
                    'hecho_valor' => $hecho === null ? null : $this->valorDelHecho($hecho),
                ];

                if ($estado === 'sin_aplicar' && in_array((string) $saldo['kind'], $aplicadas, true)) {
                    $desplazadas[] = [
                        'id' => (int) $saldo['id'],
                        'kind' => (string) $saldo['kind'],
                        'entity_id' => (int) $saldo['entity_id'],
                        'entity_name' => (string) $saldo['entity_name'],
                        'quantity' => $saldo['quantity'] === null ? null : (string) $saldo['quantity'],
                        'amount' => (string) $saldo['amount'],
                        'as_of' => (string) $saldo['as_of'],
                    ];
                }
            }
        }

        return new OpeningBalanceState($certificaciones, $desplazadas, (string) $desfase);
    }

    /**
     * EL HECHO de una certificacion, si ya existe.
     *
     * REGLA que fija este metodo: *el hecho se busca por su CERTIFICACION*. Y
     * si no lo hay, se busca el hecho SIN referencia (los que habia antes de
     * esta regla): sin ese fallback, el aplicador los aplicaria dos veces.
     *
     * @param  array<string, mixed>  $saldo
     */
    public function hechoDe(int $storeId, array $saldo): ?object
    {
        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_STOCK) {
            return $this->loteDe($storeId, $saldo);
        }

        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_CLIENTE) {
            return $this->movimientoDelCliente($storeId, $saldo);
        }

        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_PROVEEDOR) {
            return $this->movimientoDelProveedor($storeId, $saldo);
        }

        // LA FAMILIA DE LA CAJA no tiene hecho: su camino es el asiento.
        return null;
    }

    /**
     * ESCRIBE el HECHO de una certificacion y devuelve su id.
     *
     * @param  array<string, mixed>  $saldo
     *
     * @throws DomainException Cuando la familia no tiene hecho (la caja: su
     *                         camino es el asiento).
     */
    public function escribeElHecho(int $storeId, array $saldo): int
    {
        $certificacion = (int) $saldo['id'];

        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_STOCK) {
            return (new OpeningLotService($this->connection, new StockInvariant($this->connection)))->open(
                storeId: $storeId,
                productId: (int) $saldo['entity_id'],
                quantity: (string) $saldo['quantity'],
                value: (string) $saldo['amount'],
                asOf: $this->fecha((string) $saldo['as_of']),
                openingBalanceId: $certificacion,
            );
        }

        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_CLIENTE) {
            return (new CustomerBalanceService($this->connection))->registerOpening(
                customerId: (int) $saldo['entity_id'],
                storeId: $storeId,
                amount: (string) $saldo['amount'],
                referenceNo: 'APERTURA-'.$certificacion,
                entryDate: $this->fecha((string) $saldo['as_of']),
                openingBalanceId: $certificacion,
            );
        }

        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_PROVEEDOR) {
            return (new SupplierService($this->connection))->registerOpening(
                supplierId: (int) $saldo['entity_id'],
                storeId: $storeId,
                amount: (string) $saldo['amount'],
                referenceNo: 'APERTURA-'.$certificacion,
                entryDate: $this->fecha((string) $saldo['as_of']),
                openingBalanceId: $certificacion,
            );
        }

        throw new DomainException(DomainErrorCode::ACCOUNTING_DIAGNOSTICO_FAMILIA_SIN_HECHO, [
            'detail' => "La familia '{$saldo['kind']}' no tiene hecho en el estado operativo: "
            .'su camino es el asiento.',
        ]);
    }

    /**
     * EL ESTADO de una certificacion: `aplicado`, `sin_aplicar` o
     * `desfasado`.
     *
     * @param  array<string, mixed>  $saldo
     */
    private function estadoDe(array $saldo, ?object $hecho): string
    {
        // UN SALDO DE STOCK SIN UNIDADES no tiene lote: el estado operativo ya
        // es el certificado (cero unidades), asi que no hay nada que aplicar.
        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_STOCK
            && BigDecimal::of((string) $saldo['quantity'])->isZero()) {
            return 'aplicado';
        }

        if ($hecho === null) {
            return 'sin_aplicar';
        }

        return $this->coincide($saldo, $hecho) ? 'aplicado' : 'desfasado';
    }

    /**
     * EL HECHO dice lo mismo que la CERTIFICACION.
     *
     * REGLA que fija este metodo: *una certificacion no se re-certifica, y la
     * carga no sobrescribe una cifra ya cargada*. Si el hecho dice otra cosa
     * que la certificacion, la certificacion ha cambiado DESPUES de aplicarse:
     * eso no es una certificacion nueva, y el codigo no lo aplica en
     * silencio: lo dice.
     *
     * @param  array<string, mixed>  $saldo
     */
    private function coincide(array $saldo, object $hecho): bool
    {
        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_STOCK) {
            $cantidad = BigDecimal::of((string) $saldo['quantity']);
            $delHecho = BigDecimal::of($this->cantidadDelHecho($hecho));

            if (! $cantidad->isEqualTo($delHecho)) {
                return false;
            }

            // Y EL VALOR, con la tolerancia del redondeo del coste unitario.
            $diferencia = BigDecimal::of((string) $saldo['amount'])
                ->minus(BigDecimal::of($this->valorDelHecho($hecho)))
                ->abs();

            $tolerancia = $cantidad->multipliedBy(self::TOLERANCIA_DEL_COSTE);

            return $diferencia->isLessThanOrEqualTo($tolerancia);
        }

        return BigDecimal::of((string) $saldo['amount'])
            ->isEqualTo(BigDecimal::of($this->valorDelHecho($hecho)));
    }

    /**
     * LA CANTIDAD del hecho: la del lote (la del movimiento es su importe).
     */
    private function cantidadDelHecho(object $hecho): string
    {
        if (property_exists($hecho, 'quantity_received')) {
            return (string) $hecho->quantity_received;
        }

        return (string) $hecho->amount;
    }

    /**
     * EL VALOR del hecho: el del lote es su cantidad por su coste unitario, y
     * el del movimiento es su importe.
     */
    private function valorDelHecho(object $hecho): string
    {
        if (property_exists($hecho, 'unit_cost')) {
            return (string) BigDecimal::of((string) $hecho->quantity_received)
                ->multipliedBy((string) $hecho->unit_cost)
                ->toScale(self::SCALE, RoundingMode::HALF_UP);
        }

        return (string) $hecho->amount;
    }

    /**
     * El LOTE de una certificacion de stock.
     *
     * @param  array<string, mixed>  $saldo
     */
    private function loteDe(int $storeId, array $saldo): ?object
    {
        $conReferencia = $this->connection->table('inventory_lots')
            ->where('store_id', $storeId)
            ->where('product_id', (int) $saldo['entity_id'])
            ->where('origin', OpeningLotService::ORIGEN)
            ->where('opening_balance_id', (int) $saldo['id'])
            ->orderBy('id')
            ->first();

        if ($conReferencia !== null) {
            return $conReferencia;
        }

        return $this->connection->table('inventory_lots')
            ->where('store_id', $storeId)
            ->where('product_id', (int) $saldo['entity_id'])
            ->where('origin', OpeningLotService::ORIGEN)
            ->whereNull('opening_balance_id')
            ->orderBy('id')
            ->first();
    }

    /**
     * El MOVIMIENTO de una certificacion de cliente.
     *
     * @param  array<string, mixed>  $saldo
     */
    private function movimientoDelCliente(int $storeId, array $saldo): ?object
    {
        $conReferencia = $this->connection->table('customer_ledger_entries')
            ->where('store_id', $storeId)
            ->where('customer_id', (int) $saldo['entity_id'])
            ->where('type', 'opening')
            ->where('opening_balance_id', (int) $saldo['id'])
            ->orderBy('id')
            ->first();

        if ($conReferencia !== null) {
            return $conReferencia;
        }

        return $this->connection->table('customer_ledger_entries')
            ->where('store_id', $storeId)
            ->where('customer_id', (int) $saldo['entity_id'])
            ->where('type', 'opening')
            ->whereNull('opening_balance_id')
            ->orderBy('id')
            ->first();
    }

    /**
     * El MOVIMIENTO de una certificacion de proveedor.
     *
     * @param  array<string, mixed>  $saldo
     */
    private function movimientoDelProveedor(int $storeId, array $saldo): ?object
    {
        $conReferencia = $this->connection->table('supplier_ledger_entries')
            ->where('store_id', $storeId)
            ->where('supplier_id', (int) $saldo['entity_id'])
            ->where('type', 'opening')
            ->where('opening_balance_id', (int) $saldo['id'])
            ->orderBy('id')
            ->first();

        if ($conReferencia !== null) {
            return $conReferencia;
        }

        return $this->connection->table('supplier_ledger_entries')
            ->where('store_id', $storeId)
            ->where('supplier_id', (int) $saldo['entity_id'])
            ->where('type', 'opening')
            ->whereNull('opening_balance_id')
            ->orderBy('id')
            ->first();
    }

    /**
     * Una fecha del saldo, a la medianoche: el instante del hecho.
     */
    private function fecha(string $asOf): DateTimeImmutable
    {
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $asOf);

        if ($fecha === false) {
            throw new DomainException(DomainErrorCode::ACCOUNTING_DIAGNOSTICO_FECHA_SALDO_INVALIDA, [
                'detail' => "La fecha del saldo '{$asOf}' no es una fecha valida.",
            ]);
        }

        return $fecha;
    }
}
