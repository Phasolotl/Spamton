document.querySelector('.menu')?.addEventListener('click',function() {
    const side=document.querySelector('.side');
    this.setAttribute('aria-expanded',side.classList.toggle('open'));
});
document.querySelectorAll('[data-password]').forEach(b=>b.addEventListener('click',()=> {
    const i=document.getElementById(b.dataset.password);
    i.type=i.type==='password'?'text':'password';
    b.textContent=i.type==='password'?'Show password':'Hide password';
}));
document.querySelectorAll('[data-filter]').forEach(i=>i.addEventListener('input',()=> {
    document.querySelectorAll(i.dataset.filter+' tbody tr').forEach(r=>r.hidden=!r.textContent.toLowerCase().includes(i.value.toLowerCase()));
}));
