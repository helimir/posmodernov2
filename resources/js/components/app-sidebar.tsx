import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useTranslator } from '@/lib/i18n';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/react';
import { ArrowLeftRight, Banknote, BookOpen, Calculator, CalendarClock, ChartColumn, Cpu, FileText, FileWarning, Folder, Gift, Hash, Landmark, LayoutGrid, Layers, ListChecks, MessageSquare, NotebookTabs, Package, PackageSearch, Percent, Plug, Printer, Radio, Receipt, ReceiptText, Scale, ScanLine, ScrollText, ShieldCheck, Store, Ticket, TrendingUp, TriangleAlert, Truck, Users, Wallet } from 'lucide-react';
import { usePermissions } from '@/lib/permissions';
import AppLogo from './app-logo';

/**
 * EL MENU LATERAL: las secciones del panel.
 *
 * REGLA que fija este fichero: *cada entrada nombra su RUTA y pide el MISMO
 * permiso que la protege*.
 *
 *  - LA RUTA POR SU NOMBRE (Ziggy), nunca una URL escrita a mano: la URL
 *    escrita a mano es una segunda verdad, y una ruta renombrada deja el menu
 *    apuntando a un 404 que nadie ve (el menu solo se probaba a ojo).
 *  - EL PERMISO DE LA PANTALLA: la entrada se pinta SOLO para quien puede
 *    abrirla, y con el MISMO slug que la protege en el servidor. Una entrada
 *    con otro permiso es un enlace que devuelve un 403 a quien lo ve.
 *
 * Y EL TITULO sale del CATALOGO (`t('common....')`): el menu es un componente
 * de TODAS las pantallas, y su copy vive en el area `common` (la que todas
 * declaran). Una clave de otra area no llegaria a las pantallas que no la
 * declaran, y la persona veria `quotations.index.title` en vez del texto.
 *
 * Y LA CAJA (el mostrador) NO ESTA: es un TERMINAL, con su propio layout
 * (`pos-layout.tsx`), sin navegacion lateral. Se abre por URL, como un
 * terminal se abre.
 *
 * Y LAS TARJETAS DE REGALO SUELTAS TAMPOCO: no hay backoffice de ellas (la
 * deuda de la F3-34: viven en el dialogo de la caja), y una entrada que
 * abriera el recurso que las lista no llevaria a ninguna parte: quien
 * pincha veria un volcado crudo, no una pantalla.
 */
export function AppSidebar() {
    const t = useTranslator();
    const mainNavItems: NavItem[] = [
        {
            title: t('common.dashboard'),
            url: route('dashboard'),
            icon: LayoutGrid,
            permission: 'dashboard.read',
        },
        {
            title: t('common.sales'),
            url: route('ventas.index'),
            icon: Receipt,
            permission: 'sales.read',
        },
        {
            title: t('common.void_requests'),
            url: route('ventas.solicitudes-anulacion'),
            icon: FileWarning,
            permission: 'sales.void',
        },
        {
            title: t('common.quotations'),
            url: route('cotizaciones.index'),
            icon: FileText,
            permission: 'quotation.read',
        },
        {
            title: t('common.catalog'),
            url: route('catalogo.index'),
            icon: Package,
            permission: 'catalog.read',
        },
        {
            // EL CATALOGO MAESTRO: los cuatro selectores que el negocio
            // administra (categorias, marcas, unidades y cajas). Es OTRA
            // puerta que el catalogo de productos, con su propio permiso.
            title: t('common.catalog_masters'),
            url: route('catalogos.index'),
            icon: Folder,
            permission: 'taxonomy.read',
        },
        {
            // LA NUMERACION: las tres listas que el negocio administra (las
            // alicuotas, las formas de pago y las monedas). Es OTRA puerta,
            // con su propio permiso: ver la numeracion no es ver el catalogo.
            title: t('common.numeration'),
            url: route('numeracion.index'),
            icon: Percent,
            permission: 'numeration.read',
        },
        {
            title: t('common.customers'),
            url: route('clientes.index'),
            icon: Users,
            permission: 'customer.read',
        },
        {
            title: t('common.installments'),
            url: route('cuotas.index'),
            icon: CalendarClock,
            permission: 'installment.read',
        },
        {
            title: t('common.returns'),
            url: route('ventas.devoluciones.index'),
            icon: ArrowLeftRight,
            permission: 'sale_return.read',
        },
        {
            title: t('common.purchases'),
            url: route('compras.index'),
            icon: NotebookTabs,
            permission: 'purchase.read',
        },
        {
            title: t('common.suppliers'),
            url: route('proveedores.index'),
            icon: Truck,
            permission: 'supplier.read',
        },
        {
            title: t('common.transfers'),
            url: route('transferencias.index'),
            icon: ArrowLeftRight,
            permission: 'transfer.read',
        },
        {
            title: t('common.gift_cards'),
            url: route('tarjetas.index'),
            icon: Gift,
            permission: 'gift_card.read',
        },
        {
            title: t('common.gift_card_campaigns'),
            url: route('campanas.index'),
            icon: Layers,
            permission: 'gift_card.campaign.declare',
        },
        {
            title: t('common.cash_day'),
            url: route('caja.dia'),
            icon: ScanLine,
            permission: 'cash_day.read',
        },
        {
            title: t('common.expenses'),
            url: route('contabilidad.gastos.index'),
            icon: Wallet,
            permission: 'expense.read',
        },
        {
            title: t('common.incomes'),
            url: route('contabilidad.ingresos.index'),
            icon: Banknote,
            permission: 'income.read',
        },
        {
            title: t('common.bank_movements'),
            url: route('contabilidad.banca.index'),
            icon: ArrowLeftRight,
            permission: 'banking.read',
        },
        {
            title: t('common.low_stock'),
            url: route('reportes.stock'),
            icon: TriangleAlert,
            permission: 'report.read',
        },
        {
            title: t('common.sales_by_period'),
            url: route('reportes.ventas'),
            icon: ChartColumn,
            permission: 'report.read',
        },
        {
            title: t('common.sales_by_product'),
            url: route('reportes.ventas.productos'),
            icon: Layers,
            permission: 'report.read',
        },
        {
            title: t('common.sales_by_cashier'),
            url: route('reportes.ventas.cajeros'),
            icon: ReceiptText,
            permission: 'report.read',
        },
        {
            title: t('common.vat_by_rate'),
            url: route('reportes.iva'),
            icon: FileText,
            permission: 'report.read',
        },
        {
            title: t('common.profit_and_loss'),
            url: route('reportes.resultados'),
            icon: TrendingUp,
            permission: 'report.read',
        },
        {
            title: t('common.cash_book'),
            url: route('reportes.libro-caja'),
            icon: Wallet,
            permission: 'report.read',
        },
        {
            title: t('common.customer_aging'),
            url: route('reportes.clientes'),
            icon: NotebookTabs,
            permission: 'report.read',
        },
        {
            title: t('common.valued_inventory'),
            url: route('reportes.inventario'),
            icon: PackageSearch,
            permission: 'report.read',
        },
        {
            title: t('common.stock_in_transit'),
            url: route('reportes.transito'),
            icon: PackageSearch,
            permission: 'report.read',
        },
        {
            title: t('common.cash_count'),
            url: route('reportes.arqueo'),
            icon: Calculator,
            permission: 'report.read',
        },
        {
            title: t('common.z_by_period'),
            url: route('reportes.z'),
            icon: Scale,
            permission: 'report.read',
        },
        {
            title: t('common.users'),
            url: route('usuarios.index'),
            icon: Users,
            permission: 'user.read',
        },
        {
            title: t('common.stores'),
            url: route('tiendas.index'),
            icon: Store,
            permission: 'store.read',
        },
        {
            title: t('common.roles'),
            url: route('roles.index'),
            icon: ShieldCheck,
            permission: 'role.read',
        },
        {
            title: t('common.print_destinations'),
            url: route('impresion.destinos.index'),
            icon: Plug,
            permission: 'printing.read',
        },
        {
            title: t('common.printers'),
            url: route('impresion.impresoras.index'),
            icon: Printer,
            permission: 'printing.read',
        },
        {
            title: t('common.print_queue'),
            url: route('impresion.trabajos.index'),
            icon: ListChecks,
            permission: 'printing.read',
        },
        {
            title: t('common.my_tickets'),
            url: route('impresion.mis-trabajos.index'),
            icon: Ticket,
            permission: 'printing.own',
        },
        {
            title: t('common.print_agents'),
            url: route('impresion.agentes.index'),
            icon: Cpu,
            permission: 'printing.read',
        },
        {
            title: t('common.fiscal_series'),
            url: route('fiscal.series.index'),
            icon: Hash,
            permission: 'fiscal.read',
        },
        {
            title: t('common.fiscal_profiles'),
            url: route('fiscal.profiles.index'),
            icon: Landmark,
            permission: 'fiscal.read',
        },
        {
            title: t('common.fiscal_providers'),
            url: route('fiscal.providers.index'),
            icon: Radio,
            permission: 'fiscal.read',
        },
        {
            title: t('common.paper_contingency'),
            url: route('fiscal.contingencia.index'),
            icon: ScrollText,
            permission: 'contingency.read',
        },
        {
            title: t('common.sms_transports'),
            url: route('sms.transportes'),
            icon: MessageSquare,
            permission: 'sms.read',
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
                            <Link href={route('dashboard')} prefetch>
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
