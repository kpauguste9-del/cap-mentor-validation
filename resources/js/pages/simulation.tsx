import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import PrivacyReminder from '@/components/privacy-reminder';
import { Button } from '@/components/ui/button';

type Emotion = 'reserved' | 'worried' | 'open';

type Line = {
    role: 'user' | 'assistant';
    text: string;
    emotion?: Emotion;
    speaker?: 'sami' | 'yassine' | 'ines' | 'group';
    addressee?: string;
};

type Review = {
    criteria: { key: string; label: string; advice: string; quote: string }[];
    exercise: string;
};

type GroupStudent = {
    id: string;
    name: string;
    role: string;
    understanding: number;
    engagement: number;
    confidence: number;
    frustration: number;
    interventions: number;
};
type GroupState = {
    goal: string;
    turn: number;
    students: GroupStudent[];
    controller?: { kind: string; version: string };
    generation_mode?: string;
};

type Simulation = {
    id: string;
    character: string;
    messages: Line[];
    revision: number;
    review: Review | null;
    maxTurns: number;
    scenario: Scenario | null;
    suggestion: Scenario | null;
    group?: GroupState | null;
};

type Character = { name: string; role: string; scenario: string };
type Scenario = Character & {
    title: string;
    voice?: string;
    focus_label: string;
    success: string;
};

async function request<T>(
    url: string,
    method: string,
    data?: object,
): Promise<T> {
    const token = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='));
    const result = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(token?.slice(11) ?? ''),
        },
        body: data ? JSON.stringify(data) : undefined,
    });

    if (result.status === 204) {
        return undefined as T;
    }

    const payload = await result.json();
    if (!result.ok) {
        throw new Error(payload.message || t('La requête a échoué.'));
    }

    return payload as T;
}

type FieldScenario = {
    title: string;
    name: string;
    role: string;
    scenario: string;
    theme: string;
    evidence: string;
    focus: 'ecoute' | 'clarte' | 'suite';
};

const FOCUS_LABELS = {
    ecoute: [t('Écoute'), 'var(--cap-blue)'],
    clarte: [t('Clarté'), 'var(--cap-green)'],
    suite: [t('Prochaine étape'), 'var(--cap-purple)'],
} as const;

export default function SimulationPage({
    enabled,
    characters,
    fieldScenarios = {},
    groupGoals = {},
    active,
    suggestedScenario = null,
    voiceEnabled = true,
}: {
    enabled: boolean;
    characters: Record<string, Character>;
    fieldScenarios?: Record<string, FieldScenario>;
    groupGoals?: Record<string, string>;
    active: Simulation | null;
    suggestedScenario?: string | null;
    voiceEnabled?: boolean;
}) {
    const [run, setRun] = useState(active);
    const [draft, setDraft] = useState('');
    const [groupGoal, setGroupGoal] = useState('participation');
    const [addressee, setAddressee] = useState('all');
    const [busy, setBusy] = useState(false);
    const [elapsed, setElapsed] = useState(0);
    const [error, setError] = useState('');
    const [audioError, setAudioError] = useState('');
    const [playing, setPlaying] = useState<number | null>(null);
    const [choosing, setChoosing] = useState(false);
    const audioLevel = useRef<HTMLSpanElement>(null);
    const player = useRef<{
        audio: HTMLAudioElement;
        context: AudioContext;
        analyser: AnalyserNode;
        frame: number;
    } | null>(null);

    useEffect(
        () => () => {
            const current = player.current;
            if (current) {
                cancelAnimationFrame(current.frame);
                current.audio.pause();
                current.audio.removeAttribute('src');
                current.audio.load();
                void current.context.close();
            }
            player.current = null;
        },
        [],
    );

    const character = run ? (run.scenario ?? characters[run.character]) : null;
    const last =
        run?.messages.findLastIndex((line) => line.role === 'assistant') ?? -1;
    const visibleLine = run?.messages[playing ?? last];
    const showingChild = visibleLine?.speaker === 'sami';
    const portraitPosition =
        showingChild || (run?.character === 'yassine' && !run.scenario)
            ? '100%'
            : run?.character === 'yassine'
              ? '50%'
              : '0%';
    const turns = run ? (run.messages.length - 1) / 2 : 0;
    const base = run ? '/simulation/' + run.id : '/simulation';
    const showCards = enabled && (!run || choosing);

    function stopPlayback() {
        const current = player.current;
        if (current) {
            current.audio.pause();
            cancelAnimationFrame(current.frame);
        }
        if (audioLevel.current) {
            audioLevel.current.style.transform = 'scaleY(0.45)';
        }
        setPlaying(null);
    }

    // Initialize AudioContext from the explicit listening action to satisfy browser autoplay policy.
    function preparePlayback() {
        if (!player.current) {
            const audio = new Audio();
            const context = new AudioContext();
            const analyser = context.createAnalyser();
            analyser.fftSize = 256;
            context.createMediaElementSource(audio).connect(analyser);
            analyser.connect(context.destination);
            audio.addEventListener('ended', stopPlayback);
            player.current = { audio, context, analyser, frame: 0 };
        }
        return player.current;
    }

    async function listen(index: number, url = base) {
        if (!voiceEnabled) return;
        stopPlayback();
        setAudioError('');
        try {
            const current = preparePlayback();
            await current.context.resume();
            current.audio.src = url + '/audio/' + index;
            await current.audio.play();
            setPlaying(index);
            const samples = new Uint8Array(current.analyser.fftSize);
            function animate() {
                if (!current) {
                    return;
                }
                current.analyser.getByteTimeDomainData(samples);
                const rms = Math.sqrt(
                    samples.reduce(
                        (sum, sample) => sum + ((sample - 128) / 128) ** 2,
                        0,
                    ) / samples.length,
                );
                if (audioLevel.current) {
                    audioLevel.current.style.transform =
                        'scaleY(' + Math.min(1.5, 0.35 + rms * 6) + ')';
                }
                current.frame = requestAnimationFrame(animate);
            }
            animate();
        } catch (failure) {
            if (
                failure instanceof DOMException &&
                failure.name === 'AbortError'
            ) {
                return;
            }
            setAudioError(
                t('La lecture a échoué. Réessayez avec le bouton Écouter.'),
            );
        }
    }

    useEffect(() => {
        if (!busy) {
            return;
        }
        const started = Date.now();
        setElapsed(0);
        const timer = window.setInterval(
            () => setElapsed(Math.floor((Date.now() - started) / 1000)),
            1000,
        );

        return () => window.clearInterval(timer);
    }, [busy]);

    async function perform(action: () => Promise<void>) {
        setError('');
        setBusy(true);
        stopPlayback();
        try {
            await action();
        } catch (failure) {
            setError(
                failure instanceof Error
                    ? failure.message
                    : t('Une erreur est survenue.'),
            );
        } finally {
            setBusy(false);
        }
    }

    function allowPlayback() {
        if (!voiceEnabled) return;
        try {
            void preparePlayback()
                .context.resume()
                .catch(() => {});
        } catch {
            // The manual listening control remains available.
        }
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!run || busy || !draft.trim()) {
            return;
        }
        allowPlayback();
        void perform(async () => {
            const updated = await request<Simulation>(base + '/tour', 'POST', {
                revision: run.revision,
                text: draft,
                ...(run.group ? { addressee } : {}),
            });
            setRun(updated);
            setDraft('');
            void listen(updated.messages.length - 1);
        });
    }

    function start(payload: { character: string } | { scenario: string }) {
        allowPlayback();
        void perform(async () => {
            const created = await request<Simulation>('/simulation', 'POST', {
                ...payload,
                ...('character' in payload && payload.character === 'group'
                    ? { goal: groupGoal }
                    : {}),
            });
            setRun(created);
            setAddressee('all');
            setDraft('');
            setAudioError('');
            setChoosing(false);
            void listen(0, '/simulation/' + created.id);
        });
    }

    return (
        <main className="mx-auto w-full max-w-5xl space-y-6 p-5 md:p-10">
            <Head title={t('Simulations')} />
            <h1 className="font-serif text-4xl">{t('Simulations')}</h1>
            <p className="text-sm text-muted-foreground">
                {t(
                    'Vous répondez uniquement par écrit. Aucun microphone n’est utilisé.',
                )}
            </p>
            {!enabled && <p>{t('Le simulateur local est désactivé.')}</p>}
            {enabled && !voiceEnabled && (
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Mode écrit : les personnages répondent par texte. La voix pourra être activée ultérieurement.',
                    )}
                </p>
            )}
            {enabled &&
                suggestedScenario &&
                fieldScenarios[suggestedScenario] && (
                    <section
                        className="cap-panel p-5"
                        aria-label={t('Situation conseillée par le mentor')}
                    >
                        <p className="text-sm font-bold text-cap-orange-deep">
                            {t('Conseillé par votre mentor')}
                        </p>
                        <h2 className="mt-2 text-xl font-extrabold">
                            {fieldScenarios[suggestedScenario].title}
                        </h2>
                        <p className="mt-2 text-sm">
                            {fieldScenarios[suggestedScenario].scenario}
                        </p>
                        <Button
                            className="mt-4"
                            disabled={busy}
                            onClick={() =>
                                start({ scenario: suggestedScenario })
                            }
                        >
                            {t('Jouer cette situation')}
                        </Button>
                    </section>
                )}
            {showCards && (
                <>
                    <p>
                        {t(
                            'Choisissez une situation fictive. Vous répondez par écrit.',
                        )}{' '}
                        {voiceEnabled
                            ? t(
                                  'Les réponses peuvent être écoutées en français.',
                              )
                            : t(
                                  'Les réponses sont affichées dans la conversation.',
                              )}
                    </p>
                    {'group' in characters && (
                        <label className="flex flex-wrap items-center gap-3 text-sm">
                            {t('Objectif de la séance de groupe')}
                            <select
                                className="rounded-lg border bg-background p-2"
                                value={groupGoal}
                                onChange={(event) =>
                                    setGroupGoal(event.target.value)
                                }
                                disabled={busy}
                            >
                                {Object.entries(groupGoals).map(
                                    ([key, label]) => (
                                        <option key={key} value={key}>
                                            {t(label)}
                                        </option>
                                    ),
                                )}
                            </select>
                        </label>
                    )}
                    <div className="grid gap-4 sm:grid-cols-2">
                        {Object.entries(characters).map(([id, card]) => (
                            <button
                                key={id}
                                type="button"
                                disabled={busy}
                                className="rounded-xl border p-5 text-left hover:bg-muted disabled:opacity-60"
                                onClick={() => start({ character: id })}
                            >
                                <strong className="block text-lg">
                                    {card.name} · {card.role}
                                </strong>
                                <span className="mt-2 block text-sm">
                                    {card.scenario}
                                </span>
                            </button>
                        ))}
                    </div>
                    {Object.keys(fieldScenarios).length > 0 && (
                        <section
                            aria-labelledby="terrain"
                            className="space-y-3 pt-4"
                        >
                            <h2
                                id="terrain"
                                className="text-2xl font-extrabold tracking-[-0.03em]"
                            >
                                {t('Situations tirées du terrain')}
                            </h2>
                            <p className="max-w-[65ch] text-sm text-muted-foreground">
                                {t(
                                    'Inspirées des retours des familles et des élèves de Cap Mission. Les noms et les détails sont inventés. Elles servent d’entraînement en attendant les situations proposées après votre bilan.',
                                )}
                            </p>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                {Object.entries(fieldScenarios).map(
                                    ([key, card]) => (
                                        <button
                                            key={key}
                                            type="button"
                                            disabled={busy}
                                            onClick={() =>
                                                start({ scenario: key })
                                            }
                                            className="group flex flex-col gap-2 rounded-2xl border border-cap-line bg-card p-5 text-left transition-colors hover:border-cap-blue disabled:opacity-60"
                                        >
                                            <span
                                                className="flex items-center gap-2 text-xs font-bold"
                                                style={{
                                                    color: FOCUS_LABELS[
                                                        card.focus
                                                    ][1],
                                                }}
                                            >
                                                <i
                                                    className="size-2 rounded-full"
                                                    style={{
                                                        background:
                                                            FOCUS_LABELS[
                                                                card.focus
                                                            ][1],
                                                    }}
                                                    aria-hidden
                                                />
                                                {FOCUS_LABELS[card.focus][0]}
                                                <span className="font-semibold text-muted-foreground">
                                                    {card.theme}
                                                </span>
                                            </span>
                                            <strong className="text-base leading-snug group-hover:text-cap-blue dark:group-hover:text-[#8fb7ff]">
                                                {card.title}
                                            </strong>
                                            <span className="text-sm text-muted-foreground">
                                                {card.name},{' '}
                                                {card.role
                                                    .charAt(0)
                                                    .toLowerCase() +
                                                    card.role.slice(1)}
                                            </span>
                                            <span
                                                className="mt-auto pt-2 text-xs text-muted-foreground"
                                                title={card.evidence}
                                            >
                                                {card.evidence}
                                            </span>
                                        </button>
                                    ),
                                )}
                            </div>
                        </section>
                    )}
                    {choosing && (
                        <Button
                            variant="outline"
                            onClick={() => setChoosing(false)}
                        >
                            {t('Revenir à la simulation')}
                        </Button>
                    )}
                </>
            )}
            {run && character && !choosing && (
                <div className="grid items-start gap-6 md:grid-cols-[15rem_1fr]">
                    <aside className="rounded-xl border bg-muted/35 p-5">
                        {run.group ? (
                            <section
                                aria-label={t('Élèves du groupe')}
                                className="space-y-3"
                            >
                                <h2 className="font-semibold">
                                    {t('Votre groupe fictif')}
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    {t(
                                        groupGoals[run.group.goal] ??
                                            run.group.goal,
                                    )}
                                </p>
                                {run.group.students.map((student) => (
                                    <article
                                        key={student.id}
                                        className="rounded-lg border bg-background p-3"
                                    >
                                        <h3 className="flex items-center gap-2 font-semibold">
                                            <span
                                                className="grid size-7 place-items-center rounded-full bg-cap-blue/10 text-cap-blue"
                                                aria-hidden="true"
                                            >
                                                {student.name[0]}
                                            </span>
                                            {student.name}
                                        </h3>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {t(student.role)}
                                        </p>
                                        <p className="mt-2 text-xs">
                                            {t('Interventions')} :{' '}
                                            {student.interventions}
                                        </p>
                                        <p className="text-xs">
                                            {t('Engagement simulé')} :{' '}
                                            {t(
                                                student.engagement < 0.35
                                                    ? 'Faible'
                                                    : student.engagement < 0.65
                                                      ? 'Modéré'
                                                      : 'Fort',
                                            )}
                                        </p>
                                    </article>
                                ))}
                                <p className="text-xs text-muted-foreground">
                                    {t(
                                        'États fictifs pour l’entraînement, sans mesure des compétences réelles.',
                                    )}
                                </p>
                                <p className="text-xs">
                                    {t(
                                        run.group.controller?.kind === 'ppo'
                                            ? 'Coordination adaptative expérimentale'
                                            : 'Coordination de référence',
                                    )}
                                </p>
                                {run.group.generation_mode === 'template' && (
                                    <p className="text-xs text-muted-foreground">
                                        {t(
                                            'Réplique de secours locale utilisée.',
                                        )}
                                    </p>
                                )}
                            </section>
                        ) : (
                            <>
                                <div className="relative mb-5 overflow-hidden rounded-xl border border-cap-line">
                                    <div
                                        role="img"
                                        aria-label={
                                            t('Portrait fictif de ') +
                                            (showingChild
                                                ? 'Sami'
                                                : character.name)
                                        }
                                        className="aspect-[1/2] w-full bg-cover bg-no-repeat"
                                        style={{
                                            backgroundImage:
                                                'url(/images/simulations/personnages.webp)',
                                            backgroundSize: '300% 100%',
                                            backgroundPosition:
                                                portraitPosition + ' center',
                                        }}
                                    />
                                    <div className="absolute inset-x-0 bottom-0 flex items-center justify-between bg-gradient-to-t from-black/80 to-transparent px-3 pt-10 pb-3 text-white">
                                        <span className="text-xs">
                                            {t('Personnage fictif')}
                                        </span>
                                        <span
                                            aria-label={
                                                playing !== null
                                                    ? t(
                                                          'Lecture audio en cours',
                                                      )
                                                    : t('Audio au repos')
                                            }
                                            className="flex h-5 items-center gap-1"
                                        >
                                            <span
                                                ref={audioLevel}
                                                className="block h-4 w-1 rounded bg-white transition-transform"
                                            />
                                            <span className="text-xs">
                                                {playing !== null
                                                    ? t('Parle')
                                                    : t('Écoute')}
                                            </span>
                                        </span>
                                    </div>
                                </div>
                                <h2 className="text-xl font-semibold">
                                    {showingChild ? 'Sami' : character.name}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {showingChild ? t('Élève') : character.role}
                                </p>
                                {run.scenario && (
                                    <p className="mt-3 font-medium">
                                        {run.scenario.title}
                                    </p>
                                )}
                                <p className="mt-3 text-sm">
                                    {character.scenario}
                                </p>
                            </>
                        )}
                    </aside>

                    <section
                        className="space-y-5"
                        aria-label={t('Conversation')}
                    >
                        <ol className="space-y-3" aria-live="polite">
                            {run.messages.map((line, index) => (
                                <li
                                    key={index}
                                    className={
                                        'rounded-xl border p-4 ' +
                                        (line.role === 'user'
                                            ? 'bg-muted'
                                            : 'bg-card')
                                    }
                                >
                                    <p className="font-semibold">
                                        {line.role === 'user'
                                            ? t('Vous') +
                                              (run.group &&
                                              line.addressee &&
                                              line.addressee !== 'all'
                                                  ? ' → ' +
                                                    (run.group.students.find(
                                                        (student) =>
                                                            student.id ===
                                                            line.addressee,
                                                    )?.name ?? '')
                                                  : '')
                                            : run.group
                                              ? (run.group.students.find(
                                                    (student) =>
                                                        student.id ===
                                                        line.speaker,
                                                )?.name ?? t('Le groupe'))
                                              : line.speaker === 'sami'
                                                ? 'Sami'
                                                : character.name}
                                    </p>
                                    <p className="mt-1 break-words whitespace-pre-wrap">
                                        {line.text}
                                    </p>
                                    {line.role === 'assistant' &&
                                        voiceEnabled && (
                                            <Button
                                                className="mt-2"
                                                variant="outline"
                                                size="sm"
                                                disabled={busy}
                                                onClick={() =>
                                                    playing === index
                                                        ? stopPlayback()
                                                        : void listen(index)
                                                }
                                            >
                                                {playing === index
                                                    ? t('Arrêter')
                                                    : t('Écouter')}
                                            </Button>
                                        )}
                                </li>
                            ))}
                        </ol>
                        {audioError && <p role="alert">{audioError}</p>}
                        {!run.review && turns < run.maxTurns && (
                            <form className="space-y-2" onSubmit={submit}>
                                <PrivacyReminder id="simulation-privacy-reminder" />
                                {run.group && (
                                    <label className="flex flex-wrap items-center gap-2 text-sm">
                                        {t('Je m’adresse à')}
                                        <select
                                            className="rounded-lg border bg-background p-2"
                                            value={addressee}
                                            onChange={(event) =>
                                                setAddressee(event.target.value)
                                            }
                                            disabled={busy}
                                        >
                                            <option value="all">
                                                {t('Tout le groupe')}
                                            </option>
                                            {run.group.students.map(
                                                (student) => (
                                                    <option
                                                        key={student.id}
                                                        value={student.id}
                                                    >
                                                        {student.name}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </label>
                                )}
                                <label
                                    htmlFor="simulation-reply"
                                    className="font-medium"
                                >
                                    {t('Votre réponse')}
                                </label>
                                <textarea
                                    id="simulation-reply"
                                    aria-describedby="simulation-privacy-reminder"
                                    className="block w-full rounded-lg border bg-background p-3"
                                    rows={3}
                                    maxLength={1000}
                                    value={draft}
                                    onChange={(event) =>
                                        setDraft(event.target.value)
                                    }
                                    required
                                />

                                <Button
                                    type="submit"
                                    disabled={busy || !draft.trim()}
                                >
                                    {t('Répondre')}
                                </Button>
                            </form>
                        )}
                        {busy && (
                            <p
                                role="status"
                                aria-live="polite"
                                className="text-sm text-muted-foreground"
                            >
                                {(character?.name ?? t('Le personnage')) +
                                    t(' prépare sa réponse… ')}
                                <span aria-hidden="true">
                                    {elapsed} {t('s')}
                                </span>
                                {elapsed >= 15 &&
                                    t(
                                        ' La réponse peut prendre plus d’une minute avec un modèle installé sur ce poste.',
                                    )}
                            </p>
                        )}
                        {!run.review && turns >= 2 && (
                            <Button
                                variant="outline"
                                disabled={busy}
                                onClick={() =>
                                    void perform(async () => {
                                        setRun(
                                            await request<Simulation>(
                                                base + '/bilan',
                                                'POST',
                                                { revision: run.revision },
                                            ),
                                        );
                                    })
                                }
                            >
                                {t('Terminer et voir le bilan')}
                            </Button>
                        )}
                        {run.review && (
                            <section className="space-y-4 rounded-xl border p-5">
                                <h2 className="text-xl font-semibold">
                                    {t('Bilan pédagogique')}
                                </h2>
                                {run.review.criteria.map((item) => (
                                    <div key={item.key}>
                                        <h3 className="font-medium">
                                            {item.label}
                                        </h3>
                                        {item.quote && (
                                            <blockquote className="text-sm text-muted-foreground">
                                                « {item.quote} »
                                            </blockquote>
                                        )}
                                        <p>{item.advice}</p>
                                    </div>
                                ))}
                                <div>
                                    <h3 className="font-medium">
                                        {t('À travailler')}
                                    </h3>
                                    <p>{run.review.exercise}</p>
                                    <Link
                                        href="/formation"
                                        className="underline"
                                    >
                                        {t('Voir les formations')}
                                    </Link>
                                </div>
                                {!run.group && (
                                    <div className="space-y-3 border-t pt-4">
                                        <h3 className="font-semibold">
                                            {t('Prochaine mise en situation')}
                                        </h3>
                                        {run.suggestion ? (
                                            <>
                                                <p className="text-sm text-muted-foreground">
                                                    {run.suggestion.focus_label}
                                                </p>
                                                <h4 className="font-medium">
                                                    {run.suggestion.title}
                                                </h4>
                                                <p>{run.suggestion.scenario}</p>
                                                <p className="text-sm">
                                                    <strong>
                                                        {t('Objectif')}
                                                    </strong>{' '}
                                                    · {run.suggestion.success}
                                                </p>
                                                <Button
                                                    disabled={busy}
                                                    onClick={() => {
                                                        allowPlayback();
                                                        void perform(
                                                            async () => {
                                                                const created =
                                                                    await request<Simulation>(
                                                                        base +
                                                                            '/scenario/lancer',
                                                                        'POST',
                                                                    );
                                                                setRun(created);
                                                                setDraft('');
                                                                setAudioError(
                                                                    '',
                                                                );
                                                                if (
                                                                    !created.review &&
                                                                    created.revision ===
                                                                        0
                                                                ) {
                                                                    void listen(
                                                                        0,
                                                                        '/simulation/' +
                                                                            created.id,
                                                                    );
                                                                }
                                                            },
                                                        );
                                                    }}
                                                >
                                                    {t(
                                                        'Lancer cette situation',
                                                    )}
                                                </Button>
                                            </>
                                        ) : (
                                            <>
                                                <p>
                                                    {t(
                                                        'Créez une mise en situation à partir de votre bilan.',
                                                    )}
                                                </p>
                                                <Button
                                                    variant="outline"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        void perform(async () =>
                                                            setRun(
                                                                await request<Simulation>(
                                                                    base +
                                                                        '/scenario',
                                                                    'POST',
                                                                ),
                                                            ),
                                                        )
                                                    }
                                                >
                                                    {t('Générer une situation')}
                                                </Button>
                                            </>
                                        )}
                                    </div>
                                )}
                            </section>
                        )}
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                disabled={busy}
                                onClick={() => {
                                    stopPlayback();
                                    setChoosing(true);
                                }}
                            >
                                {run.review
                                    ? t('Retour au catalogue')
                                    : t('Nouvelle situation')}
                            </Button>
                            <Button
                                variant="outline"
                                disabled={busy}
                                onClick={() => {
                                    if (
                                        !window.confirm(
                                            'Supprimer cette simulation et son bilan ?',
                                        )
                                    ) {
                                        return;
                                    }
                                    void perform(async () => {
                                        await request<void>(base, 'DELETE');
                                        setRun(null);
                                        setDraft('');
                                    });
                                }}
                            >
                                {t('Effacer la simulation')}
                            </Button>
                        </div>
                    </section>
                </div>
            )}
            {error && (
                <p role="alert" className="rounded-lg border p-3">
                    {error}
                </p>
            )}
        </main>
    );
}
