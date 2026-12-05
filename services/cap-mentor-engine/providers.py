"""Fournisseurs de génération du moteur Cap Mentor.

Le moteur choisit un seul fournisseur au démarrage, à partir de
CAP_MENTOR_LLM_BACKEND. Les fournisseurs locaux (ollama, llama.cpp) restent sur
la boucle locale. Les fournisseurs hébergés exigent en plus
CAP_MENTOR_EXTERNAL_AI_ALLOWED=true, après l'autorisation prévue par
docs/CAP_MENTOR_AI_ENGINE.md. Les clés ne sont jamais journalisées.
"""

from __future__ import annotations

import json
import os
from dataclasses import dataclass, field
from pathlib import Path

LOCAL_BACKENDS = {"ollama", "llama.cpp"}

# Fournisseurs qui exposent l'API « chat completions » compatible OpenAI.
OPENAI_COMPATIBLE = {
    "openai": ("https://api.openai.com/v1", "OPENAI_API_KEY"),
    "mistral": ("https://api.mistral.ai/v1", "MISTRAL_API_KEY"),
    "gemini": ("https://generativelanguage.googleapis.com/v1beta/openai", "GEMINI_API_KEY"),
    "groq": ("https://api.groq.com/openai/v1", "GROQ_API_KEY"),
    "xai": ("https://api.x.ai/v1", "XAI_API_KEY"),
    "deepseek": ("https://api.deepseek.com/v1", "DEEPSEEK_API_KEY"),
    "openrouter": ("https://openrouter.ai/api/v1", "OPENROUTER_API_KEY"),
    "openai-compatible": ("", "CAP_MENTOR_LLM_API_KEY"),
}
ANTHROPIC_BACKENDS = {"anthropic", "azure-claude"}
REMOTE_BACKENDS = set(OPENAI_COMPATIBLE) | ANTHROPIC_BACKENDS | {"azure-openai"}
ALL_BACKENDS = LOCAL_BACKENDS | REMOTE_BACKENDS

ENV_PREFIXES = (
    "CAP_MENTOR_", "AZURE_OPENAI_", "ANTHROPIC_", "OPENAI_", "MISTRAL_",
    "GEMINI_", "GROQ_", "XAI_", "DEEPSEEK_", "OPENROUTER_",
)


def load_env_file(path: Path) -> None:
    """Charge les réglages du moteur depuis le .env du projet Laravel.

    Seules les variables du moteur et des fournisseurs sont lues. Une variable
    déjà présente dans l'environnement du processus garde la priorité.
    """
    if not path.is_file():
        return
    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        key = key.removeprefix("export ").strip()
        value = value.strip()
        if len(value) >= 2 and value[0] == value[-1] and value[0] in "\"'":
            value = value[1:-1]
        if key.startswith(ENV_PREFIXES) and value != "" and key not in os.environ:
            os.environ[key] = value


@dataclass
class LLMSettings:
    backend: str
    model: str
    base_url: str = ""
    api_key: str = field(default="", repr=False)
    headers: dict[str, str] = field(default_factory=dict, repr=False)
    json_mode: str = "schema"
    effort: str = "low"
    foundry_resource: str = ""

    @property
    def remote(self) -> bool:
        return self.backend in REMOTE_BACKENDS


def _require(name: str) -> str:
    value = os.environ.get(name, "").strip()
    if not value:
        raise RuntimeError(f"{name} est requis pour le fournisseur choisi.")
    return value


def resolve_settings() -> LLMSettings:
    backend = os.environ.get("CAP_MENTOR_LLM_BACKEND", "ollama").strip()
    if backend not in ALL_BACKENDS:
        raise RuntimeError(
            f"CAP_MENTOR_LLM_BACKEND inconnu : {backend}. Valeurs possibles : {', '.join(sorted(ALL_BACKENDS))}."
        )
    if backend in REMOTE_BACKENDS and os.environ.get("CAP_MENTOR_EXTERNAL_AI_ALLOWED", "").lower() != "true":
        raise RuntimeError(
            "Fournisseur hébergé refusé : définir CAP_MENTOR_EXTERNAL_AI_ALLOWED=true "
            "après autorisation du traitement (loi 09-08, CNDP)."
        )
    json_mode = os.environ.get("CAP_MENTOR_JSON_MODE", "schema")
    if json_mode not in ("schema", "object"):
        raise RuntimeError("CAP_MENTOR_JSON_MODE doit valoir schema ou object.")

    if backend == "ollama":
        port = int(os.environ.get("CAP_MENTOR_LLM_PORT", "11434"))
        return LLMSettings(backend, os.environ.get("CAP_MENTOR_MODEL", "qwen2.5:1.5b"), f"http://127.0.0.1:{port}")
    if backend == "llama.cpp":
        port = int(os.environ.get("CAP_MENTOR_LLM_PORT", "8081"))
        return LLMSettings(backend, os.environ.get("CAP_MENTOR_MODEL", "qwen2.5:1.5b"), f"http://127.0.0.1:{port}/v1")

    if backend == "anthropic":
        return LLMSettings(
            backend,
            os.environ.get("CAP_MENTOR_MODEL", "claude-opus-5-5"),
            api_key=_require("ANTHROPIC_API_KEY"),
            effort=os.environ.get("CAP_MENTOR_EFFORT", "low"),
        )
    if backend == "azure-claude":
        return LLMSettings(
            backend,
            os.environ.get("CAP_MENTOR_MODEL", "claude-opus-5-5"),
            api_key=_require("ANTHROPIC_FOUNDRY_API_KEY"),
            foundry_resource=_require("ANTHROPIC_FOUNDRY_RESOURCE"),
            effort=os.environ.get("CAP_MENTOR_EFFORT", "low"),
        )
    if backend == "azure-openai":
        endpoint = _require("AZURE_OPENAI_ENDPOINT").rstrip("/")
        deployment = _require("AZURE_OPENAI_DEPLOYMENT")
        version = os.environ.get("AZURE_OPENAI_API_VERSION", "").strip()
        # Sans version : API v1 d'Azure OpenAI. Avec version : chemin par déploiement.
        base = (
            f"{endpoint}/openai/deployments/{deployment}?api-version={version}"
            if version else f"{endpoint}/openai/v1"
        )
        return LLMSettings(
            backend, deployment, base, _require("AZURE_OPENAI_API_KEY"),
            {"api-key": os.environ["AZURE_OPENAI_API_KEY"]}, json_mode,
        )

    default_url, key_name = OPENAI_COMPATIBLE[backend]
    base_url = (os.environ.get("CAP_MENTOR_LLM_BASE_URL", "").strip() or default_url).rstrip("/")
    if not base_url:
        raise RuntimeError("CAP_MENTOR_LLM_BASE_URL est requis pour openai-compatible.")
    key = _require(key_name)
    return LLMSettings(
        backend, _require("CAP_MENTOR_MODEL"), base_url, key,
        {"Authorization": f"Bearer {key}"}, json_mode,
    )


def chat_url(settings: LLMSettings) -> str:
    if "?api-version=" in settings.base_url:
        base, query = settings.base_url.split("?", 1)
        return f"{base}/chat/completions?{query}"
    return f"{settings.base_url}/chat/completions"


def openai_payload(
    settings: LLMSettings, messages: list[dict], schema: dict, name: str, limit: int, temperature: float = 0.25
) -> dict:
    payload: dict = {"model": settings.model, "messages": messages}
    if settings.backend == "llama.cpp":
        payload |= {"temperature": temperature, "max_tokens": limit}
    else:
        # Les modèles de raisonnement hébergés refusent souvent temperature ou max_tokens.
        payload["max_completion_tokens" if settings.backend in ("openai", "azure-openai") else "max_tokens"] = max(limit, 1024)
    if settings.json_mode == "object" and settings.remote:
        payload["messages"] = [
            *messages[:-1],
            {**messages[-1], "content": messages[-1]["content"]
             + "\n\nRéponds uniquement par un objet JSON conforme à ce schéma : "
             + json.dumps(schema, ensure_ascii=False)},
        ]
        payload["response_format"] = {"type": "json_object"}
    else:
        payload["response_format"] = {
            "type": "json_schema",
            "json_schema": {"name": name, "strict": settings.backend == "llama.cpp", "schema": schema},
        }
    return payload


def anthropic_client(settings: LLMSettings):
    from anthropic import AsyncAnthropic, AsyncAnthropicFoundry

    if settings.backend == "azure-claude":
        return AsyncAnthropicFoundry(api_key=settings.api_key, resource=settings.foundry_resource, timeout=150.0)
    return AsyncAnthropic(api_key=settings.api_key, timeout=150.0)


async def anthropic_generate(client, settings: LLMSettings, messages: list[dict], contract):
    """Appel Claude avec sortie structurée validée par le SDK."""
    system = "\n\n".join(m["content"] for m in messages if m["role"] == "system")
    conversation = [
        {"role": m["role"], "content": m["content"]} for m in messages if m["role"] in ("user", "assistant")
    ]
    if not conversation or conversation[0]["role"] != "user":
        conversation.insert(0, {"role": "user", "content": "Début de l’échange."})
    options = {}
    if settings.backend == "anthropic":
        # Repli serveur si le modèle décline : non disponible sur Microsoft Foundry.
        options = {"betas": ["server-side-fallback-2026-07-01"], "fallbacks": "default"}
    response = await client.beta.messages.parse(
        model=settings.model,
        max_tokens=16000,
        system=system,
        messages=conversation,
        output_format=contract,
        output_config={"effort": settings.effort},
        **options,
    )
    if response.stop_reason == "refusal" or response.parsed_output is None:
        raise ValueError("Réponse refusée ou incomplète.")
    return response.parsed_output
