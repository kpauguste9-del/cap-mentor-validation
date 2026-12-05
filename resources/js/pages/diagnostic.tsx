import { t } from '@/lib/i18n';
import { Form, Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

type Situation = {
    id: string;
    title: string;
    prompt: string;
    choices: Record<string, string>;
};
type Review = { title: string; choice: string; advice: string };

export default function Diagnostic({
    version,
    total,
    next,
    reviews,
}: {
    version: number;
    total: number;
    next: Situation | null;
    reviews: Review[];
}) {
    return (
        <main className="mx-auto w-full max-w-3xl space-y-8 p-5 md:p-12">
            <Head title={t('Diagnostic pédagogique')} />
            <header>
                <Link href="/dashboard" className="text-sm underline">
                    {t('Retour à mon parcours')}
                </Link>
                <h1 className="mt-5 font-serif text-4xl">
                    {t('Mon diagnostic pédagogique')}
                </h1>
                <p className="mt-3">
                    {reviews.length} {t('sur')}
                    {total} {t('situations traitées')}
                </p>
            </header>
            {next && (
                <Form
                    key={next.id}
                    action={'/diagnostic/' + next.id}
                    method="post"
                    className="space-y-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="version"
                                value={version}
                            />
                            <fieldset
                                className="space-y-4"
                                disabled={processing}
                            >
                                <legend className="font-serif text-2xl">
                                    {next.title}
                                </legend>
                                <p>{next.prompt}</p>
                                {Object.entries(next.choices).map(
                                    ([id, label]) => (
                                        <label
                                            key={id}
                                            className="flex cursor-pointer items-start gap-3 rounded-lg border p-4"
                                        >
                                            <input
                                                required
                                                type="radio"
                                                name="choice"
                                                value={id}
                                                className="mt-1"
                                            />{' '}
                                            {label}
                                        </label>
                                    ),
                                )}
                            </fieldset>
                            <div role="alert">
                                {errors.choice || errors.version}
                            </div>
                            <Button disabled={processing}>
                                {t('Valider ma réponse')}
                            </Button>
                        </>
                    )}
                </Form>
            )}
            {reviews.length > 0 && (
                <section className="space-y-5">
                    <h2 className="font-serif text-2xl">
                        {next
                            ? t('Mes premiers conseils')
                            : t('Mon bilan initial')}
                    </h2>
                    {reviews.map((review) => (
                        <article
                            key={review.title}
                            className="space-y-3 rounded-xl bg-[#fcede5] p-5 text-[#232323]"
                        >
                            <h3 className="font-semibold">{review.title}</h3>
                            <p>
                                {t('Votre choix —')}
                                {review.choice}
                            </p>
                            <p>{review.advice}</p>
                        </article>
                    ))}
                </section>
            )}
        </main>
    );
}
Diagnostic.layout = {
    breadcrumbs: [{ title: t('Mon diagnostic'), href: '/diagnostic' }],
};
