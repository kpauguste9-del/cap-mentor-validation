import base64
import io
import json
import os
from pathlib import Path
import tempfile
import unittest
import wave
from unittest.mock import patch
from fastapi import HTTPException
import speech_input


def wav(frames=16000, rate=16000, channels=1, width=2, silent=False):
    buffer=io.BytesIO()
    with wave.open(buffer,'wb') as out:
        out.setparams((channels,width,rate,0,'NONE','not compressed'))
        out.writeframes((b'\x00\x00' if silent else b'\x00\x10') * frames * channels)
    return base64.b64encode(buffer.getvalue()).decode()


class SpeechInputTest(unittest.TestCase):
    def test_only_short_complete_pcm_speech_is_accepted(self):
        self.assertTrue(speech_input.decode_audio(wav()))
        for value in ['invalid', wav(silent=True), wav(frames=320001), wav(frames=100), wav(rate=8000), wav(channels=2), wav(width=1)]:
            with self.subTest(value=value[:15]),self.assertRaises(HTTPException): speech_input.decode_audio(value)
        blob=base64.b64decode(wav())[:-10]
        with self.assertRaises(HTTPException):speech_input.decode_audio(base64.b64encode(blob).decode())

    def test_feature_is_disabled_by_default(self):
        with patch.dict(os.environ,{'CAP_MENTOR_STT_ENABLED':'false'}), self.assertRaises(HTTPException) as error:
            speech_input.transcribe(wav(),'fr')
        self.assertEqual(error.exception.status_code,503)

    def test_transcription_uses_fixed_arguments_and_removes_temporary_audio(self):
        with tempfile.TemporaryDirectory() as folder:
            executable=Path(folder)/'whisper'; executable.touch();executable.chmod(0o700)
            model=Path(folder)/'model';model.touch();paths=[]
            def run(args,**kwargs):
                paths.append(Path(args[args.index('-f')+1]))
                target=Path(args[args.index('-of')+1]).with_suffix('.json')
                target.write_text(json.dumps({'transcription':[{'text':' Bonjour.'},{'text':' Je vous écoute.'}]}))
            with patch.dict(os.environ,{'CAP_MENTOR_STT_ENABLED':'true','CAP_MENTOR_WHISPER_BIN':str(executable),'CAP_MENTOR_WHISPER_MODEL':str(model)}),patch('speech_input.subprocess.run',side_effect=run) as command:
                self.assertEqual(speech_input.transcribe(wav(),'fr'),{'text':'Bonjour. Je vous écoute.'})
                self.assertEqual(command.call_args.kwargs['timeout'],90)
                self.assertFalse(paths[0].exists())
                with patch('speech_input.subprocess.run',side_effect=OSError),self.assertRaises(HTTPException):speech_input.transcribe(wav(),'fr')
                self.assertFalse(speech_input.LOCK.locked())


if __name__=='__main__':unittest.main()
