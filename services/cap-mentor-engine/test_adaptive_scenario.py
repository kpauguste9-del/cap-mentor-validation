import unittest
from unittest.mock import AsyncMock, patch

from engine import Context, Turn, turn


class AdaptiveTurnTest(unittest.IsolatedAsyncioTestCase):
    async def test_repeated_generation_uses_a_question_about_the_target_skill(self):
        opening = "Je suis inquiète et je ne sais pas comment organiser le prochain cours."
        context = Context(
            character="nadia",
            card={
                "name": "Leïla",
                "scenario": "Premier contact avec le professeur.",
                "persona": "Parent inquiet",
                "focus": "suite",
                "success": "Convenir d’une action précise.",
            },
            messages=[
                {"role": "assistant", "text": opening, "emotion": "reserved"},
                {"role": "user", "text": "Qu’avez-vous déjà essayé ?"},
            ],
        )
        with patch("engine.generate", new=AsyncMock(return_value=Turn(text=opening, emotion="reserved"))) as model:
            response = await turn(context)
        self.assertEqual(model.await_count, 2)
        self.assertIn("prochaine séance", response.text)
