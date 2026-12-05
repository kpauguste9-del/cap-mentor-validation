import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, BookOpen, Check, LockKeyhole, Play } from 'lucide-react';
import type { CourseModule } from '@/components/course-outline';
type Lesson = {
    id: number;
    module: string;
    title: string;
    objective: string;
    seconds: number | null;
};
export default function Formation({
    lessons,
    canManage,
    modules = [],
}: {
    lessons: Lesson[];
    canManage: boolean;
    modules?: CourseModule[];
}) {
    const lessonCount =
        lessons.length +
        modules.reduce((count, module) => count + module.videoCount, 0);
    const current = lessons.find((l) => l.seconds) ?? lessons[0];
    const nextModule =
        modules.find((module) => !module.locked && !module.passed) ??
        modules.find((module) => !module.locked);
    const nextItem =
        nextModule?.items.find((item) => !item.completed) ??
        nextModule?.items[0];
    return (
        <main className="cap-dashboard">
            <Head title={t('Ma formation')} />
            <header>
                <span className="cap-kicker">{t('Ma formation')}</span>
                <h1>{t('La confiance, ça s’apprend.')}</h1>
                <p>
                    {t(
                        'Des réflexes concrets. Des mots justes. Un impact dès votre prochain cours.',
                    )}
                </p>
            </header>
            <div className="cap-course-summary">
                <BookOpen size={19} />
                <strong>
                    {lessonCount} {t('leçon')}
                    {lessonCount > 1 ? 's' : ''} {t('au catalogue')}
                </strong>
                {canManage && (
                    <Link href="/formation/gestion">
                        {t('Gérer les leçons →')}
                    </Link>
                )}
            </div>
            {modules.length > 0 && (
                <>
                    <section className="course-catalog-intro">
                        <div>
                            <span className="cap-kicker">
                                {t('Votre prochain pas')}
                            </span>
                            <h2>{nextModule?.title}</h2>
                            <p>
                                {t(
                                    'Regardez les capsules, consultez leurs fiches, puis validez le quiz avec au moins 80 %. Vos modules débloqués restent accessibles pour réviser.',
                                )}
                            </p>
                            {nextItem && (
                                <Link className="cap-cta" href={nextItem.href}>
                                    {t('Continuer ma formation')}{' '}
                                    <ArrowRight size={17} aria-hidden />
                                </Link>
                            )}
                        </div>
                        <div className="course-catalog-count">
                            <strong>
                                {
                                    modules.filter((module) => module.passed)
                                        .length
                                }
                                <span> / {modules.length}</span>
                            </strong>
                            <span>{t('modules validés')}</span>
                        </div>
                    </section>
                    <p className="course-availability">
                        {t(
                            'Les modules ci-dessous correspondent aux médias reçus. Les modules 4 à 7 seront ajoutés à réception de leurs capsules.',
                        )}
                    </p>
                    <div className="course-catalog">
                        {modules.map((module) => (
                            <article
                                key={module.id}
                                className={module.locked ? 'is-locked' : ''}
                            >
                                <div
                                    className={
                                        'course-catalog-number ' +
                                        (module.passed ? 'is-complete' : '')
                                    }
                                >
                                    {module.passed ? (
                                        <Check
                                            size={24}
                                            aria-label={t('Validé')}
                                        />
                                    ) : (
                                        String(module.position).padStart(2, '0')
                                    )}
                                </div>
                                <div className="course-catalog-body">
                                    <span className="course-eyebrow">
                                        {t('Module')}
                                        {module.position} ·{' '}
                                        {module.locked
                                            ? t('À débloquer')
                                            : module.passed
                                              ? t('Validé · révision libre')
                                              : t('Disponible')}
                                    </span>
                                    <h2>{module.title}</h2>
                                    <p>{module.summary}</p>
                                    <div className="course-catalog-meta">
                                        <span>
                                            <Play size={14} aria-hidden />
                                            {module.videoCount} {t('capsules')}
                                        </span>
                                        <span>
                                            <BookOpen size={14} aria-hidden />
                                            {module.readingCount}{' '}
                                            {t('lectures')}
                                        </span>
                                        <span>
                                            {t('Quiz ·')}
                                            {module.passScore} {t('% requis')}
                                        </span>
                                    </div>
                                    <div className="course-catalog-progress">
                                        <progress
                                            aria-label={
                                                t('Progression du module ') +
                                                module.position
                                            }
                                            value={module.completedCount}
                                            max={module.items.length || 1}
                                        />
                                        <small>
                                            {module.completedCount} /{' '}
                                            {module.items.length}{' '}
                                            {t('activités terminées')}
                                        </small>
                                    </div>
                                    {module.locked ? (
                                        <p className="course-lock-note">
                                            <LockKeyhole
                                                size={15}
                                                aria-hidden
                                            />
                                            {t(
                                                'Validez le quiz précédent pour ouvrir ce module.',
                                            )}
                                        </p>
                                    ) : (
                                        <Link
                                            className="course-next-link"
                                            href={module.href}
                                        >
                                            {module.passed
                                                ? t('Revoir le module')
                                                : t('Ouvrir le module')}
                                            <ArrowRight size={16} aria-hidden />
                                        </Link>
                                    )}
                                </div>
                            </article>
                        ))}
                    </div>
                </>
            )}
            {(modules.length === 0 || lessons.length > 0) && (
                <div className="cap-course-grid">
                    <section>
                        <h2>
                            {modules.length
                                ? t('Leçons indépendantes')
                                : t('Votre parcours')}
                        </h2>
                        {lessons.length ? (
                            lessons.map((l, i) => (
                                <Link key={l.id} href={'/formation/' + l.id}>
                                    <b>{String(i + 1).padStart(2, '0')}</b>
                                    <span>
                                        <small>{l.module}</small>
                                        {l.title}
                                    </span>
                                </Link>
                            ))
                        ) : (
                            <p>
                                {t(
                                    'Les modules seront listés ici dès leur publication.',
                                )}
                            </p>
                        )}
                    </section>
                    <article>
                        <span className="cap-kicker">
                            {current
                                ? current.module
                                : t('Préparer ma formation')}
                        </span>
                        <h2>
                            {current
                                ? current.title
                                : t('Faire le point sur ma pratique')}
                        </h2>
                        <p>
                            {current
                                ? current.objective
                                : t(
                                      'En attendant les premières leçons, trois mises en situation vous aident à identifier le geste pédagogique à travailler.',
                                  )}
                        </p>
                        <Link
                            className="cap-cta"
                            href={
                                current
                                    ? '/formation/' + current.id
                                    : '/diagnostic'
                            }
                        >
                            {current
                                ? current.seconds
                                    ? t('Reprendre la leçon')
                                    : t('Ouvrir la leçon')
                                : t('Ouvrir mon diagnostic')}{' '}
                            →
                        </Link>
                    </article>
                </div>
            )}
        </main>
    );
}
