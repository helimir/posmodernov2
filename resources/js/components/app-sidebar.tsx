import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useTranslator } from '@/lib/i18n';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/react';
import { ArrowLeftRight, Banknote, BookOpen, Calculator, CalendarClock, ChartColumn, Cpu, FileText, FileWarning, Folder, Hash, Landmark, LayoutGrid, Layers, ListChecks, NotebookTabs, Package, PackageSearch, Plug, Printer, Radio, Receipt, ReceiptText, Scale, ScanLine, ScrollText, ShieldCheck, Ticket, TrendingUp, TriangleAlert, Truck, Users, Wallet } from 'lucide-react';
import { usePermissions } from '@/lib/permissions';
import AppLogo from './app-logo';

export function AppSidebar() {
    const t = useTranslator();
    const mainNavItems: NavItem[] = [
        {
            title: t('common.dashboard'),
            url: '/dashboard',
            icon: LayoutGrid,
            permission: 'dashboard.read',
        },
        {
            title: t('common.sales'),
            url: '/ventas',
            icon: Receipt,
            permission: 'sales.read',
        },
        {
            title: t('common.void_requests'),
            url: '/ventas/solicitudes-anulacion',
            icon: FileWarning,
            permission: 'sales.void',
        },
        {
            title: t('common.catalog'),
            url: '/catalogo',
            icon: Package,
            permission: 'catalog.read',
        },
        {
            title: t('common.customers'),
            url: '/clientes',
            icon: Users,
            permission: 'customer.read',
        },
        {
            title: t('common.installments'),
            url: '/cuotas',
            icon: CalendarClock,
            permission: 'installment.read',
        },
        {
            title: t('common.returns'),
            url: '/ventas/devoluciones',
            icon: ArrowLeftRight,
            permission: 'sale_return.read',
        },
        {
            title: t('common.purchases'),
            url: '/compras',
            icon: NotebookTabs,
            permission: 'purchase.read',
        },
        {
            title: t('common.suppliers'),
            url: '/proveedores',
            icon: Truck,
            permission: 'supplier.read',
        },
        {
            title: t('common.cash_day'),
            url: '/caja/dia',
            icon: ScanLine,
            permission: 'cash_day.read',
        },
        {
            title: t('common.expenses'),
            url: '/contabilidad/gastos',
            icon: Wallet,
            permission: 'expense.read',
        },
        {
            title: t('common.incomes'),
            url: '/contabilidad/ingresos',
            icon: Banknote,
            permission: 'income.read',
        },
        {
            title: t('common.bank_movements'),
            url: '/contabilidad/banca',
            icon: ArrowLeftRight,
            permission: 'banking.read',
        },
        {
            title: t('common.low_stock'),
            url: '/reportes/stock',
            icon: TriangleAlert,
            permission: 'report.read',
        },
        {
            title: t('common.sales_by_period'),
            url: '/reportes/ventas',
            icon: ChartColumn,
            permission: 'report.read',
        },
        {
            title: t('common.sales_by_product'),
            url: '/reportes/ventas/productos',
            icon: Layers,
            permission: 'report.read',
        },
        {
            title: t('common.sales_by_cashier'),
            url: '/reportes/ventas/cajeros',
            icon: ReceiptText,
            permission: 'report.read',
        },
        {
            title: t('common.vat_by_rate'),
            url: '/reportes/iva',
            icon: FileText,
            permission: 'report.read',
        },
        {
            title: t('common.profit_and_loss'),
            url: '/reportes/resultados',
            icon: TrendingUp,
            permission: 'report.read',
        },
        {
            title: t('common.cash_book'),
            url: '/reportes/libro-caja',
            icon: Wallet,
            permission: 'report.read',
        },
        {
            title: t('common.customer_aging'),
            url: '/reportes/clientes',
            icon: NotebookTabs,
            permission: 'report.read',
        },
        {
            title: t('common.valued_inventory'),
            url: '/reportes/inventario',
            icon: PackageSearch,
            permission: 'report.read',
        },
        {
            title: t('common.cash_count'),
            url: '/reportes/arqueo',
            icon: Calculator,
            permission: 'report.read',
        },
        {
            title: t('common.z_by_period'),
            url: '/reportes/z',
            icon: Scale,
            permission: 'report.read',
        },
        {
            title: t('common.users'),
            url: '/usuarios',
            icon: Users,
            permission: 'user.read',
        },
        {
            title: t('common.roles'),
            url: '/roles',
            icon: ShieldCheck,
            permission: 'role.read',
        },
        {
            title: t('common.print_destinations'),
            url: '/impresion/destinos',
            icon: Plug,
            permission: 'printing.read',
        },
        {
            title: t('common.printers'),
            url: '/impresion/impresoras',
            icon: Printer,
            permission: 'printing.read',
        },
        {
            title: t('common.print_queue'),
            url: '/impresion/trabajos',
            icon: ListChecks,
            permission: 'printing.read',
        },
        {
            title: t('common.my_tickets'),
            url: '/impresion/mis-trabajos',
            icon: Ticket,
            permission: 'printing.own',
        },
        {
            title: t('common.print_agents'),
            url: '/impresion/agentes',
            icon: Cpu,
            permission: 'printing.read',
        },
        {
            title: t('common.fiscal_series'),
            url: '/fiscal/series',
            icon: Hash,
            permission: 'fiscal.read',
        },
        {
            title: t('common.fiscal_profiles'),
            url: '/fiscal/perfiles',
            icon: Landmark,
            permission: 'fiscal.read',
        },
        {
            title: t('common.fiscal_providers'),
            url: '/fiscal/proveedores',
            icon: Radio,
            permission: 'fiscal.read',
        },
        {
            title: t('common.paper_contingency'),
            url: '/fiscal/contingencia',
            icon: ScrollText,
            permission: 'contingency.read',
        },
    ];

    const footerNavItems: NavItem[] = [
        {
            title: t('common.repository'),
            url: 'https://github.com/laravel/react-starter-kit',
            icon: Folder,
        },
        {
            title: t('common.documentation'),
            url: 'https://laravel.com/docs/starter-kits',
            icon: BookOpen,
        },
    ];

    const { can } = usePermissions();

    // Las SECCIONES que el rol no puede abrir no se enseñan: el permiso es
    // el MISMO que protege la ruta, y la ruta de un apartado que no se puede
    // abrir solo da un error.
    const items = mainNavItems.filter((item) => item.permission === undefined || can(item.permission));

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
