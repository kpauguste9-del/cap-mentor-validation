import { t, localeTag } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    ArrowUpRight,
    CalendarDays,
    ChevronDown,
    Compass,
    FileText,
    Library,
    MessageCircleHeart,
    MessagesSquare,
    NotebookPen,
    Play,
    Settings2,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';

const objectives = {
    confiance: [
        t('Créer un climat de confiance'),
        t(
            'Au début du cours, demandez à l’élève de raconter une réussite récente. Appuyez votre première activité sur ce qu’il sait déjà faire.',
        ),
    ],
    comprehension: [
        t('Repérer les incompréhensions'),
        t(
            'Invitez l’élève à expliquer une démarche à voix haute. Relevez la première étape qui lui pose difficulté et vérifiez-la ensemble.',
        ),
    ],
    feedback: [
        t('Formuler un retour utile'),
        t(
            'Choisissez une production et préparez deux observations précises. Invitez ensuite l’élève à essayer une modification ciblée.',
        ),
    ],
} as const;
type Profile = {
    revision: number;
    experience: string | null;
    years: number | null;
    objective: keyof typeof objectives | null;
};

export default function Dashboard({
    profile,
    teacher,
    lessonCount,
    projectCount,
    documentCount,
    recentProjects,
    diagnostic,
    features = { coach: false, simulation: false, voice: false },
}: {
    profile: Profile | null;
    teacher: string;
    lessonCount: number;
    projectCount: number;
    documentCount: number;
    recentProjects: {
        id: number;
        title: string;
        revision: number;
        updated_at: string;
    }[];
    diagnostic: { answered: number; total: number };
    features?: { coach: boolean; simulation: boolean; voice: boolean };
}) {
    const [data, setData] = useState({
        experience: profile?.experience ?? '',
        years: String(profile?.years ?? ''),
        objective: profile?.objective ?? '',
    });
    const [saved, setSaved] = useState(data);
    const [status, setStatus] = useState<
        'idle' | 'saving' | 'saved' | 'error' | 'conflict'
    >('idle');
    const [error, setError] = useState('');
    const [profileOpen, setProfileOpen] = useState(
        !profile?.experience || !profile?.objective,
    );
    const revision = useRef(profile?.revision ?? 0);
    const busy = useRef(false);
    const dirty = data !== saved;
    const save = useCallback(async () => {
        if (!dirty || busy.current || status === 'conflict') return;
        busy.current = true;
        setStatus('saving');
        try {
            const token = document.cookie
                .split('; ')
                .find((c) => c.startsWith('XSRF-TOKEN='))
                ?.slice(11);
            const response = await fetch('/mon-parcours/brouillon', {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
                },
                body: JSON.stringify({ ...data, revision: revision.current }),
            });
            if (response.status === 409) {
                setStatus('conflict');
                return;
            }
            if (!response.ok) {
                throw new Error(
                    response.status === 422
                        ? t(
                              'Vérifiez les réponses et le nombre d’années (0 à 80).',
                          )
                        : t(
                              'Enregistrement impossible. Vérifiez votre connexion et réessayez.',
                          ),
                );
            }
            const result = await response.json();
            revision.current = result.revision;
            setSaved(data);
            setStatus('saved');
        } catch (cause) {
            setError(
                cause instanceof Error && cause.name === 'Error'
                    ? cause.message
                    : t('Connexion interrompue. Réessayez.'),
            );
            setStatus('error');
        } finally {
            busy.current = false;
        }
    }, [data, dirty, status]);
    useEffect(() => {
        if (
            !dirty ||
            status === 'saving' ||
            status === 'conflict' ||
            status === 'error'
        )
            return;
        const timer = window.setTimeout(() => void save(), 450);
        return () => window.clearTimeout(timer);
    }, [dirty, save, status]);
    useEffect(() => {
        if (!dirty) return;
        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);
    function edit(field: keyof typeof data, value: string) {
        setData((previous) => ({
            ...previous,
            [field]: value,
            ...(field === 'experience' && value !== 'pratique'
                ? { years: '' }
                : {}),
        }));
        if (status === 'error') setStatus('idle');
    }
    const recommendation =
        saved.objective &&
        objectives[saved.objective as keyof typeof objectives];
    const first = teacher.trim().split(/\s+/)[0] ?? '';
    const percent = Math.round(
        (diagnostic.answered * 100) / Math.max(1, diagnostic.total),
    );
    const hour = new Date().getHours();
    const titles = {
        confiance: [t('Créer le lien'), t('dès la première séance.')],
        comprehension: [t('Rendre la pensée'), t('de l’élève visible.')],
        feedback: [t('Un retour utile,'), t('un élève qui avance.')],
    } as const;
    const heroTitle = saved.objective
        ? titles[saved.objective as keyof typeof titles]
        : [t('Votre prochain cours,'), t('un nouveau départ.')];
    const date = new Intl.DateTimeFormat(localeTag(), {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        timeZone: 'Africa/Casablanca',
    }).format(new Date());
    return (
        <main className="cap-dashboard cap-home">
            <Head title={t('Vue d’ensemble')} />
            <header className="cap-home-welcome">
                <div>
                    <h1>
                        {hour >= 18 || hour < 4 ? t('Bonsoir') : t('Bonjour')},{' '}
                        {first || 'collègue'}.
                    </h1>
                    <p>
                        {t(
                            'Quel geste souhaitez-vous travailler aujourd’hui ?',
                        )}
                    </p>
                </div>
                <div className="cap-home-date">
                    <CalendarDays size={16} aria-hidden />
                    <span>{date}</span>
                </div>
            </header>

            <section className="cap-home-hero" aria-labelledby="parcours-title">
                <img
                    className="cap-home-hero-image"
                    src="/images/dashboard/atelier.webp"
                    alt={t(
                        'Une enseignante échange avec un élève autour de son cahier.',
                    )}
                    fetchPriority="high"
                />
                <div className="cap-home-hero-shade" aria-hidden />
                <div className="cap-home-hero-copy">
                    <p className="cap-home-eyebrow">
                        <Compass size={16} aria-hidden />
                        {recommendation
                            ? t('Votre parcours conseillé')
                            : t('Votre point de départ')}
                    </p>
                    <h2 id="parcours-title">
                        {heroTitle[0]}
                        <br />
                        <em>{heroTitle[1]}</em>
                    </h2>
                    <p className="cap-home-hero-description">
                        {recommendation
                            ? recommendation[1]
                            : t(
                                  'Un espace pour trouver votre posture, préparer vos séances et faire grandir la confiance de vos élèves.',
                              )}
                    </p>
                    <div className="cap-home-hero-actions">
                        {recommendation ? (
                            <Link
                                className="cap-cta"
                                href={features.coach ? '/coach' : '/diagnostic'}
                            >
                                {t('Travailler ce geste')}{' '}
                                <ArrowRight size={17} aria-hidden />
                            </Link>
                        ) : (
                            <a
                                href="#profil"
                                onClick={() => setProfileOpen(true)}
                                className="cap-cta"
                            >
                                {t('Choisir mon objectif')}{' '}
                                <ArrowRight size={17} aria-hidden />
                            </a>
                        )}
                        <span className="cap-home-pace">
                            <span aria-hidden />
                            {t('À votre rythme')}
                        </span>
                    </div>
                </div>
            </section>

            <section aria-labelledby="ateliers-title">
                <div className="cap-home-section-heading">
                    <h2 id="ateliers-title">{t('Mes ateliers')}</h2>
                    <span>{t('Trois façons de progresser')}</span>
                </div>
                <div className="cap-home-workshops">
                    <Link href="/formation" className="cap-home-workshop">
                        <img
                            src="/images/dashboard/capsules.webp"
                            alt=""
                            width="735"
                            height="251"
                        />
                        <div className="cap-home-workshop-body">
                            <div className="cap-home-workshop-heading">
                                <h3>{t('Capsules vidéo')}</h3>
                                <ArrowUpRight size={18} aria-hidden />
                            </div>
                            <p>
                                {t(
                                    'Observer un geste, puis le mettre en pratique dans votre prochain cours.',
                                )}
                            </p>
                            <span className="cap-home-workshop-meta">
                                <Play size={14} aria-hidden />
                                {lessonCount
                                    ? t('{0} leçon{1} au catalogue', {
                                          0: lessonCount,
                                          1: lessonCount > 1 ? 's' : '',
                                      })
                                    : t('Contenus à venir')}
                            </span>
                        </div>
                    </Link>
                    <Link href="/simulation" className="cap-home-workshop">
                        <img
                            src="/images/dashboard/simulations.webp"
                            alt=""
                            width="735"
                            height="251"
                        />
                        <div className="cap-home-workshop-body">
                            <div className="cap-home-workshop-heading">
                                <h3>{t('Simulations')}</h3>
                                <ArrowUpRight size={18} aria-hidden />
                            </div>
                            <p>
                                {t(
                                    'Essayer vos mots face à un parent inquiet ou à un élève découragé.',
                                )}
                            </p>
                            <span className="cap-home-workshop-meta">
                                <MessagesSquare size={14} aria-hidden />
                                {features.simulation
                                    ? features.voice
                                        ? t('Dialogue et voix')
                                        : t('Dialogue écrit')
                                    : t('Bientôt disponible')}
                            </span>
                        </div>
                    </Link>
                    <Link href="/atelier" className="cap-home-workshop">
                        <img
                            src="/images/dashboard/fiches.webp"
                            alt=""
                            width="735"
                            height="251"
                        />
                        <div className="cap-home-workshop-body">
                            <div className="cap-home-workshop-heading">
                                <h3>{t('Fiches de cours')}</h3>
                                <ArrowUpRight size={18} aria-hidden />
                            </div>
                            <p>
                                {t(
                                    'Transformer vos idées et vos documents en supports adaptés à l’élève.',
                                )}
                            </p>
                            <span className="cap-home-workshop-meta">
                                <NotebookPen size={14} aria-hidden />
                                {projectCount
                                    ? t('{0} fiche{1} créée{2}', {
                                          0: projectCount,
                                          1: projectCount > 1 ? 's' : '',
                                          2: projectCount > 1 ? 's' : '',
                                      })
                                    : t('Préparer ma première fiche')}
                            </span>
                        </div>
                    </Link>
                </div>
            </section>

            <section
                className="cap-home-next"
                aria-label={t('Mon accompagnement')}
            >
                <Link href="/mentor" className="cap-home-mentor">
                    <div>
                        <span className="cap-home-mentor-kicker">
                            {t('Un regard sur votre pratique')}
                        </span>
                        <h2>{t('Une question pour mon mentor')}</h2>
                        <p>
                            {t('Un moment difficile, une séance à préparer ?')}
                            <br className="max-sm:hidden" />{' '}
                            {t('Parlons-en et trouvons un prochain pas.')}
                        </p>
                        <span className="cap-home-mentor-link">
                            {t('Échanger avec le mentor')}{' '}
                            <ArrowRight size={16} aria-hidden />
                        </span>
                    </div>
                    <span className="cap-home-mentor-icon" aria-hidden>
                        <MessageCircleHeart size={32} />
                    </span>
                </Link>
                <div className="cap-panel cap-home-diagnostic">
                    <div>
                        <p className="cap-home-eyebrow">
                            {t('Mon point de départ')}
                        </p>
                        <h2>{t('Diagnostic pédagogique')}</h2>
                        <p>
                            {diagnostic.answered} {t('situation')}
                            {diagnostic.answered > 1 ? 's' : ''} {t('traitée')}
                            {diagnostic.answered > 1 ? 's' : ''} {t('sur')}{' '}
                            {diagnostic.total}
                        </p>
                        <Link href="/diagnostic">
                            {diagnostic.answered === diagnostic.total
                                ? t('Relire mon bilan')
                                : diagnostic.answered
                                  ? t('Reprendre le diagnostic')
                                  : t('Commencer le diagnostic')}{' '}
                            <ArrowUpRight size={15} aria-hidden />
                        </Link>
                    </div>
                    <Ring value={percent} />
                </div>
            </section>

            <section
                className="cap-home-resources"
                aria-label={t('Mes ressources')}
            >
                <Link
                    href="/bibliotheque"
                    className="cap-panel cap-home-library"
                >
                    <span className="cap-home-resource-icon" aria-hidden>
                        <Library size={22} />
                    </span>
                    <span>
                        <strong>
                            {t('Vos cours ont des choses à vous dire.')}
                        </strong>
                        <small>
                            {documentCount
                                ? t('{0} document{1} dans votre bibliothèque', {
                                      0: documentCount,
                                      1: documentCount > 1 ? 's' : '',
                                  })
                                : t(
                                      'Ajoutez un document et retrouvez ses passages avec leurs sources.',
                                  )}
                        </small>
                    </span>
                    <ArrowUpRight size={18} aria-hidden />
                </Link>
                {recentProjects.length > 0 && (
                    <div className="cap-panel cap-home-recent">
                        <div className="cap-home-recent-heading">
                            <h2>{t('Mes dernières fiches')}</h2>
                            <Link href="/atelier">
                                {t('Tout voir')}
                                <ArrowRight size={14} aria-hidden />
                            </Link>
                        </div>
                        <ul>
                            {recentProjects.map((project) => (
                                <li key={project.id}>
                                    <Link href={'/atelier/' + project.id}>
                                        <FileText size={16} aria-hidden />
                                        <span>{project.title}</span>
                                        <small>
                                            {t('v')}
                                            {project.revision}
                                        </small>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </section>

            <details
                className="cap-panel cap-home-profile"
                open={profileOpen}
                onToggle={(event) => setProfileOpen(event.currentTarget.open)}
            >
                <summary>
                    <span className="cap-home-resource-icon" aria-hidden>
                        <Settings2 size={19} />
                    </span>
                    <span>
                        <strong>{t('Mon profil pédagogique')}</strong>
                        <small>
                            {saved.objective
                                ? objectives[
                                      saved.objective as keyof typeof objectives
                                  ][0]
                                : t(
                                      'Quelques repères pour un parcours qui vous ressemble.',
                                  )}
                        </small>
                    </span>
                    <ChevronDown size={18} aria-hidden />
                </summary>
                <form
                    id="profil"
                    className="cap-panel grid scroll-mt-20 gap-5 p-6 md:grid-cols-2 md:p-7"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void save();
                    }}
                >
                    <div className="md:col-span-2">
                        <h2 className="text-lg font-extrabold">
                            {t('Mon profil pédagogique')}
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t(
                                'Il oriente le conseil du jour, le coach et les situations proposées.',
                            )}
                        </p>
                    </div>
                    <label className="text-sm font-semibold">
                        {t('Expérience d’enseignement')}
                        <select
                            value={data.experience}
                            onChange={(e) => edit('experience', e.target.value)}
                        >
                            <option value="">{t('Choisir une réponse')}</option>
                            <option value="debut">
                                {t('Je prépare mon premier cours')}
                            </option>
                            <option value="pratique">
                                {t('J’ai déjà enseigné')}
                            </option>
                        </select>
                    </label>
                    <label className="text-sm font-semibold">
                        {t('Objectif prioritaire')}
                        <select
                            value={data.objective}
                            onChange={(e) => edit('objective', e.target.value)}
                        >
                            <option value="">{t('Choisir plus tard')}</option>
                            {Object.entries(objectives).map(([key, [name]]) => (
                                <option value={key} key={key}>
                                    {name}
                                </option>
                            ))}
                        </select>
                    </label>
                    {data.experience === 'pratique' && (
                        <label className="text-sm font-semibold">
                            {t('Années de pratique')}
                            <input
                                type="number"
                                min="0"
                                max="80"
                                value={data.years}
                                onChange={(e) => edit('years', e.target.value)}
                            />
                        </label>
                    )}
                    <div className="flex flex-wrap items-center gap-4 md:col-span-2">
                        {status === 'conflict' ? (
                            <Button
                                type="button"
                                onClick={() => window.location.reload()}
                            >
                                {t('Recharger le profil')}
                            </Button>
                        ) : (
                            <Button
                                type="submit"
                                className="rounded-full px-6 font-bold"
                                disabled={!dirty || status === 'saving'}
                            >
                                {t('Enregistrer mon parcours')}
                            </Button>
                        )}
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            {status === 'conflict'
                                ? t(
                                      'Ce profil a été modifié ailleurs. Rechargez la page pour reprendre la dernière version.',
                                  )
                                : status === 'error'
                                  ? error
                                  : status === 'saving'
                                    ? t('Enregistrement…')
                                    : dirty
                                      ? t('Modifications en attente…')
                                      : status === 'saved'
                                        ? t('Votre parcours est enregistré.')
                                        : t(
                                              'Vos réponses sont enregistrées automatiquement.',
                                          )}
                        </p>
                    </div>
                </form>
            </details>
        </main>
    );
}

function Ring({ value }: { value: number }) {
    const r = 30;
    const c = 2 * Math.PI * r;
    return (
        <div
            className="relative grid size-[76px] shrink-0 place-items-center"
            role="img"
            aria-label={t('{0} % du diagnostic traité', { 0: value })}
        >
            <svg viewBox="0 0 76 76" className="absolute inset-0 -rotate-90">
                <circle
                    cx="38"
                    cy="38"
                    r={r}
                    fill="none"
                    stroke="var(--cap-line)"
                    strokeWidth="7"
                />
                <circle
                    cx="38"
                    cy="38"
                    r={r}
                    fill="none"
                    stroke="var(--cap-purple)"
                    strokeWidth="7"
                    strokeLinecap="round"
                    strokeDasharray={c}
                    strokeDashoffset={c * (1 - value / 100)}
                />
            </svg>
            <span className="text-lg font-extrabold">
                {value}
                <small className="text-xs"> %</small>
            </span>
        </div>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: t('Vue d’ensemble'), href: '/dashboard' }],
};
