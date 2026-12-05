"""Liste les modèles du fournisseur explicitement choisi ; aucun secret affiché."""
import argparse
import asyncio
import os
from pathlib import Path

import httpx
import providers


async def run(backend, model=None):
    providers.load_env_file(Path(__file__).resolve().parents[2] / '.env')
    base, key_name = providers.OPENAI_COMPATIBLE[backend]
    key = os.environ.get(key_name, '')
    if not key:
        raise SystemExit(key_name+' est absent du .env local.')
    try:
        async with httpx.AsyncClient(trust_env=False, timeout=30) as client:
            if model:
                response = await client.post(base+'/chat/completions', headers={'Authorization': 'Bearer '+key},
                    json={'model': model, 'messages': [{'role': 'user', 'content': 'Bonjour, réponds uniquement bonjour.'}], 'max_tokens': 20})
                if response.status_code != 200:
                    body = response.json()
                    message = body.get('message', body.get('error', 'Erreur sans détail')) if isinstance(body, dict) else 'Erreur sans détail'
                    raise SystemExit(f'HTTP {response.status_code} : {str(message).replace(key, "[clé masquée]")[:600]}')
                print('Génération de diagnostic acceptée.')
                return
            response = await client.get(base+'/models', headers={'Authorization': 'Bearer '+key})
        if response.status_code != 200:
            raise SystemExit(f'Vérification refusée : HTTP {response.status_code}.')
        print(f'Clé {backend} acceptée. Modèles accessibles :')
        for model in response.json().get('data', []):
            if model.get('capabilities', {}).get('completion_chat', True):
                print(model['id'])
    except httpx.HTTPError:
        raise SystemExit('Connexion au fournisseur impossible ; aucun secret affiché.') from None


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--backend', choices=['mistral'], required=True)
    parser.add_argument('--diagnose-model')
    args = parser.parse_args()
    asyncio.run(run(args.backend, args.diagnose_model))
