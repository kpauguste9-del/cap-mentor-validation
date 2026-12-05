import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { FileSpreadsheet, ShieldCheck, Upload, FileText } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';

type Teacher = { id: number; name: string; email: string };
type Row = { is_demo?: boolean; line: number; teacher_id: number | null; identity: string; content: string; source: string | null; observed_on: string | null; rating: number | null; issues: string[] };
type RecordRow = { is_demo: boolean; id: number; teacher: string; content: string; source: string; observed_on: string | null; rating: string | null; section: string | null; cycle: string | null; suggested_gesture: string | null; approved: boolean };
type Gesture = { key: string; label: string };
type Batch = { id: string; filename: string; status: string; inserted: number; duplicates: number; rows?: Row[] };
const field = 'mt-1 block w-full rounded-lg border bg-background p-2 text-sm';

export default function Feedbacks({ preview, imports, teachers, gestures, records, eef, demoFiles }: {
    demoFiles: string[]; preview: Batch | null; imports: Batch[]; teachers: Teacher[]; gestures: Gesture[];
    records: { data: RecordRow[]; prev_page_url: string | null; next_page_url: string | null; total: number };
    eef: { name: string; kb: number; indexed?: number | null }[];
}) {
    const inputRef = useRef<HTMLInputElement>(null);
    const upload = useForm<{ file: File | null }>({ file: null });
    const confirm = useForm<{ selected: number[]; teachers: Record<string, number | null> }>({ selected: [], teachers: {} });
    useEffect(() => {
        const rows = preview?.rows ?? [];
        confirm.setData({ selected: rows.flatMap((row, i) => row.issues.length === 0 && row.teacher_id ? [i] : []), teachers: Object.fromEntries(rows.map((row, i) => [String(i), row.teacher_id])) });
        // Chaque nouvel aperçu remplace les choix du précédent fichier.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [preview?.id]);
    const [tab, setTab] = useState('feedbacks');
    const [previewPage, setPreviewPage] = useState(0);
    const previewRows = preview?.rows ?? [];
    useEffect(() => setPreviewPage(0), [preview?.id]);
    return <main className="mx-auto w-full max-w-6xl space-y-7 p-4 md:p-8">
        <Head title={t('Administration')} />
        <header className="space-y-2"><p className="flex items-center gap-2 text-sm font-semibold text-cap-blue"><ShieldCheck size={18} />{t('Administration')}</p><h1 className="text-3xl font-bold">{t('Retours pédagogiques et ressources')}</h1><p className="max-w-3xl text-sm text-muted-foreground">{t('Importez les retours, vérifiez les correspondances et validez leur utilisation pour l’accompagnement.')}</p></header>
        <nav className="flex flex-wrap gap-2" aria-label={t('Sections de l’administration')}>
            <Button variant={tab === 'feedbacks' ? 'default' : 'outline'} onClick={() => setTab('feedbacks')}><FileSpreadsheet />{t('Feedbacks CSV')}</Button>
            <Button variant={tab === 'eef' ? 'default' : 'outline'} onClick={() => setTab('eef')}><FileText />{t('Documents EEF')} ({eef.length})</Button>
        </nav>
        {tab === 'eef' ? <section className="space-y-4 rounded-2xl border bg-card p-5"><h2 className="text-xl font-bold">{t('Documents EEF')}</h2><p className="text-sm text-muted-foreground">{t('Fichiers du dossier EEF. Le nombre de passages indique les documents indexés dans le référentiel commun.')}</p><ul className="divide-y">{eef.map((file) => <li key={file.name} className="flex min-w-0 items-center justify-between gap-3 py-3"><a className="min-w-0 break-words text-sm text-cap-blue underline" href={'/admin/eef/' + encodeURIComponent(file.name)} target="_blank" rel="noreferrer">{file.name}</a><span className="shrink-0 text-xs text-muted-foreground">{file.kb} Ko<br />{file.indexed ? file.indexed + ' ' + t('passages indexés') : t('Non indexé')}</span></li>)}</ul></section> : <>
        {demoFiles.length > 0 && <aside className="space-y-2 rounded-xl border border-amber-500/40 bg-amber-500/5 p-4"><h2 className="font-semibold">Feedbacks de démonstration</h2><p className="text-sm">Les commentaires fournis sont répartis entre trois enseignants fictifs. Ces associations ne permettent pas d’évaluer un enseignant réel. Téléchargez un lot puis déposez-le ci-dessous pour vérifier l’import.</p><ul className="flex flex-wrap gap-4 text-sm">{demoFiles.map((file) => <li key={file}><a className="text-cap-blue underline" href={'/admin/feedbacks/demo/' + encodeURIComponent(file)}>{file}</a></li>)}</ul></aside>}
        <form onSubmit={(event) => { event.preventDefault(); upload.post('/admin/feedbacks/imports', { forceFormData: true, onSuccess: () => { upload.reset('file'); if (inputRef.current) inputRef.current.value = ''; } }); }} className="space-y-4 rounded-2xl border bg-card p-5">
            <div className="flex flex-wrap items-center justify-between gap-3"><h2 className="text-xl font-bold">{t('1. Déposer un CSV')}</h2><a href="/admin/feedbacks/modele.csv" className="text-sm text-cap-blue underline">{t('Télécharger le modèle CSV')}</a></div>
            <p className="text-sm text-muted-foreground">{t('Colonnes : Identifiant externe ou Email ou Professeur ou ID enseignant, Commentaire ; Source, Date, Note, Groupe et Cycle facultatifs. Maximum 2 Mo et 1 000 lignes.')}</p>
            <p className="text-xs text-muted-foreground">{t('Sources : élève, parent, équipe pédagogique. Sans source, le retour est proposé comme élève. Les notes sont conservées sans conversion d’échelle.')}</p>
            <label className="block text-sm font-medium">{t('Fichier CSV')}<input ref={inputRef} type="file" accept=".csv,.txt,text/csv" className={field} onChange={(event) => upload.setData('file', event.target.files?.[0] ?? null)} /></label>
            {upload.errors.file && <p role="alert" className="text-sm text-destructive">{upload.errors.file}</p>}
            <Button type="submit" disabled={!upload.data.file || upload.processing}><Upload />{upload.processing ? t('Nettoyage en cours…') : t('Nettoyer et prévisualiser')}</Button>
            <p className="text-xs text-muted-foreground">{t('Nettoyage local : espaces, balises HTML, encodage et dates. Aucun commentaire n’est envoyé à une API pendant l’import.')}</p>
        </form>
        {preview && <section className="space-y-4 rounded-2xl border bg-card p-5"><h2 className="break-words text-xl font-bold">{t('2. Vérifier et charger')} · {preview.filename}</h2>
            {preview.status === 'completed' ? <p role="status" className="rounded-lg bg-emerald-500/10 p-4">{t('Import terminé')} : {preview.inserted} {t('retours chargés')} · {preview.duplicates} {t('doublons ignorés')}</p> : <>
                <p className="text-sm text-muted-foreground">{t('Seules les lignes cochées seront chargées. Corrigez les professeurs non reconnus ; les autres erreurs doivent être corrigées dans le CSV. ID enseignant désigne le compte local. Identifiant externe désigne votre identifiant métier ; son association au professeur choisi sera mémorisée après confirmation.')}</p>
                <div className="max-h-[34rem] overflow-auto rounded-lg border"><table className="w-full min-w-[700px] text-start text-sm"><thead className="sticky top-0 bg-muted"><tr>{['Choix','Ligne','Professeur','Commentaire','Contrôles'].map((label) => <th key={label} className="p-3 text-start">{t(label)}</th>)}</tr></thead><tbody>{previewRows.slice(previewPage * 50, (previewPage + 1) * 50).map((row, position) => { const i = previewPage * 50 + position; return <tr key={i} className="border-t align-top"><td className="p-3"><input type="checkbox" aria-label={t('Sélectionner la ligne') + ' ' + row.line} checked={confirm.data.selected.includes(i)} disabled={row.issues.length > 0} onChange={(event) => confirm.setData('selected', event.target.checked ? [...confirm.data.selected, i] : confirm.data.selected.filter((n) => n !== i))} /></td><td className="p-3">{row.line}</td><td className="min-w-56 p-3"><p className="mb-2 max-w-64 break-words text-xs text-muted-foreground">{row.identity}</p>{row.is_demo && <p className="text-xs font-semibold text-amber-700">Démonstration · attribution fictive</p>}<select aria-label={t('Professeur ligne') + ' ' + row.line} className={field} value={confirm.data.teachers[String(i)] ?? ''} onChange={(event) => confirm.setData('teachers', { ...confirm.data.teachers, [String(i)]: event.target.value ? Number(event.target.value) : null })}><option value="">{t('Choisir un professeur')}</option>{teachers.map((teacher) => <option key={teacher.id} value={teacher.id}>{teacher.name} · {teacher.email}</option>)}</select></td><td className="max-w-md p-3"><p className="max-h-40 overflow-auto whitespace-pre-wrap break-words">{row.content}</p><p className="mt-2 text-xs text-muted-foreground">{row.source ?? '—'} · {row.observed_on ?? '—'} · {t('Note')} : {row.rating ?? '—'}</p></td><td className="min-w-44 p-3 text-xs">{!confirm.data.teachers[String(i)] && <p className="text-amber-700">{t('Professeur à identifier')}</p>}{row.issues.map((issue) => <p key={issue} className="text-destructive">{issue}</p>)}{row.issues.length === 0 && confirm.data.teachers[String(i)] && <span className="text-emerald-700">{t('Prêt à charger')}</span>}</td></tr>; })}</tbody></table></div>
                {previewRows.length > 50 && <div className="flex items-center gap-3"><Button variant="outline" disabled={previewPage === 0} onClick={() => setPreviewPage(previewPage - 1)}>{t('Précédent')}</Button><span className="text-sm">{previewPage + 1} / {Math.ceil(previewRows.length / 50)}</span><Button variant="outline" disabled={(previewPage + 1) * 50 >= previewRows.length} onClick={() => setPreviewPage(previewPage + 1)}>{t('Suivant')}</Button></div>}
                {confirm.errors.selected && <p role="alert" className="text-sm text-destructive">{confirm.errors.selected}</p>}
                <Button disabled={confirm.processing || confirm.data.selected.length === 0} onClick={() => confirm.post('/admin/feedbacks/imports/' + preview.id + '/confirmer')}>{confirm.processing ? t('Chargement…') : t('Charger les lignes sélectionnées')} ({confirm.data.selected.length})</Button>
            </>}
        </section>}
        <section className="space-y-4"><h2 className="text-xl font-bold">{t('Retours importés')} ({records.total})</h2><p className="text-sm text-muted-foreground">{t('Les commentaires restent privés. Les thèmes proposés sont des repères par mots-clés, pas une mesure de compétence. Pour orienter une simulation, validez un thème et un cadre sans nom ni donnée personnelle.')}</p>
            {records.data.length === 0 && <p className="rounded-xl border p-5 text-muted-foreground">{t('Aucun retour importé.')}</p>}
            {records.data.map((record) => <FeedbackCard key={record.id} record={record} gestures={gestures} />)}
            <div className="flex gap-3">{records.prev_page_url && <Link href={records.prev_page_url} className="text-cap-blue underline">{t('Précédent')}</Link>}{records.next_page_url && <Link href={records.next_page_url} className="text-cap-blue underline">{t('Suivant')}</Link>}</div>
        </section>
        <section className="rounded-xl border p-5"><h2 className="mb-3 font-semibold">{t('Derniers imports')}</h2><ul className="space-y-2 text-sm">{imports.map((batch) => <li key={batch.id} className="break-words">{batch.filename} · {batch.status === 'completed' ? `${batch.inserted} / ${batch.duplicates} ${t('doublons ignorés')}` : t('Aperçu à valider')}</li>)}</ul></section>
        </>}
    </main>;
}

function FeedbackCard({ record, gestures }: { record: RecordRow; gestures: Gesture[] }) {
    const form = useForm({ gesture: record.suggested_gesture ?? '', setting: '' });
    function submit(event: FormEvent) { event.preventDefault(); form.post(`/admin/feedbacks/${record.id}/valider`, { preserveScroll: true }); }
    return <article className="space-y-3 rounded-xl border bg-card p-5"><header className="flex flex-wrap items-center justify-between gap-2"><h3 className="font-bold">{record.teacher}</h3>{record.is_demo && <span className="text-xs font-semibold text-amber-700">Démonstration · attribution fictive</span>}<span className="text-xs text-muted-foreground">{record.source} · {record.observed_on ?? '—'} · {record.section} · {record.cycle}</span></header><p className="whitespace-pre-wrap break-words text-sm">{record.content}</p><p className="text-xs text-muted-foreground">{t('Note')} : {record.rating ?? '—'}</p>
        {record.approved ? <p className="text-sm text-emerald-700">{t('Validé pour l’accompagnement')}</p> : <details className="rounded-lg bg-muted/40 p-3"><summary className="cursor-pointer text-sm font-medium">{t('Préparer un accompagnement')}</summary><form onSubmit={submit} className="mt-3 grid gap-3 md:grid-cols-2"><label className="text-sm">{t('Thème à confirmer')}<select aria-label={t('Thème à confirmer')} required className={field} value={form.data.gesture} onChange={(e) => form.setData('gesture',e.target.value)}><option value="">{t('Choisir un thème')}</option>{gestures.map((g) => <option key={g.key} value={g.key}>{t(g.label)}</option>)}</select></label><label className="text-sm">{t('Cadre de la situation sans données personnelles')}<input required minLength={8} maxLength={120} className={field} value={form.data.setting} onChange={(e) => form.setData('setting',e.target.value)} /></label>{Object.values(form.errors).map((error) => <p role="alert" key={error} className="text-sm text-destructive">{error}</p>)}<Button type="submit" disabled={form.processing}>{t('Valider pour l’accompagnement')}</Button></form></details>}
    </article>;
}
Feedbacks.layout = { breadcrumbs: [{ title: t('Administration'), href: '/admin/feedbacks' }] };
