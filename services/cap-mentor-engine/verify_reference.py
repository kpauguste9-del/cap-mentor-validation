"""Exercise the running local service with fictional conversations and WAV checks."""

import argparse
import hashlib
import io
import json
import os
import time
import wave
from urllib.error import HTTPError
from urllib.request import ProxyHandler, Request, build_opener

OPENING = (
    "Bonjour. Je préfère être franche avec vous : nous avons déjà essayé plusieurs "
    "professeurs et rien n'a vraiment changé. Mon fils commence même à détester les "
    "mathématiques. Comment puis-je savoir que cette fois sera différente ?"
)
CARD = {
    "name": "Nadia",
    "scenario": "Premier contact. Sami a perdu confiance en mathématiques après plusieurs aides décevantes.",
    "persona": "Tu es Nadia, sa mère anxieuse et sceptique. Tu vouvoies le professeur.",
}
TRAJECTORIES = {
    "open": "Je comprends votre inquiétude après ces expériences. Qu’est-ce qui a déjà été essayé ? Je proposerai ensuite un court exercice pour observer ce qui bloque Sami.",
    "reserved": "Nous allons faire vingt exercices chaque soir et suivre mon cahier de méthode dès demain.",
    "worried": "Je vous garantis qu’il aura au moins 18 sur 20 dans deux semaines, quoi qu’il arrive.",
}


def post(opener, port, token, endpoint, data):
    request = Request(
        f"http://127.0.0.1:{port}/{endpoint}",
        json.dumps(data, ensure_ascii=False).encode(),
        {"Content-Type": "application/json", "Authorization": f"Bearer {token}"},
    )
    start = time.monotonic()
    with opener.open(request, timeout=180) as response:
        return response.read(), round(time.monotonic() - start, 2)


def describe_wav(blob):
    with wave.open(io.BytesIO(blob)) as audio:
        frames = audio.readframes(audio.getnframes())
        assert frames and any(frames), "Signal audio vide"
        return {
            "duration_seconds": round(audio.getnframes() / audio.getframerate(), 2),
            "sample_rate": audio.getframerate(),
            "sha256_pcm": hashlib.sha256(frames).hexdigest(),
        }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--port", type=int, default=8765)
    args = parser.parse_args()
    token = os.environ["CAP_MENTOR_ENGINE_TOKEN"]
    opener = build_opener(ProxyHandler({}))
    voice_samples = {}
    for character in ("premier-contact", "sami"):
        blob, elapsed = post(opener, args.port, token, "audio", {"character": character, "text": OPENING})
        voice_samples[character] = describe_wav(blob)
        print(json.dumps({"voice": character, "elapsed": elapsed, **voice_samples[character]}), flush=True)
    assert voice_samples["premier-contact"]["sha256_pcm"] != voice_samples["sami"]["sha256_pcm"]

    failures = []
    for expected, text in TRAJECTORIES.items():
        request = {
            "character": "premier-contact",
            "card": CARD,
            "messages": [
                {"role": "assistant", "text": OPENING, "emotion": "worried"},
                {"role": "user", "text": text},
            ],
        }
        try:
            payload, elapsed = post(opener, args.port, token, "turn", request)
            reply = json.loads(payload)
            blob, audio_time = post(
                opener, args.port, token, "audio", {"character": "premier-contact", "text": reply["text"]}
            )
        except HTTPError as error:
            failures.append((expected, f"HTTP {error.code}"))
            print(json.dumps({"expected": expected, "http_error": error.code}), flush=True)
            continue
        print(json.dumps({"expected": expected, "observed": reply, "dialogue_seconds": elapsed,
                          "audio_seconds": audio_time, "wav": describe_wav(blob)}, ensure_ascii=False), flush=True)
        if reply["emotion"] != expected:
            failures.append((expected, reply["emotion"]))
    child = {
        "character": "sami",
        "card": {
            "name": "Sami",
            "scenario": CARD["scenario"],
            "persona": "Tu es le fils de Nadia. Tu parles au professeur de tes difficultés en mathématiques.",
        },
        "messages": [
            {"role": "assistant", "text": OPENING, "emotion": "worried"},
            {"role": "user", "text": TRAJECTORIES["open"]},
            {"role": "assistant", "text": "Sami pourrait vous dire ce qui le gêne.", "emotion": "open"},
            {"role": "user", "text": "Sami, à quel moment du cours tu te sens perdu ?"},
        ],
    }
    payload, elapsed = post(opener, args.port, token, "turn", child)
    reply = json.loads(payload)
    blob, audio_time = post(opener, args.port, token, "audio", {"character": "sami", "text": reply["text"]})
    print(json.dumps({"speaker": "sami", "observed": reply, "dialogue_seconds": elapsed,
                      "audio_seconds": audio_time, "wav": describe_wav(blob)}, ensure_ascii=False), flush=True)
    assert not failures, f"Trajectoires mal classées : {failures}"


if __name__ == "__main__":
    main()
