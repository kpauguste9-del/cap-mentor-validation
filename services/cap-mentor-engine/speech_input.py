"""Transcription locale bornée : WAV PCM mono 16 kHz -> whisper.cpp.
Aucun fournisseur distant, aucun audio conservé après la requête.
"""
import base64
import binascii
import io
import json
import os
from pathlib import Path
import struct
import subprocess
import tempfile
import threading
import wave

from fastapi import HTTPException

LOCK = threading.Lock()
MAX_SECONDS = 20


def decode_audio(encoded: str) -> bytes:
    try:
        blob = base64.b64decode(encoded, validate=True)
        if len(blob) > 650000:
            raise ValueError('size')
        with wave.open(io.BytesIO(blob), 'rb') as audio:
            frames = audio.getnframes()
            if (audio.getnchannels(), audio.getsampwidth(), audio.getframerate(), audio.getcomptype()) != (1, 2, 16000, 'NONE'):
                raise ValueError('format')
            if not 3200 <= frames <= 16000 * MAX_SECONDS:
                raise ValueError('duration')
            pcm = audio.readframes(frames)
            if len(pcm) != frames * 2:
                raise ValueError('truncated')
            if max(abs(x[0]) for x in struct.iter_unpack('<h', pcm)) < 50:
                raise ValueError('silence')
        return blob
    except (ValueError, binascii.Error, wave.Error, EOFError, struct.error):
        raise HTTPException(422, 'Audio invalide : utilisez une prise de parole de 0,2 à 20 secondes, WAV mono 16 kHz.') from None


def transcribe(encoded: str, language: str) -> dict:
    if os.environ.get('CAP_MENTOR_STT_ENABLED', '').lower() != 'true':
        raise HTTPException(503, 'La transcription locale est désactivée.')
    executable = Path(os.environ.get('CAP_MENTOR_WHISPER_BIN', ''))
    model = Path(os.environ.get('CAP_MENTOR_WHISPER_MODEL', ''))
    if not executable.is_file() or not os.access(executable, os.X_OK) or not model.is_file():
        raise HTTPException(503, 'Le modèle de transcription local est indisponible.')
    blob = decode_audio(encoded)
    if not LOCK.acquire(blocking=False):
        raise HTTPException(503, 'Une transcription est en cours. Réessayez dans un instant.')
    try:
        with tempfile.TemporaryDirectory(prefix='cap-speech-') as folder:
            source = Path(folder) / 'speech.wav'
            target = Path(folder) / 'result'
            source.write_bytes(blob)
            try:
                subprocess.run([str(executable), '-m', str(model), '-f', str(source), '-l', language,
                                '-t', '2', '-oj', '-of', str(target), '-np'],
                               check=True, timeout=90, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
                result = json.loads(target.with_suffix('.json').read_text())
                text = ' '.join(item['text'].strip() for item in result['transcription'] if isinstance(item.get('text'), str)).strip()
            except (subprocess.SubprocessError, OSError, ValueError, KeyError, TypeError):
                raise HTTPException(503, 'La transcription locale a échoué. Réessayez ou utilisez le clavier.') from None
            if not text or len(text) > 1000 or text.startswith('[') and text.endswith(']'):
                raise HTTPException(422, 'Aucune phrase exploitable. Réessayez avec une phrase courte.')
            return {'text': text}
    finally:
        LOCK.release()
