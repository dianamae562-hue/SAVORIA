'use strict';
document.addEventListener('DOMContentLoaded',()=>{
 const dialog=document.getElementById('reservationDialog'),body=document.getElementById('reservationDialogBody');if(!dialog)return;let version=0;
 dialog.addEventListener('close',()=>{version++;});
 async function load(id,trigger){const request=++version;UI.openDialog(dialog,trigger);body.setAttribute('aria-busy','true');body.innerHTML='<div role="status" class="list-loading"><p>Loading your reservation…</p><span class="skeleton skeleton-card"></span></div>';
  try{const response=await UI.request('reservation-details',null,{id});if(request!==version||!dialog.open)return;body.innerHTML=response.html;document.dispatchEvent(new CustomEvent('savoria:content'));}
  catch(error){if(request!==version||!dialog.open)return;body.replaceChildren();const box=document.createElement('div');box.className='list-error';box.setAttribute('role','alert');const p=document.createElement('p');p.textContent=error.message;const retry=document.createElement('button');retry.type='button';retry.className='secondary';retry.textContent='Try again';retry.addEventListener('click',()=>load(id,trigger));box.append(p,retry);body.append(box);}
  finally{if(request===version)body.removeAttribute('aria-busy');}
 }
 document.addEventListener('click',event=>{const link=event.target.closest('a[href]');if(!link||event.defaultPrevented||event.button!==0||event.metaKey||event.ctrlKey||event.shiftKey||event.altKey||link.target)return;const url=new URL(link.href,location.href);if(url.origin!==location.origin||!url.pathname.endsWith('/my-reservations.php')||!url.searchParams.has('reservation'))return;event.preventDefault();load(url.searchParams.get('reservation'),link);});
 const id=new URLSearchParams(location.search).get('reservation');if(id&&location.pathname.endsWith('/my-reservations.php'))load(id,document.querySelector('.reservation-card .text-link')||document.getElementById('main-content'));
});
