<?php

namespace App\Console\Commands;

use App\Domain\Accounting\OpeningBalanceEntityResolver;
use App\Domain\Accounting\OpeningBalanceRequirements;
use App\Domain\Exceptions\DomainException;
use App\Support\Domain\DomainErrorResolver;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use RuntimeException;

/**
 * La CARGA de los saldos de apertura: el comando que los trae del legacy.
 *
 * REGLA que fija: *los saldos se cargan de un fichero, no a mano*. La familia
 * de stock escala con el catalogo (cientos de productos), y el dia del corte
 * no puede depender de que alguien escriba un `tinker` por producto. El
 * fichero sale del legacy (que es donde estan las cifras) y entra en el v2 con
 * una sola operacion.
 *
 * EL FICHERO es un CSV con `kind,entity_code,quantity,amount,as_of`: el codigo
 * de la entidad (el del producto, el identificativo fiscal del cliente o del
 * proveedor, y el nombre de la cuenta bancaria), la CANTIDAD, el importe como
 * texto decimal (CON su signo) y la fecha del saldo.
 *
 * Y LA CANTIDAD ES DEL STOCK Y DE NADIE MAS: la cifra certificada del stock
 * son DOS numeros (la cantidad, que sale del CONTADOR del legacy, y el VALOR,
 * que el legacy NO tiene y certifica la direccion financiera del cliente). En
 * las otras tres familias el `amount` es dinero, y una cantidad no es dinero:
 * ahi la columna de cantidad va VACIA.
 *
 * LA IMPORTACION ES ATOMICA: un error en una linea aborta el fichero entero
 * (o entra todo el fichero o no entra nada). Un saldo que YA esta cargado se
 * SALTA y se dice: el indice unico parcial lo prohibe, y pisar una cifra (o
 * una firma) ajena no es una decision que tome un comando.
 */
class ImportOpeningBalancesCommand extends Command
{
    protected $signature = 'ops:import-opening-balances
                            {--store= : La tienda (obligatorio)}
                            {--file= : El fichero CSV con los saldos (obligatorio)}';

    protected $description = 'Carga los saldos de apertura de una tienda desde un fichero CSV.';

    public function __construct(
        private readonly Connection $connection,
        private readonly OpeningBalanceEntityResolver $resolver,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $storeId = $this->option('store');

        if ($storeId === null || $storeId === '' || ! is_numeric($storeId)) {
            $this->error('El comando necesita la TIENDA (--store=<id>).');

            return self::FAILURE;
        }

        $storeId = (int) $storeId;

        $tienda = $this->connection->table('stores')->where('id', $storeId)->first(['id', 'name']);

        if ($tienda === null) {
            $this->error("La tienda {$storeId} no existe.");

            return self::FAILURE;
        }

        $ruta = $this->option('file');

        if ($ruta === null || $ruta === '') {
            $this->error('El comando necesita el FICHERO (--file=<csv>).');

            return self::FAILURE;
        }

        if (! is_file($ruta) || ! is_readable($ruta)) {
            $this->error("El fichero '{$ruta}' no existe o no se puede leer.");

            return self::FAILURE;
        }

        $this->line("Importacion de saldos de apertura de la tienda #{$storeId}: {$tienda->name}");
        $this->line('');

        try {
            $lineas = $this->leer($ruta);

            $resultado = $this->connection->transaction(function () use ($lineas, $storeId): array {
                $importados = [];
                $saltados = [];

                foreach ($lineas as $linea) {
                    $this->validar($linea);

                    $entidad = $this->resolver->resolve($linea['kind'], $linea['entity_code'], $storeId);

                    if ($entidad['reason'] !== null) {
                        throw new RuntimeException($this->motivo($entidad['reason'], $linea));
                    }

                    // El SALDO YA CARGADO se salta: el indice unico parcial lo
                    // prohibe, y una cifra (o una firma) ajena no se pisa.
                    if ($this->yaEstaCargado($storeId, $linea['kind'], (int) $entidad['id'])) {
                        $saltados[] = $this->lineaDelSaldo($linea, $entidad);

                        continue;
                    }

                    $this->connection->table('opening_balances')->insert([
                        'store_id' => $storeId,
                        'kind' => $linea['kind'],
                        $this->columnaDe($linea['kind']) => (int) $entidad['id'],
                        // La CANTIDAD es del stock y de nadie mas.
                        'quantity' => $linea['kind'] === 'stock' ? $this->importe($linea['quantity']) : null,
                        'amount' => $this->importe($linea['amount']),
                        'as_of' => $linea['as_of'],
                        'note' => 'Cargado desde el legacy con `ops:import-opening-balances`.',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $importados[] = $this->lineaDelSaldo($linea, $entidad);
                }

                return ['importados' => $importados, 'saltados' => $saltados];
            });
        } catch (DomainException $fallo) {

            $this->line(sprintf(
                'Lineas leidas: %d | Importados: 0 | Saltados: 0 | Errores: 1',
                count($lineas ?? []),
            ));
            $this->line('');
            $this->error('El fichero se ha RECHAZADO y no ha entrado nada:');
            $this->line('  '.app(DomainErrorResolver::class)->resolve($fallo));

            return self::FAILURE;
        } catch (RuntimeException $fallo) {
            // NADA HA ENTRADO: la transaccion ha EXPECTADO la excepcion.
            $this->line(sprintf(
                'Lineas leidas: %d | Importados: 0 | Saltados: 0 | Errores: 1',
                count($lineas ?? []),
            ));
            $this->line('');
            $this->error('El fichero se ha RECHAZADO y no ha entrado nada:');
            $this->line('  '.$fallo->getMessage());

            return self::FAILURE;
        }

        $this->line(sprintf(
            'Lineas leidas: %d | Importados: %d | Saltados: %d | Errores: 0',
            count($lineas),
            count($resultado['importados']),
            count($resultado['saltados']),
        ));

        if ($resultado['importados'] !== []) {
            $this->line('');
            $this->line('Importados:');

            foreach ($resultado['importados'] as $linea) {
                $this->line('  '.$linea);
            }
        }

        if ($resultado['saltados'] !== []) {
            $this->line('');
            $this->line('Saltados (ya hay un saldo cargado para esta tienda y esta entidad):');

            foreach ($resultado['saltados'] as $linea) {
                $this->line('  '.$linea);
            }
        }

        $this->line('');
        $this->info('Los saldos cargados todavia NO estan certificados: los firma `ops:certify-opening-balances`.');

        return self::SUCCESS;
    }

    /**
     * LEE el fichero CSV.
     *
     * La primera linea puede ser la CABECERA (`kind,entity_code,quantity,
     * amount,as_of`): se salta, porque un fichero de verdad la lleva.
     *
     * @return array<int, array{numero: int, kind: string, entity_code: string, quantity: string, amount: string, as_of: string}>
     *
     * @throws RuntimeException Cuando el fichero no se puede leer o una linea
     *                          no tiene las cinco columnas.
     */
    private function leer(string $ruta): array
    {
        $manejador = fopen($ruta, 'rb');

        if ($manejador === false) {
            throw new RuntimeException("El fichero '{$ruta}' no se puede leer.");
        }

        $lineas = [];
        $numero = 0;

        try {
            while (($fila = fgetcsv($manejador, 0, ',', '"', '')) !== false) {
                $numero++;

                if ($fila === [null] || $fila === []) {
                    continue;
                }

                $campos = array_map(static fn ($valor): string => trim((string) $valor), $fila);

                // La cabecera se salta: la primera linea que dice `kind`.
                //
                // Y EL BOM (la marca de orden de bytes que Excel pone al
                // principio de un CSV): sin quitarlo, la cabecera no se
                // reconoce y el fichero entero se rechaza con un motivo que
                // no dice nada de la marca invisible que lleva delante.
                if ($numero === 1 && strtolower(ltrim($campos[0], "\xEF\xBB\xBF")) === 'kind') {
                    continue;
                }

                if (count($campos) !== 5) {
                    throw new RuntimeException(
                        "La linea {$numero} no tiene las cinco columnas "
                        .'(kind,entity_code,quantity,amount,as_of). '
                        .'La del stock lleva la CANTIDAD y el VALOR: son dos numeros.'
                    );
                }

                $lineas[] = [
                    'numero' => $numero,
                    'kind' => $campos[0],
                    'entity_code' => $campos[1],
                    'quantity' => $campos[2],
                    'amount' => $campos[3],
                    'as_of' => $campos[4],
                ];
            }
        } finally {
            fclose($manejador);
        }

        return $lineas;
    }

    /**
     * VALIDA una linea antes de escribirla.
     *
     * @param  array{numero: int, kind: string, entity_code: string, quantity: string, amount: string, as_of: string}  $linea
     *
     * @throws RuntimeException Cuando la linea no es valida.
     */
    private function validar(array $linea): void
    {
        $familias = array_keys(OpeningBalanceRequirements::familias());

        if (! in_array($linea['kind'], $familias, true)) {
            throw new RuntimeException(sprintf(
                "La linea %d: la familia '%s' no es una de las cuatro (%s).",
                $linea['numero'],
                $linea['kind'],
                implode(', ', $familias),
            ));
        }

        if ($linea['entity_code'] === '') {
            throw new RuntimeException("La linea {$linea['numero']}: falta el codigo de la entidad.");
        }

        // LA CANTIDAD es del STOCK: ahi se EXIGE, y en las otras tres familias
        // se PROHIBE (su `amount` es dinero, y una cantidad no es dinero).
        if ($linea['kind'] === 'stock') {
            if ($linea['quantity'] === '') {
                throw new RuntimeException(sprintf(
                    'La linea %d: el saldo de stock necesita su CANTIDAD: la cifra del stock son dos numeros '
                    .'(la cantidad del contador y el valor certificado).',
                    $linea['numero'],
                ));
            }

            if (preg_match('/^\d+(\.\d+)?$/', $linea['quantity']) !== 1) {
                throw new RuntimeException(sprintf(
                    "La linea %d: la cantidad '%s' no es un decimal valido.",
                    $linea['numero'],
                    $linea['quantity'],
                ));
            }
        } elseif ($linea['quantity'] !== '') {
            throw new RuntimeException(sprintf(
                "La linea %d: la familia '%s' no lleva cantidad: su importe es dinero.",
                $linea['numero'],
                $linea['kind'],
            ));
        }

        if (preg_match('/^-?\d+(\.\d+)?$/', $linea['amount']) !== 1) {
            throw new RuntimeException(sprintf(
                "La linea %d: el importe '%s' no es un decimal valido.",
                $linea['numero'],
                $linea['amount'],
            ));
        }

        if ($this->fecha($linea['as_of']) === null) {
            throw new RuntimeException(sprintf(
                "La linea %d: la fecha '%s' no es una fecha valida (AAAA-MM-DD).",
                $linea['numero'],
                $linea['as_of'],
            ));
        }
    }

    /**
     * El MOTIVO por el que una entidad no se resuelve, en castellano.
     *
     * @param  array{numero: int, kind: string, entity_code: string, quantity: string, amount: string, as_of: string}  $linea
     */
    private function motivo(string $razon, array $linea): string
    {
        return match ($razon) {
            OpeningBalanceEntityResolver::UNKNOWN_KIND => sprintf(
                "La linea %d: la familia '%s' no es una de las cuatro.",
                $linea['numero'],
                $linea['kind'],
            ),
            OpeningBalanceEntityResolver::NOT_FOUND => sprintf(
                "La linea %d: la entidad '%s' no existe en el catalogo.",
                $linea['numero'],
                $linea['entity_code'],
            ),
            OpeningBalanceEntityResolver::AMBIGUOUS => sprintf(
                "La linea %d: hay mas de una entidad con el codigo '%s'.",
                $linea['numero'],
                $linea['entity_code'],
            ),
            OpeningBalanceEntityResolver::NOT_IN_STORE => sprintf(
                "La linea %d: la entidad '%s' no tiene ficha en la tienda.",
                $linea['numero'],
                $linea['entity_code'],
            ),
            default => sprintf('La linea %d: no se puede resolver la entidad.', $linea['numero']),
        };
    }

    /**
     * La linea de un saldo, tal y como se imprime.
     *
     * El STOCK lleva sus DOS cifras: la cantidad (del contador) y el valor
     * (que certifica el cliente). Las otras familias llevan un importe.
     *
     * @param  array{numero: int, kind: string, entity_code: string, quantity: string, amount: string, as_of: string}  $linea
     * @param  array{id: int|null, name: string|null, reason: string|null}  $entidad
     */
    private function lineaDelSaldo(array $linea, array $entidad): string
    {
        $familias = OpeningBalanceRequirements::familias();

        $cifras = $linea['kind'] === 'stock'
            ? sprintf('Cantidad: %s | Valor: %s', $this->importe($linea['quantity']), $this->importe($linea['amount']))
            : sprintf('Importe: %s', $this->importe($linea['amount']));

        return sprintf(
            '[%s] %s: %s | %s | Fecha del saldo: %s',
            $linea['kind'],
            $familias[$linea['kind']]['entidad'],
            $entidad['name'] ?? $linea['entity_code'],
            $cifras,
            $linea['as_of'],
        );
    }

    /**
     * El importe, con la escala de la columna.
     */
    private function importe(string $valor): string
    {
        return (string) BigDecimal::of($valor)->toScale(4, RoundingMode::HALF_UP);
    }

    /**
     * La fecha del saldo, o `null` si no es una fecha.
     */
    private function fecha(string $valor): ?string
    {
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
        $errores = DateTimeImmutable::getLastErrors();

        if ($fecha === false) {
            return null;
        }

        if (is_array($errores) && ($errores['warning_count'] > 0 || $errores['error_count'] > 0)) {
            return null;
        }

        return $fecha->format('Y-m-d');
    }

    /**
     * La columna que identifica la entidad de una familia.
     */
    private function columnaDe(string $kind): string
    {
        return OpeningBalanceRequirements::columnaDe($kind);
    }

    /**
     * ¿Hay ya un saldo cargado para esta tienda, esta familia y esta entidad?
     */
    private function yaEstaCargado(int $storeId, string $kind, int $entityId): bool
    {
        return $this->connection->table('opening_balances')
            ->where('store_id', $storeId)
            ->where('kind', $kind)
            ->where($this->columnaDe($kind), $entityId)
            ->exists();
    }
}
