import { config as BOOKING, initBooking } from './booking.js';

var I={
  ask:'<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v11h-9l-5 4v-4H4z"/><path d="M10 9a2 2 0 1 1 2.5 1.9c-.3.1-.5.4-.5.7V12"/><circle cx="12" cy="14" r=".6" fill="currentColor"/></svg>',
  scroll:'<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 4h11a2 2 0 0 1 2 2v1h-3M7 4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h9a2 2 0 0 0 2-2V6M9 9h6M9 13h6M9 17h3"/></svg>',
  heart:'<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>',
  book:'<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M12 6c-2-1.5-5-2-8-2v14c3 0 6 .5 8 2 2-1.5 5-2 8-2V4c-3 0-6 .5-8 2zM12 6v14"/></svg>',
  hand:'<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M7 11V6a1.5 1.5 0 0 1 3 0v4M10 10V4.5a1.5 1.5 0 0 1 3 0V10M13 10V5.5a1.5 1.5 0 0 1 3 0V12M16 9a1.5 1.5 0 0 1 3 0v5a7 7 0 0 1-12.5 4.3L4 15a1.6 1.6 0 0 1 2.5-2L8 14.5"/></svg>',
  leaf:'<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 19C5 10 11 5 20 4c0 9-5 15-14 15zM5 19l7-7"/></svg>',
  drop:'<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11z"/></svg>',
  send:'<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M21 3L3 10.5l7 2.5 2.5 7z"/></svg>',
  clock:'<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
  people:'<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.6a3.5 3.5 0 0 1 0 6.8M21.5 20a6.5 6.5 0 0 0-4-6"/></svg>'
};

/* expand ${I.x} placeholders written in markup */
(function(){
  var site=document.querySelector('.site');
  site.innerHTML=site.innerHTML.replace(/\$\{I\.(\w+)\}/g,function(_,k){return I[k]||'';});
})();

function esc(s){return String(s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
function $(id){return document.getElementById(id);}

/* dates, for the booking journey */
var fmtG,fmtH;
try{fmtG=new Intl.DateTimeFormat('ar-SA-u-ca-gregory-nu-arab',{weekday:'long',day:'numeric',month:'long'});}catch(e){fmtG={format:function(d){return d.toDateString();}};}
try{fmtH=new Intl.DateTimeFormat('ar-SA-u-ca-islamic-umalqura-nu-arab',{day:'numeric',month:'long'});}catch(e){fmtH=null;}
function dayLabel(d){return fmtG.format(d);}
function hijri(d){try{return fmtH?fmtH.format(d):'';}catch(e){return '';}}

/* ---------- whatsapp ---------- */
/* رقم واتساب الخدمة يأتي من config('services.whatsapp.number') عبر وسم meta في الصفحة */
var WA_NUMBER=(document.querySelector('meta[name="wa-number"]')||{}).content||'';
function waText(req){return 'السلام عليكم ورحمة الله\n'+req+'\n\nمقدم الطلب: (المريض / المرافق)\nالاسم:\nالمنطقة والمستشفى:';}
function waUrl(msg){return 'https://wa.me/'+WA_NUMBER+'?text='+encodeURIComponent(msg);}
var WA_ICON='<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>';
function waButton(req,label,cls){return '<a class="btn '+cls+'" data-wa="'+esc(req)+'" target="_blank" rel="noopener">'+WA_ICON+esc(label)+'</a>';}
var X_HANDLE='';      /* معرّف حساب الجمعية في إكس دون @ */
var TIKTOK_HANDLE=''; /* معرّف حساب الجمعية في تيك توك دون @ */
function wireSocial(){
  [['.soc-x',X_HANDLE,'https://x.com/'],['.soc-tt',TIKTOK_HANDLE,'https://www.tiktok.com/@']].forEach(function(c){
    document.querySelectorAll(c[0]).forEach(function(a){
      if(c[1]){a.href=c[2]+c[1];var l=a.querySelector('.soc-label');if(l){l.textContent='@'+c[1];l.classList.add('num');}}
      else{a.removeAttribute('href');}
    });
  });
}
/* No public number configured yet: the WhatsApp links are hidden rather than pointing at an empty chat. */
function wireWa(){document.querySelectorAll('[data-wa]').forEach(function(a){if(!WA_NUMBER){a.hidden=true;return;}a.href=waUrl(waText(a.getAttribute('data-wa')));});document.querySelectorAll('.wa-num').forEach(function(x){x.textContent=WA_NUMBER?'+'+WA_NUMBER:'يُضاف لاحقاً';});}
var BOT_NUMBER=''; /* رقم واتساب البوت الفقهي إن كان مختلفاً عن رقم الخدمة */
if(BOT_NUMBER||WA_NUMBER){$('bot-ask').href='https://wa.me/'+(BOT_NUMBER||WA_NUMBER)+'?text='+encodeURIComponent('سؤال فقهي:\n');}else{$('bot-ask').hidden=true;}

/* ---------- the seven introductory sections (SEC-02-D8) ----------
   They describe the service and lead to WhatsApp. What can be booked comes only from
   the approved catalogue (BOOKING.services, ActiveServices). */
var SECTIONS=[
 {id:'spiritual-support',icon:'heart',t:'جلسات الدعم الروحي',d:'جلسة فردية مع مرشد روحي، تُبنى على نتيجة مقياس قصير.',m:'المقياس القبلي أو جلسة مباشرة'},
 {id:'tadabbur',icon:'book',t:'جلسات التدبر',d:'لقاءات جماعية في تدبّر آيات الصبر والرجاء والطمأنينة.',m:'لقاءات جماعية تُطلب عبر واتساب'},
 {id:'ruqya',icon:'hand',t:'كيف ترقي نفسك',d:'خطوات الرقية الشرعية من القرآن والسنة، يقرؤها المريض أو مرافقه.',m:'محتوى للقراءة'},
 {id:'zad',icon:'leaf',t:'زاد المريض',d:'مجموعة متنوعة من البرامج تلامس احتياج المريض وتزيد إيمانه.',m:'استثمار العمر · الباقيات الصالحات'},
 {id:'loss',icon:'drop',t:'الفقد والمواساة',d:'جلسة مواساة لأهل المتوفى، وبرنامج مستمر لمرافقة الأسرة بعد الفقد.',m:'للأسرة والمرافقين'},
 {id:'fiqh',icon:'ask',t:'الاستشارة الفقهية',d:'أحكام المريض في الطهارة والصلاة والصيام والتداوي، وما يخص المرافق.',m:'جلسة أو سؤال مكتوب'},
 {id:'wills',icon:'scroll',t:'استشارة الوصايا (بالشراكة مع مركز واقف)',d:'كتابة الوصية على الوجه الشرعي، وتوثيق الديون والحقوق، والمسامحة.',m:'جلسة أو سؤال مكتوب'}
];
var COLORS=['var(--spirit)','var(--accent)','var(--sun)','var(--coral)','var(--grape)','var(--mint)','var(--ok)'];
$('pillars').innerHTML=SECTIONS.map(function(t,k){return '<a class="pillar" href="#'+t.id+'" style="--c:'+COLORS[k%COLORS.length]+';text-decoration:none"><span class="ico">'+I[t.icon]+'</span><b>'+esc(t.t)+'</b></a>';}).join('');
$('sv-grid').innerHTML=SECTIONS.map(function(t,k){return '<article class="svc" style="--c:'+COLORS[k%COLORS.length]+'"><div class="top"><span class="ico">'+I[t.icon]+'</span><h3>'+esc(t.t)+'</h3></div><p>'+esc(t.d)+'</p><span class="pill" style="justify-self:start">'+esc(t.m)+'</span><div class="actions"><a class="btn btn-spirit btn-sm" href="#'+t.id+'">تعرّف على الخدمة</a></div></article>';}).join('');
$('sp-tiles').innerHTML=SECTIONS.map(function(t){return '<a class="tile" href="#'+t.id+'"><span class="ico">'+I[t.icon]+'</span><h3>'+esc(t.t)+'</h3><p>'+esc(t.d)+'</p><span class="meta">'+esc(t.m)+'</span></a>';}).join('');

/* ---------- the approved catalogue and its booking (E4) ---------- */
var CAN_BOOK=BOOKING.open&&BOOKING.services.length>0;
var openJourney=initBooking({dayLabel:dayLabel,hijri:hijri});
$('sv-types').innerHTML=BOOKING.services.map(function(x){return '<a class="chip" href="#spiritual-support" style="text-decoration:none">'+esc(x.name)+'</a>';}).join('');
$('ssd-demo').hidden=!(CAN_BOOK&&BOOKING.demo);$('ssd-closed').hidden=CAN_BOOK;
$('ssd-types').innerHTML=BOOKING.services.map(function(x){return '<div class="stype" style="cursor:default"><b>'+esc(x.name)+'</b><span class="d">'+esc(x.description||'')+'</span>'+(CAN_BOOK?'<button class="btn btn-spirit btn-sm" type="button" data-service="'+x.id+'">احجز هذه الجلسة</button>':waButton('أرغب في طلب '+x.name,'اطلب هذه الجلسة','btn-wa btn-sm'))+'</div>';}).join('')||'<p class="empty">لا توجد خدمات معروضة حاليًا.</p>';
document.addEventListener('click',function(e){var b=e.target.closest('[data-service]');if(b&&CAN_BOOK){$('m-title').textContent='حجز جلسة';openJourney(+b.getAttribute('data-service'));}});
function closeModal(){$('modal').hidden=true;}
$('m-close').addEventListener('click',closeModal);
$('modal').addEventListener('click',function(e){if(e.target===this)closeModal();});
document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!$('modal').hidden)closeModal();});
$('go-types').addEventListener('click',function(){$('ss-types-d').scrollIntoView({behavior:'smooth',block:'start'});});

/* ---------- tadabbur: topics only, the time is arranged over WhatsApp (SEC-02-D6) ---------- */
var TAD=[
 {t:'سورة الضحى: الأنس بعد الوحشة',aud:'للمرضى والمرافقين'},
 {t:'سورة الشرح: مع العسر يسرا',aud:'للنساء'},
 {t:'آيات الصبر في سورة البقرة',aud:'للمرضى والمرافقين'},
 {t:'سورة يوسف: الفرج بعد الشدة',aud:'للنساء'},
 {t:'اسم الله اللطيف في القرآن',aud:'للمرضى والمرافقين'},
 {t:'دعاء أيوب عليه السلام: الشكوى إلى الله',aud:'للمرضى والمرافقين'}
];
$('tad-list').innerHTML=TAD.map(function(s){
  return '<article class="sess"><div class="when"><span class="pill">'+s.aud+'</span></div><h3>'+esc(s.t)+'</h3><p class="small muted">يُحدَّد الموعد عند اكتمال المجموعة، ونبلغك به عبر واتساب.</p>'+waButton('أرغب في الانضمام إلى جلسة التدبر: '+s.t,'اطلب الانضمام عبر واتساب','btn-wa btn-sm justify-self-start')+'</article>';
}).join('');

/* ---------- zad ---------- */
document.querySelector('.zbig').addEventListener('click',function(e){var b=e.target.closest('[data-z]');if(!b)return;var z=b.getAttribute('data-z');
  this.querySelectorAll('.zb').forEach(function(x){x.classList.toggle('on',x===b);});
  document.querySelectorAll('[data-zp]').forEach(function(p){p.hidden=p.getAttribute('data-zp')!==z;});});
var KH={'شهر':['حزبان كل يوم','٣٠ يوماً'],'شهرين':['حزب واحد كل يوم','٦٠ يوماً'],'3 أشهر':['نحو ثلثي حزب كل يوم (ربعان أو ثلاثة أرباع)','٩٠ يوماً']};
var KH_ADD={'ختمة تلاوة':'','ختمة مع تفسير':' مع تفسير ميسّر للورد','ختمة مع غريب القرآن':' مع بيان غريب ألفاظ الورد'};
function updKh(){
  var t=document.querySelector('input[name=kh-t]:checked').value,d=document.querySelector('input[name=kh-d]:checked').value,k=KH[d];
  $('kh-sum').textContent=t+' خلال '+(d==='3 أشهر'?'٣ أشهر':d);
  $('kh-det').textContent='يصلك على واتساب '+k[0]+KH_ADD[t]+'، وتتم الختمة بإذن الله خلال '+k[1]+'.';
  $('kh-go').href=waUrl(waText('أرغب في الاشتراك في '+t+' خلال '+(d==='3 أشهر'?'3 أشهر':d)));
}
document.querySelectorAll('input[name=kh-t],input[name=kh-d]').forEach(function(r){r.addEventListener('change',updKh);});

/* ---------- blog: topics and articles, without dates, seats or unapproved names (SEC-02-D6, D7) ---------- */
var C={accent:'var(--accent)',grape:'var(--grape)',spirit:'var(--spirit)',coral:'var(--coral)',ok:'var(--ok)',sun:'var(--sun)'};
var POSTS=[
 {k:'ندوة',t:'فقه المريض: الطهارة والصلاة على السرير',len:'٤٥ دقيقة',c:C.spirit,icon:'ask'},
 {k:'برنامج',t:'برنامج المرافق المطمئن: زاد روحي لمن يرعى المريض',len:'٤ لقاءات أسبوعية',c:C.grape,icon:'people'},
 {k:'ندوة',t:'حسن الظن بالله في أيام المرض',len:'ساعة واحدة',c:C.accent,icon:'heart'},
 {k:'مقال',t:'كيف تواسي مريضاً تحبه؟',read:'٥ دقائق قراءة',c:C.coral,icon:'drop',body:[
   ['أنصت أكثر مما تتكلم','المريض يحتاج إلى من يسمعه قبل أن يحتاج إلى النصيحة. دعه يبوح بخوفه وحزنه دون أن تقاطعه أو تستعجل الرد.'],
   ['ذكّره بما يطمئنه','من السنة أن يُدعى للمريض بالشفاء، وأن يُذكَّر بأجر صبره، دون أن تُشعره بأنك تعظه. كلمة صادقة واحدة تكفي.'],
   ['كن حاضراً لا خطيباً','لا يلزمك أن تجد الكلمات المناسبة دائماً. جلوسك بجانبه، وقراءة القرآن عنده، والدعاء له، كلها مواساة.']]},
 {k:'برنامج',t:'ختمة الصبر: ختمة جماعية للمرضى وأسرهم',len:'٣٠ يوماً',c:C.ok,icon:'book'},
 {k:'مقال',t:'الوصية: لماذا لا تؤجلها؟',read:'٤ دقائق قراءة',c:C.sun,icon:'scroll',body:[
   ['الوصية سنة للصحيح والمريض','قال النبي ﷺ: «مَا حَقُّ امْرِئٍ مُسْلِمٍ لَهُ شَيْءٌ يُوصِي فِيهِ، يَبِيتُ لَيْلَتَيْنِ إِلَّا وَوَصِيَّتُهُ مَكْتُوبَةٌ عِنْدَهُ» (متفق عليه). فكتابتها ليست علامة يأس، بل حفظ للحقوق وطمأنينة للقلب.'],
   ['ما الذي يُكتب فيها؟','الديون والحقوق التي لك وعليك، والوصية بالثلث فأقل لغير الوارث في الصدقة والوقف، والوصية بالأهل في دينهم ورعايتهم.'],
   ['كيف نعينك؟','اطلب جلسة في استشارة الوصايا عبر واتساب، ويعينك المستشار على صياغتها، ويرشدك إلى توثيقها لدى الجهات المختصة.']]}
];
var blogF='all';
function renderBlog(){
  $('blog-list').innerHTML=POSTS.map(function(p,i){
    if(blogF!=='all'&&p.k!==blogF)return '';
    var meta=p.read?'<span>'+p.read+'</span>':'<span>'+p.len+'</span><span>يُحدَّد الموعد لاحقاً</span>';
    var btn=p.read?'<button class="btn btn-ghost btn-sm" type="button" data-read="'+i+'">اقرأ المقال</button>'
      :waButton('أرغب في الانضمام إلى '+p.k+': '+p.t,'اطلب الانضمام عبر واتساب','btn-primary btn-sm');
    return '<article class="post" style="--c:'+p.c+'"><div class="cover">'+I[p.icon]+'<span class="kind">'+p.k+'</span>'+(p.read?'':'<span class="free">مجاني</span>')+'</div><div class="body"><div class="meta">'+meta+'</div><h3>'+p.t+'</h3>'+btn+'</div></article>';
  }).join('');
  wireWa();
}
document.querySelector('.filters').addEventListener('click',function(e){
  var b=e.target.closest('[data-f]');if(!b)return;blogF=b.getAttribute('data-f');
  this.querySelectorAll('button').forEach(function(x){x.classList.toggle('on',x===b);});renderBlog();
});
function openDoc(title,html){$('d-title').textContent=title;$('d-body').innerHTML=html;$('doc-modal').hidden=false;$('d-close').focus();}
$('d-close').addEventListener('click',function(){$('doc-modal').hidden=true;});
$('doc-modal').addEventListener('click',function(e){if(e.target===this)this.hidden=true;});
document.addEventListener('keydown',function(e){if(e.key==='Escape')$('doc-modal').hidden=true;});
$('blog-list').addEventListener('click',function(e){
  var r=e.target.closest('[data-read]');if(!r)return;
  var p=POSTS[+r.getAttribute('data-read')];openDoc(p.t,'<p class="small muted">'+p.read+'</p>'+p.body.map(function(s){return '<h4>'+s[0]+'</h4><p>'+s[1]+'</p>';}).join(''));
});

/* ---------- faq ---------- */
var FAQ=[
 ['كيف أطلب الخدمة؟','عبر واتساب: راسلنا بصفتك المريض أو المرافق، واذكر الاسم والمنطقة والمستشفى والخدمة التي تحتاجها، ونرسل لك المواعيد المتاحة.'],
 ['من يستفيد من خدماتنا؟','مرضى الرعاية التلطيفية في أي مرحلة، ومرافقوهم وأسرهم. ويستطيع المرافق طلب الخدمة للمريض أو لنفسه.'],
 ['هل يلزم إجراء المقياس قبل الجلسة؟','لا. لك أن تبدأ بالمقياس القبلي الذي يرسله لك المرشد عبر واتساب ليحدد جلستك المناسبة، أو تختار جلسة مباشرة وتجري المقياس لاحقاً.'],
 ['من يرى نتيجة المقياس؟','مرشدك فقط، ليختار لك الجلسة الأنسب ويضع خطة متابعتك.'],
 ['كيف أحضر الجلسة؟','يصلك رابط الجلسة المرئية أو موعد الاتصال على واتساب قبل الموعد. تحتاج فقط إلى جوال واتصال بالإنترنت.'],
 ['هل البرامج والندوات مجانية؟','نعم، الندوات والبرامج المعروضة في مدونة الخدمة مجانية، ويكون طلب الانضمام إليها عبر واتساب.'],
 ['هل تقدّم الخدمة علاجاً طبياً؟','لا. الخدمة متخصصة في الدعم الديني والروحي، ويعمل بالتنسيق مع الفريق الطبي المعالج. وعند أي طارئ صحي اتصل بالرقم 997.'],
 ['كيف أغيّر موعدي أو ألغيه؟','راسلنا على واتساب قبل الموعد بوقت كافٍ، ليستفيد غيرك من الموعد.']
];
$('faq-list').innerHTML=FAQ.map(function(f){return '<details><summary>'+f[0]+'</summary><p>'+f[1]+'</p></details>';}).join('');
$('faq-q').addEventListener('input',function(){
  var q=this.value.trim(),n=0;
  $('faq-list').querySelectorAll('details').forEach(function(d,i){var m=!q||(FAQ[i][0]+FAQ[i][1]).indexOf(q)>-1;d.hidden=!m;if(m)n++;d.open=!!q&&m;});
  $('faq-none').hidden=n>0;
});

/* ---------- router ---------- */
var HOME_SECTIONS=['home','about','services','steps','blog','faq','contact'];
function route(){
  var h=(location.hash||'#home').slice(1),view=HOME_SECTIONS.indexOf(h)>-1||!document.querySelector('[data-view="'+h+'"]')?'home':h;
  document.querySelectorAll('[data-view]').forEach(function(v){v.hidden=v.getAttribute('data-view')!==view;});
  if(view==='home'){var el=$('sec-'+h);requestAnimationFrame(function(){if(h!=='home'&&el)el.scrollIntoView({block:'start'});else window.scrollTo(0,0);});}
  else window.scrollTo(0,0);
  var nav=view==='home'?(HOME_SECTIONS.indexOf(h)>-1?h:'home'):'spiritual';
  document.querySelectorAll('[data-nav]').forEach(function(a){a.classList.toggle('on',a.getAttribute('data-nav')===nav);});
}
window.addEventListener('hashchange',route);

renderBlog();
wireSocial();
wireWa();
updKh();
route();
