import json,re,os,hashlib
from PIL import Image
d=json.load(open('/home/claude/poy/tools/pages.json'))
IMG='/home/claude/poy/svoi/vypusk/img'
ext={f.split('.')[0]:f for f in os.listdir(IMG)}
new=[]
def crop(m):
    tag=m.group(0)
    v=re.search(r'object-view-box:\s*inset\(([^)]*)\);?',tag)
    if not v: return tag
    t,r,b,l=[float(x.strip().rstrip('%')) for x in v.group(1).split()]
    bid=re.search(r'/_blob/([0-9a-f]{32})',tag).group(1)
    f=ext[bid]; im=Image.open(os.path.join(IMG,f)); W,H=im.size
    box=(round(W*l/100),round(H*t/100),round(W*(1-r/100)),round(H*(1-b/100)))
    nid=hashlib.md5((bid+v.group(1)).encode()).hexdigest()
    fn=nid+'.'+f.split('.')[1]
    if not os.path.exists(os.path.join(IMG,fn)):
        c=im.crop(box); c.save(os.path.join(IMG,fn),quality=86) if fn.endswith('jpg') else c.save(os.path.join(IMG,fn))
    new.append(fn)
    tag=tag.replace(v.group(0),'').replace('/_blob/'+bid,'/_blob/'+nid)
    return tag
for p in d['pages']:
    p['html']=re.sub(r'<img\b[^>]*>',crop,p['html'])
# index imgs for measurement
for pi,p in enumerate(d['pages']):
    k=[0]
    def tagit(m):
        k[0]+=1; return m.group(0).replace('<img','<img data-mi="%d-%d"'%(pi,k[0]),1)
    p['html']=re.sub(r'<img\b',lambda m:'<img',p['html'])
    p['html']=re.sub(r'<img\b[^>]*>',tagit,p['html'])
d['blobs']=sorted(set(re.findall(r'/_blob/([0-9a-f]{32})',''.join(p['html'] for p in d['pages']))))
json.dump(d,open('pages_tagged.json','w'))
ext={f.split('.')[0]:f for f in os.listdir(IMG)}
html='<html><head><meta charset=utf-8><style>body{margin:0}.pg{width:794px;height:1123px;position:relative;overflow:hidden}</style></head><body>'
for p in d['pages']:
    html+='<div class=pg>'+re.sub(r'/_blob/([0-9a-f]{32})',lambda m:'file://'+IMG+'/'+ext[m.group(1)],p['html'])+'</div>'
html+='''<script>addEventListener('load',()=>setTimeout(()=>{const o={};document.querySelectorAll('img[data-mi]').forEach(i=>{const r=i.getBoundingClientRect();o[i.dataset.mi]=[Math.round(r.width*10)/10,Math.round(r.height*10)/10]});document.body.setAttribute('data-m',JSON.stringify(o))},1500))</script></body></html>'''
open('all.html','w').write(html)
print('cropped',len(set(new)))
