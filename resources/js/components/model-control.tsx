import { useEffect, useState } from 'react';
import { LoaderCircle, Power } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { jsonRequest } from '@/lib/json-request';
import { t } from '@/lib/i18n';

type ModelState = { active: boolean; voice: boolean; model: string | null; backend: string | null; canActivate: boolean };

export function ModelControl() {
    const [open, setOpen] = useState(false);
    const [state, setState] = useState<ModelState | null>(null);
    const [checking, setChecking] = useState(false);
    const [starting, setStarting] = useState(false);
    const [error, setError] = useState('');

    async function check() {
        setChecking(true);
        setError('');
        try {
            const status = await jsonRequest<ModelState>('/modele/etat', 'GET');
            setState(status);
            if (status.active) setStarting(false);
        } catch {
            setError(t('Impossible de vérifier le modèle. Réessayez.'));
            setStarting(false);
        } finally { setChecking(false); }
    }

    useEffect(() => {
        if (open) void check();
    }, [open]);

    useEffect(() => {
        if (!starting || !open) return;
        let attempts = 0;
        const timer = window.setInterval(() => {
            attempts++;
            if (attempts >= 20) {
                setStarting(false);
                setError(t('Le démarrage prend trop de temps. Vérifiez à nouveau dans quelques instants.'));
            } else void check();
        }, 3000);
        return () => window.clearInterval(timer);
    }, [starting, open]);

    async function activate() {
        setError('');
        setStarting(true);
        try {
            await jsonRequest('/modele/activer', 'POST', {});
            await check();
        } catch {
            setStarting(false);
            setError(t('Le moteur ne peut pas démarrer. Consultez le responsable de l’application.'));
        }
    }

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline" size="icon" className="shrink-0" aria-label={t('Activer le modèle')} title={t('Activer le modèle')}>
                    <Power className={state?.active ? 'text-emerald-600' : ''} />
                </Button>
            </DialogTrigger>
            <DialogContent className="max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('Modèle de l’application')}</DialogTitle>
                    <DialogDescription>{t('Activez l’IA pour échanger avec le mentor et les personnages des simulations.')}</DialogDescription>
                </DialogHeader>
                <div role="status" className="space-y-2 rounded-xl border p-4">
                    <p className="flex items-center gap-2 font-semibold">
                        {(checking || starting) && <LoaderCircle className="size-4 animate-spin" aria-hidden />}
                        {starting ? t('Démarrage en cours…') : state?.active ? t('Modèle actif') : checking ? t('Vérification…') : state ? t('Modèle arrêté') : t('État indisponible')}
                    </p>
                    {state?.active && <>
                        <p className="break-words text-sm text-muted-foreground" dir="ltr">{state.model} · {state.backend}</p>
                        <p className="text-sm">{state.voice ? t('Voix des simulations active') : t('Voix des simulations désactivée')}</p>
                    </>}
                    {state && !state.active && !state.canActivate && <p className="text-sm">{t('Activation indisponible sur ce serveur.')}</p>}
                </div>
                {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
                <div className="flex flex-wrap gap-2">
                    {!state?.active && state?.canActivate && <Button disabled={starting || checking} onClick={() => void activate()}>{t('Activer le modèle')}</Button>}
                    <Button variant="outline" disabled={checking || starting} onClick={() => void check()}>{t('Vérifier à nouveau')}</Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
