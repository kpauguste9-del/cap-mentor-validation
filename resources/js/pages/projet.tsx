import { t } from '@/lib/i18n';
import { Head, Link, useForm } from '@inertiajs/react';
import * as monaco from 'monaco-editor/esm/vs/editor/editor.api';
import 'monaco-editor/esm/vs/editor/standalone/browser/standaloneLanguages';
import EditorWorker from 'monaco-editor/esm/vs/editor/editor.worker?worker';
import {
    ArrowLeft,
    Download,
    FileWarning,
    Play,
    RotateCcw,
    Save,
    Sparkles,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import AgentChat from '@/components/agent-chat';
import type { AgentMessage } from '@/components/agent-chat';
import { jsonRequest, RequestError } from '@/lib/json-request';

self.MonacoEnvironment = { getWorker: () => new EditorWorker() };
monaco.languages.register({ id: 'latex' });
monaco.languages.setMonarchTokensProvider('latex', {
    tokenizer: {
        root: [
            [/%.*$/, 'comment'],
            [/\$\$/, { token: 'string', next: '@display' }],
            [/\\\[/, { token: 'string', next: '@bracket' }],
            [/\$/, { token: 'string', next: '@inline' }],
            [/\\(begin|end)(?=\{)/, 'keyword.control'],
            [/\\[a-zA-Z@]+\*?/, 'keyword'],
            [/[{}]/, 'delimiter.bracket'],
        ],
        inline: [
            [/[^$\\]+/, 'string'],
            [/\\./, 'string'],
            [/\$/, { token: 'string', next: '@pop' }],
        ],
        display: [
            [/[^$]+/, 'string'],
            [/\$\$/, { token: 'string', next: '@pop' }],
            [/\$/, 'string'],
        ],
        bracket: [
            [/\\\]/, { token: 'string', next: '@pop' }],
            [/[^\\]+/, 'string'],
            [/\\./, 'string'],
        ],
    },
});
monaco.editor.defineTheme('cap-light', {
    base: 'vs',
    inherit: true,
    rules: [
        { token: 'keyword', foreground: 'B23A06', fontStyle: 'bold' },
        { token: 'keyword.control', foreground: '6A0DAD', fontStyle: 'bold' },
        { token: 'string', foreground: '004AAD' },
        { token: 'comment', foreground: '7A8090', fontStyle: 'italic' },
    ],
    colors: {
        'editor.background': '#FFFFFF',
        'editorLineNumber.foreground': '#A3A9B6',
        'editor.lineHighlightBackground': '#F3F5F9',
    },
});
monaco.editor.defineTheme('cap-dark', {
    base: 'vs-dark',
    inherit: true,
    rules: [
        { token: 'keyword', foreground: 'FF9A6B', fontStyle: 'bold' },
        { token: 'keyword.control', foreground: 'C48DF0', fontStyle: 'bold' },
        { token: 'string', foreground: '8FB7FF' },
        { token: 'comment', foreground: '6C7383', fontStyle: 'italic' },
    ],
    colors: {
        'editor.background': '#1F2228',
        'editor.lineHighlightBackground': '#23262D',
    },
});

type Project = { id: number; title: string; revision: number };
type BuildError = { line: number | null; message: string; hint: string };
type Build = {
    status: 'reussi' | 'echec' | 'delai';
    errors: BuildError[];
    log: string;
    duration_ms: number;
    pdf: string | null;
};

export default function Projet({
    project,
    source,
    pdf,
    messages: initialMessages,
    compiler,
}: {
    project: Project;
    source: string;
    pdf: { url: string; revision: number; current: boolean } | null;
    messages: AgentMessage[];
    documents: { id: number; title: string }[];
    compiler: boolean;
}) {
    const host = useRef<HTMLDivElement>(null);
    const editor = useRef<monaco.editor.IStandaloneCodeEditor | null>(null);
    const initial = useRef(source);
    const form = useForm({
        title: project.title,
        source,
        revision: project.revision,
    });
    const change = useRef((value: string) => form.setData('source', value));
    change.current = (value) => form.setData('source', value);
    const [saved, setSaved] = useState(source);
    const [pdfUrl, setPdfUrl] = useState(pdf?.url ?? null);
    const [compiledSource, setCompiledSource] = useState<string | null>(
        pdf?.current ? source : null,
    );
    const [build, setBuild] = useState<Build | null>(null);
    const [compiling, setCompiling] = useState(false);
    const [compileError, setCompileError] = useState('');
    const [panel, setPanel] = useState<'pdf' | 'agent' | 'log'>(
        pdf ? 'pdf' : 'agent',
    );
    const [messages, setMessages] = useState<AgentMessage[]>(initialMessages);
    const [pending, setPending] = useState(false);
    const [agentError, setAgentError] = useState('');
    const dirty =
        form.data.source !== saved || form.data.title !== project.title;

    useEffect(() => {
        if (!host.current) return;
        const dark = document.documentElement.classList.contains('dark');
        const instance = monaco.editor.create(host.current, {
            value: initial.current,
            language: 'latex',
            theme: dark ? 'cap-dark' : 'cap-light',
            ariaLabel: t('Source LaTeX'),
            automaticLayout: true,
            minimap: { enabled: false },
            wordWrap: 'on',
            scrollBeyondLastLine: false,
            fontSize: 14,
            lineHeight: 22,
            padding: { top: 16, bottom: 16 },
            renderLineHighlight: 'all',
            fontFamily: "'JetBrains Mono', ui-monospace, Menlo, monospace",
        });
        editor.current = instance;
        const listener = instance.onDidChangeModelContent(() =>
            change.current(instance.getValue()),
        );
        const model = instance.getModel();
        return () => {
            listener.dispose();
            instance.dispose();
            model?.dispose();
            editor.current = null;
        };
    }, []);

    const save = useCallback(() => {
        form.put('/atelier/' + project.id, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: (page) => {
                form.setData(
                    'revision',
                    (page.props.project as Project).revision,
                );
                setSaved(form.data.source);
            },
        });
    }, [form, project.id]);

    const compile = useCallback(async () => {
        if (compiling) return;
        setCompiling(true);
        setCompileError('');
        try {
            const submittedSource =
                editor.current?.getValue() ?? form.data.source;
            const result = await jsonRequest<Build>(
                '/atelier/' + project.id + '/compiler',
                'POST',
                { source: submittedSource },
            );
            setBuild(result);
            const model = editor.current?.getModel();
            if (model) {
                monaco.editor.setModelMarkers(
                    model,
                    'latex',
                    result.errors
                        .filter((e) => e.line)
                        .map((e) => ({
                            startLineNumber: e.line!,
                            endLineNumber: e.line!,
                            startColumn: 1,
                            endColumn: model.getLineMaxColumn(
                                Math.min(e.line!, model.getLineCount()),
                            ),
                            message: e.hint,
                            severity: monaco.MarkerSeverity.Error,
                        })),
                );
            }
            if (result.pdf) {
                setPdfUrl(result.pdf);
                setCompiledSource(submittedSource);
                setPanel('pdf');
            } else {
                setPanel('log');
            }
        } catch (cause) {
            setCompileError(
                cause instanceof RequestError && cause.status === 429
                    ? t(
                          'Trop de compilations en une minute. Patientez un instant.',
                      )
                    : cause instanceof Error
                      ? cause.message
                      : t('Connexion interrompue. Réessayez.'),
            );
        } finally {
            setCompiling(false);
        }
    }, [compiling, form.data.source, project.id]);

    useEffect(() => {
        const keys = (event: KeyboardEvent) => {
            if (!(event.ctrlKey || event.metaKey)) return;
            if (event.key === 's') {
                event.preventDefault();
                if (dirty && !form.processing) save();
            } else if (event.key === 'Enter') {
                event.preventDefault();
                void compile();
            }
        };
        window.addEventListener('keydown', keys);
        return () => window.removeEventListener('keydown', keys);
    }, [compile, dirty, form.processing, save]);

    useEffect(() => {
        if (!dirty) return;
        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    async function ask(question: string, log?: string) {
        setAgentError('');
        setPending(true);
        setPanel('agent');
        setMessages((m) => [...m, { role: 'user', text: question }]);
        try {
            const result = await jsonRequest<{ message: AgentMessage }>(
                '/atelier/' + project.id + '/agent',
                'POST',
                {
                    question,
                    source: editor.current?.getValue() ?? '',
                    log: log ?? null,
                },
            );
            setMessages((m) => [...m, result.message]);
        } catch (cause) {
            setMessages((m) => m.slice(0, -1));
            setAgentError(
                cause instanceof Error
                    ? cause.message
                    : t('Connexion interrompue. Réessayez.'),
            );
        } finally {
            setPending(false);
        }
    }

    function insert(latex: string) {
        const instance = editor.current;
        const model = instance?.getModel();
        if (!instance || !model) return;
        let position = instance.getPosition();
        // Curseur jamais placé : on insère juste avant \end{document}.
        if (!position || (position.lineNumber === 1 && position.column === 1)) {
            const end = model.findMatches(
                '\\end{document}',
                false,
                false,
                true,
                null,
                false,
            )[0];
            position = end
                ? new monaco.Position(end.range.startLineNumber, 1)
                : new monaco.Position(model.getLineCount(), 1);
        }
        const range = new monaco.Range(
            position.lineNumber,
            position.column,
            position.lineNumber,
            position.column,
        );
        instance.executeEdits('agent', [
            { range, text: '\n' + latex.trim() + '\n', forceMoveMarkers: true },
        ]);
        instance.revealLineInCenter(position.lineNumber);
        instance.focus();
    }

    function goTo(line: number) {
        editor.current?.revealLineInCenter(line);
        editor.current?.setPosition({ lineNumber: line, column: 1 });
        editor.current?.focus();
    }

    const failed = build && build.status !== 'reussi';
    const stalePdf = !!pdfUrl && compiledSource !== form.data.source;

    return (
        <main className="flex min-h-[calc(100dvh-4rem)] flex-col lg:h-[calc(100dvh-4rem)]">
            <Head title={project.title} />
            <form
                className="flex flex-wrap items-center gap-2 border-b border-cap-line bg-card px-3 py-2.5 md:px-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    save();
                }}
            >
                <Link
                    href="/atelier"
                    className="grid size-9 place-items-center rounded-lg hover:bg-cap-mist"
                    aria-label={t('Retour à mes fiches')}
                >
                    <ArrowLeft size={18} />
                </Link>
                <label htmlFor="title" className="sr-only">
                    {t('Titre de la fiche')}
                </label>
                <input
                    id="title"
                    required
                    maxLength={180}
                    value={form.data.title}
                    onChange={(e) => form.setData('title', e.target.value)}
                    className="h-9 min-w-0 flex-1 rounded-lg border border-transparent bg-transparent px-2 text-base font-extrabold tracking-[-0.02em] hover:border-cap-line focus:border-cap-blue focus:outline-none sm:max-w-sm"
                />
                <span
                    role="status"
                    className="text-xs font-semibold text-muted-foreground max-sm:hidden"
                >
                    {form.processing
                        ? t('Enregistrement…')
                        : dirty
                          ? t('Modifications non enregistrées')
                          : t('Version ') +
                            form.data.revision +
                            t(' enregistrée')}
                </span>
                <div className="ml-auto flex items-center gap-1.5">
                    <a
                        href={
                            '/atelier/' +
                            project.id +
                            '/sources/' +
                            form.data.revision
                        }
                        className="grid size-9 place-items-center rounded-lg text-muted-foreground hover:bg-cap-mist hover:text-foreground"
                        title={t('Télécharger la source .tex enregistrée')}
                        aria-label={t('Télécharger la source .tex enregistrée')}
                    >
                        <Download size={18} />
                    </a>
                    <button
                        type="submit"
                        disabled={!dirty || form.processing}
                        title={t('Enregistrer une version (Ctrl+S)')}
                        className="inline-flex h-9 items-center gap-1.5 rounded-full border border-cap-line px-3.5 text-sm font-bold hover:bg-cap-mist disabled:opacity-40"
                    >
                        <Save size={16} aria-hidden /> {t('Enregistrer')}
                    </button>
                    <button
                        type="button"
                        onClick={() => void compile()}
                        disabled={!compiler || compiling}
                        title={t('Compiler le PDF (Ctrl+Entrée)')}
                        className="inline-flex h-9 items-center gap-1.5 rounded-full bg-cap-orange px-4 text-sm font-bold text-cap-ink hover:bg-[#ff6a2b] disabled:opacity-50"
                    >
                        <Play
                            size={16}
                            aria-hidden
                            className={compiling ? 'animate-pulse' : ''}
                        />
                        {compiling ? 'Compilation…' : t('Compiler')}
                    </button>
                </div>
                {Object.keys(form.errors).length > 0 && (
                    <p
                        role="alert"
                        className="w-full text-sm font-semibold text-destructive"
                    >
                        {Object.values(form.errors).join(' ')}
                    </p>
                )}
            </form>

            <div className="grid min-h-0 flex-1 grid-cols-[minmax(0,1fr)] lg:grid-cols-2">
                <div
                    ref={host}
                    className="min-h-[50vh] border-cap-line lg:min-h-0 lg:border-r"
                />

                <section
                    className="flex min-h-[70vh] flex-col bg-cap-mist lg:min-h-0"
                    aria-label={t('Aperçu et agent')}
                >
                    <div
                        role="tablist"
                        className="flex items-center gap-1 border-b border-cap-line bg-card px-2 py-1.5"
                    >
                        {(
                            [
                                ['pdf', t('Aperçu PDF')],
                                ['agent', t('Agent')],
                                [
                                    'log',
                                    failed
                                        ? t('Erreurs (') +
                                          build.errors.length +
                                          ')'
                                        : t('Journal'),
                                ],
                            ] as const
                        ).map(([key, label]) => (
                            <button
                                key={key}
                                role="tab"
                                aria-selected={panel === key}
                                onClick={() => setPanel(key)}
                                className={
                                    'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-bold ' +
                                    (panel === key
                                        ? 'bg-cap-ink text-white dark:bg-white dark:text-cap-ink'
                                        : 'text-muted-foreground hover:text-foreground') +
                                    (key === 'log' && failed && panel !== key
                                        ? ' text-destructive'
                                        : '')
                                }
                            >
                                {key === 'agent' && (
                                    <Sparkles size={14} aria-hidden />
                                )}
                                {key === 'log' && failed && (
                                    <FileWarning size={14} aria-hidden />
                                )}
                                {label}
                            </button>
                        ))}
                        {build && (
                            <span
                                className={
                                    'ml-auto pr-2 text-xs font-bold ' +
                                    (failed
                                        ? 'text-destructive'
                                        : 'text-cap-green')
                                }
                            >
                                {build.status === 'reussi'
                                    ? t('Compilé en ') +
                                      (build.duration_ms / 1000).toFixed(1) +
                                      t(' s')
                                    : build.status === 'delai'
                                      ? t('Délai dépassé')
                                      : t('Échec de compilation')}
                            </span>
                        )}
                    </div>
                    {compileError && (
                        <p
                            role="alert"
                            className="bg-destructive/10 px-4 py-2 text-sm font-semibold text-destructive"
                        >
                            {compileError}
                        </p>
                    )}

                    {stalePdf && panel === 'pdf' && (
                        <p
                            role="status"
                            className="border-b border-cap-line bg-card px-4 py-2 text-sm text-cap-orange-deep"
                        >
                            {t(
                                'Cet aperçu correspond à une autre version du texte. Compilez pour le mettre à jour.',
                            )}
                        </p>
                    )}
                    <div
                        className={
                            'min-h-0 flex-1 ' +
                            (panel === 'pdf' ? 'flex' : 'hidden')
                        }
                    >
                        {pdfUrl ? (
                            <iframe
                                key={pdfUrl}
                                src={pdfUrl + '#view=FitH'}
                                title={t('Aperçu PDF de la fiche')}
                                className="h-full w-full border-0 bg-white"
                            />
                        ) : (
                            <div className="m-auto max-w-sm p-6 text-center">
                                <span className="mx-auto grid size-14 place-items-center rounded-2xl bg-[var(--cap-blush)] text-cap-orange-deep">
                                    <Play size={24} aria-hidden />
                                </span>
                                <h2 className="mt-4 text-lg font-extrabold">
                                    {t('Pas encore de PDF')}
                                </h2>
                                <p className="mt-2 text-sm text-muted-foreground">
                                    {compiler
                                        ? t(
                                              'Compilez pour voir la fiche telle qu’elle sera imprimée. Le PDF se met à jour à chaque compilation.',
                                          )
                                        : t(
                                              'La compilation est désactivée sur ce serveur. Téléchargez la source .tex pour la compiler ailleurs.',
                                          )}
                                </p>
                                {compiler && (
                                    <button
                                        onClick={() => void compile()}
                                        className="cap-cta mt-5"
                                    >
                                        {t('Compiler maintenant')}
                                    </button>
                                )}
                            </div>
                        )}
                    </div>

                    <div
                        className={
                            'min-h-0 flex-1 bg-background ' +
                            (panel === 'agent' ? 'block' : 'hidden')
                        }
                    >
                        <AgentChat
                            messages={messages}
                            pending={pending}
                            onAsk={(q) => void ask(q)}
                            onInsert={insert}
                            placeholder={t(
                                'Demandez un passage, une formule, un exercice…',
                            )}
                            suggestions={[
                                'Insère la définition principale de mon cours',
                                'Propose trois exercices gradués',
                                'Ajoute un tableau de valeurs',
                            ]}
                            empty={
                                <>
                                    <span className="mx-auto grid size-14 place-items-center rounded-2xl bg-accent text-cap-blue">
                                        <Sparkles size={24} aria-hidden />
                                    </span>
                                    <h2 className="mt-4 text-lg font-extrabold">
                                        {t('L’agent de votre fiche')}
                                    </h2>
                                    <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                                        {t(
                                            'Il cherche dans votre bibliothèque, propose du LaTeX prêt à insérer et explique les erreurs de compilation.',
                                        )}
                                    </p>
                                </>
                            }
                            footer={
                                <div className="mt-2 flex items-center gap-3">
                                    {agentError && (
                                        <p
                                            role="alert"
                                            className="text-sm font-semibold text-destructive"
                                        >
                                            {agentError}
                                        </p>
                                    )}
                                    {messages.length > 0 && (
                                        <button
                                            type="button"
                                            className="ml-auto inline-flex items-center gap-1 text-xs font-semibold text-muted-foreground hover:text-foreground"
                                            onClick={async () => {
                                                await jsonRequest(
                                                    '/atelier/' +
                                                        project.id +
                                                        '/agent',
                                                    'DELETE',
                                                );
                                                setMessages([]);
                                            }}
                                        >
                                            <RotateCcw size={13} aria-hidden />{' '}
                                            {t('Effacer la conversation')}
                                        </button>
                                    )}
                                </div>
                            }
                        />
                    </div>

                    <div
                        className={
                            'min-h-0 flex-1 flex-col overflow-y-auto ' +
                            (panel === 'log' ? 'flex' : 'hidden')
                        }
                    >
                        {!build ? (
                            <p className="m-auto p-6 text-sm text-muted-foreground">
                                {t(
                                    'Le journal de la dernière compilation s’affichera ici.',
                                )}
                            </p>
                        ) : (
                            <div className="grid gap-3 p-4">
                                {build.errors.map((e, i) => (
                                    <article
                                        key={i}
                                        className="rounded-xl border border-destructive/30 bg-card p-4"
                                    >
                                        <div className="flex items-start gap-3">
                                            {e.line ? (
                                                <button
                                                    onClick={() =>
                                                        goTo(e.line!)
                                                    }
                                                    className="shrink-0 rounded-md bg-destructive/10 px-2 py-0.5 font-mono text-xs font-bold text-destructive hover:underline"
                                                >
                                                    {t('l.')}
                                                    {e.line}
                                                </button>
                                            ) : null}
                                            <div className="min-w-0">
                                                <p className="text-sm font-bold">
                                                    {e.hint}
                                                </p>
                                                <p className="mt-1 truncate font-mono text-xs text-muted-foreground">
                                                    {e.message}
                                                </p>
                                            </div>
                                        </div>
                                    </article>
                                ))}
                                {failed && (
                                    <button
                                        onClick={() =>
                                            void ask(
                                                'Pourquoi ma fiche ne compile pas, et comment corriger ?',
                                                build.log,
                                            )
                                        }
                                        className="inline-flex h-10 items-center justify-center gap-2 rounded-full bg-cap-blue font-bold text-white hover:bg-cap-blue-deep"
                                    >
                                        <Sparkles size={16} aria-hidden />{' '}
                                        {t('Demander à l’agent de corriger')}
                                    </button>
                                )}
                                <details className="rounded-xl border border-cap-line bg-card">
                                    <summary className="cursor-pointer px-4 py-3 text-sm font-bold">
                                        {t('Journal complet')}
                                    </summary>
                                    <pre className="max-h-96 overflow-auto border-t border-cap-line p-4 font-mono text-[11px] leading-relaxed whitespace-pre-wrap">
                                        {build.log}
                                    </pre>
                                </details>
                            </div>
                        )}
                    </div>
                </section>
            </div>
        </main>
    );
}

Projet.layout = {
    breadcrumbs: [
        { title: t('Atelier LaTeX'), href: '/atelier' },
        { title: t('Fiche'), href: '#' },
    ],
};
