# Voice: Kokoro (Apache-2.0) speaker 32, sherpa-onnx 1.13.8: voice.json -> one wav per scene, then film.mjs <seconds.json>
import json,sys,os,time,soundfile as sf,sherpa_onnx as s
S=json.load(open('script.json')); who=sys.argv[1]; keys=sys.argv[2].split(',') if len(sys.argv)>2 else list(S); os.makedirs('out/'+who,exist_ok=True)
if who.startswith('k'):
    d='m/kokoro-multi-lang-v1_0/'; m=s.OfflineTtsModelConfig(kokoro=s.OfflineTtsKokoroModelConfig(model=d+'model.onnx',voices=d+'voices.bin',tokens=d+'tokens.txt',data_dir=d+'espeak-ng-data',lang='hi'),num_threads=4); sid=int(who[1:])
else:
    d='m/vits-piper-hi_IN-priyamvada-medium/'; m=s.OfflineTtsModelConfig(vits=s.OfflineTtsVitsModelConfig(model=d+'hi_IN-priyamvada-medium.onnx',tokens=d+'tokens.txt',data_dir=d+'espeak-ng-data'),num_threads=4); sid=0
t=s.OfflineTts(s.OfflineTtsConfig(model=m)); 
for k in keys:
    a=t.generate(S[k],sid=sid,speed=0.96); print(a.sample_rate,len(a.samples),flush=True); sf.write(f'out/{who}/{k}.wav',a.samples,a.sample_rate); print(who,k,round(len(a.samples)/a.sample_rate,2))
