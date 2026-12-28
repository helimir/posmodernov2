<?php

namespace App\Console\Commands;

use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Quotation\QuotationDelivery;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/**
 * El comando que REPRODUCE el correo de la cotizacion.
 *
 * REGLA que fija este comando: *el correo se dispara cuando la persona lo
 * pide, y el hueco del proceso muerto se cierra con UN SOLO reproductor*.
 *
 * Y POR QUE UN SOLO: dos reproductores del mismo trabajo son el mismo trabajo
 * hecho dos veces (F3-09). Este comando es el del correo de la cotizacion, y
 * su criterio es UNO: los acuses del correo de la cotizacion que NO han
 * salido.
 *
 * Y LOS TRES CASOS QUE SON TRABAJO PENDIENTE:
 *
 *  - el acuse esta FALLIDO: el transporte no lo acepto;
 *  - el acuse esta EN ESPERA: el correo se decidio y el trabajo no llego a
 *    enviarse (la cola estaba parada);
 *  - el acuse esta EN CURSO con el LEASE CADUCADO: el proceso murio en pleno
 *    envio, y el lease es lo que evita que ese acuse sea un callejon sin
 *    salida.
 *
 * Y LO QUE NO ES TRABAJO PENDIENTE: un acuse `sent` (el correo ya salio, y la
 * segunda pasada NO vuelve a enviar) ni un acuse `dead` (se agotaron los
 * intentos: no se reintenta solo, y no se pierde en silencio).
 *
 * Y EL TIPO DE MENSAJE NO FILTRA: el acuse del primer envio y el de sus
 * reenvios son mensajes del mismo documento por el mismo canal, y el que quedo
 * SIN ENVIAR es el que hay que repetir.
 *
 * Y SU FRASES SON DIAGNOSTICOS DE OPERADOR: la entrega ocurre EN SEGUNDO
 * PLANO, y su fallo NO lo ve ninguna persona: lo ve el operador en la
 * consola. Por eso su texto no es copy de pantalla.
 */
class DeliverQuotationsCommand extends Command
{
    /**
     * La firma del comando.
     */
    protected $signature = 'ops:deliver-quotations';

    /**
     * La descripcion del comando.
     */
    protected $description = 'Reproduce el correo de las cotizaciones cuyo acuse no esta acusado: los que quedaron sin enviar y los que fallaron.';

    /**
     * Reproduce el correo pendiente y dice que paso con cada cotizacion.
     */
    public function handle(QuotationDelivery $delivery, Connection $connection): int
    {
        $cotizaciones = $this->pendientes($connection);

        $fallos = 0;

        foreach ($cotizaciones as $fila) {
            $id = $fila['quotation_id'];

            $acuse = $delivery->reproducir($id);

            if ($acuse === null) {
                // EL CORREO NO SE ENCOLO. Y NO SIEMPRE ES UN FALLO: un acuse
                // que agoto sus intentos queda MUERTO (no se reintenta) y un
                // acuse que otro trabajo tiene (el lease en vigor) no se
                // toca. Solo es un FALLO cuando el acuse sigue SIN RESOLVER:
                // eso es la cola caida.
                $estado = (string) ($this->acuse($connection, $fila['delivery_id'])?->status);

                if ($estado === DocumentDelivery::ESTADO_MUERTO) {
                    $this->line(sprintf(
                        'Cotizacion #%d: se agotaron los intentos y el correo no se reintenta.',
                        $id
                    ));

                    continue;
                }

                if ($estado === DocumentDelivery::ESTADO_SENDING) {
                    $this->line(sprintf('Cotizacion #%d: el correo ya esta en curso.', $id));

                    continue;
                }

                $fallos++;

                $this->warn(sprintf('Cotizacion #%d: el correo no se pudo encolar.', $id));

                continue;
            }

            // DICE LO QUE PASO: ENCOLADO, no entregado. El transporte todavia
            // no ha dicho nada, y un "entregado" aqui seria mentira.
            $this->info(sprintf('Cotizacion #%d: correo encolado.', $id));
        }

        // Y LOS ACUSES MUERTOS SE DICEN: se agotaron los intentos, no se
        // reintentan, y el correo no llego. Callarse seria perderlos en
        // silencio.
        $this->diceLosMuertos($connection);

        if ($cotizaciones === []) {
            $this->info('No hay correos de cotizacion pendientes.');

            return self::SUCCESS;
        }

        return $fallos === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Las cotizaciones cuyo correo NO ha salido, con el acuse que hay que
     * repetir.
     *
     * @return list<array{quotation_id: int, delivery_id: int}>
     */
    private function pendientes(Connection $connection): array
    {
        return $this->consultaPendientes($connection)
            ->orderBy('quotations.id')
            ->get(['quotations.id as quotation_id', 'document_deliveries.id as delivery_id'])
            ->map(static fn (object $fila): array => [
                'quotation_id' => (int) $fila->quotation_id,
                'delivery_id' => (int) $fila->delivery_id,
            ])
            ->all();
    }

    /**
     * LA CONSULTA de lo pendiente: UN solo criterio, para que el comando no
     * pueda divergir de si mismo.
     *
     * Y LOS TRES CASOS SON LOS MISMOS QUE EN LOS OTROS REPRODUCTORES: no hay
     * acuse pendiente, el acuse esta pendiente, el acuse fallo o el acuse esta
     * en curso con el lease caducado.
     */
    private function consultaPendientes(Connection $connection): Builder
    {
        return $connection->table('quotations')
            ->join('document_deliveries', function ($consulta): void {
                $consulta->on('document_deliveries.document_id', '=', 'quotations.id')
                    ->where('document_deliveries.document_type', '=', QuotationDelivery::TIPO_DOCUMENTO)
                    ->where('document_deliveries.channel', '=', DocumentDelivery::CANAL_CORREO);
            })
            ->where(function (Builder $consulta): void {
                $consulta->whereIn('document_deliveries.status', [
                    DocumentDelivery::ESTADO_PENDIENTE,
                    DocumentDelivery::ESTADO_FAILED,
                ])
                    ->orWhere(function (Builder $consulta): void {
                        // El acuse EN CURSO cuyo LEASE CADUCO: el proceso
                        // murio en pleno envio.
                        $consulta->where('document_deliveries.status', DocumentDelivery::ESTADO_SENDING)
                            ->whereNotNull('document_deliveries.lease_expires_at')
                            ->where('document_deliveries.lease_expires_at', '<', now());
                    });
            })
            ->distinct();
    }

    /**
     * EL ACUSE por su identificador: para mirar como quedo despues de la
     * pasada.
     */
    private function acuse(Connection $connection, int $deliveryId): ?object
    {
        return $connection->table('document_deliveries')->where('id', $deliveryId)->first();
    }

    /**
     * DICE los acuses MUERTOS: los que agotaron sus intentos.
     *
     * Y NO SE REINTENTAN: el tope de intentos es el tope, y pasarse de el
     * seria un bucle infinito contra un transporte caido. Pero NO SE PIERDEN
     * EN SILENCIO: el operador los ve, con su motivo.
     */
    private function diceLosMuertos(Connection $connection): void
    {
        $muertos = $connection->table('document_deliveries')
            ->where('document_type', QuotationDelivery::TIPO_DOCUMENTO)
            ->where('channel', DocumentDelivery::CANAL_CORREO)
            ->where('status', DocumentDelivery::ESTADO_MUERTO)
            ->orderBy('id')
            ->get(['document_id', 'address', 'attempts', 'failure_reason']);

        if ($muertos->isEmpty()) {
            return;
        }

        $this->warn('LOS CORREOS MUERTOS (se agotaron los intentos y NO se reintentan):');

        foreach ($muertos as $muerto) {
            $this->warn(sprintf(
                '  Cotizacion #%d a %s: %s',
                (int) $muerto->document_id,
                (string) $muerto->address,
                (string) $muerto->failure_reason
            ));
        }
    }
}
