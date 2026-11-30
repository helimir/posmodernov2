import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    /** The SLUGS of the permissions the user has: the same ones the routes ask for. */
    permissions: string[];
    /** The role of the user, or `null` when it has none. */
    role: { id: number; name: string; slug: string } | null;
    /** Whether the user is the superuser: the role that can do everything. */
    is_superuser: boolean;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** The SLUG of the permission this section needs: the entry is hidden without it. */
    permission?: string;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    /**
     * The ACTIVE store: where the till is operating right now, and the stores
     * where the user may operate.
     *
     * It is `null` when there is no active store: an application without a
     * store has nowhere to charge.
     */
    active_store: ActiveStore | null;
    /**
     * The CATALOGUE of the interface: the active language and its texts.
     *
     * It travels in the SHARED data because it is the same in every screen:
     * the copy no longer lives in the code, and the copy comes from the
     * database.
     */
    i18n: I18nProps;
    /**
     * The LANGUAGES that can be chosen: the catalogue of the `languages`
     * table.
     *
     * They are not the translations: they are the NAMES of the languages, and
     * without them the language selector has nothing to offer.
     */
    languages: LanguageOption[];
    [key: string]: unknown;
}

/**
 * A LANGUAGE of the catalogue, as the server hands it over.
 */
export interface LanguageOption {
    slug: string;
    name: string;
}

/**
 * The CATALOGUE of the interface, as the server hands it over.
 *
 * `locale` is the ACTIVE language: the setting of the user, or the default
 * of the installation. `translations` is the RESOLVED catalogue of that
 * language: a FLAT map of key to text, already with the fallback language
 * underneath.
 *
 * ONE language travels on the wire: never the two of them.
 */
export interface I18nProps {
    locale: string;
    translations: Record<string, string>;
}

export interface ActiveStore {
    id: number;
    name: string;
    code_name: string | null;
    /** The stores where the user may operate: the ones the selector offers. */
    stores: StoreOption[];
}

export interface StoreOption {
    id: number;
    name: string;
    code_name: string | null;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
