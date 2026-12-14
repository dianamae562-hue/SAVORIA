'use strict';
document.addEventListener('DOMContentLoaded',()=>{
 function cooldown(form,seconds){const button=form.querySelector('button[type=submit]');if(!button)return;const label=button.textContent;const note=form.querySelector('[data-cooldown-note]')||form.querySelector('.form-message');if(note)note.hidden=false;const until=Date.now()+seconds*1000;form.dataset.cooling='1';const tick=()=>{const remaining=Math.max(0,Math.ceil((until-Date.now())/1000));button.disabled=remaining>0;if(remaining){button.textContent=label+' ('+remaining+'s)';if(note)note.textContent='You can request another link in '+remaining+' seconds.';}else{button.textContent=label;delete form.dataset.cooling;if(note)note.textContent='You can request a new link now.';clearInterval(timer);}};const timer=setInterval(tick,1000);tick();}
 document.querySelectorAll('form[data-cooldown]').forEach(form=>{if(Number(form.dataset.cooldown)>0)cooldown(form,Number(form.dataset.cooldown));});
 const phoneValue=value=>{const p=value.replace(/[\s()-]/g,'');if(/^09\d{9}$/.test(p))return '+63'+p.slice(1);if(/^\+639\d{9}$/.test(p))return p;return null;};
 const validateAccount=form=>{let ok=UI.validate(form);const phone=form.elements.phone;if(phone&&phone.value&&!phoneValue(phone.value)){phone.setCustomValidity('Enter a mobile number like 0917 123 4567.');UI.validateField(phone);ok=false;}if(form.elements.confirm_password&&form.elements.password.value!==form.elements.confirm_password.value){form.elements.confirm_password.setCustomValidity('Your passwords do not match.');UI.validateField(form.elements.confirm_password);ok=false;}return ok;};
 document.addEventListener('input',e=>{if(e.target.name==='phone'||e.target.name==='confirm_password')e.target.setCustomValidity('');const f=e.target.form;if(!f)return;if(e.target.name==='password'&&f.elements.confirm_password)f.elements.confirm_password.setCustomValidity('');const rules=f.querySelector('[data-password-rules]');if(rules){rules.querySelector('[data-rule=length]').classList.toggle('met',(f.elements.password.value||'').length>=10);rules.querySelector('[data-rule=match]').classList.toggle('met',Boolean(f.elements.password.value)&&f.elements.password.value===f.elements.confirm_password.value);}});
 document.addEventListener('focusout',e=>{if(e.target.name==='phone'&&e.target.value){e.target.setCustomValidity(phoneValue(e.target.value)?'':'Enter a mobile number like 0917 123 4567.');UI.validateField(e.target);}});
 document.addEventListener('click',e=>{const b=e.target.closest('[data-password-target],[data-toggle-password]');if(!b)return;const input=b.dataset.passwordTarget?document.getElementById(b.dataset.passwordTarget):b.closest('form').elements.password;if(!input)return;const show=input.type==='password';input.type=show?'text':'password';b.setAttribute('aria-label',(show?'Hide ':'Show ')+(document.getElementById(input.getAttribute('aria-labelledby'))?.textContent?.toLowerCase()||(input.name==='confirm_password'?'confirm password':'password')));b.setAttribute('aria-pressed',String(show));if(!b.dataset.passwordTarget)b.textContent=show?'Hide password':'Show password';});
 document.addEventListener('submit',async e=>{
  const form=e.target;if(!form.matches('.account-action'))return;e.preventDefault();
  if(form.dataset.busy||form.dataset.cooling||!validateAccount(form))return;
  const button=form.querySelector('button[type=submit],button:not([type])');
  const output=form.querySelector('.form-message');const result=form.querySelector('.auth-request-result');
  const controller=new AbortController();const timeout=setTimeout(()=>controller.abort(),20000);
  form.dataset.busy='1';UI.busy(button,true);if(output){output.textContent='';output.dataset.state='';output.setAttribute('role','status');}
  if(result)result.hidden=true;
  try{
   const response=await fetch('controllers/account.php?action='+encodeURIComponent(form.dataset.action),{method:'POST',body:new FormData(form),signal:controller.signal,headers:{Accept:'application/json','X-CSRF-Token':APP.csrf}});
   let data;try{data=await response.json();}catch{throw new Error('The server returned an unexpected response. Please try again.');}
   if(!response.ok||!data.success)throw new Error(data.message||'Please try again.');
   if(data.redirect){location.href=data.redirect;return;}
   if(data.cooldown)form.dataset.nextCooldown=data.cooldown;
   if(result){result.hidden=false;result.focus();}
   else if(output){output.dataset.state='success';output.textContent=data.message;}
   else UI.success(data.message);
   if(['read','profile'].includes(form.dataset.action))location.reload();
  }catch(error){
   const message=error.name==='AbortError'?'The request took too long. Please try again.':error instanceof TypeError?'Cannot connect. Check your connection and try again.':error.message;
   if(output){output.dataset.state='error';output.setAttribute('role','alert');output.textContent=message;}else UI.error(message);
  }finally{
   clearTimeout(timeout);delete form.dataset.busy;UI.busy(button,false);
   if(form.dataset.nextCooldown){cooldown(form,Number(form.dataset.nextCooldown));delete form.dataset.nextCooldown;}
  }
 });
});
