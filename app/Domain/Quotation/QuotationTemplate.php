<?php

namespace App\Domain\Quotation;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Support\Pos\PosAmount;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;

/**
 * EL MODELO de la cotizacion: el documento que sale de la tienda.
 *
 * REGLA que fija esta clase: *el papel y el ticket son el MISMO documento*.
 * Es el mismo puente que `CashCloseTemplate` es para el Z y que
 * `ReceiptTemplate` es para el comprobante: un MODELO y dos renderizadores
 * (el HTML del papel y el ESC/POS de la impresora).
 *
 * Y EL CONTENIDO NO SE CALCULA AQUI: los totales y el desglose del impuesto
 * los da el MOTOR (`PosBudget`), y la plantilla los RECIBE. Una plantilla que
 * calculara su propio total seria una segunda verdad del precio cotizado.
 *
 * Y LA COTIZACION NO GUARDA TOTALES: no hay tabla de totales, y no la hay
 * porque el total es del motor, como el del presupuesto y el de la venta.
 *
 * @frases copy
 */
final readonly class QuotationTemplate
{
    /**
     * @param  list<array{code: string, name: string, quantity: string, unit_price: string, discount: string, base_amount: string, tax_amount: string, line_total: string}>  $lines
     */
    public function __construct(
        public int $id,
        public string $referenceNo,
        public int $number,
        public string $status,
        public bool $expired,
        public string $storeName,
        public string $currencyCode,
        public string $customerName,
        public ?string $customerTaxId,
        public string $businessDate,
        public string $issuedAt,
        public string $validUntil,
        public ?string $notes,
        public array $lines,
        public string $subtotal,
        public string $taxTotal,
        public string $discount,
        public string $roundingAdjustment,
        public string $grandTotal,
        public ?string $saleReferenceNo,
        public ?string $cancelReason,
    ) {}

    /**
     * EL MODELO a partir de la cotizacion y del desglose del motor.
     *
     * Y LA COTIZACION SE LEE DE LA BASE: el modelo del documento se construye
     * desde la FILA, como el del comprobante fiscal (`ReceiptTemplate`) y el
     * del Z (`CashCloseTemplate`). El papel no recalcula nada: dice lo que la
     * fila dice.
     *
     * @param  array<string, mixed>  $totals  El desglose del motor
     *                                        (`PosBudget::quoteDetallada()`).
     */
    public static function fromQuotation(
        Connection $connection,
        int $quotationId,
        array $totals,
        string $storeName,
        string $currencyCode,
        bool $expired,
    ): self {
        $quotation = $connection->table('quotations')
            ->leftJoin('customers', 'customers.id', '=', 'quotations.customer_id')
            ->where('quotations.id', $quotationId)
            ->first([
                'quotations.id as id',
                'quotations.reference_no as reference_no',
                'quotations.number as number',
                'quotations.status as status',
                'quotations.customer_id as customer_id',
                'customers.name as customer_name',
                'customers.tax_id as customer_tax_id',
                'quotations.business_date as business_date',
                'quotations.issued_at as issued_at',
                'quotations.valid_until as valid_until',
                'quotations.notes as notes',
                'quotations.sale_id as sale_id',
                'quotations.cancel_reason as cancel_reason',
            ]);

        if ($quotation === null) {
            throw new DomainException(DomainErrorCode::QUOTATION_INEXISTENTE, ['quotation' => $quotationId]);
        }

        return new self(
            id: (int) $quotation->id,
            referenceNo: (string) $quotation->reference_no,
            number: (int) $quotation->number,
            status: (string) $quotation->status,
            expired: $expired,
            storeName: $storeName,
            currencyCode: $currencyCode,
            customerName: isset($quotation->customer_name) && $quotation->customer_name !== null
                ? (string) $quotation->customer_name
                : '',
            customerTaxId: isset($quotation->customer_tax_id) && $quotation->customer_tax_id !== null
                ? (string) $quotation->customer_tax_id
                : null,
            businessDate: self::fecha($quotation->business_date),
            issuedAt: self::instante($quotation->issued_at),
            validUntil: self::fecha($quotation->valid_until),
            notes: isset($quotation->notes) && $quotation->notes !== null ? (string) $quotation->notes : null,
            lines: self::lineas($connection, $quotationId, $totals['lines'] ?? []),
            subtotal: (string) $totals['subtotal'],
            taxTotal: (string) $totals['tax_total'],
            discount: (string) $totals['discount'],
            roundingAdjustment: (string) $totals['rounding_adjustment'],
            grandTotal: (string) $totals['grand_total'],
            saleReferenceNo: self::referenciaDeLaVenta($connection, $quotation->sale_id ?? null),
            cancelReason: isset($quotation->cancel_reason) && $quotation->cancel_reason !== null
                ? (string) $quotation->cancel_reason
                : null,
        );
    }

    /**
     * Una FECHA, como texto: `Y-m-d`.
     */
    private static function fecha(mixed $valor): string
    {
        if ($valor === null) {
            return '';
        }

        return Carbon::parse((string) $valor)->format('Y-m-d');
    }

    /**
     * Un INSTANTE, como texto: `Y-m-d H:i:s`.
     */
    private static function instante(mixed $valor): string
    {
        if ($valor === null) {
            return '';
        }

        return Carbon::parse((string) $valor)->format('Y-m-d H:i:s');
    }

    /**
     * LAS LINEAS del documento: lo que se ofrecio, con su precio congelado y
     * el desglose del impuesto.
     *
     * Y EL DESGLOSE se empareja por POSICION: el motor devuelve las lineas
     * en el orden en que se le dieron, y las lineas de la cotizacion estan
     * en el orden en que se leyeron. El precio cotizado es el de la fila, y
     * el impuesto es el del motor: dos fuentes, una linea.
     *
     * @param  list<array<string, mixed>>  $desglose
     * @return list<array{code: string, name: string, quantity: string, unit_price: string, discount: string, base_amount: string, tax_amount: string, line_total: string}>
     */
    private static function lineas(Connection $connection, int $quotationId, array $desglose): array
    {
        $filas = $connection->table('quotation_items')
            ->join('products', 'products.id', '=', 'quotation_items.product_id')
            ->where('quotation_items.quotation_id', $quotationId)
            ->orderBy('quotation_items.id')
            ->get([
                'products.code as code',
                'products.name as name',
                'quotation_items.quantity as quantity',
                'quotation_items.unit_price as unit_price',
                'quotation_items.discount as discount',
            ]);

        $lineas = [];

        foreach ($filas->values() as $indice => $fila) {
            $impuesto = $desglose[$indice] ?? [];

            $lineas[] = [
                'code' => (string) $fila->code,
                'name' => (string) $fila->name,
                'quantity' => PosAmount::text($fila->quantity),
                'unit_price' => PosAmount::text($fila->unit_price),
                'discount' => PosAmount::text($fila->discount),
                'base_amount' => (string) ($impuesto['base_amount'] ?? '0.0000'),
                'tax_amount' => (string) ($impuesto['tax_amount'] ?? '0.0000'),
                'line_total' => (string) ($impuesto['line_total'] ?? '0.0000'),
            ];
        }

        return $lineas;
    }

    /**
     * La REFERENCIA de la venta que salio de la cotizacion, si la hay.
     */
    private static function referenciaDeLaVenta(Connection $connection, mixed $saleId): ?string
    {
        if ($saleId === null) {
            return null;
        }

        $referencia = $connection->table('sales')->where('id', (int) $saleId)->value('invoice_no');

        return $referencia === null ? null : (string) $referencia;
    }
}
