import { LanguageSwitcher } from '@/components/language-switcher';
import { t } from '@/lib/i18n';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    AudioLines,
    BookOpen,
    FileText,
    Library,
    MessageCircleHeart,
    MessagesSquare,
    NotebookPen,
} from 'lucide-react';
import type { CSSProperties } from 'react';
import AppLogo from '@/components/app-logo';
import CapStripe from '@/components/cap-stripe';

const pillars = [
    {
        mark: t('Se former'),
        tone: 'var(--cap-green)',
        title: t('Les gestes qui font revenir un élève'),
        text: t(
            'Des leçons courtes sur ce qui se joue vraiment en cours particulier : rassurer, expliquer, faire le point avec la famille.',
        ),
        items: [
            {
                icon: BookOpen,
                label: t('Leçons et capsules'),
                href: '/formation',
                action: t('Ouvrir'),
            },
            {
                icon: MessagesSquare,
                label: t('Diagnostic en trois situations'),
                href: '/diagnostic',
                action: t('Commencer'),
            },
        ],
    },
    {
        mark: 'S’exercer',
        tone: 'var(--cap-purple)',
        title: t('Répéter avant le vrai rendez-vous'),
        text: t(
            'Parlez à un parent inquiet ou à un élève découragé, puis relisez votre échange avec un coach qui pose des questions plutôt que des notes.',
        ),
        items: [
            {
                icon: AudioLines,
                label: t('Simulation orale'),
                href: '/simulation',
                action: 'S’entraîner',
            },
            {
                icon: MessageCircleHeart,
                label: t('Coach réflexif'),
                href: '/coach',
                action: t('Discuter'),
            },
        ],
    },
    {
        mark: t('Préparer'),
        tone: 'var(--cap-orange)',
        title: t('Des supports tirés de vos propres cours'),
        text: t(
            'Déposez vos documents, interrogez-les, puis rédigez et compilez votre fiche LaTeX sans quitter la page.',
        ),
        items: [
            {
                icon: Library,
                label: t('Bibliothèque et agent documentaire'),
                href: '/bibliotheque',
                action: t('Interroger'),
            },
            {
                icon: NotebookPen,
                label: t('Atelier LaTeX'),
                href: '/atelier',
                action: t('Rédiger'),
            },
        ],
    },
];

export default function Welcome() {
    const { auth } = usePage().props;
    const entry = auth.user ? '/dashboard' : '/register';
    return (
        <main className="cap-public">
            <Head title={t('L’académie des professeurs')} />
            <header className="cap-nav">
                <div className="cap-wrap">
                    <Link href="/" aria-label={t('Accueil Cap Mentor')}>
                        <AppLogo />
                    </Link>
                    <nav aria-label={t('Sections')}>
                        <a href="#piliers">{t('La méthode')}</a>
                        <a href="#atelier">{t('L’atelier')}</a>
                    </nav>
                    <div className="cap-nav-actions">
                        <LanguageSwitcher />
                        {!auth.user && (
                            <Link className="cap-ghost" href="/login">
                                {t('Se connecter')}
                            </Link>
                        )}
                        <Link className="cap-cta" href={entry}>
                            {auth.user
                                ? t('Mon espace')
                                : t('Créer mon compte')}
                        </Link>
                    </div>
                </div>
            </header>

            <section className="cap-hero">
                <div className="cap-wrap cap-hero-grid">
                    <div className="cap-hero-copy">
                        <h1>
                            {t('Un bon enseignant,')}
                            <span>{t('ça se construit.')}</span>
                        </h1>
                        <p>
                            {t(
                                'Cap Mentor accompagne les professeurs de Cap Mission avant, pendant et après chaque cours : les mots pour rassurer, un lieu pour s’exercer, et un atelier qui transforme vos documents en fiches prêtes à imprimer.',
                            )}
                        </p>
                        <div className="cap-hero-actions">
                            <Link className="cap-cta" href={entry}>
                                {t('Commencer mon parcours')}
                                <ArrowRight size={18} />
                            </Link>
                            {!auth.user && (
                                <Link className="cap-quiet" href="/login">
                                    {t('J’ai déjà un compte')}
                                </Link>
                            )}
                        </div>
                        <p className="cap-hero-note">
                            {t(
                                'Pensé pour les enseignants au Maroc. Vos documents restent privés.',
                            )}
                        </p>
                    </div>

                    <figure
                        className="cap-surface"
                        aria-label={t(
                            'Exemple : l’agent répond à partir des documents du professeur',
                        )}
                    >
                        <div className="cap-surface-bar">
                            <Library size={18} aria-hidden />{' '}
                            {t('Ma bibliothèque')}
                            <span>{t('Exemple illustratif')}</span>
                        </div>
                        <div className="cap-surface-body">
                            <p className="cap-q">
                                {t(
                                    'Comment présenter la dérivée d’un produit en première ?',
                                )}
                            </p>
                            <p className="cap-a">
                                {t(
                                    'Votre cours l’introduit à partir de l’aire d’un rectangle dont les côtés varient',
                                )}
                                <span className="cap-cite">1</span>
                                {t(
                                    '. La formule vient ensuite, suivie de deux exemples guidés',
                                )}{' '}
                                <span className="cap-cite">2</span>.
                            </p>
                            <div className="cap-formula">
                                {t('(uv)′ = u′v + uv′')}
                            </div>
                            <div className="cap-sources">
                                <div>
                                    <b>
                                        <span className="cap-cite">1</span>{' '}
                                        {t('Analyse 1re')}
                                    </b>
                                    <small>{t('Dérivation › Produit')}</small>
                                </div>
                                <div>
                                    <b>
                                        <span className="cap-cite">2</span>{' '}
                                        {t('Exercices corrigés')}
                                    </b>
                                    <small>{t('Série 4 › Exercice 2')}</small>
                                </div>
                            </div>
                        </div>
                    </figure>
                </div>
            </section>
            <CapStripe />

            <section id="piliers" className="cap-pillars">
                <div className="cap-wrap">
                    <div className="cap-section-head">
                        <h2>
                            {t(
                                'Ce qui arrive parfois par hasard, rendu reproductible.',
                            )}
                        </h2>
                        <p>
                            {t(
                                'Un professeur qui sait rassurer un parent, remotiver un élève et préparer un support adapté garde ses familles. Cap Mentor travaille ces trois gestes, dans cet ordre.',
                            )}
                        </p>
                    </div>
                    {pillars.map((pillar) => (
                        <article
                            key={pillar.mark}
                            className="cap-pillar"
                            style={{ '--tone': pillar.tone } as CSSProperties}
                        >
                            <div
                                className="cap-pillar-mark"
                                aria-hidden="true"
                            />
                            <div>
                                <span
                                    className="cap-kicker"
                                    style={{ color: pillar.tone }}
                                >
                                    {pillar.mark}
                                </span>
                                <h3>{pillar.title}</h3>
                                <p>{pillar.text}</p>
                            </div>
                            <ul>
                                {pillar.items.map((item) => (
                                    <li key={item.href}>
                                        <item.icon size={22} aria-hidden />
                                        {item.label}
                                        <Link href={item.href}>
                                            {item.action}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </article>
                    ))}
                </div>
            </section>

            <section id="atelier" className="cap-band">
                <div className="cap-wrap cap-band-grid">
                    <div>
                        <h2>
                            {t(
                                'Votre prochain cours ne part plus d’une page blanche.',
                            )}
                        </h2>
                        <p>
                            {t(
                                'Le PDF d’un manuel ou d’une ancienne fiche devient un texte structuré, équations comprises. Vous le retravaillez avec l’agent, puis vous compilez.',
                            )}
                        </p>
                        <ol>
                            <li>
                                {t(
                                    'Déposez un PDF, une note ou un fichier .tex dans votre bibliothèque.',
                                )}
                            </li>
                            <li>
                                {t(
                                    'Demandez à l’agent le passage dont vous avez besoin, avec sa source.',
                                )}
                            </li>
                            <li>
                                {t(
                                    'Insérez-le dans votre fiche et obtenez le PDF en quelques secondes.',
                                )}
                            </li>
                        </ol>
                        <Link
                            className="cap-cta"
                            href={auth.user ? '/atelier' : '/register'}
                        >
                            {t('Ouvrir l’atelier')}
                            <FileText size={18} />
                        </Link>
                    </div>
                    <div
                        className="cap-split"
                        aria-label={t(
                            'Exemple de source LaTeX et de page compilée',
                        )}
                    >
                        <pre className="cap-code">
                            <span className="k">\section*</span>
                            {'{Dérivée d’un produit}\n'}
                            <span className="c">
                                % extrait de : Analyse 1re [1]
                            </span>
                            {'\nPour u et v dérivables :\n'}
                            <span className="m">
                                {"\\[ (uv)' = u'v + uv' \\]"}
                            </span>
                            {'\n'}
                            <span className="k">\begin</span>
                            {'{enumerate}\n  '}
                            <span className="k">\item</span>
                            {' Dériver '}
                            <span className="m">{'$f(x) = x^2\\sqrt{x}$'}</span>
                            {'\n'}
                            <span className="k">\end</span>
                            {'{enumerate}'}
                        </pre>
                        <div className="cap-page">
                            <h4>{t('Dérivée d’un produit')}</h4>
                            {t('Pour')}
                            <i>{t('u')}</i> {t('et')}
                            <i>{t('v')}</i> {t('dérivables :')}
                            <div className="cap-formula">
                                {t('(uv)′ = u′v + uv′')}
                            </div>
                            {t('1. Dériver')}
                            <i>{t('f')}</i>(<i>{t('x')}</i>) = <i>{t('x')}</i>
                            <sup>2</sup>√<i>{t('x')}</i>
                        </div>
                    </div>
                </div>
            </section>

            <section className="cap-final">
                <div className="cap-wrap">
                    <h2>{t('Votre prochain déclic commence ici.')}</h2>
                    <Link className="cap-cta" href={entry}>
                        {auth.user
                            ? t('Retrouver mon espace')
                            : t('Créer mon compte')}
                    </Link>
                </div>
            </section>

            <footer>
                <div className="cap-wrap">
                    <AppLogo />
                    <span>
                        {t('L’académie des professeurs de Cap Mission')}
                    </span>
                </div>
            </footer>
        </main>
    );
}
