(() => {
  'use strict';
  const months = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];
  const weekdays = ['یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه','جمعه','شنبه'];
  const breaks = [-61,9,38,199,426,686,756,818,1111,1181,1210,1635,2060,2097,2192,2262,2324,2394,2456,3178];
  const div = (a,b) => Math.trunc(a/b), mod = (a,b) => a-div(a,b)*b;
  function jalCal(y) {
    let jp=breaks[0], leapJ=-14, jump=0;
    for (let i=1;i<breaks.length;i++) { jump=breaks[i]-jp; if (y<breaks[i]) break; leapJ+=div(jump,33)*8+div(mod(jump,33),4); jp=breaks[i]; }
    let n=y-jp; leapJ+=div(n,33)*8+div(mod(n,33)+3,4); if (mod(jump,33)===4 && jump-n===4) leapJ++;
    const gy=y+621, march=20+leapJ-(div(gy,4)-div((div(gy,100)+1)*3,4)-150);
    if (jump-n<6) n=n-jump+div(jump+4,33)*33;
    let leap=mod(mod(n+1,33)-1,4); if (leap===-1) leap=4;
    return {gy,march,leap};
  }
  function g2d(y,m,d) { let n=div((y+div(m-8,6)+100100)*1461,4)+div(153*mod(m+9,12)+2,5)+d-34840408; return n-div(div(y+100100+div(m-8,6),100)*3,4)+752; }
  const j2d = (y,m,d) => { const r=jalCal(y); return g2d(r.gy,3,r.march)+(m-1)*31-div(m,7)*(m-7)+d-1; };
  function nowTehran() {
    const d=new Date(Date.now()+3.5*3600000), gy=d.getUTCFullYear(), gm=d.getUTCMonth()+1, gd=d.getUTCDate();
    const jdn=g2d(gy,gm,gd); let year=gy-621; const r=jalCal(year); let k=jdn-g2d(gy,3,r.march), month, day;
    if(k>=0 && k<=185) { month=1+div(k,31); day=mod(k,31)+1; }
    else { if(k>=0) k-=186; else { year--; k+=179; if(r.leap===1) k++; } month=7+div(k,30); day=mod(k,30)+1; }
    return {year,month,day,hour:d.getUTCHours(),minute:d.getUTCMinutes()};
  }
  const monthLength = (y,m) => m<=6 ? 31 : m<=11 ? 30 : jalCal(y).leap===0 ? 30 : 29;
  const fa = value => String(value).replace(/\d/g,n=>'۰۱۲۳۴۵۶۷۸۹'[Number(n)]);
  const pad = value => String(value).padStart(2,'0');
  const parse = value => { const m=/^(\d{4})\/(\d{2})\/(\d{2}) (\d{2}):(\d{2})$/.exec(value||''); return m ? {year:+m[1],month:+m[2],day:+m[3],hour:+m[4],minute:+m[5]} : null; };
  const valueOf = s => `${s.year}/${pad(s.month)}/${pad(s.day)} ${pad(s.hour)}:${pad(s.minute)}`;
  const display = s => `${weekdays[(j2d(s.year,s.month,s.day)+1)%7]} ${fa(s.day)} ${months[s.month-1]} ${fa(s.year)} · ${fa(pad(s.hour))}:${fa(pad(s.minute))}`;
  let closeCurrent = null;
  function open(field) {
    if (closeCurrent) closeCurrent();
    const input=field.querySelector('[data-jwp-value]'), trigger=field.querySelector('[data-jwp-trigger]');
    const reference=input.dataset.jwpAfter && input.form.elements.namedItem(input.dataset.jwpAfter);
    let state=parse(input.value)||parse(reference && reference.value)||nowTehran();
    if (!state) return;
    const backdrop=document.createElement('div'); backdrop.className='jwp-backdrop';
    backdrop.innerHTML=`<div class="jwp-dialog" role="dialog" aria-modal="true" aria-labelledby="jwp-title"><div class="jwp-handle"></div><div class="jwp-header"><h2 id="jwp-title"></h2><span class="jwp-zone">به وقت تهران</span></div><div class="jwp-summary" aria-live="polite"></div><div class="jwp-labels" dir="ltr"><span>ساعت</span><span>دقیقه</span></div><div class="jwp-wheels" dir="ltr"><div class="jwp-highlight"></div><div class="jwp-wheel" data-wheel="hour" tabindex="0" aria-label="ساعت"></div><div class="jwp-colon">:</div><div class="jwp-wheel" data-wheel="minute" tabindex="0" aria-label="دقیقه"></div></div><div class="jwp-labels date" dir="rtl"><span>روز</span><span>ماه</span><span>سال</span></div><div class="jwp-wheels date" dir="rtl"><div class="jwp-highlight"></div><div class="jwp-wheel" data-wheel="day" tabindex="0" aria-label="روز"></div><div class="jwp-wheel" data-wheel="month" tabindex="0" aria-label="ماه"></div><div class="jwp-wheel" data-wheel="year" tabindex="0" aria-label="سال"></div></div><div class="jwp-actions"><button type="button" data-now>اکنون</button>${input.dataset.jwpRequired ? '' : '<button type="button" data-clear>پاک کردن</button>'}<button type="button" data-cancel>انصراف</button><button type="button" class="jwp-confirm" data-confirm>تأیید</button></div></div>`;
    backdrop.querySelector('#jwp-title').textContent=trigger.dataset.jwpLabel;
    document.body.append(backdrop); const oldOverflow=document.body.style.overflow; document.body.style.overflow='hidden';
    const wheels=Object.fromEntries([...backdrop.querySelectorAll('[data-wheel]')].map(el=>[el.dataset.wheel,el]));
    let minYear=Math.min(1403,state.year), maxYear=Math.max(1415,state.year);
    const values = key => key==='year' ? Array.from({length:maxYear-minYear+1},(_,i)=>minYear+i) : key==='month' ? Array.from({length:12},(_,i)=>i+1) : key==='day' ? Array.from({length:monthLength(state.year,state.month)},(_,i)=>i+1) : Array.from({length:key==='hour'?24:60},(_,i)=>i);
    const summary=()=>{ backdrop.querySelector('.jwp-summary').textContent=display(state); };
    function updateField() { const label=field.querySelector('[data-jwp-display]'); const v=parse(input.value); label.textContent=v?display(v):'انتخاب تاریخ و ساعت'; label.classList.toggle('jwp-placeholder',!v); const clear=field.querySelector('[data-jwp-clear]'); if(clear) clear.hidden=!v; }
    function refresh(key) {
      const el=wheels[key], list=values(key); el.replaceChildren();
      list.forEach((v,i)=>{ const option=document.createElement('div'); option.className='jwp-option'; option.textContent=key==='month'?months[v-1]:fa(key==='year'?v:pad(v)); option.addEventListener('click',()=>select(key,i,true)); el.append(option); });
      select(key,Math.max(0,list.indexOf(state[key])),false);
    }
    function select(key,index,smooth) {
      const list=values(key); index=Math.max(0,Math.min(list.length-1,index)); state[key]=list[index];
      const el=wheels[key]; el.scrollTo({top:index*44,behavior:smooth?'smooth':'instant'});
      [...el.children].forEach((node,i)=>{node.classList.toggle('is-active',i===index);node.classList.toggle('is-near',Math.abs(i-index)===1);});
      if (key==='year'||key==='month') { const limit=monthLength(state.year,state.month); if(state.day>limit) state.day=limit; refresh('day'); }
      summary();
    }
    for(const [key,el] of Object.entries(wheels)) {
      let timer; el.addEventListener('scroll',()=>{ clearTimeout(timer); timer=setTimeout(()=>select(key,Math.round(el.scrollTop/44),false),75); });
      el.addEventListener('wheel',e=>{e.preventDefault(); select(key,Math.round(el.scrollTop/44)+(e.deltaY>0?1:-1),true);},{passive:false});
      el.addEventListener('keydown',e=>{if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();select(key,Math.round(el.scrollTop/44)+(e.key==='ArrowDown'?1:-1),true);}});
    }
    function render() { minYear=Math.min(minYear,state.year);maxYear=Math.max(maxYear,state.year); ['hour','minute','year','month','day'].forEach(refresh); }
    function close() { document.removeEventListener('keydown',onKey); backdrop.remove();document.body.style.overflow=oldOverflow;closeCurrent=null;trigger.focus(); }
    function onKey(e){if(e.key==='Escape') close();}
    closeCurrent=close; document.addEventListener('keydown',onKey); backdrop.addEventListener('click',e=>{if(e.target===backdrop)close();});
    backdrop.querySelector('[data-cancel]').addEventListener('click',close);
    backdrop.querySelector('[data-now]').addEventListener('click',()=>{state=nowTehran();render();});
    const clear=backdrop.querySelector('[data-clear]'); if(clear) clear.addEventListener('click',()=>{input.value='';updateField();close();});
    backdrop.querySelector('[data-confirm]').addEventListener('click',()=>{input.value=valueOf(state);updateField();const error=field.nextElementSibling; if(error) error.hidden=true;input.dispatchEvent(new Event('change',{bubbles:true}));close();});
    render(); backdrop.querySelector('[data-confirm]').focus();
  }
  document.querySelectorAll('.jwp-field').forEach(field=>{
    field.querySelector('[data-jwp-trigger]').addEventListener('click',()=>open(field));
    const clear=field.querySelector('[data-jwp-clear]'); if(clear) clear.addEventListener('click',()=>{field.querySelector('[data-jwp-value]').value='';field.querySelector('[data-jwp-display]').textContent='انتخاب تاریخ و ساعت';field.querySelector('[data-jwp-display]').classList.add('jwp-placeholder');clear.hidden=true;});
  });
  document.querySelectorAll('form').forEach(form=>form.addEventListener('submit',event=>{
    const missing=[...form.querySelectorAll('[data-jwp-required="1"]')].find(input=>!input.value);
    if(missing){event.preventDefault();const field=missing.closest('.jwp-field'), error=field.nextElementSibling;error.textContent='لطفاً زمان را انتخاب کنید.';error.hidden=false;open(field);}
  }));
})();
