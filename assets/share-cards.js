// League race graph (tap/hover) and picture cards for a league race or an award. Drawing tools and sharing come from week-card.js.
(function(){
 const COL={you:'#3987e5',p1:'#199e70',p2:'#c98500',p3:'#d55181',p4:'#008300',p5:'#9085e9',rest:'#71879a'};
 function show(b){const s=b.closest('.leaguerace'),c=s.querySelector('.racecursor');s.querySelector('.raceread').textContent=b.dataset.text;c.hidden=false;c.style.left=b.dataset.x+'%'}
 for(const t of ['click','mouseover','focusin'])document.addEventListener(t,e=>{const b=e.target.closest&&e.target.closest('.racehits button');if(b)show(b)});

 async function league(c){
  const {W,H,D,F,GOLD,TEXT,MUTED}=PCCard,{cv,x}=await PCCard.start(`${c.title} · after gameweek ${c.weeks[c.weeks.length-1]}`);
  x.fillStyle=TEXT;PCCard.fit(x,c.league,W-140,92,'800',D);x.fillText(c.league,W/2,285);
  const all=c.players,you=all.find(p=>p.you),lead=all[0],n=all.length;
  x.fillStyle=GOLD;x.font=`700 42px ${F}`;
  const tie=n>1&&all[1].rank===1,head=tie?'Level at the top':`${lead.name} leads by ${lead.pts-all[1].pts}`;PCCard.fit(x,head,W-160,42,'700',F);x.fillText(head,W/2,355);
  const top=430,bottom=1190,cap=10;
  let rows=all.slice(0,cap);if(you&&!rows.includes(you))rows=[...all.slice(0,cap-1),you];
  const lines=n<=cap,step=Math.min(130,(bottom-top)/rows.length),y0=top+((bottom-top)-step*rows.length)/2,Y=p=>y0+step*(p-.5),gy=y0+step*rows.length+34;
  const L=130,R=lines?640:130,X=i=>L+(R-L)*i/(c.weeks.length-1);
  if(lines){
   x.font=`600 26px ${F}`;x.fillStyle=MUTED;x.textAlign='left';x.fillText('GW '+c.weeks[0],L-20,gy);x.textAlign='right';x.fillText('GW '+c.weeks[c.weeks.length-1],R+20,gy);
   for(const p of [...all].sort((a,b)=>a.you-b.you)){x.strokeStyle=COL[p.colour];x.lineWidth=p.you?12:7;x.lineJoin=x.lineCap='round';x.beginPath();p.pos.forEach((v,i)=>i?x.lineTo(X(i),Y(v)):x.moveTo(X(i),Y(v)));x.stroke();
    x.fillStyle=COL[p.colour];x.beginPath();x.arc(R,Y(p.pos[p.pos.length-1]),p.you?17:13,0,7);x.fill()}
  }
  rows.forEach((p,i)=>{const y=Y(i+1);
   x.textAlign='right';x.fillStyle=MUTED;x.font=`700 40px ${D}`;x.fillText(String(p.rank),L-36,y+14);
   const nx=lines?R+40:L+10;x.textAlign='right';x.fillStyle=TEXT;x.font=`800 46px ${D}`;const pw=x.measureText(String(p.pts)).width;x.fillText(String(p.pts),W-70,y+16);
   x.textAlign='left';const size=Math.min(38,step*.55),wt=p.you?'800':'600';x.fillStyle=TEXT;PCCard.fit(x,p.name,W-70-pw-24-nx,size,wt,F);x.fillText(p.name,nx,y+13)});
  x.textAlign='center';x.fillStyle=MUTED;x.font=`600 34px ${F}`;x.fillText('Play free at predictioncomp.com',W/2,1300);
  const pos=you?`I'm ${you.rank===1&&tie?'joint ':''}${PCCard.ord(you.rank)} in ${c.league}`:`${c.league}: ${head}`;
  return {cv,name:'predictioncomp-league',text:`${pos} after gameweek ${c.weeks[c.weeks.length-1]} on PredictionComp. ${c.url}`};
 }

 async function award(b){
  const {W,D,F,GOLD,TEXT,MUTED}=PCCard,d=b.dataset,{cv,x}=await PCCard.start('Award won');
  const art=b.closest('.award').querySelector('.awardart svg'),S=460;
  if(art){const s=art.cloneNode(true);s.setAttribute('xmlns','http://www.w3.org/2000/svg');s.setAttribute('width',S);s.setAttribute('height',S);
   const im=new Image();await new Promise((ok,no)=>{im.onload=ok;im.onerror=no;im.src='data:image/svg+xml;charset=utf-8,'+encodeURIComponent(s.outerHTML)});x.drawImage(im,(W-S)/2,240,S,S)}
  else{PCCard.rr(x,'rgba(244,197,66,.14)',(W-S)/2,240,S,S,S/2);x.strokeStyle=GOLD;x.lineWidth=8;x.stroke();x.fillStyle=TEXT;x.font=`220px ${F}`;x.textBaseline='middle';x.fillText(b.closest('.award').querySelector('.awardemoji').textContent,W/2,485);x.textBaseline='alphabetic'}
  x.fillStyle=TEXT;PCCard.fit(x,d.player,W-160,76,'800',D);x.fillText(d.player,W/2,830);
  x.fillStyle=GOLD;PCCard.fit(x,d.award.toUpperCase(),W-120,120,'800',D);x.fillText(d.award.toUpperCase(),W/2,955);
  x.fillStyle=TEXT;PCCard.fit(x,d.detail,W-140,42,'700',F);x.fillText(d.detail,W/2,1035);
  x.fillStyle=MUTED;PCCard.fit(x,d.how,W-140,34,'600',F);x.fillText(d.how,W/2,1100);
  x.font=`600 34px ${F}`;x.fillText('Can you do it too? predictioncomp.com',W/2,1290);
  return {cv,name:'predictioncomp-award',text:`I won the "${d.award}" award on PredictionComp (${d.detail}). Can you do it too? https://predictioncomp.com/`};
 }

 document.addEventListener('click',async e=>{
  const b=e.target.closest&&e.target.closest('.sharecardbtn');if(!b||b.disabled||!window.PCCard)return;
  const old=b.textContent;b.disabled=true;b.textContent='Making your card…';
  try{const r=b.dataset.card==='award'?await award(b):await league(JSON.parse(b.closest('.leaguerace').querySelector('.carddata').textContent));
   await PCCard.share(await new Promise(ok=>r.cv.toBlob(ok,'image/png')),r.name+'.png',r.text,b,old)}
  catch(err){b.textContent='Sorry, that didn’t work';setTimeout(()=>{b.textContent=old},2500)}
  finally{b.disabled=false;if(b.textContent==='Making your card…')b.textContent=old}
 });
 window.PCShareCards={league,award};
})();
