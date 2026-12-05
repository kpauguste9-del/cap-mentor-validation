import copy
import math
import random
import tempfile
import unittest
from pathlib import Path
from rl.group_core import *

class GroupCoreTest(unittest.TestCase):
    def test_states_are_separate_and_observations_bounded(self):
        original=initial_state();state=apply_teacher(original,'Merci, Sami, essayons un exemple ensemble.','sami')
        self.assertEqual(original['students'][0]['understanding'],.3)
        self.assertGreater(state['students'][0]['understanding'],original['students'][0]['understanding'])
        self.assertEqual(state['students'][1]['understanding'],original['students'][1]['understanding'])
        self.assertEqual(len(observation(state)),len(FEATURES));self.assertTrue(all(0<=x<=1 for x in observation(state)))
    def test_masks_bound_disruption_and_invalid_choices(self):
        state=initial_state('participation');self.assertFalse(any(action_mask(state)[i] for i,name in enumerate(ACTIONS) if name.endswith(':distract')))
        next_state,reward,event=decide(state,10000);self.assertTrue(event['invalid']);self.assertLess(reward,0);self.assertEqual(next_state['turn'],1)
        for _ in range(MAX_TURNS):
            state=apply_teacher(state,'Un exemple ensemble ?');state,_,event=decide(state,reference_action(state))
            self.assertFalse(event['invalid']);self.assertLessEqual(state['distractions'],2)
    def test_fallback_and_export_contract(self):
        state=apply_teacher(initial_state(),'Pourquoi ?')
        self.assertEqual(policy_action(state,'/missing-policy.json')[0],reference_action(state))
        with tempfile.TemporaryDirectory() as folder:
            path=Path(folder)/'policy.json';path.write_text('{"evaluation_passed":true,"contract":"other"}')
            self.assertEqual(policy_action(state,path)[1]['kind'],'reference')
    def test_rewards_do_not_fabricate_understanding(self):
        state=apply_teacher(initial_state(),'Comment ?');before=[s['understanding'] for s in state['students']]
        updated,_,event=decide(state,reference_action(state))
        self.assertEqual(before,[s['understanding'] for s in updated['students']]);self.assertEqual(len(updated['events']),1)

if __name__=='__main__':unittest.main()
