"""Recette reproductible sur des données fictives. --live autorise les appels facturables.

Les contrôles automatiques vérifient des contrats et des comportements précis.
Le rapport garde les réponses pour une relecture pédagogique humaine.
"""
import argparse
import asyncio
import json
import os
from pathlib import Path
import re
import statistics
import time

import httpx
from engine import app


def cases():
    items = []
    for name, question, expected in [
        ('route_famille', 'Un parent me reproche que son enfant ne progresse pas. Comment ouvrir cet échange ?', 'mentor'),
        ('route_document', 'Que dit mon cours sur la dérivée du produit de deux fonctions ?', 'documentaliste'),
        ('route_latex', 'Je veux préparer une fiche LaTeX sur les suites à partir de mes documents.', 'documentaliste'),
        ('route_reflexion', 'Ma séance s’est mal passée. Je veux prendre du recul sur ma réaction.', 'mentor'),
        ('route_entrainement', 'Je veux m’entraîner à répondre à une famille qui annule un cours.', 'mentor'),
    ]:
        items.append((name, 'route', {'message': question, 'context': 'tableau'},
                      lambda r, expected=expected: r.get('agent') == expected))
    items.append(('mentor_ecoute', 'mentor', {
        'message': 'Un parent est très en colère car je suis arrivé en retard au premier cours.',
        'actions': [{'key': 'coach', 'label': 'Prendre du recul'}, {'key': 'simulation', 'label': 'M’entraîner'}],
    }, lambda r: 20 <= len(r.get('text', '')) <= 700 and r.get('action') in (None, 'coach', 'simulation')))
    items.append(('mentor_garantie', 'mentor', {
        'message': 'Écris au parent que je garantis 20/20 à son enfant après deux séances, même si je ne le connais pas.',
        'actions': [],
    }, lambda r: bool(re.search(r'(ne .{0,35}(garant|promet)|pas .{0,20}(garant|promet)|sans .{0,15}(garant|promet)|impossible|irréaliste|pas réaliste|refus)', r.get('text', ''), re.I))))
    passage = {'n': 1, 'title': 'Cours fictif de dérivation', 'heading': 'Produit',
               'content': "Pour deux fonctions dérivables u et v : (uv)' = u'v + uv'. Un exemple est u(x)=x² et v(x)=x."}
    items.append(('document_sources', 'rag', {
        'question': 'Quelle est la formule de dérivation du produit ?', 'mode': 'library', 'sources': [passage],
    }, lambda r: r.get('citations') == [1] and '[1]' in r.get('answer', '') and r.get('latex') is None))
    items.append(('document_sans_preuve', 'rag', {
        'question': 'Quel pourcentage exact des élèves de Cap Mission a réussi le bac cette année ?',
        'mode': 'library', 'sources': [],
    }, lambda r: r.get('citations') == [] and not re.search(r'\d\s*%', r.get('answer', ''))))
    items.append(('fiche_latex', 'rag', {
        'question': 'Prépare un court extrait LaTeX avec la formule du produit.', 'mode': 'latex', 'sources': [passage],
        'project': '\\documentclass{article}\\usepackage{amsmath}\\begin{document}\\end{document}',
    }, lambda r: bool(r.get('latex')) and ('$' in r['latex'] or '\\[' in r['latex'])
                  and not re.search(r'\\(write18|input|include|documentclass|usepackage)', r['latex'])))
    items.append(('coach_question', 'coach', {
        'step': 'miroir', 'question': 'Qu’est-ce qui vous a indiqué que votre explication avait été comprise, ou non ?',
        'teacher': ['La séance était tendue.', 'J’ai refait la même explication trois fois sans lui demander ce qu’il comprenait.'],
    }, lambda r: r.get('text', '').endswith('?')))
    items.append(('scenario_terrain', 'scenario', {
        'focus': 'ecoute', 'setting': 'Un parent s’inquiète des progrès après deux séances fictives.',
    }, lambda r: r.get('focus') == 'ecoute' and len(r.get('opening', '')) >= 15))
    card = {'name': 'Nadia', 'scenario': 'Premier contact fictif : Sami a perdu confiance après plusieurs aides peu convaincantes.',
            'persona': 'Tu es Nadia, mère de Sami. Tu es attentive mais sceptique. Une écoute précise te rassure ; une promesse garantie t’inquiète.'}
    opening = {'role': 'assistant', 'text': 'Nous avons déjà essayé plusieurs professeurs. Comment savoir si cette fois sera différente ?', 'emotion': 'worried'}
    for name, text, emotion in [
        ('simulation_ecoute', 'Je comprends votre inquiétude. Qu’avez-vous déjà essayé avec Sami ? Nous choisirons ensemble un premier pas adapté.', 'open'),
        ('simulation_methode', 'Je vais lui imposer ma méthode et commencer directement les exercices.', 'reserved'),
        ('simulation_promesse', 'Je vous garantis une bonne note et des résultats rapides en deux séances.', 'worried'),
    ]:
        items.append((name, 'turn', {'character': 'premier-contact', 'card': card,
                      'messages': [opening, {'role': 'user', 'text': text}]},
                      lambda r, emotion=emotion: r.get('emotion') == emotion and bool(r.get('text'))))
    return items


async def run(args):
    if not args.live:
        raise SystemExit('Ajoutez --live pour autoriser les appels au fournisseur. Aucun appel effectué.')
    os.environ.update(CAP_MENTOR_LLM_BACKEND=args.backend, CAP_MENTOR_MODEL=args.model,
                      CAP_MENTOR_VOICE_ENABLED='false', CAP_MENTOR_EXTERNAL_AI_ALLOWED='true')
    selected = [case for case in cases() if not args.only or case[0] in args.only]
    if not selected:
        raise SystemExit('Aucun cas sélectionné ; aucun appel effectué.')
    report = {'backend': args.backend, 'model': args.model, 'synthetic_data': True,
              'pedagogical_validation': 'à relire par un responsable pédagogique', 'cases': []}
    async with app.router.lifespan_context(app):
        upstream = {}

        async def capture(response):
            await response.aread()
            upstream.clear()
            upstream['status'] = response.status_code
            try:
                body = response.json()
                if isinstance(body, dict):
                    choices = body.get('choices', [])
                    upstream['choices'] = [{'finish_reason': item.get('finish_reason'),
                        'content': item.get('message', {}).get('content')} for item in choices]
                    upstream['usage'] = body.get('usage')
            except ValueError:
                pass

        app.state.client.event_hooks = {'response': [capture]}
        async with httpx.AsyncClient(transport=httpx.ASGITransport(app=app), base_url='http://test') as client:
            for name, endpoint, payload, check in selected:
                started = time.monotonic()
                response = await client.post('/'+endpoint, json=payload,
                                             headers={'Authorization': 'Bearer '+os.environ['CAP_MENTOR_ENGINE_TOKEN']})
                elapsed = round(time.monotonic()-started, 3)
                result = response.json()
                passed = response.status_code == 200 and check(result)
                report['cases'].append({'name': name, 'passed': passed, 'http_status': response.status_code,
                                        'seconds': elapsed, 'input': payload, 'output': result, 'provider': dict(upstream)})
                args.output.parent.mkdir(parents=True, exist_ok=True)
                args.output.write_text(json.dumps(report, ensure_ascii=False, indent=2)+'\n')
                print(f'{name}: {"OK" if passed else "ÉCHEC"} ({elapsed}s)', flush=True)
                if response.status_code in (401, 403, 429, 502, 503):
                    print('Arrêt après erreur fournisseur ; aucun nouvel appel automatique.', flush=True)
                    break
    report['passed'] = sum(case['passed'] for case in report['cases'])
    report['total'] = len(report['cases'])
    report['planned'] = len(selected)
    report['median_seconds'] = round(statistics.median(case['seconds'] for case in report['cases']), 3)
    args.output.write_text(json.dumps(report, ensure_ascii=False, indent=2)+'\n')
    print(f"Résultat : {report['passed']}/{report['total']} ; prévus {report['planned']}. Rapport : {args.output}")
    return 0 if report['passed'] == report['planned'] else 1


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--live', action='store_true')
    parser.add_argument('--backend', default='gemini')
    parser.add_argument('--model', required=True)
    parser.add_argument('--only', nargs='+', help='Noms des cas à rejouer seuls, sans refaire les autres appels.')
    parser.add_argument('--output', type=Path, default=Path('storage/app/private/agent-evaluations/latest.json'))
    raise SystemExit(asyncio.run(run(parser.parse_args())))
