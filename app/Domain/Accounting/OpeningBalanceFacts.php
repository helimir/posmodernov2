<?php

namespace App\Domain\Accounting;

use App\Domain\Credit\CustomerBalanceService;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Inventory\OpeningLotService;
use App\Domain\Inventory\OpeningStockCorrection;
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
     * Y EL HECHO DE UNA CERTIFICACION es la SUMA de sus hechos: el de apertura
     * y sus ajustes. Un ajuste es un hecho mas, y los hechos se suman: por eso
     * una certificacion corregida (con un ajuste escrito) esta APLICADA, y no
     * desfasada.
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

                $hechos = $this->hechosDe($storeId, $saldo);
                $medida = $this->medidaDe($storeId, $hechos, $saldo);
                $estado = $this->estadoDe($saldo, $medida);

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
                    'hecho_id' => $hechos === [] ? null : (int) $hechos[0]->id,
                    'hecho_cantidad' => $medida === null ? null : $medida['cantidad'],
                    'hecho_valor' => $medida === null ? null : $medida['valor'],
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
        $hechos = $this->hechosDe($storeId, $saldo);

        return $hechos[0] ?? null;
    }

    /**
     * LOS HECHOS de una certificacion: el de apertura y SUS ajustes.
     *
     * REGLA que fija este metodo: *los hechos de una certificacion se buscan
     * por su CERTIFICACION*, y son todos: el de apertura y los ajustes que la
     * corrigieron. Un ajuste es un hecho mas de esa certificacion, y sin el
     * la certificacion pareceria desfasada cuando ya esta aplicada.
     *
     * Y SI NO HAY NINGUNO CON REFERENCIA, se buscan los SIN referencia (los
     * que habia antes de esa regla): sin ese fallback, el aplicador los
     * aplicaria dos veces.
     *
     * @param  array<string, mixed>  $saldo
     * @return list<object>
     */
    public function hechosDe(int $storeId, array $saldo): array
    {
        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_STOCK) {
            return $this->lotesDe($storeId, $saldo);
        }

        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_CLIENTE) {
            return $this->movimientosDelCliente($storeId, $saldo);
        }

        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_PROVEEDOR) {
            return $this->movimientosDelProveedor($storeId, $saldo);
        }

        // LA FAMILIA DE LA CAJA no tiene hecho: su camino es el asiento.
        return [];
    }

    /**
     * LA MEDIDA de los hechos de una certificacion: su cantidad y su valor.
     *
     * REGLA que fija este metodo: *el hecho de una certificacion es la SUMA de
     * sus hechos*. El de apertura y sus ajustes: los hechos se suman, y por
     * eso la certificacion corregida esta APLICADA.
     *
     * Y LA SUMA ES CON SIGNO: el saldo del cliente es la suma con signo de sus
     * movimientos, y un credito a favor (la tienda le debe) es NEGATIVO.
     *
     * @param  list<object>  $hechos
     * @param  array<string, mixed>  $saldo
     * @return array{cantidad: string, valor: string}|null
     */
    public function medidaDe(int $storeId, array $hechos, array $saldo): ?array
    {
        if ($hechos === []) {
            return null;
        }

        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_STOCK) {
            $cantidad = BigDecimal::zero()->toScale(self::SCALE, RoundingMode::HALF_UP);
            $valor = BigDecimal::zero()->toScale(self::SCALE, RoundingMode::HALF_UP);

            foreach ($hechos as $lote) {
                $cantidad = $cantidad
                    ->plus(BigDecimal::of((string) $lote->quantity_received))
                    ->toScale(self::SCALE, RoundingMode::HALF_UP);

                $valor = $valor
                    ->plus(
                        BigDecimal::of((string) $lote->quantity_received)
                            ->multipliedBy((string) $lote->unit_cost)
                            ->toScale(self::SCALE, RoundingMode::HALF_UP)
                    )
                    ->toScale(self::SCALE, RoundingMode::HALF_UP);
            }

            // Y LA CONSUMPTION DE LA CORRECCION: lo que la correccion se llevo
            // del almacen (una traza, no un reBAJO del lote). Sin restarla, la
            // certificacion pareceria desfasada despues de haber VENDIDO (la
            // venta tambien consume el lote, y no es una correccion).
            foreach ($this->consumcionesDeCorreccion($storeId, $saldo) as $consumo) {
                $cantidad = $cantidad
                    ->minus(BigDecimal::of((string) $consumo->quantity))
                    ->toScale(self::SCALE, RoundingMode::HALF_UP);

                $valor = $valor
                    ->minus(
                        BigDecimal::of((string) $consumo->quantity)
                            ->multipliedBy((string) $consumo->unit_cost)
                            ->toScale(self::SCALE, RoundingMode::HALF_UP)
                    )
                    ->toScale(self::SCALE, RoundingMode::HALF_UP);
            }

            return ['cantidad' => (string) $cantidad, 'valor' => (string) $valor];
        }

        // EL CLIENTE (y el proveedor): su importe es la SUMA CON SIGNO de los
        // movimientos.
        $valor = BigDecimal::zero()->toScale(self::SCALE, RoundingMode::HALF_UP);

        foreach ($hechos as $movimiento) {
            $valor = $valor
                ->plus(BigDecimal::of((string) $movimiento->amount))
                ->toScale(self::SCALE, RoundingMode::HALF_UP);
        }

        return ['cantidad' => (string) $valor, 'valor' => (string) $valor];
    }

    /**
     * EL DELTA de una certificacion: lo que le falta al estado operativo para
     * decir lo que dice el acta.
     *
     * REGLA que fija este metodo: *el delta es la certificacion menos lo que
     * sus hechos dicen*. Y LLEVA SU SIGNO: si la carga se corrigio a la baja,
     * el delta es negativo, y el ajuste RESTA.
     *
     * @param  array<string, mixed>  $saldo
     */
    public function deltaDe(int $storeId, array $saldo): string
    {
        $medida = $this->medidaDe($storeId, $this->hechosDe($storeId, $saldo), $saldo);

        if ($medida === null) {
            return (string) BigDecimal::of((string) $saldo['amount'])
                ->toScale(self::SCALE, RoundingMode::HALF_UP);
        }

        return (string) BigDecimal::of((string) $saldo['amount'])
            ->minus(BigDecimal::of($medida['valor']))
            ->toScale(self::SCALE, RoundingMode::HALF_UP);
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
     * EL AJUSTE de una certificacion, si su familia lo tiene.
     *
     * REGLA que fija este metodo: *el ajuste solo existe donde el estado
     * operativo admite un DELTA*.
     *
     *  - el CLIENTE y el PROVEEDOR: su estado operativo es un LIBRO (el
     *    mini-libro), y un libro admite un delta como un movimiento mas, CON
     *    SU SIGNO (el delta es dinero);
     *  - el STOCK: su estado operativo es un LOTE, y un lote solo puede SUMAR
     *    (su disponibilidad no puede ser negativa): rebajar el lote de
     *    apertura es un CONSUMO de correccion, y el consumo es del FIFO. Su
     *    delta es de UNIDADES, no de dinero.
     *
     * Y UN DELTA DE CERO NO ES UN AJUSTE: si los hechos ya dicen lo que dice
     * el acta, no hay nada que ajustar (y la correccion es idempotente).
     *
     * Y UN DELTA QUE NO SE PUEDE AJUSTAR NO ES UN AJUSTE: el del stock que
     * SUBE (el acta dice mas unidades de las que hay) necesita un HECHO que
     * anade stock (un lote nuevo), y ese hecho no existe todavia: la
     * certificacion se queda desfasada, y el comando lo dice.
     *
     * @param  array<string, mixed>  $saldo
     * @return array{delta: string, unidad: string}|null
     */
    public function ajusteDe(int $storeId, array $saldo): ?array
    {
        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_CLIENTE
            || $saldo['kind'] === OpeningBalanceFamilies::FAMILIA_PROVEEDOR) {
            $delta = $this->deltaDe($storeId, $saldo);

            if (BigDecimal::of($delta)->isZero()) {
                return null;
            }

            return ['delta' => $delta, 'unidad' => 'importe'];
        }

        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_STOCK) {
            return $this->ajusteDelStock($storeId, $saldo);
        }

        return null;
    }

    /**
     * EL AJUSTE del STOCK: el DELTA de UNIDADES, que se consume.
     *
     * REGLA que fija este metodo: *el delta del stock es de unidades, y lo que
     * BAJA se consume*. La certificacion corregida a la baja deja el almacen
     * con menos unidades, y esas unidades se CONSUMEN (no se rebajan del
     * lote): el consumo es del FIFO, y deja su traza.
     *
     * Y EL DELTA AL ALTA NO SE AJUSTA: el acta dice mas unidades de las que
     * hay, y anadir stock es otro hecho (un lote nuevo), no una correccion.
     *
     * @param  array<string, mixed>  $saldo
     * @return array{delta: string, unidad: string}|null
     */
    private function ajusteDelStock(int $storeId, array $saldo): ?array
    {
        $medida = $this->medidaDe($storeId, $this->hechosDe($storeId, $saldo), $saldo);

        // SIN HECHO no hay ajuste: esa certificacion la lleva el aplicador.
        if ($medida === null) {
            return null;
        }

        $delta = BigDecimal::of((string) $saldo['quantity'])
            ->minus(BigDecimal::of($medida['cantidad']))
            ->toScale(self::SCALE, RoundingMode::HALF_UP);

        if ($delta->isZero() || $delta->isPositive()) {
            return null;
        }

        return ['delta' => (string) $delta, 'unidad' => 'unidades'];
    }

    /**
     * ESCRIBE el AJUSTE de una certificacion y devuelve su id.
     *
     * EL AJUSTE es el hecho que le falta al estado operativo para decir lo que
     * dice el acta: el DELTA, con su signo.
     *
     * REGLA que fija este metodo: *el ajuste es un HECHO NUEVO*. El hecho que
     * ya existe no se reescribe (un lote es lo que el FIFO consume, y el valor
     * de un lote consumido no se toca), y el delta es lo que falta.
     *
     * Y CADA FAMILIA TIENE SU FORMA DE AJUSTE: el cliente y el proveedor, un
     * MOVIMIENTO en su mini-libro (con su signo, que es dinero); y el stock, un
     * CONSUMO del FIFO (que son unidades): un lote no se reBAJA, y rebajarlo
     * serian las unidades que nunca entraron en el almacen.
     *
     * @param  array<string, mixed>  $saldo
     * @param  string  $delta  La diferencia entre el acta y lo que dicen los
     *                         hechos, CON su signo.
     *
     * @throws DomainException Cuando la familia no tiene ajuste.
     */
    public function escribeElAjuste(int $storeId, array $saldo, string $delta): int
    {
        $certificacion = (int) $saldo['id'];

        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_CLIENTE) {
            return (new CustomerBalanceService($this->connection))->registerOpeningAdjustment(
                customerId: (int) $saldo['entity_id'],
                storeId: $storeId,
                amount: $delta,
                referenceNo: 'AJUSTE-APERTURA-'.$certificacion,
                entryDate: $this->fecha((string) $saldo['as_of']),
                openingBalanceId: $certificacion,
            );
        }

        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_PROVEEDOR) {
            return (new SupplierService($this->connection))->registerOpeningAdjustment(
                supplierId: (int) $saldo['entity_id'],
                storeId: $storeId,
                amount: $delta,
                referenceNo: 'AJUSTE-APERTURA-'.$certificacion,
                entryDate: $this->fecha((string) $saldo['as_of']),
                openingBalanceId: $certificacion,
            );
        }

        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_STOCK) {
            // EL AJUSTE DEL STOCK ES UN CONSUMO: el lote no se reBAJA (su
            // `origin` es un dato inmutable de nacimiento y `available >= 0`
            // prohibe lo negativo), y lo que baja se consume del FIFO.
            $consumidas = (new OpeningStockCorrection($this->connection))->consume(
                storeId: $storeId,
                productId: (int) $saldo['entity_id'],
                quantity: (string) BigDecimal::of($delta)->abs()->toScale(self::SCALE, RoundingMode::HALF_UP),
                openingBalanceId: $certificacion,
            );

            return $consumidas === [] ? 0 : (int) $consumidas[0]['lot_id'];
        }

        throw new DomainException(DomainErrorCode::ACCOUNTING_DIAGNOSTICO_FAMILIA_SIN_AJUSTE, [
            'detail' => "La familia '{$saldo['kind']}' no tiene ajuste en el estado operativo: "
            .'su camino es el asiento.',
        ]);
    }

    /**
     * EL ESTADO de una certificacion: `aplicado`, `sin_aplicar` o
     * `desfasado`.
     *
     * @param  array<string, mixed>  $saldo
     * @param  array{cantidad: string, valor: string}|null  $medida  Lo que
     *                                                               dicen sus hechos.
     */
    private function estadoDe(array $saldo, ?array $medida): string
    {
        // UN SALDO DE STOCK SIN UNIDADES no tiene lote: el estado operativo ya
        // es el certificado (cero unidades), asi que no hay nada que aplicar.
        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_STOCK
            && BigDecimal::of((string) $saldo['quantity'])->isZero()) {
            return 'aplicado';
        }

        if ($medida === null) {
            return 'sin_aplicar';
        }

        return $this->coincide($saldo, $medida) ? 'aplicado' : 'desfasado';
    }

    /**
     * LOS HECHOS DICEN LO MISMO QUE LA CERTIFICACION.
     *
     * REGLA que fija este metodo: *una certificacion no se re-certifica, y la
     * carga no sobrescribe una cifra ya cargada*. Si los hechos dicen otra
     * cosa que la certificacion, la certificacion ha cambiado DESPUES de
     * aplicarse: eso no es una certificacion nueva, y el codigo no lo aplica
     * en silencio: lo dice. Y el AJUSTE (un hecho mas de esa certificacion)
     * es lo que lo deja decir lo que dice el acta.
     *
     * @param  array<string, mixed>  $saldo
     * @param  array{cantidad: string, valor: string}  $medida
     */
    private function coincide(array $saldo, array $medida): bool
    {
        if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_STOCK) {
            $cantidad = BigDecimal::of((string) $saldo['quantity']);
            $delHecho = BigDecimal::of($medida['cantidad']);

            if (! $cantidad->isEqualTo($delHecho)) {
                return false;
            }

            // Y EL VALOR, con la tolerancia del redondeo del coste unitario.
            $diferencia = BigDecimal::of((string) $saldo['amount'])
                ->minus(BigDecimal::of($medida['valor']))
                ->abs();

            $tolerancia = $cantidad->multipliedBy(self::TOLERANCIA_DEL_COSTE);

            return $diferencia->isLessThanOrEqualTo($tolerancia);
        }

        return BigDecimal::of((string) $saldo['amount'])
            ->isEqualTo(BigDecimal::of($medida['valor']));
    }

    /**
     * Los LOTES de una certificacion de stock.
     *
     * @param  array<string, mixed>  $saldo
     * @return list<object>
     */
    private function lotesDe(int $storeId, array $saldo): array
    {
        $conReferencia = $this->connection->table('inventory_lots')
            ->where('store_id', $storeId)
            ->where('product_id', (int) $saldo['entity_id'])
            ->where('origin', OpeningLotService::ORIGEN)
            ->where('opening_balance_id', (int) $saldo['id'])
            ->orderBy('id')
            ->get()
            ->all();

        if ($conReferencia !== []) {
            return $conReferencia;
        }

        return $this->connection->table('inventory_lots')
            ->where('store_id', $storeId)
            ->where('product_id', (int) $saldo['entity_id'])
            ->where('origin', OpeningLotService::ORIGEN)
            ->whereNull('opening_balance_id')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * Los MOVIMIENTOS de una certificacion de cliente: la apertura y sus
     * ajustes.
     *
     * @param  array<string, mixed>  $saldo
     * @return list<object>
     */
    private function movimientosDelCliente(int $storeId, array $saldo): array
    {
        $conReferencia = $this->connection->table('customer_ledger_entries')
            ->where('store_id', $storeId)
            ->where('customer_id', (int) $saldo['entity_id'])
            ->whereIn('type', ['opening', 'opening_adjustment'])
            ->where('opening_balance_id', (int) $saldo['id'])
            ->orderBy('id')
            ->get()
            ->all();

        if ($conReferencia !== []) {
            return $conReferencia;
        }

        return $this->connection->table('customer_ledger_entries')
            ->where('store_id', $storeId)
            ->where('customer_id', (int) $saldo['entity_id'])
            ->where('type', 'opening')
            ->whereNull('opening_balance_id')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * Los MOVIMIENTOS de una certificacion de proveedor.
     *
     * @param  array<string, mixed>  $saldo
     * @return list<object>
     */
    private function movimientosDelProveedor(int $storeId, array $saldo): array
    {
        $conReferencia = $this->connection->table('supplier_ledger_entries')
            ->where('store_id', $storeId)
            ->where('supplier_id', (int) $saldo['entity_id'])
            ->whereIn('type', ['opening', 'opening_adjustment'])
            ->where('opening_balance_id', (int) $saldo['id'])
            ->orderBy('id')
            ->get()
            ->all();

        if ($conReferencia !== []) {
            return $conReferencia;
        }

        return $this->connection->table('supplier_ledger_entries')
            ->where('store_id', $storeId)
            ->where('supplier_id', (int) $saldo['entity_id'])
            ->where('type', 'opening')
            ->whereNull('opening_balance_id')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * Las CONSUMCIONES DE CORRECCION de una certificacion de stock: lo que la
     * correccion se llevo del almacen.
     *
     * REGLA que fija este metodo: *la correccion se distingue de la venta por
     * su traza*. La venta tambien consume el lote, pero su traza esta en
     * `sale_item_lot_consumptions` (y la de la correccion, aqui): sin esta
     * distincion, la certificacion pareceria desfasada despues de haber
     * vendido, que no es un desfase.
     *
     * @param  array<string, mixed>  $saldo
     * @return list<object>
     */
    private function consumcionesDeCorreccion(int $storeId, array $saldo): array
    {
        return $this->connection->table('opening_balance_lot_consumptions')
            ->where('store_id', $storeId)
            ->where('product_id', (int) $saldo['entity_id'])
            ->where('opening_balance_id', (int) $saldo['id'])
            ->orderBy('id')
            ->get()
            ->all();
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
