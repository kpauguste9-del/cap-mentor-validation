import {
    loadRnnoise,
    RnnoiseWorkletNode,
} from '@sapphi-red/web-noise-suppressor';
import workletUrl from '@sapphi-red/web-noise-suppressor/rnnoiseWorklet.js?url';
import wasmUrl from '@sapphi-red/web-noise-suppressor/rnnoise.wasm?url';
import simdUrl from '@sapphi-red/web-noise-suppressor/rnnoise_simd.wasm?url';

/** Prepares local RNNoise at its required 48 kHz, before opening the microphone. */
export async function prepareMicrophoneDenoiser() {
    const context = new AudioContext({ sampleRate: 48000 });
    let node: RnnoiseWorkletNode | null = null;
    let source: MediaStreamAudioSourceNode | null = null;
    let destination: MediaStreamAudioDestinationNode | null = null;
    let filter: BiquadFilterNode | null = null;
    let closed = false;
    async function close() {
        if (closed) return;
        closed = true;
        source?.disconnect();
        filter?.disconnect();
        node?.disconnect();
        node?.destroy();
        destination?.stream.getTracks().forEach((track) => track.stop());
        await context.close().catch(() => {});
    }
    try {
        const binary = await loadRnnoise({ url: wasmUrl, simdUrl });
        await context.audioWorklet.addModule(workletUrl);
        node = new RnnoiseWorkletNode(context, {
            maxChannels: 1,
            wasmBinary: binary,
        });
        filter = context.createBiquadFilter();
        filter.type = 'highpass';
        filter.frequency.value = 80;
        destination = context.createMediaStreamDestination();
        node.connect(destination);
        filter.connect(node);
        return {
            async process(stream: MediaStream) {
                if (closed) throw new Error('Audio filter closed');
                source = context.createMediaStreamSource(stream);
                source.connect(filter!);
                // No connection to context.destination: the microphone is never played through speakers.
                await context.resume();
                return destination!.stream;
            },
            close,
        };
    } catch (failure) {
        await close();
        throw failure;
    }
}
