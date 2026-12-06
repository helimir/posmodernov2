<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Enums\AccountRole;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Database\Connection;

/**
 * LAS FAMILIAS de los saldos de apertura: lo que cada una es, donde se
 * asienta y cual es su linea neta.
 *
 * REGLA que fija esta clase: *la familia del saldo es la unidad del asiento
 * de apertura*. Hay CUATRO (el stock, los clientes, los proveedores y las
 * cuentas de efectivo), y cada una tiene su propio camino al estado
 * operativo y su propio asiento en el libro.
 *
 * Y ESTA ES LA VERDAD UNICA de las familias, y la comparten el que APLICA los
 * saldos (`OpeningBalanceApplier`) y el que CORRIGE el desfase
 * (`OpeningBalanceCorrector`): los dos miran la MISMA linea neta y las MISMAS
 * cuentas. Si el aplicador viera una cifra y el corrector otra, la correccion
 * no corregiria nada.
 *
 * EL DESCRIPTOR de una familia dice:
 *
 *  - que hecho la identifica (`reference_type` y `reference_id`): es el
 *    `reference_type` del asiento de apertura, y un indice unico parcial de la
 *    base prohibe dos asientos de la misma familia en la misma tienda;
 *  - la LINEA NETA de la familia (`neto`), CON su signo: el saldo del cliente
 *    con credito a favor es NEGATIVO, y su signo dice de que lado va la
 *    cartera;
 *  - el VALOR ABSOLUTO de esa linea neta (`total`): es lo que se escribe en
 *    las lineas del asiento, porque el libro no admite lineas de importe
 *    negativo (el signo va en el DEBE y en el HABER);
 *  - las CUENTAS del asiento: el cargo, el abono y la ANCLA (la cuenta que
 *    lleva el signo del neto, que es la que se mira para saber cuanto vale
 *    la familia en el libro);
 *  - y la FECHA DE NEGOCIO del asiento de apertura: la mas antigua de sus
 *    cifras certificadas.
 *
 * Y EL NETO Y EL LIBRO HABLAN EL MISMO IDIOMA: el libro mide una familia como
 * lo que su cuenta de ancla tiene DEBE menos HABER (CON SU SIGNO, asi que una
 * familia con credito a favor es negativa), y la linea neta de la familia lleva
 * ese mismo signo. Comparar una cifra con el signo cambiado contra otra con
 * su signo es comparar dos cosas distintas: eso salia como un DESFASE FALSO en
 * toda familia con credito a favor (el cliente que nos debe menos de lo que ha
 * pagado, y la cuenta de caja en descubierto), que en el corte con el legacy
 * es lo NORMAL.
 *
 * Y LOS IMPORTES NUNCA SON FLOAT: viajan como texto decimal, a escala 4, con
 * el redondeo half-up del motor de impuestos.
 *
 * Y SUS FRASES SON DIAGNOSTICOS DE OPERADOR: la familia del saldo de
 * apertura se resuelve desde la consola, y su fallo no lo ve ninguna
 * pantalla.
 *
 * El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una persona puede
 * leer en una pantalla es copy; una frase que solo ve el operador en la
 * consola o en el log es un diagnostico (y vive en el `detail` del codigo).
 *
 * @frases diagnostico
 */
final readonly class OpeningBalanceFamilies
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
     * LOS DESCRIPTORES de las familias de una tienda que tienen saldos
     * CERTIFICADOS.
     *
     * REGLA que fija este metodo: *solo se mira lo CERTIFICADO*. Un saldo sin
     * firma es un saldo que la direccion financiera todavia no ha firmado, y
     * una familia sin cifras certificadas no tiene linea neta que asentar.
     *
     * @return list<array{familia: string, reference_type: string, reference_id: int, neto: string, total: string, cargo_rol: AccountRole|null, cargo_cuenta: string|null, abono_rol: AccountRole|null, abono_cuenta: string|null, ancla_rol: AccountRole|null, ancla_cuenta: string|null, business_date: DateTimeImmutable, description: string}>
     */
    public function forStore(int $storeId): array
    {
        return $this->descriptores($storeId, $this->saldos($storeId, true));
    }

    /**
     * LOS DESCRIPTORES de las familias, a partir de los saldos ya leidos.
     *
     * @param  array<string, list<array<string, mixed>>>  $certificados
     * @return list<array{familia: string, reference_type: string, reference_id: int, neto: string, total: string, cargo_rol: AccountRole|null, cargo_cuenta: string|null, abono_rol: AccountRole|null, abono_cuenta: string|null, ancla_rol: AccountRole|null, ancla_cuenta: string|null, business_date: DateTimeImmutable, description: string}>
     */
    public function descriptores(int $storeId, array $certificados): array
    {
        $asientos = [];

        // EL STOCK: DEBE las existencias (el rol `inventory`) y ABONA el
        // capital (el rol `equity`). Es el mismo criterio que el saldo de
        // partida de la caja, con las cuentas del plan de la tienda.
        $stock = $certificados[self::FAMILIA_STOCK] ?? [];

        if ($stock !== []) {
            $neto = $this->suma($stock);

            $asientos[] = [
                'familia' => self::FAMILIA_STOCK,
                'reference_type' => self::ASIENTO_STOCK,
                'reference_id' => $storeId,
                'neto' => $neto,
                'total' => $neto,
                'cargo_rol' => AccountRole::Inventory,
                'cargo_cuenta' => null,
                'abono_rol' => AccountRole::Equity,
                'abono_cuenta' => null,
                // EL ANCLA es la cuenta que lleva el signo del neto: las
                // existencias.
                'ancla_rol' => AccountRole::Inventory,
                'ancla_cuenta' => null,
                'business_date' => $this->fechaDe($stock),
                'description' => 'Saldo de apertura del stock certificado',
            ];
        }

        // LOS CLIENTES: la linea neta de la familia, con la cartera (el rol
        // `receivable`) DEBE o HABER segun el SIGNO del neto, contra el
        // capital. Un saldo neto NEGATIVO (credito a favor del cliente) es un
        // HABER de la cartera: lo que la tienda le debe.
        $clientes = $certificados[self::FAMILIA_CLIENTE] ?? [];

        if ($clientes !== []) {
            $neto = $this->suma($clientes);
            $esDebito = BigDecimal::of($neto)->isPositive();

            $asientos[] = [
                'familia' => self::FAMILIA_CLIENTE,
                'reference_type' => self::ASIENTO_CLIENTE,
                'reference_id' => $storeId,
                // LA LINEA NETA CON SU SIGNO: el libro mide la familia como lo
                // que su cuenta tiene DEBE menos HABER, y esa cifra lleva el
                // signo. Si aqui se invirtiera, una familia con credito a favor
                // (el cliente nos debe menos de lo que ha pagado: lo NORMAL, y
                // lo que el legacy produce) se compararia contra una cifra
                // con el signo cambiado y saldria un DESFASE FALSO.
                'neto' => $neto,
                'total' => (string) BigDecimal::of($neto)->abs()->toScale(self::SCALE, RoundingMode::HALF_UP),
                'cargo_rol' => $esDebito ? AccountRole::Receivable : AccountRole::Equity,
                'cargo_cuenta' => null,
                'abono_rol' => $esDebito ? AccountRole::Equity : AccountRole::Receivable,
                'abono_cuenta' => null,
                'ancla_rol' => AccountRole::Receivable,
                'ancla_cuenta' => null,
                'business_date' => $this->fechaDe($clientes),
                'description' => 'Saldo de apertura del credito de los clientes',
            ];
        }

        // LOS PROVEEDORES: lo mismo, con el PASIVO (el rol `liability`): lo que
        // la tienda DEBE al proveedor es un pasivo, y un anticipo (un saldo
        // NEGATIVO) es un HABER de ese pasivo.
        $proveedores = $certificados[self::FAMILIA_PROVEEDOR] ?? [];

        if ($proveedores !== []) {
            $neto = $this->suma($proveedores);
            $esDebito = BigDecimal::of($neto)->isPositive();

            $asientos[] = [
                'familia' => self::FAMILIA_PROVEEDOR,
                'reference_type' => self::ASIENTO_PROVEEDOR,
                'reference_id' => $storeId,
                // LA LINEA NETA CON SU SIGNO (como en la familia de los
                // clientes): el anticipo es NEGATIVO, y el libro lo mide con
                // ese signo.
                'neto' => $neto,
                'total' => (string) BigDecimal::of($neto)->abs()->toScale(self::SCALE, RoundingMode::HALF_UP),
                'cargo_rol' => $esDebito ? AccountRole::Liability : AccountRole::Equity,
                'cargo_cuenta' => null,
                'abono_rol' => $esDebito ? AccountRole::Equity : AccountRole::Liability,
                'abono_cuenta' => null,
                'ancla_rol' => AccountRole::Liability,
                'ancla_cuenta' => null,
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
     * Los SALDOS de una tienda, por familia: los certificados o los que no lo
     * estan.
     *
     * @return array<string, list<array{id: int, kind: string, entity_id: int, entity_name: string, quantity: string|null, amount: string, as_of: string}>>
     */
    public function saldos(int $storeId, bool $certificados): array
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
     * LA CUENTA donde se asienta un lado del asiento: la que el PLAN declara
     * para un rol, o la que el DATO declara (la cuenta de una cuenta de
     * efectivo).
     *
     * @throws DomainException Cuando la tienda no tiene la cuenta del rol.
     */
    public function resuelveLaCuenta(int $storeId, ?AccountRole $rol, ?string $cuenta, string $paraQue): string
    {
        $codigo = trim((string) ($cuenta ?? ''));

        if ($codigo !== '') {
            return $codigo;
        }

        if ($rol === null) {
            throw new DomainException(DomainErrorCode::ACCOUNTING_DIAGNOSTICO_ASIENTO_ABIERTA_SIN_CUENTA, [
                'detail' => "El asiento de apertura de la tienda {$storeId} no tiene cuenta donde asentar "
                ."({$paraQue}): un saldo de apertura sin cuenta donde asentar no es un saldo.",
            ]);
        }

        return $this->cuenta($storeId, $rol, $paraQue);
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
     * @return list<array{familia: string, reference_type: string, reference_id: int, neto: string, total: string, cargo_rol: AccountRole|null, cargo_cuenta: string|null, abono_rol: AccountRole|null, abono_cuenta: string|null, ancla_rol: AccountRole|null, ancla_cuenta: string|null, business_date: DateTimeImmutable, description: string}>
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
                // LA LINEA NETA CON SU SIGNO (como en las familias de los
                // clientes y de los proveedores): una cuenta en descubierto es
                // NEGATIVA, y el libro la mide con ese signo.
                'neto' => (string) $importe->toScale(self::SCALE, RoundingMode::HALF_UP),
                'total' => (string) $importe->abs()->toScale(self::SCALE, RoundingMode::HALF_UP),
                'cargo_rol' => $esDebito
                    ? ($cuenta === '' ? AccountRole::Cash : null)
                    : AccountRole::Equity,
                'cargo_cuenta' => $esDebito && $cuenta !== '' ? $cuenta : null,
                'abono_rol' => $esDebito
                    ? AccountRole::Equity
                    : ($cuenta === '' ? AccountRole::Cash : null),
                'abono_cuenta' => ! $esDebito && $cuenta !== '' ? $cuenta : null,
                // EL ANCLA es la cuenta donde vive ese dinero.
                'ancla_rol' => $cuenta === '' ? AccountRole::Cash : null,
                'ancla_cuenta' => $cuenta === '' ? null : $cuenta,
                'business_date' => $this->fecha((string) $saldo['as_of']),
                'description' => 'Saldo de apertura de la cuenta de efectivo',
            ];
        }

        return $cuentas;
    }

    /**
     * PARA QUE sirve cada rol, en el mensaje del fallo: la cuenta que falta
     * y el porque de esa cuenta.
     */
    public function paraQue(AccountRole $rol): string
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
     * @throws DomainException Cuando la tienda no tiene la cuenta.
     */
    private function cuenta(int $storeId, AccountRole $rol, string $paraQue): string
    {
        $roles = (new ChartOfAccounts($this->connection))->roles($storeId);

        $codigo = trim((string) ($roles[$rol->value] ?? ''));

        if ($codigo === '') {
            throw new DomainException(DomainErrorCode::ACCOUNTING_DIAGNOSTICO_TIENDA_SIN_CUENTA_DEL_ROL, [
                'detail' => "La tienda {$storeId} no tiene cuenta para el rol '{$rol->value}' en su plan de cuentas "
                ."({$paraQue}): un saldo de apertura sin cuenta donde asentar no es un saldo.",
            ]);
        }

        return $codigo;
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
            throw new DomainException(DomainErrorCode::ACCOUNTING_DIAGNOSTICO_FECHA_SALDO_INVALIDA, [
                'detail' => "La fecha del saldo '{$asOf}' no es una fecha valida.",
            ]);
        }

        return $fecha;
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
