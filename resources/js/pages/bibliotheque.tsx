import { t } from '@/lib/i18n';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    FileText,
    FileUp,
    Library,
    NotebookPen,
    RotateCcw,
    Trash2,
    X,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import AgentChat from '@/components/agent-chat';
import type { AgentMessage, AgentSource } from '@/components/agent-chat';
import PrivacyReminder from '@/components/privacy-reminder';
import InputError from '@/components/input-error';
import { Passage } from '@/components/math-text';
import { jsonRequest, RequestError } from '@/lib/json-request';

type Doc = {
    id: number;
    title: string;
    origin: 'texte' | 'markdown' | 'latex' | 'pdf' | 'mineru';
    status: string;
    chunk_count: number;
    embedding_model: string | null;
    updated_at: string;
};

const ORIGINS: Record<Doc['origin'], string> = {
    texte: t('Texte'),
    markdown: t('Markdown'),
    latex: 'LaTeX',
    pdf: t('PDF, texte brut'),
    mineru: t('PDF via MinerU'),
};

export default function Bibliotheque({
    documents,
    thread,
    engine,
}: {
    documents: Doc[];
    thread: { id: string; messages: AgentMessage[] } | null;
    engine: { mineru: boolean; embeddings: string; answers: string };
}) {
    const { flash } = usePage<{ flash: { status?: string } }>().props;
    const initial =
        typeof window !== 'undefined'
            ? (new URLSearchParams(window.location.search).get('q') ?? '')
            : '';
    const [messages, setMessages] = useState<AgentMessage[]>(
        thread?.messages ?? [],
    );
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const [focus, setFocus] = useState<{ message: number; n: number } | null>(
        null,
    );
    const [scope, setScope] = useState<number[]>([]);
    const [paste, setPaste] = useState(false);
    const [tab, setTab] = useState<'chat' | 'docs' | 'sources'>('chat');
    const upload = useForm<{ file: File | null; title: string; text: string }>({
        file: null,
        title: '',
        text: '',
    });

    const lastAnswer = useMemo(() => {
        for (let i = messages.length - 1; i >= 0; i--)
            if (messages[i].role === 'assistant') return i;
        return -1;
    }, [messages]);
    const shown = focus?.message ?? lastAnswer;
    const sources: AgentSource[] =
        shown >= 0 ? (messages[shown]?.sources ?? []) : [];

    async function ask(question: string) {
        setError('');
        setPending(true);
        setMessages((m) => [...m, { role: 'user', text: question }]);
        try {
            const result = await jsonRequest<{ message: AgentMessage }>(
                '/bibliotheque/questions',
                'POST',
                {
                    question,
                    documents: scope.length ? scope : null,
                },
            );
            setMessages((m) => [...m, result.message]);
            setFocus(null);
        } catch (cause) {
            setMessages((m) => m.slice(0, -1));
            setError(
                cause instanceof RequestError && cause.status === 429
                    ? t(
                          'Trop de questions d’affilée. Patientez une minute puis reposez-la.',
                      )
                    : cause instanceof Error
                      ? cause.message
                      : t('Connexion interrompue. Réessayez.'),
            );
        } finally {
            setPending(false);
        }
    }

    async function reset() {
        await jsonRequest('/bibliotheque/conversation', 'DELETE');
        setMessages([]);
        setFocus(null);
    }

    function submitUpload(event: React.FormEvent) {
        event.preventDefault();
        upload.post('/bibliotheque/documents', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                upload.reset();
                setPaste(false);
            },
        });
    }

    const docsPanel = (
        <div className="flex h-full min-h-0 flex-col">
            <div className="border-b border-cap-line p-4">
                <h2 className="flex items-center gap-2 font-extrabold">
                    <Library size={18} className="text-cap-blue" aria-hidden />{' '}
                    {t('Mes documents')}
                    <span className="ml-auto text-sm font-semibold text-muted-foreground">
                        {documents.length}
                    </span>
                </h2>
                <form onSubmit={submitUpload} className="mt-3 grid gap-2">
                    <PrivacyReminder id="documents-privacy-reminder" />
                    {paste ? (
                        <>
                            <label
                                htmlFor="doc-title"
                                className="text-xs font-bold"
                            >
                                {t('Titre')}
                            </label>
                            <input
                                id="doc-title"
                                value={upload.data.title}
                                onChange={(e) =>
                                    upload.setData('title', e.target.value)
                                }
                                maxLength={180}
                                className="h-10 rounded-lg border border-input bg-card px-3 text-sm"
                            />
                            <label
                                htmlFor="doc-text"
                                className="text-xs font-bold"
                            >
                                {t('Texte ou Markdown (formules entre $…$)')}
                            </label>
                            <textarea
                                id="doc-text"
                                aria-describedby="documents-privacy-reminder"
                                value={upload.data.text}
                                onChange={(e) =>
                                    upload.setData('text', e.target.value)
                                }
                                rows={6}
                                className="rounded-lg border border-input bg-card p-3 font-mono text-xs"
                            />
                        </>
                    ) : (
                        <label
                            className={
                                'grid cursor-pointer place-items-center gap-1 rounded-xl border-2 border-dashed px-3 py-5 text-center text-sm transition-colors ' +
                                (upload.data.file
                                    ? 'border-cap-blue bg-accent'
                                    : 'border-cap-line hover:border-cap-blue')
                            }
                            onDragOver={(e) => e.preventDefault()}
                            onDrop={(e) => {
                                e.preventDefault();
                                const file = e.dataTransfer.files[0];
                                if (file) upload.setData('file', file);
                            }}
                        >
                            <FileUp
                                size={22}
                                className="text-cap-blue"
                                aria-hidden
                            />
                            <span className="font-bold">
                                {upload.data.file
                                    ? upload.data.file.name
                                    : t('Déposer un fichier')}
                            </span>
                            <small className="text-muted-foreground">
                                {t(
                                    'PDF, .md, .tex, .txt ou archive MinerU (.zip)',
                                )}
                            </small>
                            <input
                                type="file"
                                aria-describedby="documents-privacy-reminder"
                                className="sr-only"
                                accept=".pdf,.md,.markdown,.txt,.tex,.zip"
                                onChange={(e) =>
                                    upload.setData(
                                        'file',
                                        e.target.files?.[0] ?? null,
                                    )
                                }
                            />
                        </label>
                    )}
                    <InputError
                        message={
                            upload.errors.file ||
                            upload.errors.text ||
                            upload.errors.title
                        }
                    />
                    <div className="flex items-center gap-2">
                        <button
                            type="submit"
                            disabled={
                                upload.processing ||
                                (paste
                                    ? upload.data.text.trim() === ''
                                    : !upload.data.file)
                            }
                            className="h-10 flex-1 rounded-full bg-cap-ink text-sm font-bold text-white hover:bg-cap-blue disabled:opacity-40 dark:bg-white dark:text-cap-ink"
                        >
                            {upload.processing
                                ? t('Indexation…')
                                : t('Indexer')}
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                setPaste(!paste);
                                upload.clearErrors();
                            }}
                            className="h-10 rounded-full px-3 text-sm font-semibold text-cap-blue hover:underline dark:text-[#8fb7ff]"
                        >
                            {paste
                                ? t('Déposer un fichier')
                                : t('Coller un texte')}
                        </button>
                    </div>
                    {upload.progress && (
                        <progress
                            value={upload.progress.percentage}
                            max={100}
                            className="w-full"
                        />
                    )}
                </form>
                <p className="mt-3 text-xs leading-relaxed text-muted-foreground">
                    {engine.mineru
                        ? t(
                              'Les PDF passent par MinerU : titres, tableaux et équations LaTeX sont conservés.',
                          )
                        : t(
                              'MinerU n’est pas installé : les PDF sont lus en texte brut. Déposez plutôt l’archive produite par MinerU pour garder les équations.',
                          )}
                </p>
            </div>
            <ul
                className="min-h-0 flex-1 overflow-y-auto p-2"
                aria-label={t('Documents indexés')}
            >
                {documents.length === 0 && (
                    <li className="p-4 text-sm text-muted-foreground">
                        {t(
                            'Votre bibliothèque est vide. Commencez par un cours ou une fiche d’exercices que vous utilisez déjà.',
                        )}
                    </li>
                )}
                {documents.map((doc) => {
                    const active = scope.includes(doc.id);
                    return (
                        <li
                            key={doc.id}
                            className={
                                'group flex items-start gap-2 rounded-xl p-2.5 ' +
                                (active ? 'bg-accent' : 'hover:bg-cap-mist')
                            }
                        >
                            <input
                                type="checkbox"
                                id={'scope-' + doc.id}
                                checked={active}
                                onChange={() =>
                                    setScope(
                                        active
                                            ? scope.filter(
                                                  (id) => id !== doc.id,
                                              )
                                            : [...scope, doc.id],
                                    )
                                }
                                className="mt-1 size-4 accent-[#004aad]"
                            />
                            <label
                                htmlFor={'scope-' + doc.id}
                                className="min-w-0 flex-1 cursor-pointer"
                            >
                                <span className="block truncate text-sm font-bold">
                                    {doc.title}
                                </span>
                                <small className="text-muted-foreground">
                                    {ORIGINS[doc.origin]}, {doc.chunk_count}{' '}
                                    {t('passage')}
                                    {doc.chunk_count > 1 ? 's' : ''}
                                </small>
                            </label>
                            <button
                                type="button"
                                title={t(
                                    'Créer une fiche LaTeX à partir de ce document',
                                )}
                                aria-label={
                                    t('Créer une fiche à partir de ') +
                                    doc.title
                                }
                                onClick={() =>
                                    router.post('/atelier/import', {
                                        document: doc.id,
                                    })
                                }
                                className="rounded-md p-1.5 text-muted-foreground hover:bg-card hover:text-cap-orange-deep"
                            >
                                <NotebookPen size={16} />
                            </button>
                            <button
                                type="button"
                                title={t('Supprimer')}
                                aria-label={t('Supprimer ') + doc.title}
                                onClick={() => {
                                    if (
                                        window.confirm(
                                            'Supprimer « ' +
                                                doc.title +
                                                ' » et ses passages ?',
                                        )
                                    ) {
                                        router.delete(
                                            '/bibliotheque/documents/' + doc.id,
                                            { preserveScroll: true },
                                        );
                                        setScope(
                                            scope.filter((id) => id !== doc.id),
                                        );
                                    }
                                }}
                                className="rounded-md p-1.5 text-muted-foreground hover:bg-card hover:text-destructive"
                            >
                                <Trash2 size={16} />
                            </button>
                        </li>
                    );
                })}
            </ul>
        </div>
    );

    const sourcesPanel = (
        <div className="flex h-full min-h-0 flex-col">
            <div className="border-b border-cap-line p-4">
                <h2 className="font-extrabold">{t('Sources de la réponse')}</h2>
                <p className="mt-1 text-xs text-muted-foreground">
                    {t('Chaque pastille du texte renvoie au passage exact.')}
                </p>
            </div>
            <ol className="min-h-0 flex-1 space-y-3 overflow-y-auto p-4">
                {sources.length === 0 && (
                    <li className="text-sm text-muted-foreground">
                        {t(
                            'Les passages retrouvés s’afficheront ici, avec leur document et leur section.',
                        )}
                    </li>
                )}
                {sources.map((s) => {
                    const active = focus?.n === s.n && focus.message === shown;
                    return (
                        <li
                            key={s.n}
                            id={'source-' + s.n}
                            className={
                                'rounded-xl border p-3.5 transition-colors ' +
                                (active
                                    ? 'border-cap-blue bg-accent'
                                    : 'border-cap-line bg-card')
                            }
                        >
                            <div className="flex items-start gap-2">
                                <span className="cap-cite mt-0.5">{s.n}</span>
                                <div className="min-w-0">
                                    <strong className="block truncate text-sm">
                                        {s.title}
                                    </strong>
                                    {s.heading && (
                                        <small className="block text-muted-foreground">
                                            {s.heading}
                                        </small>
                                    )}
                                </div>
                                <span
                                    className="ml-auto shrink-0 text-xs font-bold text-cap-green"
                                    title={t('Proximité avec la question')}
                                >
                                    {Math.round(s.score * 100)} %
                                </span>
                            </div>
                            <div
                                className={
                                    'mt-2.5 text-sm leading-relaxed ' +
                                    (active ? '' : 'line-clamp-6')
                                }
                            >
                                <Passage text={s.excerpt} />
                            </div>
                        </li>
                    );
                })}
            </ol>
        </div>
    );

    return (
        <main className="flex h-[calc(100dvh-4rem)] min-h-[560px] flex-col">
            <Head title={t('Bibliothèque')} />
            <div
                role="tablist"
                aria-label={t('Panneaux')}
                className="flex gap-1 border-b border-cap-line bg-card p-1.5 lg:hidden"
            >
                {(
                    [
                        ['chat', t('Agent')],
                        ['docs', t('Documents (') + documents.length + ')'],
                        ['sources', t('Sources (') + sources.length + ')'],
                    ] as const
                ).map(([key, label]) => (
                    <button
                        key={key}
                        role="tab"
                        aria-selected={tab === key}
                        onClick={() => setTab(key)}
                        className={
                            'flex-1 rounded-lg py-2 text-sm font-bold ' +
                            (tab === key
                                ? 'bg-cap-ink text-white dark:bg-white dark:text-cap-ink'
                                : 'text-muted-foreground')
                        }
                    >
                        {label}
                    </button>
                ))}
            </div>
            <div className="grid min-h-0 flex-1 grid-cols-[minmax(0,1fr)] lg:grid-cols-[300px_minmax(0,1fr)_minmax(300px,380px)]">
                <aside
                    className={
                        'min-h-0 border-cap-line bg-card lg:block lg:border-r ' +
                        (tab === 'docs' ? 'block' : 'hidden')
                    }
                >
                    {docsPanel}
                </aside>
                <section
                    className={
                        'min-h-0 flex-col lg:flex ' +
                        (tab === 'chat' ? 'flex' : 'hidden')
                    }
                    aria-label={t('Agent documentaire')}
                >
                    <header className="flex items-center gap-3 border-b border-cap-line px-4 py-3 md:px-6">
                        <div className="min-w-0">
                            <h1 className="text-lg font-extrabold tracking-[-0.03em]">
                                {t('Agent documentaire')}
                            </h1>
                            <p className="truncate text-xs text-muted-foreground">
                                {scope.length
                                    ? t('Recherche limitée à ') +
                                      scope.length +
                                      t(' document') +
                                      (scope.length > 1 ? 's' : '')
                                    : t(
                                          'Recherche dans toute votre bibliothèque',
                                      )}
                                {engine.answers === 'local'
                                    ? t(', rédaction par le modèle local')
                                    : t(', passages cités tels quels')}
                            </p>
                        </div>
                        {scope.length > 0 && (
                            <button
                                onClick={() => setScope([])}
                                className="inline-flex items-center gap-1 rounded-full bg-accent px-3 py-1.5 text-xs font-bold text-accent-foreground"
                            >
                                <X size={14} aria-hidden /> {t('Tout inclure')}
                            </button>
                        )}
                        {messages.length > 0 && (
                            <button
                                onClick={() => void reset()}
                                className="ml-auto inline-flex shrink-0 items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold whitespace-nowrap text-muted-foreground hover:bg-cap-mist hover:text-foreground"
                            >
                                <RotateCcw size={15} aria-hidden />{' '}
                                <span className="max-sm:sr-only">
                                    {t('Nouvelle conversation')}
                                </span>
                            </button>
                        )}
                    </header>
                    {flash?.status && (
                        <p className="border-b border-cap-line bg-[#e3f4ee] px-6 py-2 text-sm font-semibold text-[#00573a] dark:bg-[#0f2c22] dark:text-[#7fe0b8]">
                            {flash.status}
                        </p>
                    )}
                    <div className="min-h-0 flex-1">
                        <AgentChat
                            messages={messages}
                            pending={pending}
                            onAsk={(q) => void ask(q)}
                            onCite={(message, n) => {
                                setFocus({ message, n });
                                setTab('sources');
                                window.requestAnimationFrame(() =>
                                    document
                                        .getElementById('source-' + n)
                                        ?.scrollIntoView({
                                            block: 'nearest',
                                            behavior: 'smooth',
                                        }),
                                );
                            }}
                            initial={initial}
                            placeholder={
                                documents.length
                                    ? t('Posez une question sur vos documents…')
                                    : t('Ajoutez d’abord un document à gauche')
                            }
                            suggestions={
                                documents.length
                                    ? [
                                          'Résume le premier chapitre',
                                          'Quelles formules dois-je connaître ?',
                                          'Propose trois exercices sur ce thème',
                                      ]
                                    : []
                            }
                            empty={
                                <>
                                    <span className="mx-auto grid size-14 place-items-center rounded-2xl bg-accent text-cap-blue">
                                        <FileText size={26} aria-hidden />
                                    </span>
                                    <h2 className="mt-4 text-xl font-extrabold tracking-[-0.03em]">
                                        {documents.length
                                            ? 'Que cherchez-vous dans vos cours ?'
                                            : 'Commencez par déposer un document'}
                                    </h2>
                                    <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                                        {t(
                                            'L’agent répond uniquement avec vos documents et cite chaque passage utilisé. S’il ne trouve rien, il le dit.',
                                        )}
                                    </p>
                                </>
                            }
                            footer={
                                error && (
                                    <p
                                        role="alert"
                                        className="mt-2 text-sm font-semibold text-destructive"
                                    >
                                        {error}
                                    </p>
                                )
                            }
                        />
                    </div>
                </section>
                <aside
                    className={
                        'min-h-0 border-cap-line bg-cap-mist lg:block lg:border-l ' +
                        (tab === 'sources' ? 'block' : 'hidden')
                    }
                    aria-label={t('Sources')}
                >
                    {sourcesPanel}
                </aside>
            </div>
        </main>
    );
}

Bibliotheque.layout = {
    breadcrumbs: [{ title: t('Bibliothèque'), href: '/bibliotheque' }],
};
