// "Details" on each match card shows or hides its odds, score chances and preview link.
document.addEventListener('click',e=>{
 const b=e.target.closest('.mcmore');if(!b)return;
 const box=document.getElementById(b.getAttribute('aria-controls'));if(!box)return;
 const open=box.hidden;box.hidden=!open;b.setAttribute('aria-expanded',String(open));
});
