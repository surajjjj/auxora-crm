import json,subprocess as s
M=json.load(open('/tmp/film/marks.json'));K=[k for k in M if k]
a=['ffmpeg','-v','error','-y','-f','concat','-safe','0','-i','/tmp/film/list.txt']
for k in K:a+=['-i',f'out/s1/{k}.wav']
f=''.join(f'[{i+1}]aresample=48000,adelay={int(M[k]*1000)}:all=1[a{i}];' for i,k in enumerate(K))+''.join(f'[a{i}]' for i in range(len(K)))+f'amix=inputs={len(K)}:normalize=0,loudnorm=I=-16:TP=-1.5:LRA=11,aresample=48000,apad[o]'
s.run(a+['-filter_complex',f,'-map','0:v','-map','[o]','-shortest','-r','25','-pix_fmt','yuv420p','-c:v','libx264','-preset','veryfast','-crf','21','-c:a','aac','-b:a','128k','-movflags','+faststart','film3.mp4'],check=True)
