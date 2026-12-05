import random
import gymnasium as gym
import numpy as np
from .group_core import ACTIONS,FEATURES,GOALS,MAX_TURNS,initial_state,observation,action_mask,apply_teacher,decide

class GroupEnvironment(gym.Env):
    metadata={'render_modes':[]}
    def __init__(self):
        super().__init__();self.observation_space=gym.spaces.Box(0.,1.,shape=(len(FEATURES),),dtype=np.float32);self.action_space=gym.spaces.Discrete(len(ACTIONS));self.state=None
    def reset(self,*,seed=None,options=None):
        super().reset(seed=seed);self.rng=random.Random(int(self.np_random.integers(0,2**31)))
        self.style=self.rng.choice(['attentive','hurried','mixed']);self.state=initial_state(self.rng.choice(GOALS),self.rng);self._teacher()
        return np.array(observation(self.state),dtype=np.float32),{}
    def _teacher(self):
        chance={'attentive':.8,'mixed':.5,'hurried':.2}[self.style]
        signals=[float(self.rng.random()<chance) for _ in range(3)]+[float(self.rng.random()<(1-chance)*.15)]
        self.state=apply_teacher(self.state,address=self.rng.choice(['all','sami','yassine','ines']),signals=signals)
    def action_masks(self):return np.array(action_mask(self.state),dtype=bool)
    def step(self,action):
        self.state,reward,event=decide(self.state,int(action));done=self.state['turn']>=MAX_TURNS
        if not done:self._teacher()
        return np.array(observation(self.state),dtype=np.float32),reward,False,done,{'event':event,'coverage':sum(s['interventions']>0 for s in self.state['students'])/3}
