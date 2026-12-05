import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Check, ClipboardCheck, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import CourseOutline from '@/components/course-outline';
import type { CourseModule } from '@/components/course-outline';
import { jsonRequest } from '@/lib/json-request';

type Option = { id: string; text: string };
type Question = { id: string; prompt: string; options: Option[] };
type Feedback = Question & {
    selected: string;
    correct: string;
    explanation: string;
    page: number | null;
    sourceHref: string | null;
};
type Result = {
    score: number;
    passed: boolean;
    passScore: number;
    alreadyValidated: boolean;
    feedback: Feedback[];
    next: { title: string; href: string } | null;
    modules: CourseModule[];
};
type Quiz = {
    moduleId: number;
    title: string;
    version: number;
    passScore: number;
    questions: Question[];
    passed: boolean;
    bestScore: number | null;
    attemptCount: number;
};

export default function FormationQuiz({
    quiz,
    modules: initialModules,
}: {
    quiz: Quiz;
    modules: CourseModule[];
}) {
    const [modules, setModules] = useState(initialModules);
    const [answers, setAnswers] = useState<Record<string, string>>({});
    const [result, setResult] = useState<Result | null>(null);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const validated =
        quiz.passed ||
        modules.some(
            (module) => module.id === quiz.moduleId && module.passed,
        ) ||
        result?.alreadyValidated;
    async function submit(event: React.FormEvent) {
        event.preventDefault();
        if (pending) return;
        setPending(true);
        setError('');
        try {
            const response = await jsonRequest<Result>(
                '/formation/modules/' + quiz.moduleId + '/quiz',
                'POST',
                { version: quiz.version, answers },
            );
            setResult(response);
            setModules(response.modules);
        } catch (cause) {
            setError(
                cause instanceof Error
                    ? cause.message
                    : t(
                          'Votre tentative n’a pas pu être enregistrée. Vos choix sont conservés.',
                      ),
            );
        } finally {
            setPending(false);
        }
    }
    return (
        <main className="course-page">
            <Head title={t('Quiz — ') + quiz.title} />
            <div className="course-page-heading">
                <Link href="/formation">{t('Ma formation')}</Link>
                <span>
                    {t('Quiz d’entraînement · version')}
                    {quiz.version}
                </span>
            </div>
            <div className="course-layout">
                <CourseOutline
                    modules={modules}
                    current={'quiz-' + quiz.moduleId}
                    moduleId={quiz.moduleId}
                />
                <article className="course-content">
                    <header>
                        <p className="course-eyebrow">
                            <ClipboardCheck size={15} aria-hidden />
                            {t('Valider mon module')}
                        </p>
                        <h1>{quiz.title}</h1>
                        <p>
                            {quiz.questions.length} {t('questions. Obtenez')}{' '}
                            {quiz.passScore}{' '}
                            {t(
                                '% pour débloquer le module suivant. Vous pouvez réessayer autant de fois que nécessaire.',
                            )}
                        </p>
                    </header>
                    {validated && (
                        <p className="course-success-note">
                            <Check size={18} aria-hidden />
                            {t(
                                'Module déjà validé : vos accès et vos acquis restent conservés.',
                            )}
                        </p>
                    )}
                    {quiz.bestScore !== null && !result && (
                        <p className="course-previous-score">
                            {t('Meilleur résultat :')}
                            {quiz.bestScore} % · {quiz.attemptCount}{' '}
                            {t('tentative')}
                            {quiz.attemptCount > 1 ? 's' : ''}
                        </p>
                    )}
                    {error && (
                        <p role="alert" className="course-error">
                            {error}
                        </p>
                    )}
                    {!result ? (
                        <form
                            onSubmit={(event) => void submit(event)}
                            className="course-quiz-form"
                        >
                            {quiz.questions.map((question, index) => (
                                <fieldset key={question.id} disabled={pending}>
                                    <legend>
                                        <span>
                                            {String(index + 1).padStart(2, '0')}
                                        </span>
                                        {question.prompt}
                                    </legend>
                                    <div>
                                        {question.options.map((option) => (
                                            <label
                                                key={option.id}
                                                className={
                                                    answers[question.id] ===
                                                    option.id
                                                        ? 'is-selected'
                                                        : ''
                                                }
                                            >
                                                <input
                                                    type="radio"
                                                    required
                                                    name={question.id}
                                                    value={option.id}
                                                    checked={
                                                        answers[question.id] ===
                                                        option.id
                                                    }
                                                    onChange={() =>
                                                        setAnswers(
                                                            (current) => ({
                                                                ...current,
                                                                [question.id]:
                                                                    option.id,
                                                            }),
                                                        )
                                                    }
                                                />
                                                <span>{option.text}</span>
                                            </label>
                                        ))}
                                    </div>
                                </fieldset>
                            ))}
                            <button
                                type="submit"
                                className="course-next-button"
                                disabled={pending}
                            >
                                {pending
                                    ? t('Correction en cours…')
                                    : t('Valider mes réponses')}
                                <ArrowRight size={18} aria-hidden />
                            </button>
                        </form>
                    ) : (
                        <section
                            className="course-quiz-result"
                            aria-label={t('Résultat du quiz')}
                        >
                            <div
                                className={
                                    'course-result-banner ' +
                                    (result.passed ? 'is-passed' : '')
                                }
                            >
                                <span>{result.score} %</span>
                                <div>
                                    <h2>
                                        {result.passed
                                            ? t('Module validé !')
                                            : t(
                                                  'Encore un pas pour valider ce module.',
                                              )}
                                    </h2>
                                    <p>
                                        {result.passed
                                            ? result.next
                                                ? t(
                                                      'Le module suivant est débloqué. Vous pourrez toujours revenir à celui-ci.',
                                                  )
                                                : t(
                                                      'Vous avez validé les modules actuellement disponibles. Tous restent accessibles en révision.',
                                                  )
                                            : t(
                                                  'Relisez les explications et les passages proposés, puis réessayez à votre rythme.',
                                              )}
                                    </p>
                                </div>
                            </div>
                            <ol className="course-feedback">
                                {result.feedback.map((question, index) => (
                                    <li key={question.id}>
                                        <p className="course-feedback-state">
                                            {question.selected ===
                                            question.correct
                                                ? t('Bonne réponse')
                                                : t('À revoir')}{' '}
                                            {t('· Question')}
                                            {index + 1}
                                        </p>
                                        <h3>{question.prompt}</h3>
                                        <p className="course-feedback-correct">
                                            {t('Réponse :')}{' '}
                                            {
                                                question.options.find(
                                                    (option) =>
                                                        option.id ===
                                                        question.correct,
                                                )?.text
                                            }
                                        </p>
                                        <p>{question.explanation}</p>
                                        {question.sourceHref && (
                                            <a
                                                href={question.sourceHref}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                {t('Relire la fiche · page')}{' '}
                                                {question.page}
                                            </a>
                                        )}
                                    </li>
                                ))}
                            </ol>
                            <div className="course-result-actions">
                                {result.next && (
                                    <Link
                                        className="course-next-button"
                                        href={result.next.href}
                                    >
                                        {t('Continuer :')}
                                        {result.next.title}
                                        <ArrowRight size={18} aria-hidden />
                                    </Link>
                                )}
                                <button
                                    type="button"
                                    className="course-retry"
                                    onClick={() => {
                                        setResult(null);
                                        setAnswers({});
                                        setError('');
                                    }}
                                >
                                    <RotateCcw size={16} aria-hidden />
                                    {t('Revoir le quiz')}
                                </button>
                                <Link href="/formation">
                                    {t('Retour à ma formation')}
                                </Link>
                            </div>
                        </section>
                    )}
                </article>
            </div>
        </main>
    );
}
FormationQuiz.layout = {
    breadcrumbs: [{ title: t('Ma formation'), href: '/formation' }],
};
