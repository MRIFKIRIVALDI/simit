const button=document.getElementById('menuButton');
const sidebar=document.getElementById('sidebar');
button?.addEventListener('click',()=>sidebar?.classList.toggle('open'));
document.addEventListener('click',e=>{if(innerWidth<=760&&sidebar?.classList.contains('open')&&!sidebar.contains(e.target)&&!button?.contains(e.target))sidebar.classList.remove('open')});
document.getElementById('themeButton')?.addEventListener('click',()=>{const dark=document.documentElement.dataset.theme!=='dark';document.documentElement.dataset.theme=dark?'dark':'light';localStorage.setItem('simit-theme',dark?'dark':'light')});
document.querySelectorAll('img[src*="logo-simit"]').forEach(logo=>{
  logo.style.cursor='pointer';
  const link=logo.closest('a');
  if(link){link.href='/motion';link.setAttribute('aria-label','Putar motion graphic SIMIT');return;}
  logo.classList.add('simit-motion-trigger');logo.tabIndex=0;logo.setAttribute('role','link');logo.setAttribute('aria-label','Putar motion graphic SIMIT');
  const openMotion=()=>{window.location.href='/motion'};
  logo.addEventListener('click',openMotion);
  logo.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' '){event.preventDefault();openMotion()}});
});
window.addEventListener('pageshow',event=>{if(event.persisted)window.location.reload()});
document.querySelectorAll('input[type="password"]').forEach((input,index)=>{
  if(input.closest('.password-field'))return;
  const wrapper=document.createElement('span');wrapper.className='password-field';
  input.parentNode.insertBefore(wrapper,input);wrapper.appendChild(input);
  const button=document.createElement('button');button.type='button';button.className='password-toggle';button.setAttribute('aria-pressed','false');button.setAttribute('aria-label','Tampilkan kata sandi');
  const draw=()=>{const visible=input.type==='text';button.innerHTML=visible?'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10.6 6.2A10.8 10.8 0 0112 6c6.5 0 10 6 10 6a18.5 18.5 0 01-3.3 3.9M6.2 6.9C3.5 8.8 2 12 2 12s3.5 6 10 6c1.1 0 2.1-.2 3-.5"/><path d="M9.9 9.9a3 3 0 004.2 4.2"/></svg>':'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12z"/><circle cx="12" cy="12" r="2.5"/></svg>';button.setAttribute('aria-label',visible?'Sembunyikan kata sandi':'Tampilkan kata sandi');button.setAttribute('aria-pressed',visible?'true':'false')};
  button.addEventListener('click',()=>{input.type=input.type==='password'?'text':'password';draw()});wrapper.appendChild(button);draw();
});

