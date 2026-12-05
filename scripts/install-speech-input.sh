#!/bin/sh
# Installation facultative du moteur de dictée local. Aucun secret ni fournisseur externe activé.
set -eu
speech_runtime="${CAP_MENTOR_RUNTIME:-$HOME/cap-mentor-runtime}"
speech_checkout="$speech_runtime/whisper.cpp"
speech_commit=197887742188b0ca0368e350b6815e57a80e1375
mkdir -p "$speech_runtime"
if [ ! -d "$speech_checkout/.git" ]; then
    git clone https://github.com/ggml-org/whisper.cpp.git "$speech_checkout"
fi
# Ne pas écraser des modifications éventuelles d'une installation existante.
if [ -n "$(git -C "$speech_checkout" status --porcelain --untracked-files=no)" ]; then
    echo 'Le checkout Whisper contient des modifications. Installation interrompue.' >&2
    exit 1
fi
git -C "$speech_checkout" checkout --detach "$speech_commit"
# Configuration compatible avec les processeurs anciens, y compris sans AVX2.
cmake -S "$speech_checkout" -B "$speech_checkout/build" -DCMAKE_BUILD_TYPE=Release \
    -DWHISPER_BUILD_TESTS=OFF -DGGML_NATIVE=OFF -DGGML_AVX=OFF -DGGML_AVX2=OFF \
    -DGGML_BMI2=OFF -DGGML_FMA=OFF -DGGML_F16C=OFF
cmake --build "$speech_checkout/build" -j2 --target whisper-cli
speech_model="$speech_checkout/models/ggml-base.bin"
if [ ! -f "$speech_model" ]; then
    curl --fail --location --retry 4 https://huggingface.co/ggerganov/whisper.cpp/resolve/main/ggml-base.bin -o "$speech_model.part"
    echo "60ed5bc3dd14eea856493d334349b405782ddcaf0028d4b5df4088345fba2efe  $speech_model.part" | sha256sum --check
    mv "$speech_model.part" "$speech_model"
fi
echo "60ed5bc3dd14eea856493d334349b405782ddcaf0028d4b5df4088345fba2efe  $speech_model" | sha256sum --check
printf 'Moteur et modèle prêts dans %s. Configurer CAP_MENTOR_STT_ENABLED, CAP_MENTOR_WHISPER_BIN et CAP_MENTOR_WHISPER_MODEL dans .env.\n' "$speech_runtime"
