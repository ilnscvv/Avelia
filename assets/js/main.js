document.addEventListener('DOMContentLoaded',()=>{
 const toggle=document.getElementById('menuToggle');const sidebar=document.getElementById('sidebar');
 if(toggle&&sidebar)toggle.addEventListener('click',()=>sidebar.classList.toggle('open'));
 document.addEventListener('click',e=>{if(sidebar&&sidebar.classList.contains('open')&&!sidebar.contains(e.target)&&!toggle.contains(e.target))sidebar.classList.remove('open')});
 document.querySelectorAll('[data-login]').forEach(button=>button.addEventListener('click',()=>{const email=document.querySelector('input[name="email"]');const password=document.querySelector('input[name="password"]');if(email&&password){email.value=button.dataset.login;password.value='Demo123!';email.closest('form').requestSubmit()}}));
});

document.addEventListener('DOMContentLoaded',()=>{
 const editButton=document.getElementById('profileEditToggle');
 const editForm=document.getElementById('profileEditForm');
 if(editButton&&editForm){
  editButton.addEventListener('click',()=>{
   const opening=editForm.hidden;
   editForm.hidden=!opening;
   editButton.setAttribute('aria-expanded',opening?'true':'false');
   editButton.textContent=opening?'Скрыть редактор':'Редактирование';
   if(opening) editForm.scrollIntoView({behavior:'smooth',block:'nearest'});
  });
 }
});
