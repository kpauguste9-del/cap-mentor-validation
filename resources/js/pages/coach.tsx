import { t } from '@/lib/i18n';
import { Head, router } from '@inertiajs/react';
import { Volume2 } from 'lucide-react';
import type { FormEvent, KeyboardEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import PrivacyReminder from '@/components/privacy-reminder';
import { Button } from '@/components/ui/button';
import {
    Message,
    MessageAvatar,
    MessageContent,
    MessageHeader,
} from '@/components/ui/message';
import {
    MessageScroller,
    MessageScrollerButton,
    MessageScrollerContent,
    MessageScrollerItem,
    MessageScrollerProvider,
    MessageScrollerViewport,
} from '@/components/ui/message-scroller';
import { jsonRequest, RequestError } from '@/lib/json-request';

type Line = { role: 'user' | 'assistant'; text: string };

type Conversation = {
    id: string;
    revision: number;
    phase: 'accueil' | 'moment' | 'miroir' | 'alternatives' | 'synthese';
    step: number;
    messages: Line[];
    mirror: string | null;
    synthesis: {
        label: string;
        try: string;
        own: string;
        source: string;
    } | null;
    simulation: string | null;
};

const STEP_LABELS = [
    t('Votre journée'),
    t('Un moment'),
    t('Le miroir'),
    t('Vos pistes'),
];

export default function Coach({
    enabled,
    voice,
    training,
    steps,
    active,
}: {
    enabled: boolean;
    voice: boolean;
    training: boolean;
    steps: number;
    active: Conversation | null;
}) {
    const [run, setRun] = useState(active);
    const [draft, setDraft] = useState('');
    const [pending, setPending] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [stale, setStale] = useState(false);
    const audio = useRef<HTMLAudioElement | null>(null);

    useEffect(() => () => audio.current?.pause(), []);

    async function perform(action: () => Promise<void>) {
        setBusy(true);
        setError('');
        try {
            await action();
        } catch (failure) {
            setError(
                failure instanceof Error
                    ? failure.message
                    : t('Une erreur est survenue.'),
            );
            setStale(failure instanceof RequestError && failure.status === 409);
        } finally {
            setBusy(false);
        }
    }

    function start() {
        void perform(async () => {
            setRun(await jsonRequest<Conversation>('/coach', 'POST'));
            setDraft('');
        });
    }

    function send(event?: FormEvent) {
        event?.preventDefault();
        const text = draft.trim();
        if (!run || !text || busy) {
            return;
        }
        setPending(text);
        void perform(async () => {
            try {
                const next = await jsonRequest<Conversation>(
                    `/coach/${run.id}/reponse`,
                    'POST',
                    { revision: run.revision, text },
                );
                setRun(next);
                setDraft('');
            } finally {
                setPending(null);
            }
        });
    }

    function onKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
        if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
            send();
        }
    }

    function listen(index: number) {
        if (!run) {
            return;
        }
        audio.current?.pause();
        audio.current = new Audio(`/coach/${run.id}/audio/${index}`);
        audio.current.play().catch(() => {
            setError(
                t('La voix locale est indisponible. Le texte reste lisible.'),
            );
        });
    }

    function train() {
        if (!run) {
            return;
        }
        void perform(async () => {
            await jsonRequest<{ simulation: string }>(
                `/coach/${run.id}/entrainement`,
                'POST',
            );
            router.visit('/simulation');
        });
    }

    if (!enabled) {
        return (
            <main className="mx-auto w-full max-w-3xl space-y-4 p-5 md:p-12">
                <Head title={t('Coach réflexif')} />
                <h1 className="font-serif text-4xl">{t('Coach réflexif')}</h1>
                <p className="text-muted-foreground">
                    {t(
                        'Le coach n’est pas encore activé sur cet espace. L’équipe Cap Mission l’ouvrira après validation pédagogique.',
                    )}
                </p>
            </main>
        );
    }

    const finished = run?.phase === 'synthese';
    const lines: Line[] = run
        ? [
              ...run.messages,
              ...(pending ? [{ role: 'user' as const, text: pending }] : []),
          ]
        : [];

    return (
        <main className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-10">
            <Head title={t('Coach réflexif')} />
            <header className="space-y-2">
                <h1 className="font-serif text-3xl md:text-4xl">
                    {t('Coach réflexif')}
                </h1>
                <p className="max-w-prose text-muted-foreground">
                    {t(
                        'Racontez votre journée. Le coach vous pose quelques questions pour regarder un moment sous un autre angle. Il ne note rien et ne juge pas votre manière de faire.',
                    )}
                </p>
            </header>

            {!run ? (
                <section className="space-y-4 rounded-xl border p-5">
                    <h2 className="text-lg font-semibold">
                        {t('Un échange de cinq minutes')}
                    </h2>
                    <ol className="grid gap-2 text-sm text-muted-foreground sm:grid-cols-4">
                        {STEP_LABELS.map((label, index) => (
                            <li key={label}>
                                <span className="font-medium text-foreground">
                                    {index + 1}.
                                </span>{' '}
                                {label}
                            </li>
                        ))}
                    </ol>
                    <Button onClick={start} disabled={busy}>
                        {t('Commencer l’échange')}
                    </Button>
                    {error && (
                        <p role="alert" className="text-sm text-destructive">
                            {error}
                        </p>
                    )}
                </section>
            ) : (
                <>
                    <nav aria-label={t('Étapes de l’échange')}>
                        <ol className="flex gap-2 text-xs">
                            {STEP_LABELS.map((label, index) => (
                                <li
                                    key={label}
                                    aria-current={
                                        run.step === index ? 'step' : undefined
                                    }
                                    className={
                                        'flex-1 border-t-2 pt-2 ' +
                                        (run.step >= index
                                            ? 'border-primary text-foreground'
                                            : 'border-border text-muted-foreground')
                                    }
                                >
                                    {label}
                                </li>
                            ))}
                        </ol>
                        <p className="sr-only">
                            {t('Étape')}
                            {Math.min(run.step + 1, steps)} {t('sur')}
                            {steps}
                        </p>
                    </nav>

                    <section
                        aria-label={t('Conversation avec le coach')}
                        className="h-[min(60vh,560px)] min-h-80 overflow-hidden rounded-xl border bg-card"
                    >
                        <MessageScrollerProvider defaultScrollPosition="end">
                            <MessageScroller>
                                <MessageScrollerViewport
                                    aria-label={t('Messages')}
                                >
                                    <MessageScrollerContent className="gap-5 p-4">
                                        {lines.map((line, index) => (
                                            <MessageScrollerItem
                                                key={index}
                                                messageId={String(index)}
                                                scrollAnchor={
                                                    line.role === 'user'
                                                }
                                            >
                                                <Message
                                                    align={
                                                        line.role === 'user'
                                                            ? 'end'
                                                            : 'start'
                                                    }
                                                >
                                                    {line.role ===
                                                        'assistant' && (
                                                        <MessageAvatar className="size-8 bg-[#232323] text-xs font-semibold text-white">
                                                            {t('CM')}
                                                        </MessageAvatar>
                                                    )}
                                                    <MessageContent>
                                                        {line.role ===
                                                            'assistant' && (
                                                            <MessageHeader>
                                                                {t(
                                                                    'Coach Cap Mentor',
                                                                )}
                                                            </MessageHeader>
                                                        )}
                                                        <p
                                                            className={
                                                                'max-w-[85%] rounded-2xl px-4 py-3 leading-relaxed whitespace-pre-line ' +
                                                                (line.role ===
                                                                'user'
                                                                    ? 'bg-[#fcede5] text-[#232323]'
                                                                    : 'bg-muted')
                                                            }
                                                        >
                                                            {line.text}
                                                        </p>
                                                        {voice &&
                                                            line.role ===
                                                                'assistant' && (
                                                                <Button
                                                                    variant="ghost"
                                                                    size="sm"
                                                                    className="w-fit"
                                                                    onClick={() =>
                                                                        listen(
                                                                            index,
                                                                        )
                                                                    }
                                                                >
                                                                    <Volume2 />
                                                                    {t(
                                                                        'Écouter',
                                                                    )}
                                                                </Button>
                                                            )}
                                                    </MessageContent>
                                                </Message>
                                            </MessageScrollerItem>
                                        ))}
                                        {pending && (
                                            <MessageScrollerItem messageId="pending">
                                                <p
                                                    role="status"
                                                    className="text-sm text-muted-foreground"
                                                >
                                                    {t(
                                                        'Le coach prépare sa question…',
                                                    )}
                                                </p>
                                            </MessageScrollerItem>
                                        )}
                                    </MessageScrollerContent>
                                </MessageScrollerViewport>
                                <MessageScrollerButton />
                            </MessageScroller>
                        </MessageScrollerProvider>
                    </section>

                    {error && (
                        <div
                            role="alert"
                            className="flex flex-wrap items-center gap-3 text-sm text-destructive"
                        >
                            <span>{error}</span>
                            {stale && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => router.reload()}
                                >
                                    {t('Recharger la conversation')}
                                </Button>
                            )}
                        </div>
                    )}

                    {!finished ? (
                        <form className="space-y-2" onSubmit={send}>
                            <PrivacyReminder id="coach-privacy-reminder" />
                            <label
                                htmlFor="coach-reply"
                                className="text-sm font-medium"
                            >
                                {t('Votre réponse')}
                            </label>
                            <textarea
                                id="coach-reply"
                                className="block w-full rounded-lg border bg-background p-3"
                                rows={3}
                                maxLength={1500}
                                value={draft}
                                onChange={(event) =>
                                    setDraft(event.target.value)
                                }
                                onKeyDown={onKeyDown}
                                aria-describedby="coach-reply-hint coach-privacy-reminder"
                                required
                            />
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <p
                                    id="coach-reply-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    {t(
                                        'Ctrl + Entrée pour envoyer. Évitez les noms d’élèves et de familles.',
                                    )}
                                </p>
                                <Button
                                    type="submit"
                                    disabled={busy || draft.trim().length < 2}
                                >
                                    {t('Envoyer ma réponse')}
                                </Button>
                            </div>
                        </form>
                    ) : (
                        run.synthesis && (
                            <section className="space-y-4 rounded-xl border p-5">
                                <h2 className="text-lg font-semibold">
                                    {t('Ce que vous emportez')}
                                </h2>
                                {run.synthesis.own && (
                                    <div>
                                        <h3 className="text-sm font-medium text-muted-foreground">
                                            {t('Votre piste')}
                                        </h3>
                                        <p>« {run.synthesis.own} »</p>
                                    </div>
                                )}
                                <div>
                                    <h3 className="text-sm font-medium text-muted-foreground">
                                        {t('Le miroir «')}
                                        {run.synthesis.label} »
                                    </h3>
                                    <p>{run.synthesis.try}</p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {t('Inspiré de')}
                                        {run.synthesis.source}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-3">
                                    {training && (
                                        <Button onClick={train} disabled={busy}>
                                            {run.simulation
                                                ? t(
                                                      'Reprendre ma situation d’entraînement',
                                                  )
                                                : t('M’entraîner sur ce geste')}
                                        </Button>
                                    )}
                                    <Button
                                        variant="outline"
                                        onClick={start}
                                        disabled={busy}
                                    >
                                        {t('Commencer un nouvel échange')}
                                    </Button>
                                </div>
                                {busy && training && (
                                    <p
                                        role="status"
                                        className="text-sm text-muted-foreground"
                                    >
                                        {t(
                                            'Préparation d’une situation sur le moteur local…',
                                        )}
                                    </p>
                                )}
                            </section>
                        )
                    )}
                </>
            )}
        </main>
    );
}

Coach.layout = {
    breadcrumbs: [{ title: t('Coach réflexif'), href: '/coach' }],
};
