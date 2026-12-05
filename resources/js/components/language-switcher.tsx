import { Globe2 } from 'lucide-react';
import { changeLocale, getLocale, type Locale } from '@/lib/i18n';

export function LanguageSwitcher() {
    const locale = getLocale();
    const label = { fr: 'Langue', en: 'Language', ar: 'اللغة', ary: 'اللغة' }[
        locale
    ];
    return (
        <label className="flex h-9 shrink-0 items-center gap-1 rounded-md border border-input bg-background px-2 text-foreground">
            <Globe2 size={16} aria-hidden="true" className="hidden sm:block" />
            <span className="sr-only">{label}</span>
            <select
                name="interface_locale"
                value={locale}
                onChange={(event) => changeLocale(event.target.value as Locale)}
                className="max-w-24 cursor-pointer bg-transparent text-xs outline-offset-2"
                dir="auto"
            >
                <option value="fr">Français</option>
                <option value="en">English</option>
                <option value="ar">العربية</option>
                <option value="ary">الدارجة</option>
            </select>
        </label>
    );
}
