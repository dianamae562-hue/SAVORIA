'use strict';
/* Visual seating plan: paints live availability on the tables and lets people pick (or staff arrange) a table. */
(()=>{
 const stateOf=(t,mode)=>{
  if(mode==='admin'){if(!t.occ_id)return t.state==='closed'?'closed':(t.state==='small'?'available':'available');return t.occ_status==='seated'?'admin-seated':(t.occ_status==='confirmed'||t.occ_status==='completed'?'admin-confirmed':'admin-taken');}
  return t.state;
 };
 const describe=(t,mode)=>{
  const base=`Table ${t.label}, ${t.seats} seats, ${t.area}`;
  if(mode==='admin'&&t.occ_id)return `${base}: ${t.occ_name}, ${t.occ_guests} guests, ${t.occ_status}`;
  return base+({available:': available',taken:': already booked',small:': too small for your party',closed:': closed for this time'}[t.state]||'');
 };
 function params(root){
  const fixed=root.dataset.fixed?JSON.parse(root.dataset.fixed):{};const out={...fixed};
  const holder=root.dataset.inputs?document.querySelector(root.dataset.inputs):null;
  if(holder)['date','time','guests'].forEach(n=>{const el=holder.querySelector(`[name=${n}]`);if(el&&el.value)out[n]=el.value;});
  return out;
 }
 async function refresh(root){
  const mode=root.dataset.mode,status=root.querySelector('.floor-status'),p=params(root);
  const need=root.dataset.endpoint==='table-map'?['date','time','guests']:(p.reservation?[]:['date','time']);
  const tables=[...root.querySelectorAll('.seat-table')];
  if(need.some(k=>!p[k])){root._v=(root._v||0)+1;tables.forEach(b=>b.dataset.state='unknown');if(status)status.textContent=mode==='pick'?'Choose a date and seating time first to see which tables are free.':'';return;}
  const version=root._v=(root._v||0)+1;if(status)status.textContent='Checking tables…';
  try{
   const r=await UI.request(root.dataset.endpoint,null,p);if(version!==root._v)return;
   root._tables=Object.fromEntries(r.tables.map(t=>[t.table_id,t]));let free=0;
   tables.forEach(b=>{const t=root._tables[b.dataset.tableId];if(!t){b.dataset.state='closed';b.disabled=mode==='pick';return;}
    const selected=root._selected===String(t.table_id)&&t.state==='available';const s=selected?'selected':stateOf(t,mode);b.dataset.state=s;b.setAttribute('aria-label',describe(t,mode));b.title=describe(t,mode);
    if(mode==='pick')b.setAttribute('aria-pressed',String(selected));if(t.state==='available')free++;});
   if(root._selected&&root._tables[root._selected]?.state!=='available')select(root,null);
   if(status)status.textContent=r.tables.length&&root.dataset.endpoint==='table-map'&&!free?'No table fits your party at this time. Try another time.':(mode==='pick'?`${free} table${free===1?'':'s'} free. Tap one to choose it.`:'');
  }catch(e){if(status)status.textContent=e.message;}
 }
 function select(root,id){
  root._selected=id?String(id):'';const target=root.dataset.target?document.querySelector(root.dataset.target):null;if(target){target.value=root._selected;target.dispatchEvent(new Event('change'));}
  root.querySelectorAll('.seat-table').forEach(b=>{const on=b.dataset.tableId===root._selected;if(on)b.dataset.state='selected';else if(b.dataset.state==='selected')b.dataset.state='available';b.setAttribute('aria-pressed',String(on));});
  root.dispatchEvent(new CustomEvent('floor:select',{detail:{id:root._selected,table:root._tables?.[root._selected]||null}}));
 }
 function showDetail(root,t){
  const box=root.querySelector('[data-floor-detail]');if(!box)return;box.hidden=false;box.replaceChildren();
  const h=document.createElement('h4');h.textContent=`Table ${t.label} · ${t.area} · ${t.seats} seats`;box.append(h);
  const p=document.createElement('p');
  if(t.occ_id){p.textContent=`${t.occ_name} · ${t.occ_guests} guests · ${String(t.occ_time).slice(0,5)} · ${t.occ_status}`;const a=document.createElement('a');a.className='text-link';a.href=`admin.php?view=reservations&search=${encodeURIComponent(t.occ_ref||'')}`;a.textContent=' Open reservation';p.append(a);}
  else p.textContent='Free for this time.';box.append(p);
 }
 function editable(root){
  const canvas=root.querySelector('.floor-canvas'),moved={};let drag=null;
  const save=document.querySelector('[data-floor-save]'),reset=document.querySelector('[data-floor-reset]');
  canvas.addEventListener('pointerdown',e=>{const b=e.target.closest('.seat-table');if(!b)return;drag=b;b.setPointerCapture(e.pointerId);b.classList.add('is-dragging');});
  canvas.addEventListener('pointermove',e=>{if(!drag)return;const r=canvas.getBoundingClientRect();const x=Math.max(2,Math.min(98,(e.clientX-r.left)/r.width*100)),y=Math.max(4,Math.min(98,(e.clientY-r.top)/r.height*100));drag.style.left=x.toFixed(2)+'%';drag.style.top=y.toFixed(2)+'%';moved[drag.dataset.tableId]={x:+x.toFixed(2),y:+y.toFixed(2)};if(save)save.disabled=false;});
  const stop=()=>{if(drag){drag.classList.remove('is-dragging');drag=null;}};canvas.addEventListener('pointerup',stop);canvas.addEventListener('pointercancel',stop);
  canvas.addEventListener('keydown',e=>{const b=e.target.closest('.seat-table');if(!b||!e.key.startsWith('Arrow'))return;e.preventDefault();const step=e.shiftKey?5:1;let x=parseFloat(b.style.left),y=parseFloat(b.style.top);if(e.key==='ArrowLeft')x-=step;if(e.key==='ArrowRight')x+=step;if(e.key==='ArrowUp')y-=step;if(e.key==='ArrowDown')y+=step;x=Math.max(2,Math.min(98,x));y=Math.max(4,Math.min(98,y));b.style.left=x+'%';b.style.top=y+'%';moved[b.dataset.tableId]={x:+x.toFixed(2),y:+y.toFixed(2)};if(save)save.disabled=false;});
  save?.addEventListener('click',async()=>{const body=new FormData();body.set('layout',JSON.stringify(moved));UI.busy(save,true);try{await UI.request('save-layout',body);UI.success('Floor plan saved.');save.disabled=true;}catch(err){UI.error(err.message);}finally{UI.busy(save,false);}});
  reset?.addEventListener('click',async()=>{if(!await UI.confirm('Reset the floor plan?','Tables return to the automatic layout.','Reset layout'))return;try{await UI.request('reset-layout',new FormData());location.reload();}catch(err){UI.error(err.message);}});
 }
 function init(){
  document.querySelectorAll('[data-floor]').forEach(root=>{
   if(root.dataset.bound||root.closest('details:not([open])'))return;root.dataset.bound='1';const mode=root.dataset.mode;
   if(mode==='edit'){editable(root);return;}
   root.addEventListener('click',e=>{const b=e.target.closest('.seat-table');if(!b)return;const t=root._tables?.[b.dataset.tableId];if(!t)return;
    if(mode==='pick'){if(t.state!=='available')return UI.info(describe(t,mode));select(root,root._selected===b.dataset.tableId?null:b.dataset.tableId);}
    else if(mode==='admin'){showDetail(root,t);if(root.dataset.target&&t.state==='available'&&!t.occ_id)select(root,b.dataset.tableId);}});
   const holder=root.dataset.inputs?document.querySelector(root.dataset.inputs):null;if(holder)holder.addEventListener('change',()=>refresh(root));
   root.refresh=()=>refresh(root);refresh(root);
  });
 }
 window.Floor={init,select,refresh};
 document.addEventListener('toggle',e=>{if(e.target.tagName==='DETAILS'&&e.target.open)init();},true);document.addEventListener('DOMContentLoaded',init);document.addEventListener('savoria:content',init);
})();