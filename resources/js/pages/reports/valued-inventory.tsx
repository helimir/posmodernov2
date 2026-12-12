import { type BreadcrumbItem } from '@/types';

import ReportShell, { type ReportSharedProps } from '@/components/reports/report-shell';
import ReportTable, { type ReportColumn } from '@/components/reports/report-table';
import { useTranslator } from '@/lib/i18n';
import { formatAmount, formatPlainAmount } from '@/lib/pos';

/**
 * A LAYER of stock: a lot and what is left of it, at its own cost.
 */
interface InventoryLayer {
    lot_id: number;
    received_at: string;
    available: string;
    unit_cost: string;
    value: string;
}

/**
 * A row of the VALUED INVENTORY report, as the backend hands it over.
 */
interface InventoryRow {
    product_id: number;
    code: string;
    name: string;
    store_id: number;
    store_name: string;
    quantity: string;
    value: string;
    layers: InventoryLayer[];
}

interface InventoryTotals {
    quantity: string;
    value: string;
    transit_value: string;
    value_with_transit: string;
}

/**
 * The stock ON ITS WAY: it is in no layer, so it is a line of its own.
 */
interface InventoryTransit {
    in_transit: boolean;
    value: string;
}

interface ValuedInventoryProps extends ReportSharedProps {
    rows: InventoryRow[];
    transit: InventoryTransit;
    totals: InventoryTotals;
}

/**
 * The VALUED INVENTORY report: what is in the warehouse and what it is worth.
 *
 * It is a PHOTOGRAPH: the lots are the current ones, and there is no history
 * of valuations to look at.
 *
 * And the stock ON ITS WAY is a line of its own: it is in no layer, so its
 * value is never added silently to the value of the lots. The total that
 * includes it SAYS that it includes it.
 */
export default function ValuedInventoryReport({ rows, transit, totals, ...shared }: ValuedInventoryProps) {
    const t = useTranslator();
    const columns: ReportColumn[] = [
        { key: 'code', label: t('common.code') },
        { key: 'name', label: t('common.name') },
        { key: 'store_name', label: t('common.store') },
        { key: 'quantity', label: t('common.quantity'), align: 'right' },
        { key: 'value', label: t('common.value'), align: 'right' },
        { key: 'layers', label: t('reports.valued_inventory.layers') },
    ];

    const breadcrumbs: BreadcrumbItem[] = [{ title: t('common.valued_inventory'), href: '/reportes/inventario' }];

    return (
        <ReportShell title={t('common.valued_inventory')} path="/reportes/inventario" exportKey="inventario" breadcrumbs={breadcrumbs} {...shared}>
            <div className="mb-4 flex flex-col gap-1" data-testid="inventory-transit">
                <p className="text-sm" data-testid="inventory-stock-value">
                    {t('reports.valued_inventory.stock_value')}: {formatAmount(totals.value, shared.currency)}
                </p>

                <p className="text-sm" data-testid="inventory-transit-value">
                    {t('reports.valued_inventory.transit_value')}: {formatAmount(transit.value, shared.currency)}
                </p>

                <p className="text-sm font-medium" data-testid="inventory-total-with-transit">
                    {t('reports.valued_inventory.total_with_transit')}: {formatAmount(totals.value_with_transit, shared.currency)}
                </p>
            </div>

            <ReportTable
                columns={columns}
                rows={rows.map((row) => ({
                    code: row.code,
                    name: row.name,
                    store_name: row.store_name,
                    quantity: formatPlainAmount(row.quantity, shared.currency),
                    value: formatAmount(row.value, shared.currency),
                    layers: row.layers
                        .map((layer) => `${layer.received_at}: ${formatPlainAmount(layer.available, shared.currency)} x ${formatAmount(layer.unit_cost, shared.currency)}`)
                        .join('; '),
                }))}
                footer={{
                    name: t('common.total'),
                    quantity: formatPlainAmount(totals.quantity, shared.currency),
                    value: formatAmount(totals.value, shared.currency),
                }}
                empty={t('reports.valued_inventory.empty')}
            />
        </ReportShell>
    );
}
