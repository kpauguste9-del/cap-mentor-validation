import { t } from '@/lib/i18n';
import { ChevronLeft, ChevronRight, Minus, Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { getDocument, GlobalWorkerOptions } from 'pdfjs-dist';
import type { PDFDocumentProxy } from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

GlobalWorkerOptions.workerSrc = workerUrl;

/** Les PDF privés et le worker restent sur la même origine que l’application. */
export default function CoursePdfReader({
    url,
    title,
}: {
    url: string;
    title: string;
}) {
    const [pdf, setPdf] = useState<PDFDocumentProxy | null>(null);
    const [page, setPage] = useState(1);
    const [zoom, setZoom] = useState(1);
    const [width, setWidth] = useState(600);
    const [text, setText] = useState('');
    const [error, setError] = useState('');
    const [rendered, setRendered] = useState(false);
    const frame = useRef<HTMLDivElement>(null);
    const canvas = useRef<HTMLCanvasElement>(null);
    useEffect(() => {
        const element = frame.current;
        if (!element) return;
        const observer = new ResizeObserver((entries) =>
            setWidth(Math.floor(entries[0].contentRect.width)),
        );
        observer.observe(element);
        return () => observer.disconnect();
    }, []);
    useEffect(() => {
        let active = true;
        const task = getDocument({
            url,
            enableXfa: false,
            useWasm: false,
        });
        void task.promise
            .then((document) => {
                if (active) {
                    setPdf(document);
                    setPage(1);
                }
            })
            .catch(() => {
                if (active)
                    setError(
                        t(
                            'Le PDF n’a pas pu être chargé. Vous pouvez réessayer ou ouvrir le fichier dans un nouvel onglet.',
                        ),
                    );
            });
        return () => {
            active = false;
            void task.destroy();
        };
    }, [url]);
    useEffect(() => {
        if (!pdf || !canvas.current) return;
        let active = true;
        let cancel = () => {};
        setRendered(false);
        setError('');
        void (async () => {
            const documentPage = await pdf.getPage(page);
            if (!active || !canvas.current) return;
            const base = documentPage.getViewport({ scale: 1 });
            const viewport = documentPage.getViewport({
                scale: (Math.max(100, width - 24) / base.width) * zoom,
            });
            const pixelRatio = Math.min(window.devicePixelRatio || 1, 2);
            const element = canvas.current;
            element.width = Math.floor(viewport.width * pixelRatio);
            element.height = Math.floor(viewport.height * pixelRatio);
            element.style.width = Math.floor(viewport.width) + 'px';
            element.style.height = Math.floor(viewport.height) + 'px';
            const task = documentPage.render({
                canvas: element,
                viewport,
                transform:
                    pixelRatio === 1
                        ? undefined
                        : [pixelRatio, 0, 0, pixelRatio, 0, 0],
            });
            cancel = () => task.cancel();
            await task.promise;
            const content = await documentPage.getTextContent();
            if (active) {
                setText(
                    content.items
                        .map((item) =>
                            'str' in item
                                ? item.str +
                                  ('hasEOL' in item && item.hasEOL ? '\n' : ' ')
                                : '',
                        )
                        .join(''),
                );
                setRendered(true);
            }
        })().catch((cause) => {
            if (active && cause?.name !== 'RenderingCancelledException')
                setError(
                    t(
                        'L’affichage de cette page a échoué. Ouvrez le PDF ou réessayez.',
                    ),
                );
        });
        return () => {
            active = false;
            cancel();
        };
    }, [pdf, page, width, zoom]);
    return (
        <section
            className="course-pdf-reader"
            aria-label={t('Lecteur PDF : ') + title}
        >
            <div className="course-pdf-toolbar">
                <div>
                    <button
                        type="button"
                        aria-label={t('Page précédente')}
                        disabled={!pdf || page === 1}
                        onClick={() => setPage(page - 1)}
                    >
                        <ChevronLeft size={18} aria-hidden />
                    </button>
                    <span aria-live="polite">
                        {t('Page')}
                        {page} / {pdf?.numPages ?? '…'}
                    </span>
                    <button
                        type="button"
                        aria-label={t('Page suivante')}
                        disabled={!pdf || page === pdf.numPages}
                        onClick={() => setPage(page + 1)}
                    >
                        <ChevronRight size={18} aria-hidden />
                    </button>
                </div>
                <div>
                    <button
                        type="button"
                        aria-label={t('Réduire le PDF')}
                        disabled={zoom <= 0.75}
                        onClick={() =>
                            setZoom((current) => Math.max(0.75, current - 0.25))
                        }
                    >
                        <Minus size={17} aria-hidden />
                    </button>
                    <span>{Math.round(zoom * 100)} %</span>
                    <button
                        type="button"
                        aria-label={t('Agrandir le PDF')}
                        disabled={zoom >= 2}
                        onClick={() =>
                            setZoom((current) => Math.min(2, current + 0.25))
                        }
                    >
                        <Plus size={17} aria-hidden />
                    </button>
                </div>
            </div>
            {error ? (
                <p role="alert" className="course-error">
                    {error}
                    <button
                        type="button"
                        className="course-retry"
                        onClick={() => window.location.reload()}
                    >
                        {t('Recharger la lecture')}
                    </button>
                </p>
            ) : (
                <p className="course-pdf-status" role="status">
                    {rendered
                        ? t('Page affichée.')
                        : t('Chargement de la page…')}
                </p>
            )}
            <div ref={frame} className="course-pdf-frame">
                <canvas
                    ref={canvas}
                    role="img"
                    aria-label={title + t(' — page ') + page}
                    data-rendered={rendered}
                />
            </div>
            {text && (
                <details className="course-pdf-text">
                    <summary>{t('Lire le texte de la page')}</summary>
                    <p>{text}</p>
                </details>
            )}
        </section>
    );
}
