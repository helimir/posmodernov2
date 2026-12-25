<?php

namespace App\Domain\Numeration;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\Connection;

/**
 * EL CATALOGO DE LAS FORMAS DE PAGO: el maestro y su estado por tienda.
 *
 * Y NO VIVE EN `app/Domain/Tax/`: esa carpeta es el MOTOR de impuestos, y el
 * motor es PURO (ni base de datos ni reloj: lo comprueba
 * `tests/Unit/Tax/TaxCalculatorTest.php`). Un catalogo que consulta el maestro
 * y su vinculo no es el motor: por eso vive en `app/Domain/Numeration/`, con
 * el resto de la numeracion.
 *
 * REGLA que fija esta clase: *el MAESTRO es GLOBAL y el ESTADO es POR
 * TIENDA*. El maestro (`payment_methods`: el codigo, el nombre y el TIPO) lo
 * comparten todas las tiendas, y por eso NO tiene estado propio: lo que se
 * apaga y se enciende es el VINCULO por tienda (`payment_method_stores.status`),
 * que es el unico estado que se lee hoy (lo lee la caja).
 *
 * Y EL TIPO es DATO, no codigo (`payment_methods.type`): decide si un pago es
 * un COBRO o una DEUDA (ADR-0003).
 *
 * Y NO SE BORRA NADA (ADR-0004): apagar es la operacion. Un medio de pago que
 * se usa es un HECHO: lo apaga en la tienda que deja de ofrecerlo, y la fila
 * (y su historia) se quedan.
 *
 * @frases copy
 */
final readonly class PaymentMethodCatalogue
{
    /** El TIPO del medio de pago de EFECTIVO: un cobro. */
    public const TIPO_EFECTIVO = 'cash';

    /** El TIPO del medio de pago de TARJETA: un cobro. */
    public const TIPO_TARJETA = 'card';

    /** El TIPO del medio de pago de TRANSFERENCIA: un cobro. */
    public const TIPO_TRANSFERENCIA = 'transfer';

    /** El TIPO del medio de pago de CREDITO: un pago con este tipo NO es un
     *  cobro, es DEUDA del cliente. */
    public const TIPO_CREDITO = 'credit';

    /** El TIPO del medio de pago de TARJETA DE REGALO: el saldo de la tarjeta
     *  es un PASIVO de la tienda, no efectivo. */
    public const TIPO_TARJETA_REGALO = 'gift_card';

    /**
     * LOS TIPOS que el modelo declara: el vocabulario es cerrado.
     *
     * @var list<string>
     */
    private const TIPOS = [
        self::TIPO_EFECTIVO,
        self::TIPO_TARJETA,
        self::TIPO_TRANSFERENCIA,
        self::TIPO_CREDITO,
        self::TIPO_TARJETA_REGALO,
    ];

    /** El estado del vinculo cuando el medio de pago esta ENCENDIDO. */
    private const ENCENDIDO = 'active';

    /** El estado del vinculo cuando el medio de pago esta APAGADO. */
    private const APAGADO = 'inactive';

    /** El tope del CODIGO: el de la columna (`string(50)`). */
    private const CODIGO_MAXIMO = 50;

    /** El tope del NOMBRE: el de la columna (`string(255)`). */
    private const NOMBRE_MAXIMO = 255;

    public function __construct(private Connection $connection) {}

    /**
     * EL ALTA de un medio de pago: su codigo (la clave natural), su nombre y
     * su tipo.
     *
     * Y EL MAESTRO NACE GLOBAL: el estado de cada tienda es SUYO (el vinculo,
     * que no existe todavia: un medio nuevo no se ofrece hasta que se enciende).
     *
     * @throws DomainException Cuando el codigo o el nombre estan vacios o no
     *                         caben, el tipo no es uno de los declarados, o el
     *                         codigo ya esta en uso.
     */
    public function create(string $code, string $name, string $type): int
    {
        $codigo = $this->codigo($code);
        $nombre = $this->nombre($name);
        $tipo = $this->tipo($type);

        // La clave natural es UNICA: el error lo dice el DOMINIO, con sus
        // palabras, y no PostgreSQL con las suyas.
        if ($this->existe($codigo)) {
            throw new DomainException(DomainErrorCode::NUMERACION_MEDIO_PAGO_CODIGO_DUPLICADO, ['code' => $codigo]);
        }

        return (int) $this->connection->table('payment_methods')->insertGetId([
            'code' => $codigo,
            'name' => $nombre,
            'type' => $tipo,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * ENCIENDE un medio de pago EN UNA TIENDA: el vinculo nace (o vuelve).
     *
     * @throws DomainException Cuando el medio de pago no existe.
     */
    public function enableIn(int $methodId, int $storeId): void
    {
        $this->medio($methodId);

        $this->estadoEn($methodId, $storeId, self::ENCENDIDO);
    }

    /**
     * APAGA un medio de pago EN UNA TIENDA: deja de ofrecerse aqui.
     *
     * Y APAGAR NO ES BORRAR (ADR-0004): el vinculo se queda con su historia.
     *
     * @throws DomainException Cuando el medio de pago no existe.
     */
    public function disableIn(int $methodId, int $storeId): void
    {
        $this->medio($methodId);

        $this->estadoEn($methodId, $storeId, self::APAGADO);
    }

    /**
     * LOS MEDIOS DE PAGO, con su estado EN LA TIENDA.
     *
     * Y EL ESTADO es el del vinculo de ESA tienda: uno que la tienda no ofrece
     * sale APAGADO, y el maestro no se borra (ADR-0004).
     *
     * @return list<array{id: int, code: string, name: string, type: string, status: string}>
     */
    public function inStore(int $storeId): array
    {
        $filas = $this->connection->table('payment_methods')
            ->leftJoin('payment_method_stores', function ($join) use ($storeId): void {
                $join->on('payment_method_stores.payment_method_id', '=', 'payment_methods.id')
                    ->where('payment_method_stores.store_id', '=', $storeId);
            })
            ->orderBy('payment_methods.name')
            ->orderBy('payment_methods.id')
            ->get([
                'payment_methods.id',
                'payment_methods.code',
                'payment_methods.name',
                'payment_methods.type',
                'payment_method_stores.status',
            ]);

        $medios = [];

        foreach ($filas as $fila) {
            $medios[] = [
                'id' => (int) $fila->id,
                'code' => (string) $fila->code,
                'name' => (string) $fila->name,
                'type' => (string) $fila->type,
                'status' => $fila->status === self::ENCENDIDO ? self::ENCENDIDO : self::APAGADO,
            ];
        }

        return $medios;
    }

    /**
     * EL ESTADO del vinculo del medio de pago con la tienda.
     *
     * Y SI EL VINCULO NO EXISTE, se crea: uno que se enciende tiene un vinculo,
     * y uno que se apaga en una tienda donde nunca se ofrecio ya esta apagado
     * (no se escribe un vinculo por apagar: seria inventar historia).
     */
    private function estadoEn(int $methodId, int $storeId, string $estado): void
    {
        $vinculo = $this->vinculo($methodId, $storeId);

        if ($vinculo === null) {
            if ($estado === self::APAGADO) {
                return;
            }

            $this->connection->table('payment_method_stores')->insert([
                'payment_method_id' => $methodId,
                'store_id' => $storeId,
                'status' => $estado,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        $this->connection->table('payment_method_stores')->where('id', $vinculo->id)->update([
            'status' => $estado,
            'updated_at' => now(),
        ]);
    }

    /**
     * El CODIGO: la clave natural del medio de pago.
     *
     * Y DOS FORMAS DEL MISMO CODIGO SON EL MISMO CODIGO: la unicidad no
     * distingue mayusculas, porque un maestro con dos claves es un maestro que
     * nadie sabe cual es.
     *
     * @throws DomainException Cuando el codigo esta vacio o no cabe.
     */
    private function codigo(string $code): string
    {
        $codigo = trim($code);

        if ($codigo === '') {
            throw new DomainException(DomainErrorCode::NUMERACION_MEDIO_PAGO_CODIGO_VACIO, []);
        }

        if (mb_strlen($codigo) > self::CODIGO_MAXIMO) {
            throw new DomainException(DomainErrorCode::NUMERACION_MEDIO_PAGO_CODIGO_LARGO, ['max' => self::CODIGO_MAXIMO]);
        }

        return $codigo;
    }

    /**
     * El NOMBRE del medio de pago: lo que ve la persona.
     *
     * @throws DomainException Cuando el nombre esta vacio o no cabe.
     */
    private function nombre(string $name): string
    {
        $nombre = trim($name);

        if ($nombre === '') {
            throw new DomainException(DomainErrorCode::NUMERACION_MEDIO_PAGO_NOMBRE_VACIO, []);
        }

        if (mb_strlen($nombre) > self::NOMBRE_MAXIMO) {
            throw new DomainException(DomainErrorCode::NUMERACION_MEDIO_PAGO_NOMBRE_LARGO, ['max' => self::NOMBRE_MAXIMO]);
        }

        return $nombre;
    }

    /**
     * El TIPO: uno de los declarados.
     *
     * @throws DomainException Cuando el tipo no es uno de los declarados.
     */
    private function tipo(string $type): string
    {
        $tipo = trim($type);

        if (! in_array($tipo, self::TIPOS, true)) {
            throw new DomainException(DomainErrorCode::NUMERACION_MEDIO_PAGO_TIPO_DESCONOCIDO, ['type' => $tipo]);
        }

        return $tipo;
    }

    /** ¿Ya hay un medio de pago con este CODIGO? (sin distinguir mayusculas) */
    private function existe(string $codigo): bool
    {
        return $this->connection->table('payment_methods')
            ->whereRaw('upper(code) = ?', [mb_strtoupper($codigo)])
            ->exists();
    }

    /**
     * EL MEDIO DE PAGO, o un fallo si no existe.
     *
     * @throws DomainException Cuando el medio de pago no existe.
     */
    private function medio(int $methodId): object
    {
        $fila = $this->connection->table('payment_methods')->where('id', $methodId)->first();

        if ($fila === null) {
            throw new DomainException(DomainErrorCode::NUMERACION_MEDIO_PAGO_INEXISTENTE, ['id' => $methodId]);
        }

        return $fila;
    }

    /** EL VINCULO del medio de pago con la tienda, o `null` si no existe. */
    private function vinculo(int $methodId, int $storeId): ?object
    {
        return $this->connection->table('payment_method_stores')
            ->where('payment_method_id', $methodId)
            ->where('store_id', $storeId)
            ->first();
    }
}
