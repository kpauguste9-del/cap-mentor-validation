import { t, localeTag } from '@/lib/i18n';
import { Clock3 } from 'lucide-react';
import { useEffect, useState } from 'react';

const storageKey = 'cap-active-session-seconds';

function duration(seconds: number) {
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const rest = seconds % 60;
    return [hours, minutes, rest]
        .map((value) => String(value).padStart(2, '0'))
        .join(':');
}

export function SessionClock() {
    const [now, setNow] = useState<Date | null>(null);
    const [seconds, setSeconds] = useState(0);

    useEffect(() => {
        const saved = Number(sessionStorage.getItem(storageKey));
        let accumulated = Number.isFinite(saved) && saved > 0 ? saved : 0;
        let previous = performance.now();
        let visible = !document.hidden;
        function update() {
            const current = performance.now();
            if (visible) accumulated += (current - previous) / 1000;
            previous = current;
            visible = !document.hidden;
            sessionStorage.setItem(storageKey, String(accumulated));
            setSeconds(Math.floor(accumulated));
            setNow(new Date());
        }
        update();
        const timer = window.setInterval(update, 1000);
        document.addEventListener('visibilitychange', update);
        window.addEventListener('pagehide', update);
        return () => {
            update();
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', update);
            window.removeEventListener('pagehide', update);
        };
    }, []);

    const time =
        now?.toLocaleTimeString(localeTag(), {
            timeZone: 'Africa/Casablanca',
            hour: '2-digit',
            minute: '2-digit',
        }) ?? '—';

    return (
        <details className="relative shrink-0">
            <summary
                aria-label={t('Heure et temps passé sur l’application')}
                className="flex h-9 cursor-pointer list-none items-center gap-2 rounded-md border border-input bg-background px-2 text-sm font-medium outline-offset-4 focus-visible:outline-2 [&::-webkit-details-marker]:hidden"
            >
                <Clock3 size={16} aria-hidden="true" />
                <span className="hidden tabular-nums sm:inline">{time}</span>
            </summary>
            <div className="absolute top-11 right-0 z-50 w-64 rounded-xl border border-border bg-popover p-4 text-sm text-popover-foreground shadow-lg">
                <p className="text-xs text-muted-foreground">
                    {t('Heure au Maroc')}
                </p>
                <p className="mt-1 text-2xl font-bold tabular-nums">{time}</p>
                <p className="mt-4 text-xs text-muted-foreground">
                    {t('Temps passé sur l’application')}
                </p>
                <p className="mt-1 text-xl font-semibold tabular-nums">
                    {duration(seconds)}
                </p>
                <p className="mt-2 text-xs leading-relaxed text-muted-foreground">
                    {t(
                        'Cette session dans cet onglet. Le compteur avance lorsque l’onglet est visible.',
                    )}
                </p>
            </div>
        </details>
    );
}
