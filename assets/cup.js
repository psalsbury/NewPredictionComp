// FA Cup page: − and + set a score and save it by themselves. Live scores refresh every minute.
(()=>{
 const main=document.querySelector('.cuppage'),busy=new Map();if(!main)return;
 const count=()=>{const el=document.getElementById('cupcount');if(el)el.textContent=main.querySelectorAll('.cuptie.canpick[data-stored]').length};
 const mark=()=>{main.querySelectorAll('.cuptie.canpick').forEach(t=>{if(t.querySelector('.cupsaved').textContent)t.dataset.stored='1'});count()};
 const say=(t,text,bad)=>{const s=t.querySelector('.cupsaved');s.textContent=text;s.classList.toggle('bad',!!bad)};
 const score=(t,side)=>t.querySelector('[data-score="'+side+'"]');
 async function save(t){
  const id=t.dataset.tie,job=busy.get(id);job.timer=0;if(job.sending){job.again=true;return}job.sending=true;
  try{
   const r=await fetch('/fa-cup?api=save',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:main.dataset.csrf,id:Number(id),home:Number(score(t,'home').textContent),away:Number(score(t,'away').textContent)})});
   const d=await r.json().catch(()=>({}));if(!r.ok||!d.ok)throw new Error(d.error||'Not saved. Try again.');
   t.dataset.stored='1';say(t,'✓ Saved');count();
  }catch(e){say(t,e instanceof TypeError?'Not saved. Check your connection.':e.message,true)}
  job.sending=false;if(job.again){job.again=false;save(t)}else if(!job.timer)busy.delete(id);
 }
 main.addEventListener('click',e=>{
  const b=e.target.closest('[data-by]');if(!b)return;const t=b.closest('.cuptie'),out=score(t,b.dataset.side);
  if(out.textContent==='–'){score(t,'home').textContent=score(t,'away').textContent='0';if(b.dataset.by==='1')out.textContent='1'}
  else out.textContent=Math.max(0,Math.min(15,Number(out.textContent)+Number(b.dataset.by)));
  const id=t.dataset.tie,job=busy.get(id)||{};busy.set(id,job);clearTimeout(job.timer);say(t,'Saving…');job.timer=setTimeout(()=>save(t),500);
 });
 // Leaving straight after a tap: send what hasn't gone yet.
 addEventListener('pagehide',()=>busy.forEach((job,id)=>{if(!job.timer)return;clearTimeout(job.timer);const t=main.querySelector('[data-tie="'+id+'"]');
  navigator.sendBeacon('/fa-cup?api=save',JSON.stringify({csrf:main.dataset.csrf,id:Number(id),home:Number(score(t,'home').textContent),away:Number(score(t,'away').textContent)}))}));
 setInterval(async()=>{
  const ties=document.getElementById('cupties');if(!ties||ties.dataset.live!=='1'||document.hidden||busy.size||main.querySelector('details[open]'))return;
  try{const d=new DOMParser().parseFromString(await(await fetch(location.href)).text(),'text/html');if(busy.size)return;
   for(const id of ['cupties','cuptable']){const a=document.getElementById(id),b=d.getElementById(id);if(a&&b)a.replaceWith(b)}mark()}catch(e){}
 },60000);
 // Matches and Table: one at a time, and #cuptable opens the table.
 const show=()=>{main.dataset.view=location.hash==='#cuptable'?'table':'ties';main.querySelectorAll('.cuptabs a').forEach(a=>a.hash==='#cup'+main.dataset.view?a.setAttribute('aria-current','true'):a.removeAttribute('aria-current'))};
 main.addEventListener('click',e=>{const a=e.target.closest('.cuptabs a');if(!a)return;e.preventDefault();history.replaceState(null,'',a.hash);show()});
 addEventListener('hashchange',show);show();
 mark();
})();
