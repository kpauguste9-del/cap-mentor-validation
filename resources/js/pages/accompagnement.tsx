import { t, localeTag } from '@/lib/i18n';
import { Form, Head, router } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';

type Feedback = {
    id: number;
    teacher: string;
    author: string | null;
    gesture: string;
    setting: string;
    observation: string | null;
    used: boolean;
    created_at: string;
};

const fieldClass = 'mt-1 block w-full rounded-lg border bg-background p-2';

export default function Accompagnement({
    gestures,
    teachers,
    feedback,
}: {
    gestures: { key: string; label: string }[];
    teachers: { id: number; name: string; email: string }[];
    feedback: Feedback[];
}) {
    return (
        <main className="mx-auto w-full max-w-3xl space-y-8 p-5 md:p-12">
            <Head title={t('Accompagnement des professeurs')} />
            <header className="space-y-2">
                <h1 className="font-serif text-3xl">
                    {t('Accompagnement des professeurs')}
                </h1>
                <p className="text-muted-foreground">
                    {t(
                        'Un retour oriente la prochaine situation d’entraînement générée pour le professeur. Il n’est jamais affiché dans son espace. Seul le cadre de la situation est transmis au moteur local, sans nom ni identifiant.',
                    )}
                </p>
            </header>

            <Form
                action="/accompagnement"
                method="post"
                resetOnSuccess
                className="grid gap-4 rounded-xl border p-5"
            >
                {({ errors, processing }) => (
                    <>
                        <label className="text-sm font-medium">
                            {t('Professeur')}
                            <select
                                name="teacher_id"
                                required
                                className={fieldClass}
                                defaultValue=""
                            >
                                <option value="" disabled>
                                    {t('Choisir un professeur')}
                                </option>
                                {teachers.map((teacher) => (
                                    <option key={teacher.id} value={teacher.id}>
                                        {teacher.name} — {teacher.email}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.teacher_id} />
                        </label>
                        <label className="text-sm font-medium">
                            {t('Geste à travailler')}
                            <select
                                name="gesture"
                                required
                                className={fieldClass}
                                defaultValue=""
                            >
                                <option value="" disabled>
                                    {t('Choisir un geste')}
                                </option>
                                {gestures.map((gesture) => (
                                    <option
                                        key={gesture.key}
                                        value={gesture.key}
                                    >
                                        {gesture.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.gesture} />
                        </label>
                        <label className="text-sm font-medium">
                            {t('Cadre de la situation')}
                            <input
                                name="setting"
                                required
                                minLength={8}
                                maxLength={120}
                                className={fieldClass}
                                aria-describedby="setting-hint"
                            />
                            <span
                                id="setting-hint"
                                className="mt-1 block text-xs font-normal text-muted-foreground"
                            >
                                {t(
                                    'Exemple : parent qui conteste le rythme des séances après un mauvais bulletin. Sans nom.',
                                )}
                            </span>
                            <InputError message={errors.setting} />
                        </label>
                        <label className="text-sm font-medium">
                            {t('Observation interne (facultative)')}
                            <textarea
                                name="observation"
                                maxLength={1000}
                                rows={3}
                                className={fieldClass}
                            />
                            <span className="mt-1 block text-xs font-normal text-muted-foreground">
                                {t(
                                    'Visible par l’équipe pédagogique seulement. Jamais transmise au moteur.',
                                )}
                            </span>
                            <InputError message={errors.observation} />
                        </label>
                        <Button disabled={processing} className="w-fit">
                            {t('Enregistrer le retour')}
                        </Button>
                    </>
                )}
            </Form>

            <section className="space-y-3">
                <h2 className="text-xl font-semibold">
                    {t('Derniers retours')}
                </h2>
                {feedback.length === 0 ? (
                    <p className="text-muted-foreground">
                        {t(
                            'Aucun retour pour l’instant. Le premier orientera la prochaine situation du professeur choisi.',
                        )}
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {feedback.map((item) => (
                            <li key={item.id} className="space-y-1 p-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="font-medium">
                                        {item.teacher} · {item.gesture}
                                    </p>
                                    <span className="text-xs text-muted-foreground">
                                        {item.used
                                            ? t('Utilisé pour une situation')
                                            : t('En attente')}
                                    </span>
                                </div>
                                <p>{item.setting}</p>
                                {item.observation && (
                                    <p className="text-sm text-muted-foreground">
                                        {item.observation}
                                    </p>
                                )}
                                <p className="text-xs text-muted-foreground">
                                    {item.author ?? t('Compte supprimé')} ·{' '}
                                    {new Date(
                                        item.created_at,
                                    ).toLocaleDateString(localeTag())}
                                </p>
                                {!item.used && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            router.delete(
                                                `/accompagnement/${item.id}`,
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t('Supprimer le retour de')}
                                        {item.teacher}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </main>
    );
}

Accompagnement.layout = {
    breadcrumbs: [
        { title: t('Accompagnement des professeurs'), href: '/accompagnement' },
    ],
};
