import fr from '@/locales/fr.json';
import en from '@/locales/en.json';
import ar from '@/locales/ar.json';
import ary from '@/locales/ary.json';

export const locales = ['fr', 'en', 'ar', 'ary'] as const;
export type Locale = (typeof locales)[number];
const catalogs: Record<Locale, Record<string, string>> = { fr, en, ar, ary };

export function getLocale(): Locale {
    if (typeof window === 'undefined') return 'fr';
    const value = document.cookie
        .split('; ')
        .find((item) => item.startsWith('cap_locale='))
        ?.slice(11);
    return locales.includes(value as Locale) ? (value as Locale) : 'fr';
}

export function isRtl() {
    return getLocale() === 'ar' || getLocale() === 'ary';
}

export function localeTag() {
    return { fr: 'fr-MA', en: 'en-GB', ar: 'ar-MA', ary: 'ar-MA' }[getLocale()];
}

/** Libellés de l’interface. Les documents et les messages des utilisateurs gardent leur contenu. */
export function t(
    message: string,
    parameters: Record<string, string | number> = {},
): string {
    const translated = catalogs[getLocale()][message] ?? message;
    return translated.replace(/\{(\d+)\}/g, (placeholder, key: string) =>
        parameters[key] === undefined ? placeholder : String(parameters[key]),
    );
}

export function initializeLocale() {
    const locale = getLocale();
    document.documentElement.lang = locale === 'ary' ? 'ar-MA' : locale;
    document.documentElement.dir = isRtl() ? 'rtl' : 'ltr';
}

export function changeLocale(locale: Locale) {
    if (!locales.includes(locale) || locale === getLocale()) return;
    document.cookie = `cap_locale=${locale};path=/;max-age=31536000;SameSite=Lax`;
    window.location.reload();
}
