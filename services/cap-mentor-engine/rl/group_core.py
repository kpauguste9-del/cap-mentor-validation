"""État fictif partagé par l'entraînement et la simulation ; aucune note réelle du professeur.
Les récompenses mesurent pertinence/couverture des interventions, pas l'efficacité pédagogique réelle.
"""
import copy
import hashlib
import json
import math
import re
import unicodedata
from pathlib import Path

PARAMETERS = json.loads(Path(__file__).with_name('group_parameters.json').read_text())
STUDENTS = PARAMETERS['students']
GOALS = PARAMETERS['goals']
REACTIONS = PARAMETERS['reactions']
MAX_TURNS = PARAMETERS['max_turns']
FEATURES = [f'{s["id"]}.{key}' for s in STUDENTS for key in ['understanding','engagement','confidence','frustration','idle']]
FEATURES += ['turn'] + ['goal.'+g for g in GOALS] + ['speaker.none'] + ['speaker.'+s['id'] for s in STUDENTS]
FEATURES += ['teacher.question','teacher.clarifies','teacher.encourages','teacher.dismisses']
FEATURES += ['address.all'] + ['address.'+s['id'] for s in STUDENTS]
ACTIONS = ['wait'] + [s['id']+':'+r for s in STUDENTS for r in REACTIONS]
CONTRACT = hashlib.sha256(json.dumps({'parameters':PARAMETERS,'features':FEATURES,'actions':ACTIONS},sort_keys=True).encode()).hexdigest()


def bounded(x): return max(0., min(1., float(x)))


def initial_state(goal='participation', rng=None):
    if goal not in GOALS: raise ValueError('Unknown goal')
    students = copy.deepcopy(STUDENTS)
    for s in students:
        for key in ['understanding','engagement','confidence','frustration']:
            if rng: s[key] = bounded(s[key] + rng.uniform(-.22,.22))
        s.update(idle=0, interventions=0)
    return {'version':PARAMETERS['version'],'goal':goal,'turn':0,'students':students,'last_speaker':None,
            'last_action':None,'last_teacher':[0.,0.,0.,0.],'address':'all','distractions':0,'events':[]}


def normalized(text):
    return ''.join(c for c in unicodedata.normalize('NFD', text.lower()) if unicodedata.category(c)!='Mn')


def teacher_signals(text):
    text = normalized(text)
    return [float('?' in text or any(w in text for w in ['comment','pourquoi','expliquez','explique-moi'])),
            float(any(w in text for w in ['exemple','etape','dessin','denominateur','numerateur','ensemble'])),
            float(any(w in text for w in ['merci','essaie','essayez','vous pouvez','tu peux','pas grave','prends ton temps'])),
            float(any(w in text for w in ['tais-toi','taisez-vous','c est evident','c\'est evident','vous etes nul','tu es nul']))]


def apply_teacher(state, text='', address='all', signals=None):
    state=copy.deepcopy(state)
    if address not in ['all']+[s['id'] for s in STUDENTS]: raise ValueError('Unknown addressee')
    q,c,e,d = signals if signals is not None else teacher_signals(text)
    state['last_teacher']=[bounded(v) for v in [q,c,e,d]];state['address']=address
    for student in state['students']:
        targeted = address=='all' or student['id']==address
        student['idle'] = min(MAX_TURNS, student['idle']+1)
        student['engagement']=bounded(student['engagement']-.025 + (.045*q+.025*e-.09*d if targeted else 0))
        if targeted:
            student['understanding']=bounded(student['understanding']+.055*c)
            student['confidence']=bounded(student['confidence']+.045*e+.025*q-.10*d)
            student['frustration']=bounded(student['frustration']-.035*c-.025*e+.10*d)
    return state


def observation(state):
    values=[]
    for s in state['students']:
        values += [bounded(s[k]) for k in ['understanding','engagement','confidence','frustration']]+[bounded(s['idle']/MAX_TURNS)]
    values += [bounded(state['turn']/MAX_TURNS)] + [float(state['goal']==g) for g in GOALS]
    values += [float(state.get('last_speaker') is None)]+[float(state.get('last_speaker')==s['id']) for s in STUDENTS]
    values += state['last_teacher']+[float(state['address']=='all')]+[float(state['address']==s['id']) for s in STUDENTS]
    return values


def action_mask(state):
    mask=[True]
    for s in state['students']:
        allowed = state['address']=='all' or state['address']==s['id']
        start=len(mask)
        mask += [s['understanding']<.75, s['understanding']>=.45,
                 s['confidence']<.65 or s['frustration']>.35, s['idle']>=1,
                 state['goal']=='cadre' and s['engagement']<.5 and s['idle']>=2 and state['distractions']<2]
        if not allowed:mask[start:]=[False]*len(REACTIONS)
    return mask


def decode_action(action):
    if not 0<=action<len(ACTIONS): raise ValueError('Invalid action index')
    if action==0: return None,'wait'
    return (action-1)//len(REACTIONS), REACTIONS[(action-1)%len(REACTIONS)]


def relevance(state, index, reaction):
    s=state['students'][index];goal=state['goal'];idle=bounded(s['idle']/4)
    needs={'ask_help':1-s['understanding'],'offer_answer':s['understanding'],
           'express_doubt':1-s['confidence'],'request_turn':idle,'distract':1-s['engagement']}
    goal_weight={
        'participation':{'request_turn':1.,'express_doubt':.8,'offer_answer':.6,'ask_help':.5,'distract':0.},
        'clarte':{'ask_help':1.,'express_doubt':.7,'offer_answer':.8,'request_turn':.3,'distract':0.},
        'cadre':{'distract':1.,'request_turn':.7,'ask_help':.6,'express_doubt':.5,'offer_answer':.4},
    }[goal][reaction]
    return .65*needs[reaction]+.35*goal_weight


def reference_action(state):
    mask=action_mask(state)
    index=state['turn']%len(STUDENTS) if state['address']=='all' else next(i for i,s in enumerate(STUDENTS) if s['id']==state['address'])
    order=['ask_help','offer_answer','request_turn','express_doubt','distract']
    for reaction in order:
        action=1+index*len(REACTIONS)+REACTIONS.index(reaction)
        if mask[action]: return action
    return 0


def decide(state, action):
    state=copy.deepcopy(state);mask=action_mask(state);invalid=not isinstance(action,int) or not 0<=action<len(mask) or not mask[action]
    weights=PARAMETERS['reward'];reward=-weights['invalid_penalty'] if invalid else 0.
    if invalid: action=0
    index,reaction=decode_action(action)
    event={'turn':state['turn']+1,'action':ACTIONS[action],'speaker':None,'reaction':reaction,'relevance':0.,'invalid':invalid}
    if index is None: reward -= weights['wait_penalty']
    else:
        student=state['students'][index];value=relevance(state,index,reaction)
        reward += weights['relevance']*value+weights['neglected_student']*bounded(student['idle']/4)
        if state.get('last_speaker')==student['id']:reward-=weights['repeat_penalty']
        student['interventions']+=1;student['idle']=0
        if reaction=='distract':state['distractions']+=1
        state['last_speaker']=student['id'];event.update(speaker=student['id'],relevance=round(value,4))
    state['turn']+=1;state['last_action']=ACTIONS[action];state['events']=(state['events']+[event])[-MAX_TURNS:]
    if state['turn']>=MAX_TURNS:
        reward+=weights['episode_coverage']*sum(s['interventions']>0 for s in state['students'])/len(STUDENTS)
    return state,float(reward),event


def policy_action(state, path):
    """Inférence d'un acteur exporté, sans PyTorch dans le moteur conversationnel."""
    try:
        policy=json.loads(Path(path).read_text())
        if policy.get('contract')!=CONTRACT or not policy.get('evaluation_passed'):raise ValueError('Unvalidated policy')
        values=observation(state)
        for layer in policy['layers']:
            if len(layer['weights'])!=len(layer['bias']) or any(len(row)!=len(values) for row in layer['weights']):raise ValueError('Shape')
            values=[sum(a*b for a,b in zip(row,values))+bias for row,bias in zip(layer['weights'],layer['bias'])]
            if layer['activation']=='tanh':values=[math.tanh(v) for v in values]
            if not all(math.isfinite(v) for v in values):raise ValueError('Nonfinite actor')
        if len(values)!=len(ACTIONS):raise ValueError('Action shape')
        valid=action_mask(state);action=max((i for i,v in enumerate(valid) if v),key=lambda i:values[i])
        return action,{'kind':'ppo','version':policy['version']}
    except (OSError,ValueError,KeyError,TypeError,OverflowError):
        return reference_action(state),{'kind':'reference','version':PARAMETERS['version']}
