import { useEffect, useRef, useState } from 'react';
import { Mic, Square } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import type { MicVAD } from '@ricky0123/vad-web';

type Props = {
    simulation: string;
    disabled: boolean;
    availableCharacters: number;
    onTranscript: (text: string) => void;
    onSpeech: () => void;
    onPending: (pending: boolean) => void;
};

export default function SimulationMicrophone(props: Props) {
    const [status, setStatus] = useState<
        'idle' | 'loading' | 'listening' | 'speaking' | 'transcribing'
    >('idle');
    const [error, setError] = useState('');
    const [level, setLevel] = useState(0);
    const [elapsed, setElapsed] = useState(0);
    const [devices, setDevices] = useState<MediaDeviceInfo[]>([]);
    const [device, setDevice] = useState('');
    const [denoise, setDenoise] = useState(true);
    const [filterNotice, setFilterNotice] = useState('');
    const denoiser = useRef<Awaited<
        ReturnType<
            typeof import('@/lib/microphone-denoise').prepareMicrophoneDenoiser
        >
    > | null>(null);
    const [spokenLanguage, setSpokenLanguage] = useState('fr');
    const [preview, setPreview] = useState('');
    const previewUrl = useRef('');
    const heardSpeech = useRef(false);
    const [paused, setPaused] = useState(false);
    const frames = useRef<Float32Array[]>([]);
    const frameCount = useRef(0);
    const levelTime = useRef(0);
    const finishing = useRef(false);
    const sendAudio = useRef<((samples: Float32Array) => Promise<void>) | null>(
        null,
    );

    const callbacks = useRef(props);
    const vad = useRef<MicVAD | null>(null);
    const stream = useRef<MediaStream | null>(null);
    const version = useRef(0);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const request = useRef<AbortController | null>(null);
    useEffect(() => {
        callbacks.current = props;
    });

    useEffect(() => {
        const refresh = () => {
            void navigator.mediaDevices
                ?.enumerateDevices()
                .then((items) =>
                    setDevices(
                        items.filter((item) => item.kind === 'audioinput'),
                    ),
                )
                .catch(() => {});
        };
        refresh();
        navigator.mediaDevices?.addEventListener('devicechange', refresh);
        return () =>
            navigator.mediaDevices?.removeEventListener(
                'devicechange',
                refresh,
            );
    }, []);
    useEffect(() => {
        if (status !== 'transcribing') return;
        setElapsed(0);
        const interval = setInterval(
            () => setElapsed((seconds) => seconds + 1),
            1000,
        );
        return () => clearInterval(interval);
    }, [status]);

    function clearTimer() {
        if (timer.current) clearTimeout(timer.current);
        timer.current = null;
    }
    function release() {
        clearTimer();
        frames.current = [];
        frameCount.current = 0;
        stream.current?.getTracks().forEach((track) => track.stop());
        stream.current = null;
        if (denoiser.current) void denoiser.current.close();
        denoiser.current = null;
        const current = vad.current;
        vad.current = null;
        if (current) void current.destroy();
    }
    function cancel() {
        version.current++;
        request.current?.abort();
        request.current = null;
        release();
        callbacks.current.onPending(false);
    }
    useEffect(
        () => () => {
            cancel();
            if (previewUrl.current) URL.revokeObjectURL(previewUrl.current);
        },
        [],
    );
    useEffect(() => {
        if (props.disabled) {
            cancel();
            setStatus('idle');
        }
    }, [props.disabled]);
    useEffect(() => {
        const hidden = () => {
            // The microphone must close in the background, but completed audio must still return its text.
            if (document.hidden && !request.current) {
                cancel();
                setStatus('idle');
            }
        };
        document.addEventListener('visibilitychange', hidden);
        return () => document.removeEventListener('visibilitychange', hidden);
    }, []);

    async function finish(manual = true) {
        if (finishing.current) return;
        finishing.current = true;
        const attempt = version.current;
        const captured = frames.current;
        const count = frameCount.current;
        try {
            await vad.current?.pause();
            // Silero may not validate a quiet/short utterance. Manual finish still submits the bounded recording.
            if (
                attempt === version.current &&
                count >= 3200 &&
                (manual || heardSpeech.current) &&
                sendAudio.current
            ) {
                const samples = new Float32Array(count);
                let offset = 0;
                for (const frame of captured) {
                    samples.set(frame, offset);
                    offset += frame.length;
                }
                let peak = 0;
                for (const sample of samples)
                    peak = Math.max(peak, Math.abs(sample));
                if (peak >= 0.0016) {
                    await sendAudio.current(samples);
                    return;
                }
            }
            if (attempt === version.current) {
                cancel();
                setStatus('idle');
                setLevel(0);
                setError(
                    t(
                        'Aucun signal vocal exploitable. Vérifiez le microphone sélectionné et son volume.',
                    ),
                );
            }
        } finally {
            finishing.current = false;
        }
    }

    async function start() {
        if (props.disabled || status !== 'idle') return;
        setError('');
        setFilterNotice('');
        setLevel(0);
        setPaused(false);
        heardSpeech.current = false;
        if (previewUrl.current) URL.revokeObjectURL(previewUrl.current);
        previewUrl.current = '';
        setPreview('');
        frames.current = [];
        frameCount.current = 0;
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            setError(
                t(
                    'Le microphone nécessite HTTPS ou une adresse locale et un navigateur compatible.',
                ),
            );
            return;
        }
        // Stop the character before opening the microphone so its loudspeaker voice is not recorded as the teacher.
        callbacks.current.onSpeech();
        const attempt = ++version.current;
        setStatus('loading');
        callbacks.current.onPending(true);
        try {
            // Load the detector before opening the stream so the first words are not lost during model loading.
            const { MicVAD, utils } = await import('@ricky0123/vad-web');
            if (attempt !== version.current) return;
            if (denoise) {
                try {
                    const { prepareMicrophoneDenoiser } =
                        await import('@/lib/microphone-denoise');
                    const prepared = await prepareMicrophoneDenoiser();
                    if (attempt !== version.current) {
                        await prepared.close();
                        return;
                    }
                    denoiser.current = prepared;
                } catch {
                    if (attempt !== version.current) return;
                    setFilterNotice(
                        t(
                            'Filtre renforcé indisponible : réduction du bruit du navigateur utilisée.',
                        ),
                    );
                }
            }
            if (attempt !== version.current) return;

            const transmit = async (samples: Float32Array) => {
                if (attempt !== version.current) return;
                // Invalidate callbacks before destroying the detector (pause can submit speech).
                version.current++;
                const transcriptionVersion = version.current;
                release();
                if (samples.length > 320000) {
                    setError(
                        t(
                            'Phrase trop longue. Parlez pendant 20 secondes maximum.',
                        ),
                    );
                    setStatus('idle');
                    callbacks.current.onPending(false);
                    return;
                }
                setStatus('transcribing');
                const controller = new AbortController();
                request.current = controller;
                const timeout = setTimeout(() => controller.abort(), 100000);
                try {
                    const blob = new Blob(
                        [utils.encodeWAV(samples, 1, 16000, 1, 16)],
                        { type: 'audio/wav' },
                    );
                    if (previewUrl.current)
                        URL.revokeObjectURL(previewUrl.current);
                    previewUrl.current = URL.createObjectURL(blob);
                    setPreview(previewUrl.current);
                    const body = new FormData();
                    body.append('audio', blob, 'speech.wav');
                    body.append('language', spokenLanguage);
                    const token = document.cookie
                        .split('; ')
                        .find((item) => item.startsWith('XSRF-TOKEN='));
                    const response = await fetch(
                        '/simulation/' +
                            callbacks.current.simulation +
                            '/transcription',
                        {
                            method: 'POST',
                            credentials: 'same-origin',
                            body,
                            signal: controller.signal,
                            headers: {
                                Accept: 'application/json',
                                'X-XSRF-TOKEN': decodeURIComponent(
                                    token?.slice(11) ?? '',
                                ),
                            },
                        },
                    );
                    const result = (await response.json()) as {
                        text?: string;
                        message?: string;
                    };
                    if (!response.ok || typeof result.text !== 'string')
                        throw new Error(
                            result.message ||
                                t(
                                    'La transcription a échoué. Réessayez ou utilisez le clavier.',
                                ),
                        );
                    if (transcriptionVersion !== version.current) return;
                    if (
                        result.text.length + 1 >
                        callbacks.current.availableCharacters
                    )
                        throw new Error(
                            t(
                                'La réponse est trop longue. Raccourcissez le texte avant de dicter.',
                            ),
                        );
                    callbacks.current.onTranscript(result.text);
                } catch (failure) {
                    if (transcriptionVersion === version.current)
                        setError(
                            failure instanceof Error &&
                                failure.name !== 'AbortError'
                                ? failure.message
                                : t(
                                      'La transcription a échoué. Réessayez ou utilisez le clavier.',
                                  ),
                        );
                } finally {
                    clearTimeout(timeout);
                    if (transcriptionVersion === version.current) {
                        setStatus('idle');
                        callbacks.current.onPending(false);
                        request.current = null;
                    }
                }
            };
            sendAudio.current = transmit;
            const detector = await MicVAD.new({
                model: 'v5',
                startOnLoad: false,
                baseAssetPath: '/vad/',
                onnxWASMBasePath: '/vad/',
                ortConfig: (ort) => {
                    ort.env.wasm.numThreads = 1;
                },
                getStream: async () => {
                    const media = await navigator.mediaDevices.getUserMedia({
                        audio: {
                            deviceId: device ? { exact: device } : undefined,
                            channelCount: 1,
                            sampleRate: { ideal: 48000 },
                            echoCancellation: true,
                            noiseSuppression: !denoiser.current,
                            autoGainControl: false,
                        },
                    });
                    if (attempt !== version.current) {
                        media.getTracks().forEach((track) => track.stop());
                        throw new DOMException(
                            'Microphone cancelled',
                            'AbortError',
                        );
                    }
                    stream.current = media;
                    void navigator.mediaDevices
                        .enumerateDevices()
                        .then((items) => {
                            if (attempt === version.current)
                                setDevices(
                                    items.filter(
                                        (item) => item.kind === 'audioinput',
                                    ),
                                );
                        })
                        .catch(() => {});
                    if (!denoiser.current) return media;
                    try {
                        const filtered = await denoiser.current.process(media);
                        if (attempt !== version.current) {
                            filtered
                                .getTracks()
                                .forEach((track) => track.stop());
                            throw new DOMException(
                                'Microphone cancelled',
                                'AbortError',
                            );
                        }
                        return filtered;
                    } catch (failure) {
                        if (attempt !== version.current) throw failure;
                        await denoiser.current?.close();
                        denoiser.current = null;
                        await media
                            .getAudioTracks()[0]
                            ?.applyConstraints({
                                noiseSuppression: true,
                                autoGainControl: false,
                            })
                            .catch(() => {});
                        setFilterNotice(
                            t(
                                'Filtre renforcé indisponible : réduction du bruit du navigateur utilisée.',
                            ),
                        );
                        return media;
                    }
                },
                positiveSpeechThreshold: 0.5,
                negativeSpeechThreshold: 0.35,
                minSpeechMs: 250,
                redemptionMs: 1000,
                preSpeechPadMs: 300,
                submitUserSpeechOnPause: true,
                onFrameProcessed: (_probability, frame) => {
                    if (attempt !== version.current) return;
                    let sum = 0;
                    for (const sample of frame) sum += sample * sample;
                    if (performance.now() - levelTime.current > 120) {
                        levelTime.current = performance.now();
                        setLevel(
                            Math.min(1, Math.sqrt(sum / frame.length) * 12),
                        );
                    }
                    const remaining = 320000 - frameCount.current;
                    if (remaining > 0) {
                        const copy = frame.slice(0, remaining);
                        frames.current.push(copy);
                        frameCount.current += copy.length;
                    }
                    if (frameCount.current >= 320000) void finish(false);
                },
                onSpeechRealStart: () => {
                    if (attempt !== version.current) return;
                    clearTimer();
                    heardSpeech.current = true;
                    setPaused(false);
                    callbacks.current.onSpeech();
                    setStatus('speaking');
                    timer.current = setTimeout(() => {
                        void finish(false);
                    }, 18000);
                },
                onVADMisfire: () => {
                    if (attempt !== version.current) return;
                    setStatus('listening');
                },
                onSpeechEnd: () => {
                    if (attempt !== version.current) return;
                    // Preserve hesitations; explicit finish or the duration cap submits the whole recording.
                    setPaused(true);
                    setStatus('listening');
                },
            });
            if (attempt !== version.current) {
                await detector.destroy();
                return;
            }
            vad.current = detector;
            await detector.start();
            if (attempt !== version.current) return;
            setStatus('listening');
            timer.current = setTimeout(() => {
                cancel();
                setStatus('idle');
                setError(t('Aucune parole détectée. Vous pouvez réessayer.'));
            }, 30000);
        } catch (failure) {
            if (attempt !== version.current) return;
            cancel();
            setStatus('idle');
            setError(
                failure instanceof DOMException &&
                    failure.name === 'NotAllowedError'
                    ? t(
                          'Accès au microphone refusé. Autorisez-le dans votre navigateur ou utilisez le clavier.',
                      )
                    : t(
                          'Le microphone n’a pas pu démarrer. Vérifiez le périphérique et réessayez.',
                      ),
            );
        }
    }

    const recording = status === 'listening' || status === 'speaking';
    return (
        <div className="space-y-2 rounded-lg border p-3">
            <div className="flex flex-wrap items-center gap-3">
                <Button
                    type="button"
                    variant="outline"
                    disabled={props.disabled || status === 'transcribing'}
                    onClick={() => {
                        if (recording) void finish();
                        else if (status === 'loading') {
                            cancel();
                            setStatus('idle');
                        } else void start();
                    }}
                >
                    {status === 'idle' ? (
                        <Mic aria-hidden="true" />
                    ) : (
                        <Square aria-hidden="true" />
                    )}
                    {t(
                        status === 'idle'
                            ? 'Dicter ma réponse'
                            : status === 'transcribing'
                              ? 'Transcription en cours…'
                              : status === 'loading'
                                ? 'Annuler le démarrage du micro'
                                : 'Terminer la dictée',
                    )}
                </Button>
                <span
                    role="status"
                    aria-live="polite"
                    className="text-sm text-muted-foreground"
                >
                    {status === 'listening' &&
                        t(
                            paused
                                ? 'Pause détectée : continuez ou terminez la dictée.'
                                : 'Micro actif : je vous écoute.',
                        )}
                    {status === 'speaking' &&
                        t(
                            'Parole détectée : le personnage vous laisse parler.',
                        )}
                    {status === 'loading' && t('Chargement du microphone…')}
                    {status === 'transcribing' &&
                        t(
                            'Transcription locale : cela peut prendre quelques dizaines de secondes.',
                        )}
                </span>
            </div>
            {status === 'transcribing' && (
                <p className="text-xs text-muted-foreground" aria-live="off">
                    {elapsed} {t('s')}
                </p>
            )}
            {recording && (
                <div className="flex items-center gap-2 text-xs">
                    <span>{t('Niveau du microphone')}</span>
                    <meter
                        aria-label={t('Niveau du microphone')}
                        min={0}
                        max={1}
                        value={level}
                        className="h-3 flex-1"
                    />
                </div>
            )}
            <label className="flex items-center gap-2 text-xs">
                <input
                    type="checkbox"
                    checked={denoise}
                    onChange={(event) => setDenoise(event.target.checked)}
                    disabled={status !== 'idle'}
                />
                {t('Réduction du bruit renforcée')}
            </label>
            {filterNotice && (
                <p role="status" className="text-xs text-muted-foreground">
                    {filterNotice}
                </p>
            )}
            <label className="flex flex-wrap items-center gap-2 text-xs">
                {t('Langue parlée')}
                <select
                    value={spokenLanguage}
                    onChange={(event) => setSpokenLanguage(event.target.value)}
                    disabled={status !== 'idle'}
                    className="rounded border bg-background p-1"
                >
                    <option value="fr">Français</option>
                    <option value="en">English</option>
                    <option value="ar">العربية</option>
                    <option value="auto">{t('Détection automatique')}</option>
                </select>
            </label>
            {preview && (
                <div className="space-y-1 text-xs">
                    <p>
                        {t(
                            'Réécouter ma prise : vérifiez que votre phrase est complète et audible.',
                        )}
                    </p>
                    <audio
                        controls
                        preload="metadata"
                        src={preview}
                        aria-label={t('Réécouter ma prise')}
                        onPlay={props.onSpeech}
                        className="h-10 w-full"
                    />
                </div>
            )}
            {devices.length > 0 && (
                <label className="flex flex-wrap items-center gap-2 text-xs">
                    {t('Microphone utilisé')}
                    <select
                        value={device}
                        onChange={(event) => setDevice(event.target.value)}
                        disabled={status !== 'idle'}
                        className="max-w-full rounded border bg-background p-1"
                    >
                        <option value="">{t('Microphone par défaut')}</option>
                        {devices
                            .filter(
                                (item) =>
                                    item.deviceId &&
                                    item.deviceId !== 'default',
                            )
                            .map((item, index) => (
                                <option
                                    key={item.deviceId}
                                    value={item.deviceId}
                                >
                                    {item.label ||
                                        t('Microphone') + ' ' + (index + 1)}
                                </option>
                            ))}
                    </select>
                </label>
            )}
            <p className="text-xs text-muted-foreground">
                {t(
                    'Parlez, puis cliquez sur Terminer la dictée. Les pauses ne coupent pas votre phrase. Maximum 20 secondes ; relisez le texte avant de répondre.',
                )}
            </p>
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}
