import AppLogoIcon from './app-logo-icon';

/**
 * The NAME of the application.
 *
 * It is a BRAND, not copy: it does not change with the language of the
 * interface, and it does not come from the catalogue. The catalogue holds
 * the WORDS the interface says; the name of the application is the name of
 * the application.
 */
const APP_NAME = 'Laravel Starter Kit';

export default function AppLogo() {
    return (
        <>
            <div className="bg-sidebar-primary text-sidebar-primary-foreground flex aspect-square size-8 items-center justify-center rounded-md">
                <AppLogoIcon className="size-5 fill-current text-white dark:text-black" />
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-none font-semibold">{APP_NAME}</span>
            </div>
        </>
    );
}
