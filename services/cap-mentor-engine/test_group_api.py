import copy
import json
import os
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch
import httpx
from fastapi import FastAPI,Header,HTTPException
import group_api
from rl.group_core import ACTIONS,CONTRACT,FEATURES

class GroupApiTest(unittest.IsolatedAsyncioTestCase):
    async def asyncSetUp(self):
        self.app=FastAPI();self.prompts=[]
        async def authorize(authorization:str|None=Header(default=None)):
            if authorization!='Bearer test':raise HTTPException(401)
        async def generate(messages,contract,limit):
            self.prompts.append(messages)
            return contract(text='Je peux essayer une étape, si vous me laissez un peu de temps.',emotion='open')
        group_api.install(self.app,authorize,generate)
        self.client=httpx.AsyncClient(transport=httpx.ASGITransport(app=self.app),base_url='http://test',headers={'Authorization':'Bearer test'})
        self.patch=patch.dict(os.environ,{'CAP_MENTOR_GROUP_ENABLED':'true','CAP_MENTOR_GROUP_POLICY_PATH':'/missing'});self.patch.start()
    async def asyncTearDown(self):await self.client.aclose();self.patch.stop()
    async def test_group_contract_and_private_route(self):
        self.assertEqual((await self.client.post('/group/start',headers={'Authorization':'wrong'},json={})).status_code,401)
        run=(await self.client.post('/group/start',json={'goal':'participation'})).json()
        self.assertEqual(len(run['state']['students']),3)
        messages=[run['opening'],{'role':'user','text':'Inès, pouvez-vous essayer un exemple ?'}]
        response=await self.client.post('/group/turn',json={'state':run['state'],'text':messages[-1]['text'],'addressee':'ines','messages':messages})
        self.assertEqual(response.status_code,200,response.text);data=response.json();self.assertEqual(data['state']['turn'],1)
        self.assertEqual(data['state']['address'],'ines');self.assertEqual(data['state']['controller']['kind'],'reference');self.assertTrue(self.prompts)
        state=copy.deepcopy(run['state']);state['students'][0]['engagement']=99
        self.assertEqual((await self.client.post('/group/turn',json={'state':state,'text':messages[-1]['text'],'messages':messages})).status_code,422)
        state=copy.deepcopy(run['state']);state['students'][1]['id']='sami'
        self.assertEqual((await self.client.post('/group/turn',json={'state':state,'text':messages[-1]['text'],'messages':messages})).status_code,422)
    async def test_validated_actor_is_used_and_can_be_disabled(self):
        with tempfile.TemporaryDirectory() as folder:
            path=Path(folder)/'actor.json';bias=[0.]*len(ACTIONS);bias[ACTIONS.index('ines:express_doubt')]=10
            path.write_text(json.dumps({'version':'test-actor','contract':CONTRACT,'evaluation_passed':True,'layers':[{'weights':[[0.]*len(FEATURES) for _ in ACTIONS],'bias':bias,'activation':'linear'}]}))
            with patch.dict(os.environ,{'CAP_MENTOR_GROUP_POLICY_PATH':str(path)}):
                run=(await self.client.post('/group/start',json={})).json();messages=[run['opening'],{'role':'user','text':'Comment commencer ?'}]
                data=(await self.client.post('/group/turn',json={'state':run['state'],'text':messages[-1]['text'],'messages':messages})).json()
                self.assertEqual(data['reply']['speaker'],'ines');self.assertEqual(data['state']['controller']['kind'],'ppo')
            bias=[0.]*len(ACTIONS);bias[0]=20
            path.write_text(json.dumps({'version':'test-wait','contract':CONTRACT,'evaluation_passed':True,'layers':[{'weights':[[0.]*len(FEATURES) for _ in ACTIONS],'bias':bias,'activation':'linear'}]}))
            with patch.dict(os.environ,{'CAP_MENTOR_GROUP_POLICY_PATH':str(path)}):
                run=(await self.client.post('/group/start',json={})).json();state=run['state'];messages=[run['opening']]
                for count in range(2):
                    messages.append({'role':'user','text':'Je vous laisse réfléchir.'})
                    response=await self.client.post('/group/turn',json={'state':state,'text':messages[-1]['text'],'messages':messages})
                    self.assertEqual(response.status_code,200,response.text);data=response.json();state=data['state'];messages.append(data['reply'])
                    self.assertEqual(data['reply']['speaker'],'group')
            with patch.dict(os.environ,{'CAP_MENTOR_GROUP_ENABLED':'false'}):self.assertEqual((await self.client.post('/group/start',json={})).status_code,503)

if __name__=='__main__':unittest.main()
