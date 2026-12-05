import { usePage } from '@inertiajs/react';
import { t } from '@/lib/i18n';

export function GoogleLoginButton({ enabled, confirm = false, link = false }: { enabled: boolean; confirm?: boolean; link?: boolean }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    return <div className="space-y-3">
        {enabled ? <a href={link ? '/auth/google/link' : confirm ? '/auth/google/confirm' : '/auth/google/redirect'} className="flex h-11 w-full items-center justify-center gap-3 rounded-lg border bg-background px-4 text-sm font-semibold hover:bg-muted"><GoogleIcon />{link ? t('Associer mon compte Google') : confirm ? t('Confirmer avec Google') : t('Se connecter avec Google')}</a> : <button type="button" disabled className="flex h-11 w-full items-center justify-center gap-3 rounded-lg border px-4 text-sm font-semibold opacity-60"><GoogleIcon />{link ? t('Associer mon compte Google') : confirm ? t('Confirmer avec Google') : t('Se connecter avec Google')}</button>}
        {!enabled && <p className="text-center text-xs text-muted-foreground">{t('Connexion Google en attente de configuration.')}</p>}
        {errors.google && <p role="alert" className="text-center text-sm text-destructive">{errors.google}</p>}
        {!link && <div className="flex items-center gap-3 text-xs text-muted-foreground"><span className="h-px flex-1 bg-border" />{t('ou avec votre e-mail')}<span className="h-px flex-1 bg-border" /></div>}
    </div>;
}
function GoogleIcon() {
    return <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M21.6 12.23c0-.71-.06-1.39-.18-2.05H12v3.88h5.38a4.6 4.6 0 0 1-2 3.02v2.51h3.24c1.9-1.75 2.98-4.33 2.98-7.36Z" /><path fill="#34A853" d="M12 22c2.7 0 4.96-.9 6.62-2.41l-3.24-2.51c-.9.6-2.04.97-3.38.97-2.6 0-4.81-1.76-5.6-4.13H3.06v2.59A10 10 0 0 0 12 22Z" /><path fill="#FBBC05" d="M6.4 13.92A6 6 0 0 1 6.09 12c0-.67.11-1.31.31-1.92V7.49H3.06A10 10 0 0 0 2 12c0 1.61.39 3.14 1.06 4.51l3.34-2.59Z" /><path fill="#EA4335" d="M12 5.95c1.47 0 2.79.51 3.83 1.51l2.87-2.87A9.6 9.6 0 0 0 12 2a10 10 0 0 0-8.94 5.49l3.34 2.59A5.99 5.99 0 0 1 12 5.95Z" /></svg>;
}
