"""Entraînement synthétique local, comparaison gelée et export d'acteur JSON.
python -m rl.train_group --output /chemin/prive --steps 50000
Aucun appel LLM ni session enseignant réelle.
"""
import argparse
import json
import statistics
from pathlib import Path
import gymnasium as gym
import numpy as np
import torch
from sb3_contrib import MaskablePPO
from stable_baselines3.common.env_checker import check_env
from .group_core import ACTIONS,CONTRACT,FEATURES,PARAMETERS,reference_action,policy_action
from .group_env import GroupEnvironment


def evaluate(choose,seeds):
    scores=[];invalid=0;cover=[];distribution={name:0 for name in ACTIONS}
    for seed in seeds:
        env=GroupEnvironment();obs,_=env.reset(seed=seed);total=0
        while True:
            action=int(choose(env,obs));obs,reward,_,done,info=env.step(action);total+=reward
            invalid+=int(info['event']['invalid']);distribution[info['event']['action']]+=1
            if done:cover.append(info['coverage']);break
        scores.append(total)
    return {'mean_reward':statistics.mean(scores),'std_reward':statistics.pstdev(scores),'min_reward':min(scores),'coverage':statistics.mean(cover),'invalid_actions':invalid,'episodes':len(scores),'actions':distribution}


def export(model,version,path):
    layers=[]
    for layer in model.policy.mlp_extractor.policy_net:
        if isinstance(layer,torch.nn.Linear):layers.append({'weights':layer.weight.detach().cpu().tolist(),'bias':layer.bias.detach().cpu().tolist(),'activation':'tanh'})
    layer=model.policy.action_net;layers.append({'weights':layer.weight.detach().cpu().tolist(),'bias':layer.bias.detach().cpu().tolist(),'activation':'linear'})
    data={'version':version,'contract':CONTRACT,'features':FEATURES,'actions':ACTIONS,'evaluation_passed':False,'layers':layers}
    path.write_text(json.dumps(data,separators=(',',':')));return data


def main():
    parser=argparse.ArgumentParser();parser.add_argument('--output',type=Path,required=True);parser.add_argument('--steps',type=int,default=50000);parser.add_argument('--test-seed-start',type=int,default=300000);parser.add_argument('--seeds',type=int,nargs='+',default=[42,43,44]);args=parser.parse_args()
    args.output.mkdir(parents=True,exist_ok=True);torch.set_num_threads(2);check_env(GroupEnvironment(),warn=True)
    # Validation and final test seeds never enter training; final test is used once, after selection.
    validation=list(range(100000,100100));test=list(range(args.test_seed_start,args.test_seed_start+200))
    baseline_validation=evaluate(lambda env,obs:reference_action(env.state),validation)
    settings=dict(PARAMETERS['training']);settings.pop('total_timesteps');settings.pop('seeds');models=[];report={'contract':CONTRACT,'steps_per_seed':args.steps,'parameters':PARAMETERS,'baseline_validation':baseline_validation,'test_seed_start':args.test_seed_start,'training_runs':[]}
    for seed in args.seeds:
        model=MaskablePPO('MlpPolicy',GroupEnvironment(),seed=seed,device='cpu',verbose=0,policy_kwargs={'net_arch':{'pi':[64,64],'vf':[64,64]}},**settings)
        model.learn(args.steps);model.save(args.output/f'group-{seed}')
        measured=evaluate(lambda env,obs:model.predict(obs,action_masks=env.action_masks(),deterministic=True)[0],validation)
        report['training_runs'].append({'seed':seed,'validation':measured});models.append(model)
        print(json.dumps({'seed':seed,'validation_reward':measured['mean_reward'],'baseline':baseline_validation['mean_reward']}),flush=True)
    best=max(range(len(models)),key=lambda i:report['training_runs'][i]['validation']['mean_reward']);model=models[best]
    learned=evaluate(lambda env,obs:model.predict(obs,action_masks=env.action_masks(),deterministic=True)[0],test)
    baseline=evaluate(lambda env,obs:reference_action(env.state),test)
    passed=learned['mean_reward']>=baseline['mean_reward']+.05 and learned['invalid_actions']==0 and learned['coverage']>=baseline['coverage']-.05
    artifact=args.output/'policy.json';policy=export(model,f'group-ppo-v1-seed-{args.seeds[best]}',artifact);policy['evaluation_passed']=passed;artifact.write_text(json.dumps(policy,separators=(',',':')))
    if passed:
        exported=evaluate(lambda env,obs:policy_action(env.state,artifact)[0],test)
        assert abs(exported['mean_reward']-learned['mean_reward'])<1e-6,'Export inference diverged'
    report.update(selected_seed=args.seeds[best],test={'ppo':learned,'reference':baseline},passed=passed,limitations=['Environnement et récompense synthétiques.','Aucune preuve d’efficacité pédagogique réelle.','Professeur simulé par règles ; pas entraîné sur les conversations réelles.'])
    (args.output/'evaluation.json').write_text(json.dumps(report,ensure_ascii=False,indent=2));print(json.dumps({'passed':passed,'test_ppo':learned['mean_reward'],'test_reference':baseline['mean_reward'],'coverage':learned['coverage']}),flush=True)

if __name__=='__main__':main()
