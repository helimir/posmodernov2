import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useTranslator } from '@/lib/i18n';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export function NavMain({ items = [] }: { items: NavItem[] }) {
    const page = usePage();
    const t = useTranslator();

    // La RUTA de la pagina, SIN la consulta: la seccion es la ruta, y una
    // lista con filtros (`/ventas?pagina=2`) sigue siendo la seccion de las
    // ventas.
    const ruta = page.url.split(/[?#]/)[0];

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>{t('common.platform')}</SidebarGroupLabel>
            <SidebarMenu>
                {items.map((item) => (
                    <SidebarMenuItem key={item.title}>
                        {/* La comparacion es por PREFIJO: el detalle de una venta
                            es `/ventas/{id}`, y sigue siendo la seccion de
                            ventas la que esta activa. */}
                        <SidebarMenuButton asChild isActive={ruta === item.url || ruta.startsWith(`${item.url}/`)}>
                            <Link href={item.url} prefetch>
                                {item.icon && <item.icon />}
                                <span>{item.title}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                ))}
            </SidebarMenu>
        </SidebarGroup>
    );
}
