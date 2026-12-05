"""Vérifie la clé et liste les modèles de texte, sans afficher de secret."""
import asyncio
import argparse
import os
from pathlib import Path

import httpx
import providers


async def main(model=None):
    providers.load_env_file(Path(__file__).resolve().parents[2] / '.env')
    key = os.environ.get('GEMINI_API_KEY', '')
    if not key:
        raise SystemExit('GEMINI_API_KEY est absent du .env local.')
    try:
        async with httpx.AsyncClient(trust_env=False, timeout=30) as client:
            if model:
                from engine import RouteDecision
                settings = providers.LLMSettings('gemini', model,
                    'https://generativelanguage.googleapis.com/v1beta/openai', key, {'Authorization': 'Bearer '+key})
                response = await client.post(providers.chat_url(settings), headers=settings.headers,
                    json=providers.openai_payload(settings,
                        [{'role': 'user', 'content': 'Classe une question sur la relation avec un parent : agent mentor et intent relation_famille.'}],
                        RouteDecision.model_json_schema(), 'RouteDecision', 100))
                if response.status_code != 200:
                    details = response.json()
                    details = details if isinstance(details, list) else [details]
                    message = ' '.join(str(item.get('error', {}).get('message', 'Erreur sans détail')) for item in details).replace(key, '[clé masquée]')
                    raise SystemExit(f'HTTP {response.status_code} : {message[:700]}')
                print('Sortie structurée acceptée : '+str(response.json()['choices'][0]['message']['content']))
                return
            response = await client.get('https://generativelanguage.googleapis.com/v1beta/models',
                                        headers={'x-goog-api-key': key})
        if response.status_code != 200:
            raise SystemExit(f'Google refuse la vérification (HTTP {response.status_code}). Aucun secret affiché.')
        models = [item['name'].removeprefix('models/') for item in response.json().get('models', [])
                  if 'generateContent' in item.get('supportedGenerationMethods', [])
                  and 'gemini' in item['name'] and not any(s in item['name'] for s in ('image', 'tts', 'live', 'robotics'))]
        print('Clé Google acceptée. Modèles de dialogue accessibles :')
        print('\n'.join(models))
    except httpx.HTTPError:
        raise SystemExit('Connexion Google impossible. Vérifiez le réseau ; aucun détail contenant la clé n’est affiché.') from None


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--diagnose-model')
    asyncio.run(main(parser.parse_args().diagnose_model))
