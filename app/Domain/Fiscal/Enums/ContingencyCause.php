<?php

namespace App\Domain\Fiscal\Enums;

/**
 * Causales tasadas de la contingencia en papel.
 *
 * Son GENERICAS: describen por que se cae el sistema, no de que pais es. El
 * valor vive en el enum, no en una condicion del codigo, y el conjunto es
 * cerrado: una causa que no esta aqui no es una causa.
 *
 * REGLA que fija este enum: *la contingencia se abre POR UNA CAUSA, y la causa
 * es una de estas ocho*. Son las ocho causales tasadas de la providencia
 * (art. 6), y el conjunto es CERRADO: ni la base de datos ni la pantalla
 * admiten una causa que no este aqui (la tabla tiene el `CHECK` y la pantalla
 * usa el enum).
 *
 * Y POR QUE LA CAUSA NO SE ADIVINA: el sistema NO puede probar un corte de
 * luz ni un cable partido, asi que la declara QUIEN ESTA EN EL MOSTRADOR. Lo
 * que el sistema SI puede es dejar escrito lo que vio (las ventas que el
 * canal electronico no pudo emitir), para que el auditor compare lo
 * declarado con lo comprobable.
 */
enum ContingencyCause: string
{
    /** Falla prolongada de la energia electrica. */
    case PowerFailure = 'power_failure';

    /** Interrupcion severa de la conectividad. */
    case ConnectivityFailure = 'connectivity_failure';

    /** Inoperancia o averia tecnica comprobada del medio de emision. */
    case EquipmentFailure = 'equipment_failure';

    /** Mantenimiento critico no programado del sistema digital. */
    case Maintenance = 'maintenance';

    /** Imposibilidad de emitir notas de debito o credito. */
    case CannotIssueNotes = 'cannot_issue_notes';

    /** Operaciones por cuenta de terceros. */
    case ThirdPartyOperations = 'third_party_operations';

    /** Operaciones de exportacion. */
    case ExportOperations = 'export_operations';

    /** Emision de mas de una copia por exigencia legal o de un organo publico. */
    case MultipleCopiesRequired = 'multiple_copies_required';

    /**
     * La ETIQUETA de la causa: el texto que ve la persona.
     *
     * Es de INTERFAZ, y por eso esta en ingles.
     */
    public function label(): string
    {
        return match ($this) {
            self::PowerFailure => 'Prolonged power failure',
            self::ConnectivityFailure => 'Severe connectivity failure',
            self::EquipmentFailure => 'Technical failure of the issuing channel',
            self::Maintenance => 'Unplanned critical maintenance',
            self::CannotIssueNotes => 'Credit and debit notes cannot be issued',
            self::ThirdPartyOperations => 'Operations on behalf of third parties',
            self::ExportOperations => 'Export operations',
            self::MultipleCopiesRequired => 'More than one copy is required',
        };
    }
}
