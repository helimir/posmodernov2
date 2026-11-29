<?php

namespace App\Console\Commands;

use App\Domain\Fiscal\FiscalIssuanceRunner;
use App\Domain\Fiscal\ValueObjects\FiscalIssuanceOutcome;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/**
 * El comando que REPRODUCE el outbox de la emision fiscal.
 *
 * REGLA que fija este comando: *una venta con el comprobante pendiente se
 * puede reintentar, y hay UN SOLO reproductor*.
 *
 * Y POR QUE UN SOLO: dos reproductores del mismo trabajo son el mismo trabajo
 * hecho dos veces. Este comando ya reintentaba las ventas en `fiscal_failed`,
 * y ahora reproduce TAMBIEN el mensaje del OUTBOX (F3-09): el borrador del
 * comprobante que la venta deja escrito en su propia transaccion. Los dos
 * casos son el MISMO trabajo —emitir el comprobante pendiente de una venta—
 * y se distinguen por el motivo, no por el trabajo:
 *
 *  - `fiscal_failed`: la emision se INTENTO y fallo (el canal no responde,
 *    el rango de control se agota, el proveedor no esta configurado). La
 *    venta quedo con el aviso, y este comando la vuelve a emitir;
 *  - un BORRADOR con la venta cobrada y sin `fiscal_failed`: la emision NI
 *    SIQUIERA EMPEZO. El proceso murio entre el commit de la venta y la
 *    emision, y la venta se quedo sin comprobante y sin trabajo pendiente:
 *    el reintento era MANUAL, y un reintento manual no ocurre el dia que se
 *    cierra el mes.
 *
 * EL REINTENTO NO QUEMA NUMEROS: el coordinador reutiliza la reserva que la
 * venta ya tiene, asi que el correlativo de la serie no avanza y el numero
 * del documento es el MISMO que se reservo la primera vez.
 *
 * Y NO SE EMITE UNA VENTA QUE NO ESTA PENDIENTE: una venta ya emitida no se
 * reemite (una doble emision ante la autoridad no se puede deshacer), y una
 * venta ANULADA no se emite (su correccion es una NOTA, no una emision).
 *
 * Y EL INTERRUPTOR: con el interruptor apagado no se emite nada. El
 * reproductor es una emision mas, y el interruptor apagado es una emision que
 * NO ocurre, no una emision que falla.
 */
class EmitFiscalCommand extends Command
{
    /**
     * La firma del comando.
     *
     * La opcion es OPCIONAL: sin ella, el comando reproduce todo lo
     * pendiente; con ella, solo esa venta.
     */
    protected $signature = 'ops:emit-fiscal
                            {--sale= : El identificador de una venta concreta (sin el, todas las pendientes)}';

    /**
     * La descripcion del comando.
     */
    protected $description = 'Emite los comprobantes fiscales pendientes: los que fallaron y los que quedaron sin emitir.';

    /**
     * Reproduce el outbox y dice que paso con cada venta.
     */
    public function handle(FiscalIssuanceRunner $emision, Connection $connection): int
    {
        // EL INTERRUPTOR PRIMERO: con el interruptor apagado no se emite
        // nada, ni lo que quedo pendiente de antes. El interruptor apagado
        // es una emision que NO ocurre.
        if (! config('fiscal.emission_enabled')) {
            $this->info('El interruptor de emision fiscal esta apagado: no se emite nada.');

            return self::SUCCESS;
        }

        $ventaId = $this->option('sale');

        $ventas = $ventaId === null
            ? $this->pendientes($connection)
            : $this->unaVenta($connection, (int) $ventaId);

        if ($ventas === []) {
            $this->info('No hay ventas pendientes de emision fiscal.');

            return self::SUCCESS;
        }

        $fallos = 0;

        foreach ($ventas as $id) {
            $resultado = $emision->issue($id);

            if ($resultado->status === FiscalIssuanceOutcome::EMITIDO) {
                $this->info(sprintf(
                    'Venta #%d: emitida (documento %s, control %s).',
                    $id,
                    $resultado->documentId ?? '-',
                    $resultado->controlNumber ?? '-'
                ));

                continue;
            }

            $fallos++;

            $this->warn(sprintf(
                'Venta #%d: fallo en la emision fiscal — %s',
                $id,
                $resultado->message ?? 'motivo desconocido.'
            ));
        }

        return $fallos === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Las ventas PENDIENTES de comprobante fiscal.
     *
     * @return list<int>
     */
    private function pendientes(Connection $connection): array
    {
        return $this->consultaPendientes($connection)
            ->orderBy('sales.id')
            ->pluck('sales.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * UNA venta concreta, si esta pendiente.
     *
     * @return list<int>
     */
    private function unaVenta(Connection $connection, int $saleId): array
    {
        $estado = $connection->table('sales')->where('id', $saleId)->value('status');

        if ($estado === null) {
            $this->warn("La venta {$saleId} no existe.");

            return [];
        }

        if (! $this->consultaPendientes($connection)->where('sales.id', $saleId)->exists()) {
            $this->warn("La venta {$saleId} no esta pendiente de emision fiscal: no se reintenta.");

            return [];
        }

        return [$saleId];
    }

    /**
     * La CONSULTA de lo pendiente: UN solo criterio, para que los dos caminos
     * (en lote y de una venta) no puedan divergir.
     *
     * Y LAS DOS COSAS QUE SON PENDIENTES:
     *
     *  - la venta esta en `fiscal_failed`: la emision se intento y fallo;
     *  - su comprobante esta en BORRADOR y la venta NO esta anulada: la
     *    emision no llego a empezar (el proceso murio), y el borrador es el
     *    mensaje del outbox.
     *
     * Una venta ANULADA no se emite jamas: su numero se consume con la
     * anulacion y su correccion ante la autoridad es una NOTA (F3-03).
     */
    private function consultaPendientes(Connection $connection): Builder
    {
        return $connection->table('sales')
            ->leftJoin('fiscal_documents', 'fiscal_documents.id', '=', 'sales.fiscal_document_id')
            ->where(function (Builder $consulta): void {
                $consulta->where('sales.status', 'fiscal_failed')
                    ->orWhere(function (Builder $consulta): void {
                        $consulta->where('fiscal_documents.status', 'draft')
                            ->where('sales.status', '!=', 'cancelled');
                    });
            });
    }
}
