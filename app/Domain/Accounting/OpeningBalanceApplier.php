<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Enums\AccountRole;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Brick\Math\BigDecimal;
use DateTimeImmutable;
use Illuminate\Database\Connection;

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
 *     los asientos de la familia: eso son DOS VERDADES. El comando las dice, y
 *     su codigo de salida lo refleja.
 *
 * Y LA UNIDAD DE APLICACION es la CERTIFICACION (la fila de `opening_balances`),
 * no la entidad: cada hecho del estado operativo lleva la referencia a la
 * certificacion que lo origino, y la idempotencia se apoya en la base con un
 * indice unico por (tienda, entidad, certificacion). Asi un saldo certificado
 * TARDE produce SU propio hecho (un lote mas, un movimiento mas), con su
 * propia cantidad y su propio valor, y NUNCA modifica el hecho que ya
 * existe: un lote es un hecho, el FIFO lo consume, y el valor de un lote
 * consumido no se toca.
 *
 * Y SUS FRASES SON DIAGNOSTICOS DE OPERADOR: el saldo de apertura se APLICA
 * desde la consola, y su fallo no lo ve ninguna pantalla: lo ve el operador
 * en la consola o en el log.
 *
 * El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una persona puede
 * leer en una pantalla es copy; una frase que solo ve el operador en la
 * consola o en el log es un diagnostico (y vive en el `detail` del codigo).
 *
 * @frases diagnostico
 */
final readonly class OpeningBalanceApplier
{
    public function __construct(
        private Connection $connection,
        private OpeningBalanceFamilies $families,
        private OpeningBalanceEntries $entries,
        private OpeningBalanceFacts $facts,
    ) {}

    /**
     * APLICA los saldos certificados de una tienda al estado operativo.
     *
     * @param  int  $storeId  La tienda.
     * @param  int|null  $actorId  Quien aplica (quien corre el comando).
     *
     * @throws DomainException Cuando a la tienda le falta la cuenta donde
     *                         asentar, o cuando un saldo no se puede aplicar.
     */
    public function apply(int $storeId, ?int $actorId = null): OpeningBalanceApplication
    {
        $certificados = $this->families->saldos($storeId, true);
        $sinCertificar = $this->plana($this->families->saldos($storeId, false));

        return $this->connection->transaction(function () use ($storeId, $actorId, $certificados, $sinCertificar): OpeningBalanceApplication {
            [$aplicados, $yaAplicados] = $this->clasifica($storeId, $certificados);

            foreach ($aplicados as $saldo) {
                // LA CUENTA DE EFECTIVO no tiene hecho: su camino es el
                // ASIENTO, en la cuenta donde vive ese dinero. El efectivo no
                // tiene mini-libro, tiene el libro contable.
                if ($saldo['kind'] === OpeningBalanceFamilies::FAMILIA_CAJA) {
                    continue;
                }

                // El HECHO de la certificacion: el lote de apertura (stock), el
                // movimiento de apertura del mini-libro (cliente y proveedor).
                $this->facts->escribeElHecho($storeId, $saldo);
            }

            // 5. LOS ASIENTOS: uno por familia (y por cuenta de efectivo).
            $asientos = $this->escribeLosAsientos($storeId, $certificados, $actorId);

            return new OpeningBalanceApplication(
                aplicados: $aplicados,
                yaAplicados: $yaAplicados,
                sinCertificar: $sinCertificar,
                asientos: $asientos,
                // Y EL ESTADO OPERATIVO, DESPUES de la corrida: lo que queda
                // sin hecho en las familias ya aplicadas es un desfase, y lo
                // que quedo en una familia sin aplicar es pendiente.
                estado: $this->facts->estado(
                    $storeId,
                    $certificados,
                    $this->familiasAplicadas($storeId, $certificados),
                ),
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
            // Y EL ESTADO OPERATIVO: que certificaciones tienen su hecho y
            // cuales no. La previsualizacion no escribe, asi que el desfase del
            // estado operativo es el de AHORA.
            estado: $this->facts->estado(
                $storeId,
                $certificados,
                $this->familiasAplicadas($storeId, $certificados),
            ),
        );
    }

    /**
     * LAS FAMILIAS YA APLICADAS: las que tienen asiento de apertura.
     *
     * REGLA que fija este metodo: *antes de la primera aplicacion, una
     * certificacion sin hecho no es un desplazamiento, es PENDIENTE*. El
     * desplazamiento del estado operativo solo cuenta las certificaciones sin
     * hecho de las familias que ya estan abiertas.
     *
     * @param  array<string, list<array<string, mixed>>>  $certificados
     * @return list<string>
     */
    private function familiasAplicadas(int $storeId, array $certificados): array
    {
        $aplicadas = [];

        foreach ($this->families->descriptores($storeId, $certificados) as $descriptor) {
            if ($this->asientoDeApertura(
                $storeId,
                (string) $descriptor['reference_type'],
                (int) $descriptor['reference_id'],
            ) === null) {
                continue;
            }

            $aplicadas[(string) $descriptor['familia']] = true;
        }

        return array_keys($aplicadas);
    }

    /**
     * CLASIFICA los saldos certificados: los que hay que aplicar y los que ya
     * estan en el estado operativo.
     *
     * REGLA que fija este metodo: *la unidad de aplicacion es la
     * CERTIFICACION*. Un hecho del estado operativo (un lote de apertura, un
     * movimiento de apertura) es UNO por (tienda, entidad, certificacion): si
     * la certificacion ya tiene su hecho, NO se vuelve a aplicar, porque
     * aplicarlo dos veces seria cargar el stock dos veces. Y si la
     * certificacion es TARDIA (la entidad aun no tiene su hecho), se aplica:
     * produce SU propio hecho, y el que ya existe no se toca.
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
                    throw new DomainException(DomainErrorCode::ACCOUNTING_DIAGNOSTICO_SALDO_STOCK_CERO_CON_VALOR, [
                        'detail' => "El saldo de stock del producto {$saldo['entity_id']} tiene CERO unidades y un valor distinto de cero: "
                        .'el valor del inventario se reparte entre las unidades, y no hay unidades.',
                    ]);
                }

                $yaAplicados[] = $saldo;

                continue;
            }

            if ($this->facts->hechoDe($storeId, $saldo) !== null) {
                $yaAplicados[] = $saldo;

                continue;
            }

            $aplicados[] = $saldo;
        }

        foreach ($certificados[OpeningBalanceFamilies::FAMILIA_CLIENTE] as $saldo) {
            if ($this->facts->hechoDe($storeId, $saldo) !== null) {
                $yaAplicados[] = $saldo;

                continue;
            }

            $aplicados[] = $saldo;
        }

        foreach ($certificados[OpeningBalanceFamilies::FAMILIA_PROVEEDOR] as $saldo) {
            if ($this->facts->hechoDe($storeId, $saldo) !== null) {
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
     * @throws DomainException Cuando la tienda no tiene la cuenta del rol.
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
     * El VINCULO de una cuenta de efectivo con la tienda.
     *
     * @throws DomainException Cuando la cuenta de efectivo no es de la tienda.
     */
    private function vinculoDelEfectivo(int $storeId, int $bankAccountId): object
    {
        $vinculo = $this->connection->table('bank_account_stores')
            ->where('store_id', $storeId)
            ->where('bank_account_id', $bankAccountId)
            ->first(['id', 'account_code', 'status']);

        if ($vinculo === null) {
            throw new DomainException(DomainErrorCode::ACCOUNTING_DIAGNOSTICO_CUENTA_EFECTIVO_SIN_VINCULO, [
                'detail' => "La cuenta de efectivo {$bankAccountId} no tiene vinculo con la tienda {$storeId}: "
                .'su saldo certificado no tiene donde asentar.',
            ]);
        }

        return $vinculo;
    }
}
