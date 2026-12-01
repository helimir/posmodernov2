import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useTranslator } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export default function SettingsLayout({ children }: { children: React.ReactNode }) {
    const t = useTranslator();
    const sidebarNavItems: NavItem[] = [
        {
            title: t('common.profile'),
            url: '/settings/profile',
            icon: null,
        },
        {
            title: t('common.password'),
            url: '/settings/password',
            icon: null,
        },
        {
            title: t('common.appearance'),
            url: '/settings/appearance',
            icon: null,
        },
        {
            title: t('common.store'),
            url: '/settings/store',
            icon: null,
            // La configuracion de la TIENDA no es el perfil de la persona: es el
            // COMPORTAMIENTO de la tienda, y por eso tiene su propio permiso. El
            // enlace se oculta sin el, con el MISMO slug que protege la ruta.
            permission: 'store.read',
        },
    ];

    const currentPath = window.location.pathname;
    const { auth } = usePage<SharedData>().props;

    const items = sidebarNavItems.filter((item) => !item.permission || auth.permissions.includes(item.permission));

    return (
        <div className="px-4 py-6">
            <Heading title={t('common.settings')} description={t('settings.layout.description')} />

            <div className="flex flex-col space-y-8 lg:flex-row lg:space-y-0 lg:space-x-12">
                <aside className="w-full max-w-xl lg:w-48">
                    <nav className="flex flex-col space-y-1 space-x-0">
                        {items.map((item) => (
                            <Button
                                key={item.url}
                                size="sm"
                                variant="ghost"
                                asChild
                                className={cn('w-full justify-start', {
                                    'bg-muted': currentPath === item.url,
                                })}
                            >
                                <Link href={item.url} prefetch>
                                    {item.title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 md:hidden" />

                <div className="flex-1 md:max-w-2xl">
                    <section className="max-w-xl space-y-12">{children}</section>
                </div>
            </div>
        </div>
    );
}
