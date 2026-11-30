import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { putJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Check, ChevronDown, Store } from 'lucide-react';
import { useState } from 'react';

/**
 * THE STORE SWITCHER: the store where the till is operating.
 *
 * RULE that this component fixes: *the active store is CHOSEN, not deduced*.
 * The choice travels to the server, the server checks it against the stores
 * where the user may operate, and the page is reloaded with the new store.
 *
 * AND IT LIVES IN THE SHARED DATA, not in a screen: the cashier who is at the
 * till is exactly the one who needs it, and the till has its own layout with
 * no navigation. A switcher that only lived in the settings page would be a
 * switcher the cashier never reaches.
 *
 * AND A SINGLE STORE IS NOT A CHOICE: with one store there is nothing to
 * choose, and the name is shown as a plain label.
 */
export function StoreSwitcher({ showName = true, className = '' }: { showName?: boolean; className?: string }) {
    const { active_store: activeStore } = usePage<SharedData>().props;
    const t = useTranslator();

    const [error, setError] = useState<string | null>(null);
    const [switching, setSwitching] = useState(false);

    if (!activeStore) {
        return null;
    }

    const stores = activeStore.stores ?? [];

    const activate = async (storeId: number) => {
        setError(null);
        setSwitching(true);

        try {
            await putJson('/api/tienda-activa', { store_id: storeId });

            // The whole page is reloaded, not just a fragment: the store is
            // the CONTEXT of the screen (the till, the cash day, the catalog
            // of the store), and a partial reload would leave half of the
            // page talking about the previous store.
            router.reload();
        } catch (failure) {
            setError(failure instanceof Error ? failure.message : t('common.store_switch_error'));
        } finally {
            setSwitching(false);
        }
    };

    if (stores.length <= 1) {
        return (
            <span className={`text-muted-foreground inline-flex items-center gap-2 text-sm ${className}`}>
                <Store className="size-4" />
                {showName && <span className="font-medium text-foreground">{activeStore.name}</span>}
            </span>
        );
    }

    return (
        <div className="flex flex-col items-end gap-1">
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="ghost" size="sm" disabled={switching} className={`h-9 gap-2 ${className}`}>
                        <Store className="size-4" />
                        {showName && <span className="max-w-40 truncate font-medium">{activeStore.name}</span>}
                        <ChevronDown className="size-3.5 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuLabel>{t('common.active_store')}</DropdownMenuLabel>
                    <DropdownMenuSeparator />
                    {stores.map((store) => (
                        <DropdownMenuItem key={store.id} onClick={() => activate(store.id)}>
                            <span className="flex-1 truncate">{store.name}</span>
                            {store.id === activeStore.id && <Check className="size-4" />}
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>

            {error && <p className="text-destructive max-w-56 text-right text-xs">{error}</p>}
        </div>
    );
}
