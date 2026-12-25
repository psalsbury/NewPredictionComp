// Tapping an award anywhere opens its description on top of the page. On /awards the pop-ups are already there;
// other pages fetch theirs from /awards?award=KEY&pop=1, and just go to /awards if that fails.
(function(){
 const load=(tag,attrs)=>new Promise((ok,no)=>{const n=document.createElement(tag);n.onload=ok;n.onerror=no;Object.assign(n,attrs);document.head.appendChild(n)});
 let ready;
 function setup(){return ready??=Promise.all([
  document.querySelector('link[href*="/assets/award-pop.css"]')||load('link',{rel:'stylesheet',href:'/assets/award-pop.css?v=1'}),
  (async()=>{if(!window.PCCard&&!document.querySelector('script[src*="/assets/week-card.js"]'))await load('script',{src:'/assets/week-card.js?v=4'});
   if(!window.PCShareCards&&!document.querySelector('script[src*="/assets/share-cards.js"]'))await load('script',{src:'/assets/share-cards.js?v=1'})})().catch(()=>{}) // only the Share button needs these
 ])}
 async function open(key,href){
  let d=document.getElementById('award-'+key);
  if(!d){
   try{
    const [r]=await Promise.all([fetch('/awards?pop=1&award='+encodeURIComponent(key),{credentials:'same-origin'}),setup()]);
    if(!r.ok)throw 0;
    const t=document.createElement('template');t.innerHTML=await r.text();d=t.content.querySelector('dialog.awardpop');if(!d)throw 0;
    document.getElementById(d.id)?.remove();document.body.appendChild(d);d.addEventListener('close',()=>d.remove());
   }catch(err){location.href=href||'/awards?award='+encodeURIComponent(key);return}
  }
  if(!d.open)d.showModal();
 }
 let busy=false;
 document.addEventListener('click',async e=>{
  const b=e.target.closest&&e.target.closest('[data-award-pop]');
  if(b){if(e.ctrlKey||e.metaKey||e.shiftKey)return;e.preventDefault();if(busy)return;busy=true;try{await open(b.dataset.awardPop,b.getAttribute('href'))}finally{busy=false}return}
  if(e.target.matches('dialog.awardpop')||e.target.closest('.awardclose'))e.target.closest('dialog').close();
 });
 const first=document.querySelector('[data-award-open]');if(first)open(first.dataset.awardOpen);
})();
