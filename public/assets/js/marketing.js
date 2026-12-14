'use strict';
document.addEventListener('DOMContentLoaded',()=>{
 const header=document.querySelector('.site-header');const links=[...document.querySelectorAll('[data-section-link]')];
 const scroll=()=>{header?.classList.toggle('scrolled',scrollY>8);let current='';links.forEach(a=>{const el=document.getElementById(a.dataset.sectionLink);if(el&&el.getBoundingClientRect().top<=120)current=a.dataset.sectionLink;});links.forEach(a=>{if(a.dataset.sectionLink===current)a.setAttribute('aria-current','location');else a.removeAttribute('aria-current');});};addEventListener('scroll',scroll,{passive:true});addEventListener('resize',scroll);scroll();
 document.querySelectorAll('.faq details').forEach(item=>{const sync=()=>item.querySelector('summary').setAttribute('aria-expanded',String(item.open));item.addEventListener('toggle',sync);sync();});
 const tabs=[...document.querySelectorAll('[data-menu-category]')];function select(tab){tabs.forEach(t=>{t.setAttribute('aria-selected',String(t===tab));t.tabIndex=t===tab?0:-1;});document.querySelectorAll('[data-category]').forEach(el=>el.hidden=Boolean(tab.dataset.menuCategory)&&el.dataset.category!==tab.dataset.menuCategory);}
 tabs.forEach(tab=>{tab.addEventListener('click',()=>select(tab));tab.addEventListener('keydown',e=>{let i=tabs.indexOf(tab);if(e.key==='ArrowRight')i=(i+1)%tabs.length;else if(e.key==='ArrowLeft')i=(i-1+tabs.length)%tabs.length;else if(e.key==='Home')i=0;else if(e.key==='End')i=tabs.length-1;else return;e.preventDefault();tabs[i].focus();select(tabs[i]);});});
});
