"""Render only passed real browser captures with local Persian narration and VTT."""
import json,sys,subprocess,re,math
from pathlib import Path
import numpy as np
from narrate import synth,write
ROOT=Path(__file__).parent
src=Path(sys.argv[1]);out=Path(sys.argv[2]);out.mkdir(parents=True,exist_ok=True)
data=json.loads((src/'capture-manifest.json').read_text());manifest=data['lessons'] if isinstance(data,dict) else data
def ffprobe(p):return json.loads(subprocess.check_output(['ffprobe','-v','error','-show_format','-show_streams','-of','json',str(p)]))
def ts(t):
 ms=round(max(0,t)*1000);h,ms=divmod(ms,3600000);m,ms=divmod(ms,60000);s,ms=divmod(ms,1000);return f'{h:02}:{m:02}:{s:02}.{ms:03}'
def fit_audio(y,seconds,p):
 maximum=max(.4,seconds-.2)
 if len(y)/24000>maximum:
  ratio=(len(y)/24000)/maximum
  if ratio>1.3: raise ValueError(f'Voice longer than step; recapture with longer pause ({ratio:.2f}x)')
  write(p,y)
  return np.frombuffer(subprocess.check_output(['ffmpeg','-v','error','-i',str(p),'-af',f'atempo={ratio:.4f}','-f','f32le','-ac','1','-ar','24000','-']),dtype='<f4')
 return y
quality=[]
selected=set(sys.argv[3].split(',')) if len(sys.argv)>3 else set()
for item in manifest:
 id=item['id'];raw=src/(id+'.webm')
 if selected and id not in selected:continue
 if item['status']!='passed' or not raw.exists() or not item['events']:
  quality.append({'id':id,'status':'not-rendered','reason':item.get('error') or 'Capture not passed'});continue
 try:
  info=ffprobe(raw);duration=float(info['format']['duration'])
  first=max(0,item['events'][0]['start']-.5);last=min(duration,item['events'][-1]['end']+.3);total=last-first
  if total<4: raise ValueError('capture shorter than 4 seconds')
  track=np.zeros(math.ceil(total*24000),dtype=np.float32);captions=['WEBVTT',''];narrations=[]
  for i,event in enumerate(item['events'],start=1):
   start=max(0,event['start']-first);end=min(total,event['end']-first)
   if end-start<1:raise ValueError('invalid event interval')
   y=synth(event['text'],voice=2,speed=1.0);y=fit_audio(y,end-start,ROOT/'timefit.wav')
   rms=float(np.sqrt(np.mean(y*y)));gain=min(2.0,.13/max(.01,rms),.95/max(.01,float(np.max(np.abs(y)))));y=y*gain
   pos=int((start+.10)*24000);tail=min(len(track),pos+len(y));track[pos:tail]+=y[:tail-pos]
   captions += [str(i),f'{ts(start)} --> {ts(end)}',event['text'],'']
   narrations.append({'start':round(start,3),'end':round(end,3),'voice_seconds':round(len(y)/24000,3),'text':event['text']})
  audio=out/(id+'.wav');write(audio,track);vtt=out/(id+'.vtt');vtt.write_text('\n'.join(captions),encoding='utf-8');mp4=out/(id+'.mp4')
  subprocess.run(['ffmpeg','-y','-v','error','-ss',str(first),'-i',str(raw),'-i',str(audio),'-t',str(total),'-map','0:v:0','-map','1:a:0','-vf','fps=20,scale=1280:720:flags=lanczos','-c:v','libx264','-preset','medium','-crf','25','-pix_fmt','yuv420p','-c:a','aac','-b:a','80k','-movflags','+faststart',str(mp4)],check=True)
  probe=ffprobe(mp4);types=[s['codec_type'] for s in probe['streams']]
  if not {'video','audio'}.issubset(types):raise ValueError('missing media streams')
  frames=[]
  for i,e in enumerate(narrations,1):
   f=out/f'{id}-step-{i}.jpg';subprocess.run(['ffmpeg','-y','-v','error','-ss',str((e['start']+e['end'])/2),'-i',str(mp4),'-frames:v','1','-vf','scale=640:360',str(f)],check=True);frames.append(f.name)
  audio.unlink();quality.append({'id':id,'title':item['title'],'status':'rendered','duration':float(probe['format']['duration']),'bytes':mp4.stat().st_size,'steps':narrations,'frames':frames,'source':'synthetic CRM Playwright capture','voice':'tiny-ava Mana CC BY 4.0'})
 except Exception as e:
  for ext in ['.mp4','.vtt','.wav']:(out/(id+ext)).unlink(missing_ok=True)
  quality.append({'id':id,'status':'failed','reason':str(e)})
 (out/'render-manifest.json').write_text(json.dumps(quality,ensure_ascii=False,indent=2),encoding='utf-8')
print(json.dumps([{k:v for k,v in x.items() if k not in ['steps','frames']} for x in quality],ensure_ascii=False,indent=2))
