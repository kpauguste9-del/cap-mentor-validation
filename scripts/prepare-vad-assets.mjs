// Modèles et WebAssembly locaux : aucun CDN au moment de la dictée.
import { copyFile, mkdir } from 'node:fs/promises';
const target = new URL('../public/vad/', import.meta.url);
await mkdir(target, { recursive: true });
for (const [source, name] of [
    ['@ricky0123/vad-web/dist/silero_vad_v5.onnx', 'silero_vad_v5.onnx'],
    [
        '@ricky0123/vad-web/dist/vad.worklet.bundle.min.js',
        'vad.worklet.bundle.min.js',
    ],
    [
        'onnxruntime-web/dist/ort-wasm-simd-threaded.wasm',
        'ort-wasm-simd-threaded.wasm',
    ],
    [
        'onnxruntime-web/dist/ort-wasm-simd-threaded.mjs',
        'ort-wasm-simd-threaded.mjs',
    ],
]) {
    await copyFile(
        new URL('../node_modules/' + source, import.meta.url),
        new URL(name, target),
    );
}
// Conserver les licences des bibliothèques distribuées avec leurs ressources.
for (const name of ['vad', 'onnxruntime', 'silero', 'rnnoise', 'rnnoise-wasm-Apache-2.0', 'web-noise-suppressor']) {
    await copyFile(
        new URL('./licenses/' + name + '.txt', import.meta.url),
        new URL('LICENSE-' + name + '.txt', target),
    );
}
console.log('Ressources Silero V5 et ONNX Runtime copiées dans public/vad.');
