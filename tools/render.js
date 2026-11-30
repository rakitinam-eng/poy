// Рендер полос холста (.dc.html) в статичный HTML для листалки
const fs=require('fs'),path=require('path');
const DIR=process.argv[2];
const ISSUE=JSON.parse(process.argv[3]);
class DCLogic{constructor(props){this.props=props||{}}}
function parse(name){
  const s=fs.readFileSync(path.join(DIR,name+'.dc.html'),'utf8');
  const body=s.match(/<x-dc>([\s\S]*?)<\/x-dc>/)[1];
  const helmet=(body.match(/<helmet>([\s\S]*?)<\/helmet>/)||[,''])[1];
  const tpl=body.replace(/<helmet>[\s\S]*?<\/helmet>/,'').trim();
  const sm=s.match(/<script type="text\/x-dc"[^>]*data-props='([^']*)'[^>]*>([\s\S]*?)<\/script>/);
  const defs=sm?JSON.parse(sm[1].replace(/&apos;/g,"'").replace(/&quot;/g,'"').replace(/&amp;/g,'&')):{};
  const code=sm?sm[2]:'class Component extends DCLogic{renderVals(){return {}}}';
  const C=new Function('DCLogic',code+';return Component;')(DCLogic);
  const title=(s.match(/<title>([^<]*)/)||[,''])[1];
  return {tpl,helmet,defs,C,title};
}
const cache={};const fontsUsed=new Set();const blobs=new Set();
function unesc(v){return v.replace(/&quot;/g,'"').replace(/&#39;/g,"'").replace(/&lt;/g,'<').replace(/&gt;/g,'>').replace(/&amp;/g,'&')}
function esc(v){return String(v).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;')}
function render(name,attrs){
  const c=cache[name]||(cache[name]=parse(name));
  const props={};
  for(const [k,d] of Object.entries(c.defs)){ if(k[0]!=='$'&&d&&'default'in d) props[k]=d.default; }
  Object.assign(props,attrs||{});
  const vals=new c.C(props).renderVals()||{};
  let h=c.tpl;
  // fonts from helmet
  for(const m of c.helmet.matchAll(/family=([^&"]+)/g)) fontsUsed.add(decodeURIComponent(m[1].split(':')[0]).replace(/\+/g,' '));
  const ev=(expr)=>{ try{ return new Function('v','with(v){return ('+expr+')}')(vals);}catch(e){ throw new Error(name+': '+expr+' '+e.message)} };
  // sc-if (innermost first)
  let prev;
  do{ prev=h; h=h.replace(/<sc-if value="\{\{([^}]*)\}\}"[^>]*>((?:(?!<sc-if)[\s\S])*?)<\/sc-if>/g,(m,e,inner)=>ev(e)?inner:''); }while(h!==prev);
  // dc-import
  h=h.replace(/<dc-import\s+([^>]*?)><\/dc-import>/g,(m,a)=>{
    const at={};for(const x of a.matchAll(/([\w-]+)="([^"]*)"/g)) at[x[1]]=unesc(x[2]);
    const n=at.name; delete at.name; for(const k of Object.keys(at)) if(k.startsWith('hint-')) delete at[k];
    // substitute {{}} inside attribute values
    for(const k of Object.keys(at)) at[k]=at[k].replace(/\{\{([^}]*)\}\}/g,(mm,e)=>ev(e));
    return render(n,at);
  });
  h=h.replace(/\{\{([^}]*)\}\}/g,(m,e)=>{const r=ev(e);return r==null?'':esc(r)});
  return h;
}
const out=[];
for(const [name,title] of ISSUE){
  const c=cache[name]||(cache[name]=parse(name));
  let html=render(name);
  // style blocks from helmet besides body{margin:0}
  const st=[...c.helmet.matchAll(/<style>([\s\S]*?)<\/style>/g)].map(m=>m[1].replace(/body\{margin:0\}/,'').trim()).filter(Boolean);
  if(st.length) html='<style>'+st.join('\n')+'</style>'+html;
  for(const m of html.matchAll(/\/_blob\/([0-9a-f]{32})/g)) blobs.add(m[1]);
  out.push({name,title,html});
}
fs.writeFileSync(path.join(__dirname,'pages.json'),JSON.stringify({pages:out,fonts:[...fontsUsed],blobs:[...blobs]},null,1));
console.log('pages',out.length,'fonts',[...fontsUsed],'blobs',blobs.size);
