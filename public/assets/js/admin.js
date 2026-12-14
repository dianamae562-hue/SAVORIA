'use strict';
document.addEventListener('DOMContentLoaded',()=>{
 if(!document.body.classList.contains('admin-site'))return;
 const sidebar=document.getElementById('adminSidebar'),body=document.getElementById('adminBody'),toggle=document.querySelector('.sidebar-toggle'),backdrop=document.querySelector('.admin-backdrop'),mobile=matchMedia('(max-width:1023px)');
 let previousOverflow='';
 function closeSidebar(restore=true){if(!sidebar?.classList.contains('is-open'))return;sidebar.classList.remove('is-open');sidebar.removeAttribute('role');sidebar.removeAttribute('aria-modal');toggle?.setAttribute('aria-expanded','false');backdrop.hidden=true;body.inert=false;document.body.style.overflow=previousOverflow;if(restore&&toggle?.getClientRects().length)toggle.focus();}
 function openSidebar(){if(!mobile.matches||!sidebar)return;previousOverflow=document.body.style.overflow;sidebar.classList.add('is-open');sidebar.setAttribute('role','dialog');sidebar.setAttribute('aria-modal','true');toggle.setAttribute('aria-expanded','true');backdrop.hidden=false;body.inert=true;document.body.style.overflow='hidden';(sidebar.querySelector('nav a[aria-current]')||sidebar).focus();}
 toggle?.addEventListener('click',()=>sidebar.classList.contains('is-open')?closeSidebar():openSidebar());
 document.querySelectorAll('[data-close-sidebar]').forEach(button=>button.addEventListener('click',()=>closeSidebar()));
 mobile.addEventListener('change',()=>closeSidebar(false));
 document.addEventListener('keydown',e=>{if(!sidebar?.classList.contains('is-open'))return;if(e.key==='Escape'){e.preventDefault();e.stopPropagation();closeSidebar();return;}if(e.key==='Tab'){const items=[...sidebar.querySelectorAll('a[href],button:not(:disabled)')].filter(el=>el.getClientRects().length);const first=items[0],last=items[items.length-1];if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}},true);
 function feedback(form,message,state='error'){let output=form.querySelector('[data-form-feedback]');if(!output){output=document.createElement('p');output.className='form-message';output.dataset.formFeedback='';form.append(output);}output.dataset.state=state;output.setAttribute('role',state==='error'?'alert':'status');output.setAttribute('aria-live',state==='error'?'assertive':'polite');output.textContent=message;return output;}
 async function refresh(url=location.href,push=false){if(push&&url!==location.href)history.pushState({admin:true},'',url);await UI.refreshRegion('adminRegion',url);document.querySelector('[data-admin-heading]')?.focus({preventScroll:true});}
 document.addEventListener('submit',async e=>{
  const form=e.target;if(!form.matches('[data-admin-filter],.record-form,.guest-action'))return;e.preventDefault();if(form.dataset.busy)return;form.dataset.submitted='1';if(!UI.validate(form))return;
  if(form.matches('[data-admin-filter]')){const url=new URL('admin.php',location.href);new FormData(form).forEach((value,key)=>{if(value!=='')url.searchParams.set(key,value);});await refresh(url.href,true);return;}
  const button=form.querySelector('button[type=submit]');if(!button)return;form.dataset.busy='1';feedback(form,'','success');
  try{
   const consequential=form.dataset.action==='save-settings'||(form.elements.is_active&&!form.elements.is_active.checked)||(form.elements.archived&&form.elements.archived.checked);
   if((form.dataset.confirm||consequential)&&!await UI.confirm('Confirm change',form.dataset.confirm||'Save these changes? This may affect future availability or public menu visibility.','Save changes'))return;
   UI.busy(button,true);const result=await UI.request(form.dataset.action,new FormData(form));
   const dialog=form.closest('dialog');if(dialog)UI.closeDialog(dialog);UI.success(['propose-change','withdraw-proposal','decide','staff-checkin','toggle-item','delete-item'].includes(form.dataset.action)&&result.message?result.message:form.dataset.action==='retry-notifications'?'Eligible emails queued for retry.':form.dataset.action==='closure'?'Availability updated.':'Changes saved.');
   await refresh();
  }catch(error){const output=feedback(form,error.message);output.tabIndex=-1;output.focus();}finally{delete form.dataset.busy;UI.busy(button,false);}
 });
 document.addEventListener('click',async e=>{
  const link=e.target.closest('[data-admin-list-link]');if(link&&!e.ctrlKey&&!e.metaKey&&!e.shiftKey){e.preventDefault();await refresh(link.href,true);return;}
  const copy=e.target.closest('[data-copy-reference]');if(copy){try{await navigator.clipboard.writeText(copy.dataset.copyReference);UI.success('Reference copied.');}catch{UI.info('Select and copy the reference shown above.');}}
 });
 addEventListener('popstate',()=>{if(document.getElementById('adminRegion'))refresh();});
});
