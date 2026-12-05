import { t } from '@/lib/i18n';
import { Form, Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
export default function Administration({
    lessons,
}: {
    lessons: {
        id: number;
        title: string;
        has_video: number;
        published: boolean;
    }[];
}) {
    return (
        <main className="mx-auto w-full max-w-3xl space-y-6 p-5 md:p-12">
            <Head title={t('Gestion des formations')} />
            <Link href="/formation" className="underline">
                {t('Catalogue de formation')}
            </Link>
            <h1 className="font-serif text-3xl">{t('Gérer les leçons')}</h1>
            <Form
                action="/formation/gestion"
                method="post"
                resetOnSuccess
                className="grid gap-4"
            >
                {({ errors, processing }) => (
                    <>
                        {[
                            ['module', t('Module')],
                            ['title', t('Titre de la leçon')],
                            ['objective', t('Objectif pédagogique')],
                            [
                                'transcript',
                                t('Texte de la leçon ou transcription'),
                            ],
                        ].map(([key, label]) => (
                            <label key={key}>
                                {label}
                                <textarea
                                    name={key}
                                    required
                                    className="block w-full rounded border p-2"
                                />
                            </label>
                        ))}
                        <label>
                            {t(
                                'Capsule vidéo facultative (MP4 ou WebM, 100 Mo maximum)',
                            )}
                            <input
                                type="file"
                                name="video"
                                accept="video/mp4,video/webm"
                                className="block"
                            />
                        </label>
                        <div role="alert">
                            {Object.values(errors).join(' ')}
                        </div>
                        <Button disabled={processing}>
                            {t('Créer un brouillon')}
                        </Button>
                    </>
                )}
            </Form>
            {lessons.map((l) => (
                <article key={l.id} className="space-y-3 rounded border p-4">
                    <h2>{l.title}</h2>
                    <p>{l.published ? t('Publié') : t('Brouillon')}</p>
                    {!l.published && !l.has_video && (
                        <Form
                            method="post"
                            action={'/formation/gestion/' + l.id + '/video'}
                        >
                            {({ processing, errors }) => (
                                <>
                                    <label>
                                        {t('Ajouter la capsule à cette leçon')}
                                        <input
                                            required
                                            name="video"
                                            type="file"
                                            accept="video/mp4,video/webm"
                                            className="block"
                                        />
                                    </label>
                                    <p role="alert">{errors.video}</p>
                                    <Button disabled={processing}>
                                        {t('Joindre la vidéo')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                    <Form action={'/formation/gestion/' + l.id} method="put">
                        {({ processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="published"
                                    value={l.published ? '0' : '1'}
                                />
                                <Button disabled={processing}>
                                    {l.published
                                        ? t('Retirer du catalogue')
                                        : t('Publier')}
                                </Button>
                            </>
                        )}
                    </Form>
                </article>
            ))}
        </main>
    );
}
