import sys
import types
import unittest
from unittest.mock import AsyncMock, patch

if "src.open_llm_vtuber.tts.piper_tts" not in sys.modules:
    try:
        import src.open_llm_vtuber.tts.piper_tts  # noqa: F401
    except ImportError:
        stub = types.ModuleType("src.open_llm_vtuber.tts.piper_tts")
        stub.TTSEngine = object
        sys.modules["src.open_llm_vtuber.tts.piper_tts"] = stub

import personas  # noqa: E402
from engine import MentorReply, MentorRequest, RouteDecision, RouteRequest, mentor, route  # noqa: E402


class PersonaTest(unittest.TestCase):
    def test_identity_is_prepended_to_the_system_prompt(self):
        messages = personas.apply([{"role": "system", "content": "Tâche."}, {"role": "user", "content": "x"}], "mentor")
        self.assertTrue(messages[0]["content"].startswith("Tu es le Mentor"))
        self.assertTrue(messages[0]["content"].endswith("Tâche."))
        self.assertEqual(len(messages), 2)

    def test_personalities_differ(self):
        self.assertLess(personas.PERSONAS["documentaliste"].temperature, personas.PERSONAS["mentor"].temperature)
        self.assertIn("Documentaliste", personas.PERSONAS["mentor"].identity)


class OrchestratorTest(unittest.IsolatedAsyncioTestCase):
    async def test_route_uses_the_orchestrator_persona(self):
        decision = RouteDecision(agent="mentor", intent="relation_famille")
        with patch("engine.generate", new=AsyncMock(return_value=decision)) as model:
            result = await route(RouteRequest(message="Un parent m’a crié dessus", context="tableau"))
        self.assertEqual(result.agent, "mentor")
        self.assertEqual(model.await_args.kwargs["persona"], "orchestrateur")

    async def test_mentor_drops_unknown_actions(self):
        reply = MentorReply(text="Je comprends que ce retard vous pèse. Que voulez-vous lui dire en premier ?", action="supprimer-compte")
        with patch("engine.generate", new=AsyncMock(return_value=reply)) as model:
            result = await mentor(MentorRequest(message="J’étais en retard", actions=[{"key": "coach", "label": "Coach"}]))
        self.assertIsNone(result.action)
        self.assertEqual(model.await_args.kwargs["persona"], "mentor")


if __name__ == "__main__":
    unittest.main()
