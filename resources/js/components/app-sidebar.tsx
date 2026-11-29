import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/react';
import { ArrowLeftRight, Banknote, BookOpen, Calculator, CalendarClock, ChartColumn, Cpu, FileText, FileWarning, Folder, Hash, Landmark, LayoutGrid, Layers, ListChecks, NotebookTabs, Package, PackageSearch, Plug, Printer, Radio, Receipt, ReceiptText, Scale, ScanLine, ScrollText, ShieldCheck, Ticket, TrendingUp, TriangleAlert, Truck, Users, Wallet } from 'lucide-react';
import { usePermissions } from '@/lib/permissions';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        url: '/dashboard',
        icon: LayoutGrid,
        permission: 'dashboard.read',
    },
    {
        title: 'Sales',
        url: '/ventas',
        icon: Receipt,
        permission: 'sales.read',
    },
    {
        title: 'Void requests',
        url: '/ventas/solicitudes-anulacion',
        icon: FileWarning,
        permission: 'sales.void',
    },
    {
        title: 'Catalog',
        url: '/catalogo',
        icon: Package,
        permission: 'catalog.read',
    },
    {
        title: 'Customers',
        url: '/clientes',
        icon: Users,
        permission: 'customer.read',
    },
    {
        title: 'Installments',
        url: '/cuotas',
        icon: CalendarClock,
        permission: 'installment.read',
    },
    {
        title: 'Returns',
        url: '/ventas/devoluciones',
        icon: ArrowLeftRight,
        permission: 'sale_return.read',
    },
    {
        title: 'Purchases',
        url: '/compras',
        icon: NotebookTabs,
        permission: 'purchase.read',
    },
    {
        title: 'Suppliers',
        url: '/proveedores',
        icon: Truck,
        permission: 'supplier.read',
    },
    {
        title: 'Cash day',
        url: '/caja/dia',
        icon: ScanLine,
        permission: 'cash_day.read',
    },
    {
        title: 'Expenses',
        url: '/contabilidad/gastos',
        icon: Wallet,
        permission: 'expense.read',
    },
    {
        title: 'Incomes',
        url: '/contabilidad/ingresos',
        icon: Banknote,
        permission: 'income.read',
    },
    {
        title: 'Bank movements',
        url: '/contabilidad/banca',
        icon: ArrowLeftRight,
        permission: 'banking.read',
    },
    {
        title: 'Low stock',
        url: '/reportes/stock',
        icon: TriangleAlert,
        permission: 'report.read',
    },
    {
        title: 'Sales by period',
        url: '/reportes/ventas',
        icon: ChartColumn,
        permission: 'report.read',
    },
    {
        title: 'Sales by product',
        url: '/reportes/ventas/productos',
        icon: Layers,
        permission: 'report.read',
    },
    {
        title: 'Sales by cashier',
        url: '/reportes/ventas/cajeros',
        icon: ReceiptText,
        permission: 'report.read',
    },
    {
        title: 'VAT by rate',
        url: '/reportes/iva',
        icon: FileText,
        permission: 'report.read',
    },
    {
        title: 'Profit and loss',
        url: '/reportes/resultados',
        icon: TrendingUp,
        permission: 'report.read',
    },
    {
        title: 'Cash book',
        url: '/reportes/libro-caja',
        icon: Wallet,
        permission: 'report.read',
    },
    {
        title: 'Customer aging',
        url: '/reportes/clientes',
        icon: NotebookTabs,
        permission: 'report.read',
    },
    {
        title: 'Valued inventory',
        url: '/reportes/inventario',
        icon: PackageSearch,
        permission: 'report.read',
    },
    {
        title: 'Cash count',
        url: '/reportes/arqueo',
        icon: Calculator,
        permission: 'report.read',
    },
    {
        title: 'Z by period',
        url: '/reportes/z',
        icon: Scale,
        permission: 'report.read',
    },
    {
        title: 'Users',
        url: '/usuarios',
        icon: Users,
        permission: 'user.read',
    },
    {
        title: 'Roles',
        url: '/roles',
        icon: ShieldCheck,
        permission: 'role.read',
    },
    {
        title: 'Print destinations',
        url: '/impresion/destinos',
        icon: Plug,
        permission: 'printing.read',
    },
    {
        title: 'Printers',
        url: '/impresion/impresoras',
        icon: Printer,
        permission: 'printing.read',
    },
    {
        title: 'Print queue',
        url: '/impresion/trabajos',
        icon: ListChecks,
        permission: 'printing.read',
    },
    {
        title: 'My tickets',
        url: '/impresion/mis-trabajos',
        icon: Ticket,
        permission: 'printing.own',
    },
    {
        title: 'Print agents',
        url: '/impresion/agentes',
        icon: Cpu,
        permission: 'printing.read',
    },
    {
        title: 'Fiscal series',
        url: '/fiscal/series',
        icon: Hash,
        permission: 'fiscal.read',
    },
    {
        title: 'Fiscal profiles',
        url: '/fiscal/perfiles',
        icon: Landmark,
        permission: 'fiscal.read',
    },
    {
        title: 'Fiscal providers',
        url: '/fiscal/proveedores',
        icon: Radio,
        permission: 'fiscal.read',
    },
    {
        title: 'Paper contingency',
        url: '/fiscal/contingencia',
        icon: ScrollText,
        permission: 'contingency.read',
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        url: 'https://github.com/laravel/react-starter-kit',
        icon: Folder,
    },
    {
        title: 'Documentation',
        url: 'https://laravel.com/docs/starter-kits',
        icon: BookOpen,
    },
];

export function AppSidebar() {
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
