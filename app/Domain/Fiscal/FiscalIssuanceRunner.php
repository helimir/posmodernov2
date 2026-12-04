<?php

namespace App\Domain\Fiscal;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\ValueObjects\FiscalIssuanceOutcome;
use App\Support\Domain\DomainErrorResolver;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Connection;
use Throwable;

/**
 * La EMISION fiscal de una venta (T2) y su reintento.
 *
 * REGLA que fija esta clase: *un fallo fiscal NO puede hacer perder una
 * venta*. La venta ya esta confirmada por T1: si la emision falla, la venta
 * EXISTE, queda en `fiscal_failed` (para que el reintento la encuentre) y
 * quien cobro recibe el AVISO. Un cobro que devolviera un error haria creer
 * al cajero que no se vendio, y cobraria otra vez: eso es PEOR que un
 * comprobante pendiente.
 *
 * Y EL SECUENCING NO SE ROMPE: la llamada al proveedor ocurre FUERA de la
 * transaccion de T1 (design D4, decision C5). Aqui no se abre ninguna
 * transaccion: el `FiscalIssuanceCoordinator` lee FUERA, llama al proveedor
 * FUERA y escribe en su propia unidad atomica.
 *
 * EL CANAL SE RESUELVE, NO SE FIJA: el proveedor lo deduce el resolutor de
 * las filas del perfil (entorno, proveedor y tipo), y el ambito dice de que
 * venta es. El binding del contenedor NO fija una implementacion: la deduce.
 *
 * Y EL MOTIVO ES UN CODIGO: el corredor y las clases fiscales lanzan la
 * excepcion base del dominio, con un codigo estable y sus parametros. Este
 * corredor los AUDITA (el codigo y sus parametros, que es un registro de
 * maquina) y los RESUELVE contra el catalogo (la frase que ve el cajero, en
 * su idioma). El `catch` TIPADO va ANTES del generico: con el orden
 * equivocado, la excepcion tipada cae en el generico, el codigo se pierde y
 * el cajero vuelve a leer la frase en castellano.
 */
final class FiscalIssuanceRunner
{
    /**
     * La accion de auditoria que deja el motivo de un fallo de emision.
     */
    private const ACCION_FALLO = 'fiscal_issuance_failed';

    /**
     * El tipo de la entidad a la que se atribuye el fallo.
     */
    private const ENTIDAD_VENTA = 'sale';

    public function __construct(
        private readonly Connection $connection,
        private readonly Container $container,
    ) {}

    /**
     * Emite el comprobante fiscal de la venta.
     *
     * @param  int  $saleId  La venta que se emite.
     * @param  int|null  $actorId  Quien emite; queda en la auditoria.
     */
    public function issue(int $saleId, ?int $actorId = null): FiscalIssuanceOutcome
    {
        $ambito = $this->container->make(FiscalProviderScope::class);

        try {
            // 1. El AMBITO: el canal se resuelve para la serie del documento
            //    de ESTA venta, y la venta viaja con el porque su numero de
            //    control es el que el documento va a reutilizar.
            $ambito->dentroDe($this->serieDelDocumento($saleId), $saleId);

            // 2. La EMISION. El coordinador lee fuera de transaccion, llama
            //    al proveedor fuera de transaccion y escribe en su propia
            //    unidad atomica.
            $documentId = $this->container->make(FiscalIssuanceCoordinator::class)
                ->issue($saleId, $actorId);
        } catch (DomainException $fallo) {
            // 3. El fallo NO borra la venta: la deja en `fiscal_failed` para
            //    que el reintento la encuentre, y devuelve el motivo.
            $this->marcaFallida($saleId);

            // 3.b El MOTIVO se AUDITA. La emision que falla pasa en una
            //     peticion que se responde y se olvida: si el motivo no
            //     queda escrito, la pantalla no puede explicar por que el
            //     comprobante no salio, y un fallo que no se explica no se
            //     puede reintentar a ciegas.
            //
            //     Y LA AUDITORIA GUARDA EL CODIGO, NO LA FRASE: una auditoria
            //     es un registro de MAQUINA, y un texto en castellano dentro
            //     de un `jsonb` no se puede consultar.
            $this->auditaElFallo($saleId, $fallo->errorCode(), $fallo->parameters(), $actorId);

            return FiscalIssuanceOutcome::fallido($this->textoDelFallo($fallo), $this->documentoDe($saleId));
        } catch (Throwable $fallo) {
            // 3.c Un fallo que NO es del dominio: la misma marca, y el mismo
            //     codigo del fallo INESPERADO, para que el motivo que ve la
            //     persona sea siempre el TEXTO del catalogo.
            $this->marcaFallida($saleId);

            $inesperado = new DomainException(
                DomainErrorCode::FISCAL_FALLO_INESPERADO,
                ['detail' => $fallo->getMessage()],
            );

            $this->auditaElFallo($saleId, $inesperado->errorCode(), $inesperado->parameters(), $actorId);

            return FiscalIssuanceOutcome::fallido($this->textoDelFallo($inesperado), $this->documentoDe($saleId));
        } finally {
            $ambito->limpiar();
        }

        return FiscalIssuanceOutcome::emitido($documentId, $this->controlDe($documentId));
    }

    /**
     * La SERIE del DOCUMENTO de la venta: la de su reserva.
     *
     * Es la MISMA reserva que el coordinador encuentra: el reintento no
     * reserva un numero nuevo, jams.
     */
    private function serieDelDocumento(int $saleId): int
    {
        $reservation = $this->connection->table('fiscal_document_reservations')
            ->where('reference_type', 'sale')
            ->where('reference_id', $saleId)
            ->where('series_role', 'document')
            ->orderBy('id')
            ->first();

        if ($reservation === null) {
            throw new DomainException(DomainErrorCode::FISCAL_VENTA_SIN_RESERVA, ['sale' => $saleId]);
        }

        return (int) $reservation->series_id;
    }

    /**
     * La venta queda en `fiscal_failed`: el estado fiscal avisa de que falta
     * el comprobante, y el comando de reintento la encuentra.
     *
     * El estado fiscal MACA el estado de pago, porque `sales.status` es un
     * unico enum. Un reintento exitoso lo RECALCULA desde los pagos.
     */
    private function marcaFallida(int $saleId): void
    {
        try {
            $this->connection->table('sales')
                ->where('id', $saleId)
                ->update([
                    'status' => 'fiscal_failed',
                    'updated_at' => now(),
                ]);
        } catch (Throwable) {
            // Si la venta ni siquiera existe, no hay nada que marcar: el
            // fallo que importa es el del canal, y ya se ha devuelto.
        }
    }

    /**
     * La AUDITORIA del fallo: el codigo, sus parametros, quien fallo y sobre
     * que venta.
     *
     * `audit_logs` es la auditoria de NEGOCIO (M26): accion, entidad y
     * contexto. Es la sede natural del motivo de un fallo de emision, y es
     * consultable: la pantalla de la venta lo lee para explicar el fallo.
     *
     * Y EL CONTEXTO GUARDA EL CODIGO, NO LA FRASE: lo que se consulta es el
     * codigo (`domain.fiscal.*`) y sus parametros, y la frase se resuelve
     * contra el catalogo cuando hace falta. Un texto en castellano dentro de
     * un `jsonb` no se puede consultar.
     *
     * Y LA AUDITORIA NO TAPA EL FALLO: si no se puede escribir, el motivo se
     * pierde, pero la venta sigue existiendo y el error original sigue siendo
     * el que se devuelve.
     *
     * @param  array<string, string|int|float>  $parameters
     */
    private function auditaElFallo(int $saleId, string $code, array $parameters, ?int $actorId): void
    {
        try {
            $storeId = $this->connection->table('sales')->where('id', $saleId)->value('store_id');

            $this->connection->table('audit_logs')->insert([
                'user_id' => $actorId,
                'store_id' => $storeId === null ? null : (int) $storeId,
                'action' => self::ACCION_FALLO,
                'entity_type' => self::ENTIDAD_VENTA,
                'entity_id' => $saleId,
                'context' => json_encode([
                    'code' => $code,
                    'parameters' => $parameters,
                ], JSON_UNESCAPED_UNICODE),
                'ip_address' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (Throwable) {
            // La auditoria del fallo NO puede convertir un fallo de emision
            // en un fallo de auditoria: el motivo se pierde, la venta no.
        }
    }

    /**
     * El TEXTO del motivo: el del CATALOGO, en el idioma activo.
     *
     * Y LA RESOLUCION ESTA EN UN SOLO SITIO: el `DomainErrorResolver` de la
     * F3-21, el mismo que usa el borde. El dominio lanza el codigo y aqui se
     * convierte en la frase que ve la persona.
     */
    private function textoDelFallo(DomainException $fallo): string
    {
        return $this->container->make(DomainErrorResolver::class)->resolve($fallo);
    }

    /**
     * El DOCUMENTO fiscal de la venta, si lo tiene.
     */
    private function documentoDe(int $saleId): ?int
    {
        $documentId = $this->connection->table('sales')
            ->where('id', $saleId)
            ->value('fiscal_document_id');

        return $documentId === null ? null : (int) $documentId;
    }

    /**
     * El NUMERO DE CONTROL del documento emitido.
     */
    private function controlDe(int $documentId): ?string
    {
        $control = $this->connection->table('fiscal_document_control_assignments')
            ->where('fiscal_document_id', $documentId)
            ->value('control_number');

        return $control === null ? null : (string) $control;
    }
}
