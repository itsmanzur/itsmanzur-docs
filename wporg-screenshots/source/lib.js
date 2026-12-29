const cl=(x,a=0,b=1)=>Math.min(b,Math.max(a,x));
const p=(t,a,b)=>cl((t-a)/(b-a));
const eo=x=>1-(1-x)**3, io=x=>x<.5?4*x**3:1-(-2*x+2)**3/2, back=x=>1+2.4*(x-1)**3+1.4*(x-1)**2;
const $=q=>document.querySelector(q), $$=q=>[...document.querySelectorAll(q)];
function dash(el,a,b){const L=el.getTotalLength();if(b-a<.002){el.style.visibility='hidden';return}el.style.visibility='';el.style.strokeDasharray=`${(b-a)*L} ${L*2}`;el.style.strokeDashoffset=-a*L}
function at(el,o,x=0,y=0,s=1){el.style.opacity=o;el.style.transform=`translate(${x}px,${y}px) scale(${s})`}
