import { LanguageSwitcher } from '@/components/language-switcher';
import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import CapStripe from '@/components/cap-stripe';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <main className="cap-auth">
            <aside>
                <Link href="/" aria-label={t('Accueil Cap Mentor')}>
                    <AppLogo />
                </Link>
                <div className="max-lg:hidden">
                    <h2>{t('Un élève en confiance, ça se prépare.')}</h2>
                    <p>
                        {t(
                            'Formations courtes, mises en situation et atelier de fiches : tout ce qu’il faut pour que votre prochain cours donne envie de revenir.',
                        )}
                    </p>
                </div>
                <figure className="max-lg:hidden">
                    <blockquote>
                        {t(
                            '« Qu’est-ce qui lui semble le plus difficile aujourd’hui ? » La question qui ouvre la plupart des premiers rendez-vous réussis.',
                        )}
                    </blockquote>
                    <figcaption>
                        {t('Le réflexe relationnel Cap Mission')}
                    </figcaption>
                </figure>
                <CapStripe />
            </aside>
            <section>
                <div className="mb-4 flex justify-end">
                    <LanguageSwitcher />
                </div>
                <Link
                    href="/"
                    className="cap-back inline-flex items-center gap-2"
                >
                    <ArrowLeft size={16} aria-hidden />{' '}
                    {t('Retour à l’accueil')}
                </Link>
                <div className="cap-auth-form">
                    <h1>{title}</h1>
                    <p>{description}</p>
                    {children}
                </div>
            </section>
        </main>
    );
}
