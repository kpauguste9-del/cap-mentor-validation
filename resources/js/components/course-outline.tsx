import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import {
    BookOpen,
    Check,
    ChevronDown,
    ClipboardCheck,
    LockKeyhole,
    Play,
    X,
} from 'lucide-react';
import { useState } from 'react';

export type CourseItem = {
    id: string;
    type: 'video' | 'reading' | 'quiz';
    title: string;
    href: string;
    completed: boolean;
};
export type CourseModule = {
    id: number;
    title: string;
    summary: string;
    position: number;
    locked: boolean;
    passed: boolean;
    items: CourseItem[];
    videoCount: number;
    readingCount: number;
    href: string;
    completedCount: number;
    passScore: number;
};
export function completeCourseItem(modules: CourseModule[], id: string) {
    return modules.map((module) => {
        const items = module.items.map((item) =>
            item.id === id ? { ...item, completed: true } : item,
        );
        return {
            ...module,
            items,
            completedCount: items.filter((item) => item.completed).length,
        };
    });
}
export default function CourseOutline({
    modules,
    current,
    moduleId,
}: {
    modules: CourseModule[];
    current: string;
    moduleId: number | null;
}) {
    const [open, setOpen] = useState(false);
    return (
        <aside className="course-outline">
            <h2 className="hidden lg:block">{t('Votre programme')}</h2>
            <button
                type="button"
                className="course-outline-toggle lg:hidden"
                aria-expanded={open}
                aria-controls="course-programme"
                onClick={() => setOpen(!open)}
            >
                {open ? t('Masquer le programme') : t('Voir le programme')}
                {open ? (
                    <X size={17} aria-hidden />
                ) : (
                    <ChevronDown size={17} aria-hidden />
                )}
            </button>
            <nav
                id="course-programme"
                aria-label={t('Programme de formation')}
                className={(open ? 'block' : 'hidden') + ' lg:block'}
            >
                {modules.map((module) => (
                    <details
                        key={module.id}
                        open={module.id === moduleId}
                        className="course-outline-module"
                    >
                        <summary>
                            <span
                                className={
                                    'course-module-number ' +
                                    (module.passed ? 'is-complete' : '')
                                }
                            >
                                {module.passed ? (
                                    <Check size={15} aria-hidden />
                                ) : (
                                    module.position
                                )}
                            </span>
                            <span>
                                <small>
                                    {t('Module')}
                                    {module.position}
                                </small>
                                <strong>{module.title}</strong>
                            </span>
                            {module.locked ? (
                                <LockKeyhole
                                    size={15}
                                    aria-label={t('Module verrouillé')}
                                />
                            ) : (
                                <ChevronDown size={15} aria-hidden />
                            )}
                        </summary>
                        <ol>
                            {module.items.map((item) => {
                                const Icon = item.completed
                                    ? Check
                                    : item.type === 'video'
                                      ? Play
                                      : item.type === 'reading'
                                        ? BookOpen
                                        : ClipboardCheck;
                                const content = (
                                    <>
                                        <Icon size={15} aria-hidden />
                                        <span>
                                            <small>
                                                {item.type === 'video'
                                                    ? t('Vidéo')
                                                    : item.type === 'reading'
                                                      ? t('Lecture')
                                                      : t('Quiz')}
                                            </small>
                                            {item.title}
                                        </span>
                                        {item.completed && (
                                            <span className="sr-only">
                                                {t('Terminé')}
                                            </span>
                                        )}
                                    </>
                                );
                                return (
                                    <li key={item.id}>
                                        {module.locked ? (
                                            <span
                                                className="course-step-locked"
                                                aria-disabled="true"
                                            >
                                                {content}
                                            </span>
                                        ) : (
                                            <Link
                                                href={item.href}
                                                aria-current={
                                                    current === item.id
                                                        ? 'page'
                                                        : undefined
                                                }
                                                onClick={() => setOpen(false)}
                                            >
                                                {content}
                                            </Link>
                                        )}
                                    </li>
                                );
                            })}
                        </ol>
                        {module.locked && (
                            <p className="course-lock-note">
                                {t(
                                    'Validez le quiz précédent pour ouvrir ce module.',
                                )}
                            </p>
                        )}
                    </details>
                ))}
            </nav>
            <Link className="course-outline-back" href="/formation">
                {t('Retour à ma formation')}
            </Link>
        </aside>
    );
}
