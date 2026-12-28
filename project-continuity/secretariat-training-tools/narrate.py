"""Offline Persian narration. Powered by tiny-ava (Mehdi Allahyari / OncillaAI), CC BY 4.0.
https://huggingface.co/mehdi-hf/tiny-ava — G2P MIT https://huggingface.co/mehdi-hf/persian-g2p-tiny
Adapted phoneme mapping from its public demo worker.
"""
import json,re,unicodedata,wave
from pathlib import Path
import numpy as np
import onnxruntime as ort
ROOT=Path(__file__).parent/'tiny-ava'
CONF=json.loads((ROOT/'config.json').read_text())
SYMS=CONF['symbols']; IDS={s:i for i,s in enumerate(SYMS)}; VOWELS=set(SYMS[46:])
phones={"a":"a","A":"ɑ","e":"e","o":"o","i":"i","u":"u","p":"p","b":"b","t":"t","d":"d","k":"k","g":"ɡ","q":"q","?":"ʔ","f":"f","v":"v","s":"s","z":"z","S":"ʃ","Z":"ʒ",";":"ʒ","x":"x","h":"h","C":"tʃ","j":"dʒ","m":"m","n":"n","l":"l","r":"r","y":"j"}
MAP=str.maketrans({"ي":"ی","ى":"ی","ك":"ک","ة":"ه","ۀ":"ه","أ":"ا","إ":"ا","ـ":"","‌":"‌","،":",","؟":"?","؛":";","«":'"',"»":'"'})
PUNCT=set(",.?!;:\"'()—…")
def session(p):
 opts=ort.SessionOptions();opts.intra_op_num_threads=2;opts.inter_op_num_threads=1
 return ort.InferenceSession(str(p),sess_options=opts,providers=['CPUExecutionProvider'])
G2P=ROOT/'tiny-ava-main/demo/assets/g2p';ENC=session(G2P/'g2p_encoder.onnx');DEC=session(G2P/'g2p_decoder.onnx');TTS=session(ROOT/'model.onnx')
def repr1(t):
 x=np.array([[b+3 for b in t.encode('utf-8')]+[1]],dtype=np.int64);mask=np.ones_like(x)
 h=ENC.run(None,{'input_ids':x,'attention_mask':mask})[0];ids=[0]
 for _ in range(256):
  out=DEC.run(None,{'decoder_input_ids':np.array([ids],dtype=np.int64),'encoder_hidden_states':h,'encoder_attention_mask':mask})[0]
  n=int(out[0,-1].argmax())
  if n==1:break
  ids.append(n)
 return bytes(i-3 for i in ids[1:] if 3<=i<=258).decode('utf-8','replace').strip()
def tokenize(t):
 t=unicodedata.normalize('NFC',t.translate(MAP)).strip().replace('AI','هوش مصنوعی').replace('PDF','پی دی اف').replace('SMS','پیامک')
 t=re.sub(r'[\u064b-\u064d\u0652-\u065f\u0670]','',t)
 if t[-1:] not in PUNCT:t+='.'
 result=['<bos>'];stress=[0]
 for piece in re.split(r'([,.?!;:"\'()—…])',t):
  if not piece.strip():continue
  if piece in PUNCT:
   if result[-1]!=piece:result.append(piece);stress.append(0)
   continue
  for w in repr1(piece.strip()).split():
   m=re.match(r'^(.*?)-(ye|e)$',w);stem=(m[1] if m else w).replace('-','');ez=m[2] if m else ''
   if len(stem)>=2 and stem[0]=='?' and stem[1] in 'aAeoiu':stem=stem[1:]
   ph=[];i=0
   while i<len(stem):
    if stem[i:i+2]=='zh':ph.append(['ʒ',0]);i+=2;continue
    if stem[i] in phones:ph.append([phones[stem[i]],0])
    i+=1
   for j in range(len(ph)-1,-1,-1):
    if ph[j][0] in VOWELS:ph[j][1]=1;break
   for ch in ez:
    if ch in phones:ph.append([phones[ch],2 if phones[ch] in VOWELS else 0])
   if not ph:continue
   if result[-1] in SYMS[17:] or result[-1]=='<unk>':result.append('<sp>');stress.append(0)
   for x,v in ph:result.append(x if x in IDS else '<unk>');stress.append(v)
 result.append('<eos>');stress.append(0)
 return [IDS[x] for x in result],stress,result
def synth(t,voice=2,speed=1.0):
 chunks=[s for s in re.split(r'(?<=[.!؟?…،؛])\s+',t.strip()) if s.strip()];waves=[]
 for chunk in chunks:
  ids,stress,ss=tokenize(chunk)
  if len(ids)<3:continue
  y=TTS.run(None,{'tokens':np.array([ids],dtype=np.int64),'stress':np.array([stress],dtype=np.int64),'voice':np.array([voice],dtype=np.int64),'speed':np.array([speed],dtype=np.float32),'pitch_shift':np.array([0],dtype=np.float32),'pitch_range':np.array([1.05],dtype=np.float32)})[0].reshape(-1)
  if np.max(np.abs(y))>.95:y=y*.95/np.max(np.abs(y))
  waves.append(y)
 if not waves:raise ValueError('no audio')
 return np.concatenate([np.concatenate((w,np.zeros(2400,dtype=np.float32))) if i<len(waves)-1 else w for i,w in enumerate(waves)])
def write(p,y):
 with wave.open(str(p),'wb') as w:
  w.setnchannels(1);w.setsampwidth(2);w.setframerate(24000);w.writeframes((np.clip(y,-1,1)*32767).astype('<i2').tobytes())
