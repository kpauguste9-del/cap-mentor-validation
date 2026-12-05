import { t, localeTag } from '@/lib/i18n';
import { Form, Head, Link, router } from '@inertiajs/react';
import { FileText, Library, NotebookPen, Plus } from 'lucide-react';
import { useState } from 'react';

const DESCRIPTIONS: Record<string, string> = {
    fiche: t('Objectif, exemple guidé, exercices, vérification'),
    exercices: t('Échauffement, exercice guidé puis autonome'),
    correction: t('Solutions détaillées, étape par étape'),
    evaluation: t('Barème et questions graduées'),
    revision: t('L’essentiel à retenir sur une page'),
    seance: t('Déroulé minuté de la séance'),
};

export default function Atelier({
    projects,
    templates,
    documents,
}: {
    templates: Record<string, string>;
    projects: {
        id: number;
        title: string;
        revision: number;
        updated_at: string;
    }[];
    documents: {
        id: number;
        title: string;
        origin: string;
        chunk_count: number;
    }[];
}) {
    const [template, setTemplate] = useState('fiche');
    const [document, setDocument] = useState('');
    const date = new Intl.DateTimeFormat(localeTag(), {
        day: 'numeric',
        month: 'long',
    });
    return (
        <main className="cap-dashboard">
            <Head title={t('Atelier LaTeX')} />
            <header>
                <p className="text-sm font-semibold text-cap-orange-deep">
                    {t('Atelier')}
                </p>
                <h1 className="mt-1 text-[clamp(1.9rem,3.4vw,2.8rem)] leading-[1.05] font-extrabold tracking-[-0.045em]">
                    {t('Préparez la fiche de votre prochain cours.')}
                </h1>
                <p className="mt-2 max-w-[60ch] text-muted-foreground">
                    {t(
                        'Rédigez en LaTeX avec un agent qui connaît vos documents, et compilez le PDF sans rien installer.',
                    )}
                </p>
            </header>

            <div className="grid gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
                <Form
                    action="/atelier"
                    method="post"
                    className="cap-panel grid gap-5 p-6 md:p-7"
                >
                    {({ processing, errors }) => (
                        <>
                            <h2 className="flex items-center gap-2 text-lg font-extrabold">
                                <Plus
                                    size={20}
                                    className="text-cap-orange"
                                    aria-hidden
                                />{' '}
                                {t('Partir d’un modèle')}
                            </h2>
                            <fieldset>
                                <legend className="mb-2 text-sm font-semibold">
                                    {t('Modèle')}
                                </legend>
                                <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                    {Object.entries(templates).map(
                                        ([key, label]) => (
                                            <label
                                                key={key}
                                                className={
                                                    'cursor-pointer rounded-xl border-2 p-3.5 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-cap-blue ' +
                                                    (template === key
                                                        ? 'border-cap-orange bg-[var(--cap-blush)]'
                                                        : 'border-cap-line hover:border-muted-foreground')
                                                }
                                            >
                                                <input
                                                    type="radio"
                                                    name="template"
                                                    value={key}
                                                    checked={template === key}
                                                    onChange={() =>
                                                        setTemplate(key)
                                                    }
                                                    className="sr-only"
                                                />
                                                <strong className="block text-sm">
                                                    {label}
                                                </strong>
                                                <small className="text-muted-foreground">
                                                    {DESCRIPTIONS[key]}
                                                </small>
                                            </label>
                                        ),
                                    )}
                                </div>
                            </fieldset>
                            <div className="flex flex-wrap items-end gap-3">
                                <label className="grid min-w-0 flex-1 gap-1.5 text-sm font-semibold">
                                    {t('Nom de la fiche')}
                                    <input
                                        className="h-11 rounded-xl border border-input bg-card px-3 font-normal"
                                        name="title"
                                        required
                                        maxLength={180}
                                        placeholder={t(
                                            'Ex. Fractions, 5e, séance 3',
                                        )}
                                    />
                                </label>
                                <button
                                    disabled={processing}
                                    className="cap-cta disabled:opacity-50"
                                >
                                    {t('Créer la fiche')}
                                </button>
                            </div>
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {errors.title || errors.template}
                            </p>
                        </>
                    )}
                </Form>

                <form
                    className="cap-panel flex flex-col gap-4 p-6 md:p-7"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (document)
                            router.post('/atelier/import', {
                                document: Number(document),
                            });
                    }}
                >
                    <h2 className="flex items-center gap-2 text-lg font-extrabold">
                        <Library
                            size={20}
                            className="text-cap-blue"
                            aria-hidden
                        />{' '}
                        {t('Partir d’un document')}
                    </h2>
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {t(
                            'Un PDF extrait par MinerU ou une note de votre bibliothèque devient une fiche LaTeX : titres, listes, tableaux et équations sont convertis.',
                        )}
                    </p>
                    {documents.length ? (
                        <>
                            <label className="grid gap-1.5 text-sm font-semibold">
                                {t('Document')}
                                <select
                                    value={document}
                                    onChange={(e) =>
                                        setDocument(e.target.value)
                                    }
                                    className="h-11 rounded-xl border border-input bg-card px-3 font-normal"
                                >
                                    <option value="">
                                        {t('Choisir un document')}
                                    </option>
                                    {documents.map((d) => (
                                        <option key={d.id} value={d.id}>
                                            {d.title}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <button
                                disabled={!document}
                                className="mt-auto h-11 rounded-full bg-cap-ink font-bold text-white hover:bg-cap-blue disabled:opacity-40 dark:bg-white dark:text-cap-ink"
                            >
                                {t('Convertir en fiche')}
                            </button>
                        </>
                    ) : (
                        <Link
                            href="/bibliotheque"
                            className="mt-auto inline-flex h-11 items-center justify-center rounded-full border-2 border-cap-ink font-bold hover:bg-cap-ink hover:text-white dark:border-white"
                        >
                            {t('Déposer un document')}
                        </Link>
                    )}
                </form>
            </div>

            <section
                className="cap-panel p-6 md:p-7"
                aria-labelledby="mes-fiches"
            >
                <h2 id="mes-fiches" className="text-lg font-extrabold">
                    {t('Mes fiches')}{' '}
                    <span className="font-semibold text-muted-foreground">
                        {projects.length}
                    </span>
                </h2>
                {projects.length === 0 ? (
                    <p className="mt-3 text-sm text-muted-foreground">
                        {t('Vos fiches enregistrées apparaîtront ici.')}
                    </p>
                ) : (
                    <ul className="mt-3 divide-y divide-cap-line">
                        {projects.map((p) => (
                            <li key={p.id}>
                                <Link
                                    href={'/atelier/' + p.id}
                                    className="group flex items-center gap-4 py-3.5"
                                >
                                    <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-[var(--cap-blush)] text-cap-orange-deep">
                                        <FileText size={18} aria-hidden />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <strong className="block truncate group-hover:text-cap-blue dark:group-hover:text-[#8fb7ff]">
                                            {p.title}
                                        </strong>
                                        <small className="text-muted-foreground">
                                            {t('Version')}
                                            {p.revision}
                                            {t(', modifiée le')}{' '}
                                            {date.format(
                                                new Date(
                                                    p.updated_at.replace(
                                                        ' ',
                                                        'T',
                                                    ),
                                                ),
                                            )}
                                        </small>
                                    </span>
                                    <NotebookPen
                                        size={18}
                                        className="text-muted-foreground"
                                        aria-hidden
                                    />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </main>
    );
}

Atelier.layout = {
    breadcrumbs: [{ title: t('Atelier LaTeX'), href: '/atelier' }],
};
