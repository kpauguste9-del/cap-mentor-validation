import os
import sys
import tempfile
import types
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import AsyncMock, MagicMock, patch

if "src.open_llm_vtuber.tts.piper_tts" not in sys.modules:
    try:
        import src.open_llm_vtuber.tts.piper_tts  # noqa: F401
    except ImportError:
        stub = types.ModuleType("src.open_llm_vtuber.tts.piper_tts")
        stub.TTSEngine = object
        sys.modules["src.open_llm_vtuber.tts.piper_tts"] = stub

import providers  # noqa: E402
from engine import CoachLine, app, generate  # noqa: E402

CLEAN = {k: v for k, v in os.environ.items() if not k.startswith(providers.ENV_PREFIXES)}


class SettingsTest(unittest.TestCase):
    def resolve(self, **env):
        with patch.dict(os.environ, {**CLEAN, **env}, clear=True):
            return providers.resolve_settings()

    def test_hosted_provider_requires_explicit_authorization(self):
        with self.assertRaisesRegex(RuntimeError, "EXTERNAL_AI_ALLOWED"):
            self.resolve(CAP_MENTOR_LLM_BACKEND="azure-openai")

    def test_missing_key_is_reported_by_name(self):
        with self.assertRaisesRegex(RuntimeError, "AZURE_OPENAI_API_KEY"):
            self.resolve(
                CAP_MENTOR_LLM_BACKEND="azure-openai", CAP_MENTOR_EXTERNAL_AI_ALLOWED="true",
                AZURE_OPENAI_ENDPOINT="https://x.openai.azure.com", AZURE_OPENAI_DEPLOYMENT="d",
            )

    def test_azure_openai_v1_and_versioned_urls(self):
        env = dict(
            CAP_MENTOR_LLM_BACKEND="azure-openai", CAP_MENTOR_EXTERNAL_AI_ALLOWED="true",
            AZURE_OPENAI_ENDPOINT="https://res.openai.azure.com/", AZURE_OPENAI_API_KEY="cle-secrete-azure",
            AZURE_OPENAI_DEPLOYMENT="mentor",
        )
        settings = self.resolve(**env)
        self.assertEqual(providers.chat_url(settings), "https://res.openai.azure.com/openai/v1/chat/completions")
        self.assertEqual(settings.headers, {"api-key": "cle-secrete-azure"})
        self.assertEqual(settings.model, "mentor")
        self.assertNotIn("cle-secrete-azure", repr(settings))
        versioned = self.resolve(**env, AZURE_OPENAI_API_VERSION="2024-10-21")
        self.assertEqual(
            providers.chat_url(versioned),
            "https://res.openai.azure.com/openai/deployments/mentor/chat/completions?api-version=2024-10-21",
        )

    def test_openai_compatible_providers_need_a_model(self):
        with self.assertRaisesRegex(RuntimeError, "CAP_MENTOR_MODEL"):
            self.resolve(CAP_MENTOR_LLM_BACKEND="mistral", CAP_MENTOR_EXTERNAL_AI_ALLOWED="true", MISTRAL_API_KEY="k")
        settings = self.resolve(
            CAP_MENTOR_LLM_BACKEND="gemini", CAP_MENTOR_EXTERNAL_AI_ALLOWED="true",
            GEMINI_API_KEY="g", CAP_MENTOR_MODEL="modele",
        )
        self.assertEqual(settings.headers["Authorization"], "Bearer g")
        self.assertTrue(providers.chat_url(settings).startswith("https://generativelanguage.googleapis.com/"))

    def test_claude_defaults(self):
        settings = self.resolve(
            CAP_MENTOR_LLM_BACKEND="anthropic", CAP_MENTOR_EXTERNAL_AI_ALLOWED="true", ANTHROPIC_API_KEY="a",
        )
        self.assertEqual((settings.model, settings.effort), ("claude-opus-5-5", "low"))

    def test_env_file_reads_only_engine_keys_and_keeps_process_values(self):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / ".env"
            path.write_text(
                'APP_KEY=secret\nCAP_MENTOR_LLM_BACKEND="mistral"\nMISTRAL_API_KEY=m\nCAP_MENTOR_MODEL=\n'
                "export OPENAI_API_KEY='o'\n",
                encoding="utf-8",
            )
            with patch.dict(os.environ, {**CLEAN, "MISTRAL_API_KEY": "process"}, clear=True):
                providers.load_env_file(path)
                self.assertEqual(os.environ["CAP_MENTOR_LLM_BACKEND"], "mistral")
                self.assertEqual(os.environ["MISTRAL_API_KEY"], "process")
                self.assertEqual(os.environ["OPENAI_API_KEY"], "o")
                self.assertNotIn("APP_KEY", os.environ)
                self.assertNotIn("CAP_MENTOR_MODEL", os.environ)

    def test_object_mode_puts_schema_in_the_last_message(self):
        settings = providers.LLMSettings("deepseek", "m", "https://x", "k", json_mode="object")
        payload = providers.openai_payload(
            settings, [{"role": "system", "content": "s"}, {"role": "user", "content": "u"}], {"type": "object"}, "N", 40,
        )
        self.assertEqual(payload["response_format"], {"type": "json_object"})
        self.assertIn("schéma", payload["messages"][-1]["content"])
        self.assertEqual(payload["max_tokens"], 1024)


class GenerateTest(unittest.IsolatedAsyncioTestCase):
    async def test_quota_and_subscription_errors_are_sanitized(self):
        import httpx
        from fastapi import HTTPException

        app.state.llm = providers.LLMSettings('gemini', 'test', 'https://example.test', 'secret')
        for status, expected in [(429, 429), (402, 503), (404, 503)]:
            with self.subTest(status=status):
                request = httpx.Request('POST', 'https://example.test')
                response = httpx.Response(status, request=request)
                app.state.client = SimpleNamespace(post=AsyncMock(return_value=response))
                with self.assertRaises(HTTPException) as error:
                    await generate([{'role': 'user', 'content': 'Essai fictif'}], CoachLine, 80)
                self.assertEqual(error.exception.status_code, expected)
                self.assertNotIn('secret', error.exception.detail)

    async def test_openai_compatible_generation_is_validated(self):
        response = MagicMock()
        response.json.return_value = {"choices": [{"message": {"content": '{"text": "Quel moment vous revient en premier ?"}'}}]}
        app.state.llm = providers.LLMSettings("openai", "m", "https://api.openai.com/v1", "k", {"Authorization": "Bearer k"})
        app.state.client = SimpleNamespace(post=AsyncMock(return_value=response))
        result = await generate([{"role": "system", "content": "s"}, {"role": "user", "content": "u"}], CoachLine, 80)
        self.assertEqual(result.text, "Quel moment vous revient en premier ?")
        call = app.state.client.post.await_args
        self.assertEqual(call.args[0], "https://api.openai.com/v1/chat/completions")
        self.assertEqual(call.kwargs["json"]["response_format"]["type"], "json_schema")
        self.assertEqual(call.kwargs["json"]["max_completion_tokens"], 1024)

    async def test_claude_starts_with_user_and_uses_server_fallback(self):
        parse = AsyncMock(return_value=SimpleNamespace(stop_reason="end_turn", parsed_output=CoachLine(text="Que retenez-vous de ce moment ?")))
        client = SimpleNamespace(beta=SimpleNamespace(messages=SimpleNamespace(parse=parse)))
        settings = providers.LLMSettings("anthropic", "claude-opus-5-5", api_key="a")
        messages = [{"role": "system", "content": "Rôle"}, {"role": "assistant", "content": "Bonjour"}, {"role": "user", "content": "Salut"}]
        result = await providers.anthropic_generate(client, settings, messages, CoachLine)
        self.assertEqual(result.text, "Que retenez-vous de ce moment ?")
        kwargs = parse.await_args.kwargs
        self.assertEqual(kwargs["system"], "Rôle")
        self.assertEqual(kwargs["messages"][0]["role"], "user")
        self.assertEqual(kwargs["messages"][-1], {"role": "user", "content": "Salut"})
        self.assertEqual(kwargs["fallbacks"], "default")
        self.assertEqual(kwargs["output_config"], {"effort": "low"})

        foundry = providers.LLMSettings("azure-claude", "claude-opus-5-5", api_key="a", foundry_resource="r")
        await providers.anthropic_generate(client, foundry, messages, CoachLine)
        self.assertNotIn("fallbacks", parse.await_args.kwargs)

    async def test_claude_refusal_becomes_an_engine_error(self):
        parse = AsyncMock(return_value=SimpleNamespace(stop_reason="refusal", parsed_output=None))
        app.state.llm = providers.LLMSettings("anthropic", "claude-opus-5-5", api_key="a")
        app.state.anthropic = SimpleNamespace(beta=SimpleNamespace(messages=SimpleNamespace(parse=parse)))
        from fastapi import HTTPException

        with self.assertRaises(HTTPException) as error:
            await generate([{"role": "user", "content": "u"}], CoachLine, 80)
        self.assertEqual(error.exception.status_code, 502)


if __name__ == "__main__":
    unittest.main()
