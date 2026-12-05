import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, BookOpen, Check, ExternalLink } from 'lucide-react';
import { useState } from 'react';
import CourseOutline, { completeCourseItem } from '@/components/course-outline';
import type { CourseModule } from '@/components/course-outline';
import { jsonRequest } from '@/lib/json-request';
import CoursePdfReader from '@/components/course-pdf-reader';

export default function Reading({
    reading,
    modules: initialModules,
}: {
    reading: {
        id: number;
        title: string;
        moduleId: number;
        completed: boolean;
    };
    modules: CourseModule[];
}) {
    const [modules, setModules] = useState(initialModules);
    const [completed, setCompleted] = useState(reading.completed);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const currentModule = modules.find(
        (module) => module.id === reading.moduleId,
    );
    const items = currentModule?.items ?? [];
    const next =
        items[
            items.findIndex((item) => item.id === 'reading-' + reading.id) + 1
        ];
    async function finish() {
        setPending(true);
        setError('');
        try {
            await jsonRequest(
                '/formation/lectures/' + reading.id + '/progression',
                'PUT',
            );
            setCompleted(true);
            setModules((current) =>
                completeCourseItem(current, 'reading-' + reading.id),
            );
        } catch (cause) {
            setError(
                cause instanceof Error
                    ? cause.message
                    : t('Enregistrement impossible. Réessayez.'),
            );
        } finally {
            setPending(false);
        }
    }
    return (
        <main className="course-page">
            <Head title={reading.title} />
            <div className="course-page-heading">
                <Link href="/formation">{t('Ma formation')}</Link>
                <span>{t('Lecture · PDF')}</span>
            </div>
            <div className="course-layout">
                <CourseOutline
                    modules={modules}
                    current={'reading-' + reading.id}
                    moduleId={reading.moduleId}
                />
                <article className="course-content">
                    <header>
                        <p className="course-eyebrow">
                            <BookOpen size={14} aria-hidden />
                            {t('Module')}
                            {currentModule?.position} · {currentModule?.title}
                        </p>
                        <h1>{reading.title}</h1>
                        <p>
                            {t(
                                'Ce document reste accessible quand vous aurez validé le module.',
                            )}
                        </p>
                    </header>
                    <div className="course-pdf-tools">
                        <a
                            href={'/formation/lectures/' + reading.id + '/pdf'}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <ExternalLink size={16} aria-hidden />
                            {t('Ouvrir le PDF dans un nouvel onglet')}
                        </a>
                    </div>
                    <CoursePdfReader
                        url={'/formation/lectures/' + reading.id + '/pdf'}
                        title={reading.title}
                    />
                    {error && (
                        <p role="alert" className="text-destructive">
                            {error}
                        </p>
                    )}
                    <div className="course-reading-actions">
                        <button
                            type="button"
                            disabled={pending || completed}
                            onClick={() => void finish()}
                            className="course-next-button"
                        >
                            {completed ? (
                                <Check size={18} aria-hidden />
                            ) : (
                                <BookOpen size={18} aria-hidden />
                            )}
                            {completed
                                ? t('Lecture terminée')
                                : pending
                                  ? t('Enregistrement…')
                                  : t('J’ai terminé cette lecture')}
                        </button>
                        {next && (
                            <Link className="course-next-link" href={next.href}>
                                {t('Continuer')}
                                <ArrowRight size={17} aria-hidden />
                            </Link>
                        )}
                    </div>
                </article>
            </div>
        </main>
    );
}
Reading.layout = {
    breadcrumbs: [{ title: t('Ma formation'), href: '/formation' }],
};
