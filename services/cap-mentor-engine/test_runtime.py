import os
import unittest
from unittest.mock import patch

import httpx
from engine import app


class TextRuntimeTest(unittest.IsolatedAsyncioTestCase):
    async def test_text_service_starts_without_piper_or_voice_models_and_protects_health(self):
        with patch.dict(os.environ, {'CAP_MENTOR_LLM_BACKEND': 'ollama', 'CAP_MENTOR_MODEL': 'test',
                                    'CAP_MENTOR_ENGINE_TOKEN': 'k' * 40, 'CAP_MENTOR_VOICE_ENABLED': 'false',
                                    'CAP_MENTOR_EXTERNAL_AI_ALLOWED': 'false'}):
            async with app.router.lifespan_context(app):
                async with httpx.AsyncClient(transport=httpx.ASGITransport(app=app), base_url='http://test') as client:
                    self.assertEqual((await client.post('/health')).status_code, 401)
                    headers = {'Authorization': 'Bearer ' + 'k' * 40}
                    status = await client.post('/health', headers=headers)
                    self.assertEqual(status.status_code, 200)
                    self.assertEqual(status.json(), {'status': 'ok', 'backend': 'ollama', 'model': 'test', 'voice': False})
                    transcript = await client.post('/transcribe', json={'audio': 'a'*44})
                    self.assertEqual(transcript.status_code, 401)
                    with patch.dict(os.environ, {'CAP_MENTOR_STT_ENABLED': 'false'}):
                        transcript = await client.post('/transcribe', headers=headers, json={'audio': 'a'*44})
                        self.assertEqual(transcript.status_code, 503)
                    transcript = await client.post('/transcribe', headers=headers, json={'audio': 'a'*44, 'language': 'invalid'})
                    self.assertEqual(transcript.status_code, 422)
                    voice = await client.post('/audio', headers=headers, json={'character': 'coach', 'text': 'Bonjour.'})
                    self.assertEqual(voice.status_code, 503)


if __name__ == '__main__':
    unittest.main()
