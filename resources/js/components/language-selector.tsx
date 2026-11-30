import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { putJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Languages } from 'lucide-react';
import { useState } from 'react';

/**
 * El SELECTOR DE IDIOMA: el idioma del PROPIO usuario.
 *
 * REGLA que fija este componente: *el idioma es de la persona, y su eleccion
 * se guarda en su perfil* (`user_settings.language`), sin permiso de negocio:
 * un permiso de negocio no protege el propio perfil.
 *
 * Y EL IDIOMA ACTIVO ES UN DATO del servidor: el ajuste de la persona, y el
 * idioma por defecto de la instalacion cuando no hay ajuste. El navegador no
 * lo deduce y no lo inventa.
 *
 * Y LOS IDIOMAS QUE SE OFRECEN SON DATO: la lista sale de la tabla
 * `languages`. Un idioma nuevo es una fila, y no un cambio en el frontend.
 */
export function LanguageSelector({ showLabel = false, className = '' }: { showLabel?: boolean; className?: string }) {
    const { i18n, languages } = usePage<SharedData>().props;
    const t = useTranslator();
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const locale = i18n?.locale ?? '';
    const disponibles = languages ?? [];

    /**
     * CAMBIA el idioma: la escritura sale por la API y la pagina se recarga,
     * que es el camino de la aplicacion (el catalogo viaja en los datos
     * compartidos, y la recarga es la que los vuelve a traer).
     *
     * Y EL FALLO SE ENSEÑA: un `try/finally` sin `catch` se lo traga, y una
     * promesa rechazada sin capturar deja la pantalla sin decir nada: el
     * idioma sigue siendo el viejo y no hay ni un aviso de por que.
     */
    const change = async (slug: string) => {
        if (slug === locale) {
            return;
        }

        setSaving(true);
        setError(null);

        try {
            await putJson('/settings/language', { language: slug });

            router.reload();
        } catch (failure) {
            setError(failure instanceof Error ? failure.message : t('common.language_error'));
        } finally {
            setSaving(false);
        }
    };

    if (disponibles.length === 0) {
        return null;
    }

    return (
        <div className={`flex flex-col items-end gap-1 ${className}`}>
            <div className="flex items-center gap-2">
                {showLabel && <Languages className="size-4 shrink-0" />}

                <Select value={locale} onValueChange={change} disabled={saving}>
                    <SelectTrigger className="h-9" aria-label={t('common.language')}>
                        <SelectValue placeholder={t('common.language')} />
                    </SelectTrigger>
                    <SelectContent>
                        {disponibles.map((language) => (
                            <SelectItem key={language.slug} value={language.slug}>
                                {language.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>

            {error !== null && <p className="text-destructive max-w-56 text-right text-xs">{error}</p>}
        </div>
    );
}
