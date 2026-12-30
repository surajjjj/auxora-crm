# Voice: Supertonic 3, speaker 1 (sherpa-onnx 1.13.8): python voice.py 1 all 1.0, then film.mjs <seconds.json>, then mux.py
import json,sys,glob,os,soundfile as sf,sherpa_onnx as s
D=glob.glob('m/*supertonic-3*')[0]+'/'; m=s.OfflineTtsModelConfig(supertonic=s.OfflineTtsSupertonicModelConfig(duration_predictor=D+'duration_predictor.int8.onnx',text_encoder=D+'text_encoder.int8.onnx',vector_estimator=D+'vector_estimator.int8.onnx',vocoder=D+'vocoder.int8.onnx',tts_json=D+'tts.json',unicode_indexer=D+'unicode_indexer.bin',voice_style=D+'voice.bin'),num_threads=4)
t=s.OfflineTts(s.OfflineTtsConfig(model=m)); print('speakers',t.num_speakers,t.sample_rate); S=json.load(open('voice.json'))
sids=[int(x) for x in sys.argv[1].split(',')]; keys=sys.argv[2].split(',') if sys.argv[2]!='all' else list(S); sp=float(sys.argv[3])
for i in sids:
    os.makedirs(f'out/s{i}',exist_ok=True)
    for k in keys:
        g=s.GenerationConfig(); g.sid=i; g.speed=sp; g.num_steps=16; g.extra={'lang':'hi'}
        a=t.generate(S[k],g); sf.write(f'out/s{i}/{k}.wav',a.samples,a.sample_rate); print(i,k,round(len(a.samples)/a.sample_rate,2),flush=True)
