import json, os, hashlib
from pathlib import Path
assert os.environ.get('GITHUB_ACTIONS')=='true'
src=Path(os.environ['RUNNER_TEMP'])/'training'; out=Path('capture-output'); out.mkdir(exist_ok=True)
manifest=json.loads((src/'capture-manifest.json').read_text())
for item in manifest:
    id=item['id']
    if not id.isdigit() or len(id)!=2: raise ValueError('bad lesson id')
    raw=src/(id+'.webm')
    if item['status']=='passed' and raw.is_file():
        data=raw.read_bytes()
        item['video_sha256']=hashlib.sha256(data).hexdigest()
        item['parts']=[]
        for i in range(0,len(data),384*1024):
            part=f'{id}-{i//(384*1024):03d}.part'
            (out/part).write_bytes(data[i:i+384*1024]);item['parts'].append(part)
    else:
        shot=src/(id+'-failure.png')
        if shot.is_file():
            data=shot.read_bytes()
            item['diagnostic_parts']=[]
            for i in range(0,len(data),384*1024):
                part=f'{id}-failure-{i//(384*1024):03d}.part'
                (out/part).write_bytes(data[i:i+384*1024]);item['diagnostic_parts'].append(part)
for shot in sorted(src.glob('qa-*.png')):
    if shot.stat().st_size<=384*1024: (out/shot.name).write_bytes(shot.read_bytes())
(out/'manifest.json').write_text(json.dumps({'source_head':os.environ.get('GITHUB_SHA'),'lessons':manifest},ensure_ascii=False,indent=2))
print('PACKAGED',sum('parts' in x for x in manifest),'of',len(manifest))
