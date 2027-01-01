// Last Man Standing: the invite button shares a link to this page, by the phone's share sheet or WhatsApp.
(()=>{
 const b=document.querySelector('.lmsinvite');if(!b)return;
 b.addEventListener('click',async()=>{
  const text='Last Man Standing on PredictionComp: pick one Premier League team to win each week. Join my league and outlast us.',url='https://predictioncomp.com/join/'+encodeURIComponent(b.dataset.code);
  if(navigator.share){try{await navigator.share({title:'Last Man Standing',text,url})}catch(e){}return}
  window.open('https://wa.me/?text='+encodeURIComponent(text+' '+url+' Then: https://predictioncomp.com/last-man-standing'),'_blank','noopener');
 });
 // Keep the place on the page after picking.
 const y=sessionStorage.getItem('lmsY');if(y&&location.search.includes('saved=1'))scrollTo(0,Number(y));sessionStorage.removeItem('lmsY');
 document.querySelector('.lmspage form[method=post]')?.addEventListener('submit',()=>sessionStorage.setItem('lmsY',scrollY));
})();
