import { ShieldCheck } from 'lucide-react';
import { t } from '@/lib/i18n';

export default function PrivacyReminder({ id }: { id: string }) {
    return (
        <aside
            id={id}
            className="rounded-lg border border-cap-line bg-muted/40 p-3 text-xs leading-relaxed text-muted-foreground"
        >
            <p className="mb-1 flex items-center gap-2 font-semibold text-foreground">
                <ShieldCheck
                    size={14}
                    aria-hidden="true"
                    className="shrink-0"
                />
                {t('Confidentialité · loi 09-08')}
            </p>
            <p>
                {t(
                    'N’utilisez pas de noms réels ni de coordonnées. Remplacez-les par « Élève A » ou « Parent B » et retirez les détails identifiants.',
                )}
            </p>
        </aside>
    );
}
