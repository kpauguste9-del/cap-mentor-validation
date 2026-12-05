import { t } from '@/lib/i18n';
// Components
import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title={t('Vérification de votre adresse')} />

            {status === 'verification-link-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {t(
                        'Un nouveau lien a été envoyé à votre adresse électronique.',
                    )}
                </div>
            )}

            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing, errors }) => (
                    <>
                        <InputError message={errors.email} />
                        <Button disabled={processing} variant="secondary">
                            {processing && <Spinner />}
                            {t('Renvoyer le lien de vérification')}
                        </Button>

                        <TextLink
                            href={logout()}
                            className="mx-auto block text-sm"
                        >
                            {t('Se déconnecter')}
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: t('Vérification de votre adresse'),
    description: t(
        'Ouvrez le lien envoyé à votre adresse pour accéder à votre parcours.',
    ),
};
