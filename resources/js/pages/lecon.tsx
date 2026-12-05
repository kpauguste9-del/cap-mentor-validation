import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, BookOpen, Check, Play } from 'lucide-react';
import { useRef, useState } from 'react';
import CourseOutline, { completeCourseItem } from '@/components/course-outline';
import type { CourseModule } from '@/components/course-outline';
import { jsonRequest } from '@/lib/json-request';

type Lesson = {
    id: number;
    title: string;
    module: string;
    moduleId: number | null;
    objective: string;
    transcript: string;
    transcriptLabel: string;
    hasVideo: boolean;
    completed: boolean;
    readings: { id: number; title: string }[];
};
export default function Lecon({
    lesson,
    seconds,
    modules: initialModules = [],
}: {
    lesson: Lesson;
    seconds: number;
    modules?: CourseModule[];
}) {
    const [modules, setModules] = useState(initialModules);
    const [completed, setCompleted] = useState(lesson.completed);
    const [status, setStatus] = useState('');
    const [finishing, setFinishing] = useState(false);
    const video = useRef<HTMLVideoElement>(null);
    const pending = useRef(false);
    const pendingCompletion = useRef(false);
    const last = useRef(seconds);
    const currentModule = modules.find(
        (module) => module.id === lesson.moduleId,
    );
    const items = currentModule?.items ?? [];
    const next =
        items[items.findIndex((item) => item.id === 'video-' + lesson.id) + 1];
    async function save(time: number, finish = false): Promise<void> {
        const position = Math.max(0, Math.floor(time));
        if (finish) {
            pendingCompletion.current = true;
            setFinishing(true);
        }
        if (
            pending.current ||
            (position === last.current && !pendingCompletion.current)
        )
            return;
        pending.current = true;
        const markComplete = pendingCompletion.current;
        pendingCompletion.current = false;
        if (markComplete) setFinishing(true);
        try {
            await jsonRequest(
                '/formation/' + lesson.id + '/progression',
                'PUT',
                { seconds: position, completed: markComplete },
            );
            last.current = position;
            if (markComplete) {
                setCompleted(true);
                setModules((current) =>
                    completeCourseItem(current, 'video-' + lesson.id),
                );
            }
            setStatus(
                markComplete
                    ? t(
                          'Capsule terminée. Vous pouvez la revoir à tout moment.',
                      )
                    : t('Position de lecture enregistrée.'),
            );
        } catch {
            setStatus(
                t(
                    'L’enregistrement a échoué. Réessayez avant de quitter cette page.',
                ),
            );
        } finally {
            pending.current = false;
            setFinishing(false);
            if (pendingCompletion.current)
                void save(video.current?.currentTime ?? position, true);
        }
    }
    return (
        <main className="course-page">
            <Head title={lesson.title} />
            <div className="course-page-heading">
                <Link href="/formation">{t('Ma formation')}</Link>
                <span>{t('Capsule vidéo')}</span>
            </div>
            <div className="course-layout">
                {modules.length > 0 && (
                    <CourseOutline
                        modules={modules}
                        current={'video-' + lesson.id}
                        moduleId={lesson.moduleId}
                    />
                )}
                <article className="course-content">
                    <header>
                        <p className="course-eyebrow">
                            <Play size={15} aria-hidden />
                            {lesson.module}
                        </p>
                        <h1>{lesson.title}</h1>
                        <p>{lesson.objective}</p>
                    </header>
                    {lesson.hasVideo && (
                        <>
                            <video
                                ref={video}
                                controls
                                playsInline
                                preload="metadata"
                                className="course-video"
                                src={'/formation/' + lesson.id + '/video'}
                                onLoadedMetadata={(event) => {
                                    event.currentTarget.currentTime = Math.min(
                                        seconds,
                                        event.currentTarget.duration || seconds,
                                    );
                                }}
                                onTimeUpdate={(event) => {
                                    if (
                                        Math.abs(
                                            event.currentTarget.currentTime -
                                                last.current,
                                        ) >= 5
                                    )
                                        void save(
                                            event.currentTarget.currentTime,
                                        );
                                }}
                                onPause={(event) =>
                                    void save(event.currentTarget.currentTime)
                                }
                                onEnded={(event) =>
                                    void save(
                                        event.currentTarget.currentTime,
                                        true,
                                    )
                                }
                            />
                            <div className="course-reading-actions">
                                <button
                                    type="button"
                                    className="course-finish"
                                    disabled={completed || finishing}
                                    onClick={() =>
                                        void save(
                                            video.current?.currentTime ??
                                                seconds,
                                            true,
                                        )
                                    }
                                >
                                    {completed ? (
                                        <Check size={17} aria-hidden />
                                    ) : (
                                        <Play size={17} aria-hidden />
                                    )}
                                    {completed
                                        ? t('Capsule terminée')
                                        : finishing
                                          ? t('Enregistrement…')
                                          : t('Marquer comme terminé')}
                                </button>
                                {next && (
                                    <Link
                                        className="course-next-link"
                                        href={next.href}
                                    >
                                        {t('Continuer')}
                                        <ArrowRight size={17} aria-hidden />
                                    </Link>
                                )}
                            </div>
                            <p className="course-save-status" role="status">
                                {status}
                            </p>
                        </>
                    )}
                    {lesson.readings?.length > 0 && (
                        <section className="course-related">
                            <h2>{t('Pour approfondir')}</h2>
                            <p>
                                {t(
                                    'Les lectures associées à cette capsule restent à votre disposition.',
                                )}
                            </p>
                            {lesson.readings.map((reading) => (
                                <Link
                                    key={reading.id}
                                    href={'/formation/lectures/' + reading.id}
                                >
                                    <BookOpen size={19} aria-hidden />
                                    <span>
                                        {reading.title}
                                        <small>{t('Lecture · PDF')}</small>
                                    </span>
                                    <ArrowRight size={17} aria-hidden />
                                </Link>
                            ))}
                        </section>
                    )}
                    <details className="course-transcript">
                        <summary>
                            {lesson.transcriptLabel || t('Transcription')}
                        </summary>
                        <div>{lesson.transcript}</div>
                    </details>
                </article>
            </div>
        </main>
    );
}
Lecon.layout = {
    breadcrumbs: [{ title: t('Ma formation'), href: '/formation' }],
};
