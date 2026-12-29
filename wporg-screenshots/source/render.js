// usage: node render.js <new output folder>. Frames: only changed ones, t.json has repeat counts.
const {chromium}=require('playwright'),fs=require('fs'),c=require('crypto'),path=require('path');
const out=process.argv[2],fps=20;
(async()=>{const b=await chromium.launch();
await Promise.all(['icon','banner'].map(async n=>{
 const p=await b.newPage({viewport:n[0]=='i'?{width:256,height:256}:{width:1544,height:500}});
 p.on('pageerror',e=>console.log(n,e.message));
 await p.goto('file://'+path.join(__dirname,n+'.html'));await p.evaluate(()=>document.fonts.ready);
 const d=path.join(out,n);fs.mkdirSync(d,{recursive:true});
 const D=await p.evaluate(()=>window.D);let last='',k=[];
 for(let i=0;i<D*fps;i++){await p.evaluate(t=>seek(t),i/fps);const s=await p.screenshot();const h=c.createHash('md5').update(s).digest('hex');
  if(h===last)k[k.length-1]++;else{k.push(1);fs.writeFileSync(path.join(d,String(k.length).padStart(3,'0')+'.png'),s);last=h}}
 fs.writeFileSync(path.join(d,'t.json'),JSON.stringify(k));console.log(n,k.length);
}));await b.close()})();
