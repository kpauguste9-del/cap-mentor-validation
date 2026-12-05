import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ArrowUp, Check, Copy, FileInput, Sparkles } from 'lucide-react';
import { Fragment, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import PrivacyReminder from '@/components/privacy-reminder';
import MathText from '@/components/math-text';
import {
    Message,
    MessageAvatar,
    MessageContent,
} from '@/components/ui/message';
import {
    MessageScroller,
    MessageScrollerButton,
    MessageScrollerContent,
    MessageScrollerItem,
    MessageScrollerProvider,
    MessageScrollerViewport,
} from '@/components/ui/message-scroller';

export type AgentSource = {
    n: number;
    chunk_id: number | null;
    document_id: number | null;
    title: string;
    heading: string | null;
    excerpt: string;
    score: number;
    corpus?: 'eef';
    score_method?: string;
    page?: number;
    url?: string;
};

export type AgentMessage = {
    role: 'user' | 'assistant';
    text: string;
    sources?: AgentSource[];
    latex?: string | null;
    mode?: 'extractive' | 'local' | 'scripted';
    agent?: 'mentor' | 'documentaliste';
    fallback?: boolean;
    corpus?: 'eef';
    actions?: { key: string; label: string; href: string }[];
    errors?: { line: number | null; message: string; hint: string }[];
};

/** Texte avec citations [n] transformées en pastilles cliquables. */
export function CitedText({
    text,
    sources,
    onCite,
}: {
    text: string;
    sources: AgentSource[];
    onCite?: (n: number) => void;
}) {
    const cite = (plain: string, key: number) =>
        plain.split(/(\[\d{1,2}\])/g).map((part, i) => {
            const match = /^\[(\d{1,2})\]$/.exec(part);
            const n = match ? Number(match[1]) : 0;
            const source = sources.find((s) => s.n === n);
            if (!match || !source) {
                return <Fragment key={key + '-' + i}>{part}</Fragment>;
            }
            return (
                <button
                    key={key + '-' + i}
                    type="button"
                    className="cap-cite cursor-pointer hover:bg-cap-blue hover:text-white"
                    title={
                        source.title +
                        (source.heading ? ' › ' + source.heading : '')
                    }
                    aria-label={t('Source ') + n + ' : ' + source.title}
                    onClick={() => onCite?.(n)}
                >
                    {n}
                </button>
            );
        });
    return <MathText text={text} decorate={cite} />;
}

export default function AgentChat({
    messages,
    pending,
    onAsk,
    onCite,
    onInsert,
    placeholder,
    suggestions,
    empty,
    initial = '',
    footer,
}: {
    messages: AgentMessage[];
    pending: boolean;
    onAsk: (question: string) => void | boolean | Promise<void | boolean>;
    onCite?: (message: number, n: number) => void;
    onInsert?: (latex: string) => void;
    placeholder: string;
    suggestions: string[];
    empty: ReactNode;
    initial?: string;
    footer?: ReactNode;
}) {
    const [draft, setDraft] = useState(initial);
    const [copied, setCopied] = useState<number | null>(null);
    const input = useRef<HTMLTextAreaElement>(null);

    async function send(question = draft) {
        const text = question.trim();
        if (text.length < 2 || pending) return;
        const sent = await onAsk(text);
        if (sent !== false)
            setDraft((current) => (current.trim() === text ? '' : current));
    }

    return (
        <div className="flex h-full min-h-0 flex-col">
            <MessageScrollerProvider defaultScrollPosition="end">
                <MessageScroller className="min-h-0 flex-1">
                    <MessageScrollerViewport
                        aria-label={t('Conversation avec l’agent')}
                    >
                        <MessageScrollerContent className="gap-6 px-4 py-5 md:px-6">
                            {messages.length === 0 && !pending && (
                                <MessageScrollerItem messageId="empty">
                                    <div className="mx-auto max-w-md py-6 text-center">
                                        {empty}
                                        <div className="mt-5 flex flex-wrap justify-center gap-2">
                                            {suggestions.map((s) => (
                                                <button
                                                    key={s}
                                                    type="button"
                                                    onClick={() => send(s)}
                                                    className="rounded-full border border-cap-line bg-card px-3.5 py-2 text-left text-sm font-semibold hover:border-cap-blue hover:text-cap-blue"
                                                >
                                                    {s}
                                                </button>
                                            ))}
                                        </div>
                                    </div>
                                </MessageScrollerItem>
                            )}
                            {messages.map((m, index) => (
                                <MessageScrollerItem
                                    key={index}
                                    messageId={String(index)}
                                    scrollAnchor={m.role === 'user'}
                                >
                                    <Message
                                        align={
                                            m.role === 'user' ? 'end' : 'start'
                                        }
                                    >
                                        {m.role === 'assistant' && (
                                            <MessageAvatar className="size-8 bg-cap-blue text-white">
                                                <Sparkles
                                                    size={16}
                                                    aria-hidden
                                                />
                                            </MessageAvatar>
                                        )}
                                        <MessageContent
                                            className={
                                                m.role === 'user'
                                                    ? 'items-end'
                                                    : 'min-w-0 flex-1'
                                            }
                                        >
                                            {m.role === 'user' ? (
                                                <p className="max-w-[85%] rounded-2xl rounded-br-md bg-cap-ink px-4 py-3 leading-relaxed whitespace-pre-line text-white dark:bg-white dark:text-cap-ink">
                                                    {m.text}
                                                </p>
                                            ) : (
                                                <div className="grid min-w-0 gap-3">
                                                    {m.agent && (
                                                        <p className="text-xs font-bold text-cap-blue">
                                                            {m.agent ===
                                                            'mentor'
                                                                ? 'Mentor'
                                                                : t(
                                                                      'Documentaliste',
                                                                  )}
                                                        </p>
                                                    )}
                                                    {m.fallback && (
                                                        <p
                                                            role="status"
                                                            className="text-xs text-muted-foreground"
                                                        >
                                                            {t(
                                                                m.corpus ===
                                                                    'eef'
                                                                    ? 'Réponse non générée : extraits des documents EEF.'
                                                                    : 'Le moteur est indisponible. Voici une piste préparée pour vous aider à continuer.',
                                                            )}
                                                        </p>
                                                    )}
                                                    <p className="leading-relaxed whitespace-pre-line">
                                                        <CitedText
                                                            text={m.text}
                                                            sources={
                                                                m.sources ?? []
                                                            }
                                                            onCite={(n) =>
                                                                onCite?.(
                                                                    index,
                                                                    n,
                                                                )
                                                            }
                                                        />
                                                    </p>
                                                    {m.latex && (
                                                        <figure className="overflow-hidden rounded-xl border border-cap-line">
                                                            <figcaption className="flex items-center gap-2 border-b border-cap-line bg-cap-mist px-3 py-2 text-xs font-bold">
                                                                {t(
                                                                    'Extrait LaTeX proposé',
                                                                )}
                                                                <button
                                                                    type="button"
                                                                    className="ml-auto inline-flex items-center gap-1 rounded-md px-2 py-1 hover:bg-card"
                                                                    onClick={() => {
                                                                        void navigator.clipboard?.writeText(
                                                                            m.latex ??
                                                                                '',
                                                                        );
                                                                        setCopied(
                                                                            index,
                                                                        );
                                                                    }}
                                                                >
                                                                    {copied ===
                                                                    index ? (
                                                                        <Check
                                                                            size={
                                                                                14
                                                                            }
                                                                        />
                                                                    ) : (
                                                                        <Copy
                                                                            size={
                                                                                14
                                                                            }
                                                                        />
                                                                    )}
                                                                    {copied ===
                                                                    index
                                                                        ? t(
                                                                              'Copié',
                                                                          )
                                                                        : t(
                                                                              'Copier',
                                                                          )}
                                                                </button>
                                                                {onInsert && (
                                                                    <button
                                                                        type="button"
                                                                        className="inline-flex items-center gap-1 rounded-md bg-cap-orange px-2.5 py-1 text-cap-ink hover:bg-[#ff6a2b]"
                                                                        onClick={() =>
                                                                            onInsert(
                                                                                m.latex ??
                                                                                    '',
                                                                            )
                                                                        }
                                                                    >
                                                                        <FileInput
                                                                            size={
                                                                                14
                                                                            }
                                                                            aria-hidden
                                                                        />{' '}
                                                                        {t(
                                                                            'Insérer dans la fiche',
                                                                        )}
                                                                    </button>
                                                                )}
                                                            </figcaption>
                                                            <pre className="max-h-64 overflow-auto bg-card p-3 font-mono text-xs leading-relaxed whitespace-pre-wrap">
                                                                {m.latex}
                                                            </pre>
                                                        </figure>
                                                    )}
                                                    {m.mode === 'extractive' &&
                                                        (m.sources?.length ??
                                                            0) > 0 && (
                                                            <p className="text-xs text-muted-foreground">
                                                                {t(
                                                                    'Extraits des documents retrouvés.',
                                                                )}
                                                            </p>
                                                        )}
                                                    {!!m.actions?.length && (
                                                        <div className="flex flex-wrap gap-2">
                                                            {m.actions.map(
                                                                (action) => (
                                                                    <Link
                                                                        key={
                                                                            action.key
                                                                        }
                                                                        href={
                                                                            action.href
                                                                        }
                                                                        className="rounded-full border border-cap-line px-3 py-2 text-sm font-bold text-cap-blue hover:border-cap-blue"
                                                                    >
                                                                        {
                                                                            action.label
                                                                        }
                                                                    </Link>
                                                                ),
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            )}
                                        </MessageContent>
                                    </Message>
                                </MessageScrollerItem>
                            ))}
                            {pending && (
                                <MessageScrollerItem messageId="pending">
                                    <p
                                        role="status"
                                        className="flex items-center gap-3 text-sm text-muted-foreground"
                                    >
                                        <span
                                            className="flex gap-1"
                                            aria-hidden
                                        >
                                            <i className="size-1.5 animate-pulse rounded-full bg-cap-orange" />
                                            <i className="size-1.5 animate-pulse rounded-full bg-cap-blue [animation-delay:150ms]" />
                                            <i className="size-1.5 animate-pulse rounded-full bg-cap-green [animation-delay:300ms]" />
                                        </span>
                                        {t('L’agent prépare sa réponse…')}
                                    </p>
                                </MessageScrollerItem>
                            )}
                        </MessageScrollerContent>
                    </MessageScrollerViewport>
                    <MessageScrollerButton />
                </MessageScroller>
            </MessageScrollerProvider>

            <form
                className="border-t border-cap-line p-3 md:p-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    void send();
                }}
            >
                <div className="mb-2">
                    <PrivacyReminder id="agent-privacy-reminder" />
                </div>
                <div className="flex items-end gap-2 rounded-2xl border border-cap-line bg-card p-2 pl-4 focus-within:border-cap-blue focus-within:ring-2 focus-within:ring-cap-blue/15">
                    <label htmlFor="agent-question" className="sr-only">
                        {t('Votre question')}
                    </label>
                    <textarea
                        id="agent-question"
                        aria-describedby="agent-privacy-reminder"
                        ref={input}
                        rows={1}
                        value={draft}
                        maxLength={1500}
                        placeholder={placeholder}
                        onChange={(e) => setDraft(e.target.value)}
                        onKeyDown={(e) => {
                            if (
                                e.key === 'Enter' &&
                                !e.shiftKey &&
                                !e.nativeEvent.isComposing
                            ) {
                                e.preventDefault();
                                void send();
                            }
                        }}
                        className="field-sizing-content max-h-40 min-h-10 flex-1 resize-none bg-transparent py-2 text-sm leading-relaxed outline-none placeholder:text-muted-foreground"
                    />
                    <button
                        type="submit"
                        disabled={pending || draft.trim().length < 2}
                        aria-label={t('Envoyer la question')}
                        className="grid size-10 shrink-0 place-items-center rounded-xl bg-cap-orange text-cap-ink transition-colors hover:bg-[#ff6a2b] disabled:bg-muted disabled:text-muted-foreground"
                    >
                        <ArrowUp size={18} />
                    </button>
                </div>
                {footer}
            </form>
        </div>
    );
}
