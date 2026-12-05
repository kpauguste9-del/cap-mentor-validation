import { t } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';
import { Library, MessageCircleHeart, RotateCcw } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import AgentChat from '@/components/agent-chat';
import type { AgentMessage } from '@/components/agent-chat';
import { Passage } from '@/components/math-text';
import { jsonRequest, RequestError } from '@/lib/json-request';

type Thread = { id: string; revision: number; messages: AgentMessage[] };
type Choice = 'mentor' | 'documentaliste';
type Persona = { name: string; domain: string; tone: string };

export default function Mentor({
    thread,
    personas,
    eef,
}: {
    thread: Thread | null;
    personas: Record<Choice, Persona>;
    eef?: { documents: number; passages: number } | null;
}) {
    const [current, setCurrent] = useState(thread);
    const [messages, setMessages] = useState(thread?.messages ?? []);
    const [pending, setPending] = useState(false);
    const busy = useRef(false);
    const [error, setError] = useState('');
    const [conflict, setConflict] = useState(false);
    const [choice, setChoice] = useState<Choice | ''>('');
    const [focus, setFocus] = useState<{ message: number; n: number } | null>(
        null,
    );
    const last = messages.findLastIndex((m) => m.role === 'assistant');
    const sources = messages[focus?.message ?? last]?.sources ?? [];
    useEffect(() => {
        setCurrent(thread);
        setMessages(thread?.messages ?? []);
        setConflict(false);
        setError('');
    }, [thread]);

    async function ask(question: string) {
        if (busy.current || conflict) return false;
        busy.current = true;
        setPending(true);
        setError('');
        setMessages((previous) => [
            ...previous,
            { role: 'user', text: question },
        ]);
        try {
            const result = await jsonRequest<Thread>(
                '/mentor/questions',
                'POST',
                {
                    question,
                    thread: current?.id ?? null,
                    revision: current?.revision ?? 0,
                    context: 'tableau',
                    agent: choice || null,
                },
            );
            setCurrent(result);
            setMessages(result.messages);
            setFocus(null);
            return true;
        } catch (cause) {
            setMessages((previous) => previous.slice(0, -1));
            if (
                cause instanceof RequestError &&
                (cause.status === 409 || cause.status === 404)
            )
                setConflict(true);
            setError(
                cause instanceof Error
                    ? cause.message
                    : t('Connexion interrompue. Votre texte est conservé.'),
            );
            return false;
        } finally {
            busy.current = false;
            setPending(false);
        }
    }

    async function reset() {
        if (!current || busy.current) return;
        busy.current = true;
        setPending(true);
        try {
            await jsonRequest('/mentor/conversation', 'DELETE', {
                thread: current.id,
                revision: current.revision,
            });
            setCurrent(null);
            setMessages([]);
            setFocus(null);
            setError('');
            setConflict(false);
        } catch (cause) {
            setError(
                cause instanceof Error
                    ? cause.message
                    : t('Suppression impossible. Réessayez.'),
            );
            if (
                cause instanceof RequestError &&
                [404, 409].includes(cause.status)
            )
                setConflict(true);
        } finally {
            busy.current = false;
            setPending(false);
        }
    }

    return (
        <main className="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-5 p-4 md:p-8">
            <Head title={t('Mon mentor')} />
            <header className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p className="text-sm font-bold text-cap-orange-deep">
                        {t('Votre espace de dialogue')}
                    </p>
                    <h1 className="mt-1 text-3xl font-extrabold tracking-tight">
                        {t('Un pas concret pour votre prochain cours.')}
                    </h1>
                    <p className="mt-2 max-w-2xl text-sm text-muted-foreground">
                        {t(
                            'Racontez une situation ou posez une question sur vos documents. Le Mentor et le Documentaliste vous accompagnent dans le même espace.',
                        )}
                    </p>
                    {eef && <p className="mt-2 text-xs font-semibold text-cap-blue">{t('Référentiel EEF')} · {eef.documents} {t('documents')} · {eef.passages} {t('passages indexés')}<br />{t('Le mentor s’appuie sur ces fiches et cite ses sources. Sans passage pertinent, il ne complète pas avec une réponse générale.')}</p>}
                </div>
                <button
                    type="button"
                    onClick={() => void reset()}
                    disabled={pending || !current}
                    className="inline-flex items-center gap-2 rounded-full border border-cap-line bg-card px-4 py-2 text-sm font-bold disabled:opacity-50"
                >
                    <RotateCcw size={15} aria-hidden />
                    {t('Effacer l’échange')}
                </button>
            </header>
            <div className="flex flex-wrap items-center gap-3">
                <label
                    htmlFor="mentor-choice"
                    className="text-sm font-semibold"
                >
                    {t('Échanger avec')}
                </label>
                <select
                    id="mentor-choice"
                    value={choice}
                    disabled={pending}
                    onChange={(event) =>
                        setChoice(event.target.value as Choice | '')
                    }
                    className="rounded-lg border border-cap-line bg-card px-3 py-2 text-sm"
                >
                    <option value="">{t('Choisir selon ma question')}</option>
                    {Object.entries(personas).map(([key, persona]) => (
                        <option key={key} value={key}>
                            {persona.name}
                        </option>
                    ))}
                </select>
                {choice && (
                    <p className="text-sm text-muted-foreground">
                        {personas[choice].domain}
                    </p>
                )}
            </div>
            {error && (
                <div
                    role="alert"
                    className="rounded-xl border border-destructive/30 bg-card p-3 text-sm"
                >
                    <p>{error}</p>
                    {conflict && (
                        <button
                            type="button"
                            onClick={() => router.reload()}
                            className="mt-2 font-bold text-cap-blue underline"
                        >
                            {t('Recharger la conversation')}
                        </button>
                    )}
                </div>
            )}
            <div className="grid gap-4 lg:h-[calc(100dvh-20rem)] lg:min-h-[36rem] lg:grid-cols-[minmax(0,1fr)_300px]">
                <section
                    aria-label={t('Mon échange')}
                    className="cap-panel h-[38rem] min-h-0 overflow-hidden lg:h-full"
                >
                    <AgentChat
                        messages={messages}
                        pending={pending}
                        onAsk={ask}
                        onCite={(message, n) => setFocus({ message, n })}
                        placeholder={eef ? t('Comment aider un élève à planifier son travail ?') : t('Un parent s’inquiète des progrès de son enfant…')}
                        suggestions={(eef ? [
                            'Comment aider un élève à planifier son travail ?',
                            'Comment réduire mon aide pour développer l’autonomie ?',
                            'Comment enseigner une stratégie de métacognition ?',
                        ] : [
                            'Un parent me dit que son enfant ne progresse pas.',
                            'Mon élève perd confiance. Comment ouvrir la séance ?',
                            'Que dit mon cours sur la dérivée d’un produit ?',
                        ]).map((label) => t(label))}
                        empty={
                            <>
                                <MessageCircleHeart
                                    className="mx-auto mb-4 text-cap-orange"
                                    size={32}
                                    aria-hidden
                                />
                                <h2 className="text-xl font-extrabold">
                                    {t(
                                        'Qu’aimeriez-vous travailler aujourd’hui ?',
                                    )}
                                </h2>
                                <p className="mt-2 text-sm text-muted-foreground">
                                    {t(
                                        'Une situation vécue, une séance à préparer ou un passage à retrouver dans votre bibliothèque.',
                                    )}
                                </p>
                            </>
                        }
                        footer={
                            <p className="mt-2 text-xs text-muted-foreground">
                                {t(
                                    'Échange privé. Évitez les noms d’élèves et de familles. Les réponses peuvent être imparfaites : vérifiez les sources et adaptez les pistes à votre situation.',
                                )}
                            </p>
                        }
                    />
                </section>
                <aside
                    aria-label={t('Sources de la réponse')}
                    className="cap-panel min-h-0 overflow-auto p-4"
                >
                    <h2 className="flex items-center gap-2 font-extrabold">
                        <Library size={18} aria-hidden />
                        {t('Sources de la réponse')}
                    </h2>
                    {sources.length ? (
                        <ol className="mt-4 grid gap-3">
                            {sources.map((source) => (
                                <li
                                    key={source.n}
                                    className={
                                        'rounded-xl border p-3 ' +
                                        (focus?.n === source.n
                                            ? 'border-cap-blue bg-cap-blue/5'
                                            : 'border-cap-line')
                                    }
                                >
                                    <h3 className="text-sm font-bold">
                                        [{source.n}] {source.title}
                                    </h3>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {source.heading}
                                    </p>
                                    {source.corpus === 'eef' && <div className="mt-2 space-y-1 text-xs text-muted-foreground"><p>{t('Score de pertinence BM25')} : {source.score.toFixed(2)}</p><p>{t('Ce score classe les passages ; il ne mesure pas la véracité de la réponse.')}</p>{source.url && <a className="text-cap-blue underline" href={source.url} target="_blank" rel="noreferrer">{t('Ouvrir le PDF à cette page')}</a>}</div>}
                                    <div className="mt-3 text-sm">
                                        <Passage text={source.excerpt} />
                                    </div>
                                </li>
                            ))}
                        </ol>
                    ) : (
                        <p className="mt-3 text-sm text-muted-foreground">
                            {t(
                                'Les passages de vos documents apparaîtront ici lorsqu’ils serviront à une réponse.',
                            )}
                        </p>
                    )}
                    <Link
                        href="/bibliotheque"
                        className="mt-5 inline-block text-sm font-bold text-cap-blue underline"
                    >
                        {t('Gérer mes documents')}
                    </Link>
                </aside>
            </div>
        </main>
    );
}

Mentor.layout = { breadcrumbs: [{ title: t('Mon mentor'), href: '/mentor' }] };
