'use strict';
document.addEventListener('DOMContentLoaded',()=>{
 const search=document.getElementById('menuSearch'),only=document.getElementById('menuOnlyAvailable'),none=document.getElementById('menuNoMatch');if(!search)return;
 const apply=()=>{const q=search.value.trim().toLowerCase();let shown=0;document.querySelectorAll('.menu-card[data-search]').forEach(card=>{const hide=(q&&!card.dataset.search.includes(q))||(only?.checked&&card.dataset.available==='0');card.toggleAttribute('data-search-hidden',hide);if(!hide&&!card.hidden)shown++;});if(none)none.hidden=shown>0;};
 search.addEventListener('input',apply);only?.addEventListener('change',apply);document.addEventListener('click',e=>{if(e.target.closest('[data-menu-category]'))setTimeout(apply,0);});
});
