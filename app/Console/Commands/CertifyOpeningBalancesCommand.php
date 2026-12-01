<?php

namespace App\Console\Commands;

use App\Domain\Accounting\OpeningBalanceChecklist;
use App\Domain\Accounting\OpeningBalanceRequirements;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;

/**
 * La FIRMA de los saldos de apertura: el comando que certifica.
 *
 * REGLA que fija: *la firma se da con un comando, no a mano*. Con doce saldos
 * son doce bloques escritos a mano el dia del corte, y el dia del corte tiene
 * que ser MECANICO. La CERTIFICACION sigue siendo un acto humano (la firma es
 * de la direccion financiera del cliente, con su nombre y su fecha), pero el
 * ACTO de escribir esa firma es de la aplicacion.
 *
 * `--confirm` es OBLIGATORIO para escribir: sin el, el comando dice QUE va a
 * certificar y no escribe nada. Una firma no se da por accidente.
 *
 * Y SE CERTIFICAN SOLO LOS PENDIENTES: nunca un saldo `missing` (un saldo que
 * no esta cargado no se certifica: certificarlo seria certificar un cero, que
 * es justo las dos verdades que el corte evita), y nunca uno ya certificado
 * (la firma es de una persona, y otra persona no la pisa).
 *
 * EL CODIGO DE SALIDA ES EL VEREDICTO DE LA TIENDA: cero cuando a esa tienda
 * no le queda ningun pendiente (de ninguna familia).
 */
class CertifyOpeningBalancesCommand extends Command
{
    protected $signature = 'ops:certify-opening-balances
                            {--store= : La tienda (obligatorio)}
                            {--kind= : La familia a certificar (por defecto, las cuatro)}
                            {--by= : El id del usuario del v2 que firma (obligatorio)}
                            {--confirm : Escribe la certificacion. Sin esta opcion, el comando dice QUE va a certificar y no escribe nada}';

    protected $description = 'Certifica los saldos de apertura de una tienda, con la firma de una persona.';

    public function __construct(
        private readonly Connection $connection,
        private readonly OpeningBalanceChecklist $checklist,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $storeId = $this->tienda();

        if ($storeId === null) {
            return self::FAILURE;
        }

        $firma = $this->firma();

        if ($firma === null) {
            return self::FAILURE;
        }

        $kind = $this->familia();

        if ($kind === false) {
            return self::FAILURE;
        }

        $tienda = $this->checklist->store($storeId);

        if ($tienda === null) {
            $this->error("La tienda {$storeId} no existe.");

            return self::FAILURE;
        }

        // Los PENDIENTES de la familia pedida (o de las cuatro) son los que
        // este comando firma; los PENDIENTES de la tienda entera son el
        // veredicto.
        $aFirmar = [];
        $pendientesDeLaTienda = 0;
        $certificados = 0;
        $sinCargar = [];

        foreach ($tienda['families'] as $familia) {
            foreach ($familia['balances'] as $saldo) {
                if ($saldo['status'] === 'pending') {
                    $pendientesDeLaTienda++;

                    if ($kind === null || $familia['kind'] === $kind) {
                        $aFirmar[] = $this->lineaDelSaldo($familia, $saldo);
                    }
                } elseif ($saldo['status'] === 'certified') {
                    $certificados++;
                } else {
                    $sinCargar[] = sprintf(
                        '  [%s] %s: %s',
                        $familia['kind'],
                        $familia['entity_label'],
                        $saldo['entity_name'],
                    );
                }
            }
        }

        $this->line("Certificacion de los saldos de apertura de la tienda #{$storeId}: {$tienda['name']}");
        $this->line('');

        if ($aFirmar === []) {
            $this->line('No hay saldos PENDIENTES que certificar en '.($kind === null ? 'esta tienda' : "la familia {$kind}").'.');
        } else {
            $this->line('Saldos PENDIENTES que se van a certificar ('.count($aFirmar).'):');

            foreach ($aFirmar as $linea) {
                $this->line($linea);
            }
        }

        $this->line('');

        if ($sinCargar !== []) {
            $this->line('Saldos SIN CARGAR ('.count($sinCargar).'): los carga `ops:import-opening-balances`, y NO se pueden certificar:');

            foreach ($sinCargar as $linea) {
                $this->line($linea);
            }

            $this->line('');
        }

        if (! $this->option('confirm')) {
            $this->line('SIN --confirm no se ha escrito NADA. Vuelve con --confirm para firmarlos.');

            $this->estado($pendientesDeLaTienda, $certificados, count($sinCargar));

            return $this->listo($pendientesDeLaTienda, count($sinCargar)) ? self::SUCCESS : self::FAILURE;
        }

        if ($aFirmar !== []) {
            $this->connection->transaction(function () use ($firma, $storeId, $kind): void {
                $this->connection->table('opening_balances')
                    ->where('store_id', $storeId)
                    ->where(function ($consulta): void {
                        $consulta->whereNull('certified_at')->orWhereNull('certified_by');
                    })
                    ->when($kind !== null, fn ($consulta) => $consulta->where('kind', $kind))
                    ->update([
                        'certified_at' => now(),
                        'certified_by' => $firma,
                        'updated_at' => now(),
                    ]);
            });

            $this->line('Saldos CERTIFICADOS ('.count($aFirmar).'):');

            foreach ($aFirmar as $linea) {
                $this->line($linea.' | Certificado por: '.$this->nombreDe($firma).' el '.now()->format('Y-m-d H:i'));
            }

            $this->line('');
            $this->info('La firma queda en la base: `certified_at` y `certified_by`.');
        } else {
            $this->line('No habia nada que firmar: los saldos que habia ya estaban certificados.');
        }

        $this->estado(
            $pendientesDeLaTienda - count($aFirmar),
            $certificados + count($aFirmar),
            count($sinCargar),
        );

        return $this->listo($pendientesDeLaTienda - count($aFirmar), count($sinCargar))
            ? self::SUCCESS
            : self::FAILURE;
    }

    /**
     * ¿Esta la TIENDA lista para el corte?
     *
     * LISTA es lo mismo que dice la puerta del arranque: ni un saldo sin
     * firmar y ni un saldo sin cargar. El veredicto de este comando y el de
     * `ops:check-opening-balances` tienen que coincidir, porque los dos leen
     * la MISMA verdad: si dijeran cosas distintas, el dia del corte seria una
     * discusion.
     */
    private function listo(int $pendientes, int $sinCargar): bool
    {
        return $pendientes === 0 && $sinCargar === 0;
    }

    /**
     * La linea de un saldo: su familia, su entidad, sus cifras y su fecha.
     *
     * EL STOCK LLEVA SUS DOS CIFRAS: la cantidad y el valor. Las otras
     * familias llevan un importe.
     *
     * @param  array<string, mixed>  $familia
     * @param  array<string, mixed>  $saldo
     */
    private function lineaDelSaldo(array $familia, array $saldo): string
    {
        $cifras = ($saldo['quantity'] ?? null) === null
            ? sprintf('Importe: %s', $saldo['amount'] ?? '-')
            : sprintf('Cantidad: %s | Valor: %s', $saldo['quantity'], $saldo['amount'] ?? '-');

        return sprintf(
            '  [%s] %s: %s | %s | Fecha del saldo: %s',
            $familia['kind'],
            $familia['entity_label'],
            $saldo['entity_name'],
            $cifras,
            $saldo['as_of'] ?? '-',
        );
    }

    /**
     * La TIENDA del comando: sin ella no hay a quien certificar.
     */
    private function tienda(): ?int
    {
        $valor = $this->option('store');

        if ($valor === null || $valor === '' || ! is_numeric($valor)) {
            $this->error('El comando necesita la TIENDA (--store=<id>).');

            return null;
        }

        return (int) $valor;
    }

    /**
     * QUIEN FIRMA: sin el, no hay firma.
     */
    private function firma(): ?int
    {
        $valor = $this->option('by');

        if ($valor === null || $valor === '' || ! is_numeric($valor)) {
            $this->error('El comando necesita QUIEN FIRMA (--by=<user-id>): la firma es de una persona.');

            return null;
        }

        $id = (int) $valor;

        if (! User::query()->whereKey($id)->exists()) {
            $this->error("El usuario {$id} no existe: la firma necesita a una persona con usuario en el v2.");

            return null;
        }

        return $id;
    }

    /**
     * La FAMILIA a certificar, si se ha pedido una.
     *
     * @return string|null|false La familia, `null` para todas, o `false` si
     *                           la familia no existe.
     */
    private function familia(): string|null|false
    {
        $valor = $this->option('kind');

        if ($valor === null || $valor === '') {
            return null;
        }

        $familias = array_keys(OpeningBalanceRequirements::familias());

        if (! in_array($valor, $familias, true)) {
            $this->error("La familia '{$valor}' no es una de las cuatro: ".implode(', ', $familias).'.');

            return false;
        }

        return $valor;
    }

    /**
     * El nombre de quien firma.
     */
    private function nombreDe(int $userId): string
    {
        return (string) (User::query()->whereKey($userId)->value('name') ?? ('usuario '.$userId));
    }

    /**
     * El VEREDICTO de la tienda, en una linea.
     */
    private function estado(int $pendientes, int $certificados, int $sinCargar): void
    {
        $this->line(sprintf(
            'Tienda: pendientes %d | ya certificados %d | sin cargar %d',
            $pendientes,
            $certificados,
            $sinCargar,
        ));
    }
}
