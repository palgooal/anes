<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="wa-number" content="{{ $waNumber }}">
<title>{{ config('app.name') }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@400;500;600;700&family=IBM+Plex+Sans+Arabic:wght@400;500;600&family=Amiri:wght@400;700&display=swap">
<script type="application/json" id="booking-config">@json($booking)</script>
@vite(['resources/css/site.css', 'resources/js/site.js'])
</head>
<body>
<div class="site" dir="rtl" lang="ar">

<header class="top">
  <div class="wrap nav">
    <a class="brand" href="#home">
      <svg width="40" height="40" viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="20" r="20" fill="var(--spirit)"/><path d="M11 32V19a9 9 0 0 1 18 0v13z" fill="#fff"/><path d="M15 32V20a5 5 0 0 1 10 0v12z" fill="var(--spirit)"/><circle cx="20" cy="23" r="2.4" fill="var(--sun)"/></svg>
      <span class="bname">خدمة الدعم والمساندة لمرضى الرعاية التلطيفية<small>الدعم الديني والروحي لمرضى الرعاية التلطيفية</small></span>
    </a>
    <nav class="links" aria-label="القائمة الرئيسية">
      <a href="#home" data-nav="home">الرئيسية</a>
      <a href="#about" data-nav="about">عن الخدمة</a>
      <a href="#services" data-nav="services">خدماتنا</a>
      <a href="#spiritual" data-nav="spiritual">الدعم الروحي</a>
      <a href="#blog" data-nav="blog">المدونة</a>
      <a href="#contact" data-nav="contact">راسلنا</a>
    </nav>
    <div class="userbox">
      @auth
      <a class="btn btn-ghost btn-sm" href="{{ route('dashboard') }}" aria-label="صفحتي" title="صفحتي"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg><span class="hidden xs:inline">صفحتي</span></a>
      @else
      <a class="btn btn-ghost btn-sm" href="{{ route('login') }}" aria-label="دخول المستفيد" title="دخول المريض أو المرافق"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg><span class="hidden xs:inline">دخول</span></a>
      @endauth
      <a class="btn btn-wa btn-sm" data-wa="أرغب في طلب خدمة من خدمة الدعم والمساندة لمرضى الرعاية التلطيفية" target="_blank" rel="noopener"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>اطلب عبر واتساب</a>
    </div>
  </div>
</header>

<main>

<!-- ================= HOME ================= -->
<div data-view="home">
<section class="hero" id="sec-home">
  <div class="wrap hero-grid">
    <div>
      <p class="eyebrow">الدعم الديني والروحي لمرضى الرعاية التلطيفية</p>
      <h1><em>الملاذ الآمن للروح</em> في رحلة المرض</h1>
      <p class="lead">مرشدون مؤهلون يرافقون مرضى الرعاية التلطيفية وأسرهم: يؤنسون القلب، ويجيبون عن أسئلة الأجر والمصير والعبادة، ويواسون عند الفقد. من المنزل، وفي الوقت المناسب لك.</p>
      <div class="cta">
        <a class="btn btn-wa" data-wa="أرغب في طلب جلسة دعم روحي" target="_blank" rel="noopener"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>اطلب الخدمة عبر واتساب</a>
        <a class="btn btn-ghost" href="#services">تعرّف على خدماتنا</a>
      </div>
      <div class="facts"><span>الطلب والمتابعة عبر واتساب</span><span>جلسات مرئية وصوتية من المنزل</span><span>للمريض والمرافق والأسرة</span></div>
    </div>
    <article class="mcard bg-[linear-gradient(145deg,var(--spirit)_0%,color-mix(in_srgb,var(--spirit)_55%,var(--accent))_100%)]" aria-label="بطاقة تعريفية بالخدمة">
      <div class="who">
        <svg width="46" height="46" viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="20" r="20" fill="#fff"/><path d="M11 32V19a9 9 0 0 1 18 0v13z" fill="var(--spirit)"/><path d="M15 32V20a5 5 0 0 1 10 0v12z" fill="#fff"/><circle cx="20" cy="23" r="2.4" fill="var(--sun)"/></svg>
        <div><b>خدمة الدعم والمساندة لمرضى الرعاية التلطيفية</b><span>الدعم الديني والروحي لمرضى الرعاية التلطيفية</span></div>
      </div>
      <p class="tagline">حين يتعب الجسد، تحتاج الروح من يؤنسها</p>
      <div class="mchips"><span>جلسات الدعم الروحي</span><span>التدبر</span><span>الرقية</span><span>زاد المريض</span><span>الفقد والمواساة</span><span>الاستشارة الفقهية</span><span>الوصايا</span></div>
      <div class="mstats">
        <div><b>٧</b>أقسام تعريفية</div>
        <div><b>واتساب</b>للطلب والمتابعة</div>
        <div><b>عن بُعد</b>من سرير المريض</div>
      </div>
      <p class="aff">هذه الخدمة تابعة لجمعية الدعم الديني والروحي لمرضى الطب التلطيفي، ترخيص <span class="num">1000630400</span></p>
    </article>
  </div>
</section>

<section class="section band" id="sec-about">
  <div class="wrap">
    <div class="about">
      <div class="about-text">
        <p class="eyebrow">عن الخدمة</p>
        <h2>نرعى الروح كما يُرعى الجسد</h2>
        <span class="first"><i></i>خدمة متخصصة في الدعم الديني والروحي لمرضى الرعاية التلطيفية</span>
        <p>مرحلة المرض مرحلة قلق وأسئلة: عن المعنى، والأجر، والمصير، وكيف يعبد المريض ربه وهو على فراشه. والخدمة متخصصة في الإجابة عن هذه الحاجة، بمرشدين مؤهلين شرعياً ومدرَّبين على مرافقة المرضى وأسرهم.</p>
        <p>نبدأ بفهم احتياج المستفيد عبر مقياس قبلي، ثم نرافقه بجلسات مختارة لحاله، ونتابعه عبر واتساب، ونسند أسرته في رحلتها حتى بعد الفقد.</p>
      </div>
      <div class="pillars" id="pillars"></div>
    </div>
    <div class="values">
      <div class="value"><i>✓</i><div><b>أصالة شرعية</b><p class="muted small">كل ما نقدمه مستند إلى الكتاب والسنة وفقه المريض.</p></div></div>
      <div class="value"><i>✓</i><div><b>رحمة وإنصات</b><p class="muted small">نسمع قبل أن نوجّه، ونبدأ مع المريض من حيث هو.</p></div></div>
      <div class="value"><i>✓</i><div><b>المريض والأسرة معاً</b><p class="muted small">المرافق والأسرة شركاء في الرحلة ولهم نصيب من الدعم.</p></div></div>
    </div>
  </div>
</section>

<section class="section" id="sec-services">
  <div class="wrap">
    <div class="head">
      <p class="eyebrow">خدماتنا</p>
      <h2>خدمات الدعم الديني والروحي</h2>
      <p class="lead">تعرّف على خدماتنا، ثم اطلب ما تحتاجه عبر واتساب.</p>
    </div>
    <div class="cards" id="sv-grid"></div>
    <div class="sec-h"><h3>أنواع جلسات الدعم الروحي</h3><a class="small" href="#spiritual-support">تفاصيل الجلسات</a></div>
    <div class="chips mt-0" id="sv-types"></div>
  </div>
</section>

<section class="pt-0 pb-17">
  <div class="wrap">
    <div class="instant bg-[linear-gradient(135deg,var(--spirit),color-mix(in_srgb,var(--spirit)_55%,var(--accent)))]">
      <div>
        <h2>تحدّث مع مرشد اليوم</h2>
        <p>ضاق صدرك أو جاءك خبر صعب؟ راسلنا عبر واتساب، ونرتّب لك التواصل مع مرشد في أقرب وقت متاح.</p>
        <a class="btn text-spirit" data-wa="ضاق صدري وأرغب في التحدث مع مرشد" target="_blank" rel="noopener">اطلب عبر واتساب ←</a>
      </div>
      <div class="orbit" aria-hidden="true"><span class="o1"></span><span class="o2"></span><span class="o3"></span><span class="o4"></span><i class="live"></i></div>
    </div>
  </div>
</section>

<section class="section band" id="sec-steps">
  <div class="wrap">
    <div class="head">
      <p class="eyebrow">خطوات طلب الخدمة</p>
      <h2>أربع خطوات، وكلها عبر واتساب</h2>
    </div>
    <ol class="steps steps4">
      <li><h3>سجّل بياناتك عبر واتساب</h3><p>راسلنا على واتساب بصفتك المريض أو المرافق، وأرسل الاسم والمنطقة والمستشفى.</p></li>
      <li><h3>اختر الخدمة</h3><p>جلسات الدعم الروحي، أو التدبر، أو الاستشارة الفقهية، أو غيرها من خدماتنا.</p></li>
      <li><h3>اختر موعدك</h3><p>نرسل لك مواعيد المرشد المتاحة، فتختار ما يناسبك ويصلك التأكيد.</p></li>
      <li><h3>احضر جلستك</h3><p>يصلك رابط الجلسة أو موعد الاتصال، ثم يتابعك المرشد عبر واتساب.</p></li>
    </ol>
    <div class="mt-5.5"><a class="btn btn-wa" data-wa="أرغب في طلب خدمة من خدمة الدعم والمساندة لمرضى الرعاية التلطيفية" target="_blank" rel="noopener"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>ابدأ الآن عبر واتساب</a></div>
  </div>
</section>

<section class="section" id="sec-blog">
  <div class="wrap">
    <div class="head">
      <p class="eyebrow">مدونة الخدمة</p>
      <h2>ندوات وبرامج روحية مجانية</h2>
      <p class="lead">موضوعات يقدّمها مرشدو الخدمة للمرضى والمرافقين. اطلب الانضمام عبر واتساب، ونبلغك بالموعد عند تحديده، أو اقرأ مقالات التوعية.</p>
    </div>
    <div class="filters" role="group" aria-label="تصفية المدونة">
      <button type="button" class="on" data-f="all">الكل</button>
      <button type="button" data-f="ندوة">الندوات</button>
      <button type="button" data-f="برنامج">البرامج</button>
      <button type="button" data-f="مقال">المقالات</button>
    </div>
    <div class="cards" id="blog-list"></div>
  </div>
</section>

<section class="section band" id="sec-faq">
  <div class="wrap">
    <div class="head"><p class="eyebrow">الأسئلة الشائعة</p><h2>أسئلة يطرحها المرضى وأسرهم</h2></div>
    <div class="faq-search"><input id="faq-q" type="search" placeholder="ابحث عن إجابة لسؤالك…" aria-label="ابحث في الأسئلة الشائعة"></div>
    <div class="faq" id="faq-list"></div>
    <p class="empty max-w-[820px]" id="faq-none" hidden>لم نجد سؤالاً مطابقاً. <a href="#contact">أرسل لنا استفسارك</a> وسنجيبك.</p>
  </div>
</section>

<section class="section" id="sec-contact">
  <div class="wrap max-w-[820px]">
    <div>
      <p class="eyebrow">راسلنا</p>
      <h2>شكوى، مقترح، أو استفسار</h2>
      <p class="lead mt-2.5">راسلنا على واتساب، ونردّ خلال يوم عمل واحد.</p>
      <div class="flex flex-wrap gap-2 mt-4"><a class="btn btn-wa btn-sm" data-wa="لدي استفسار:" target="_blank" rel="noopener">استفسار</a><a class="btn btn-wa btn-sm" data-wa="لدي مقترح:" target="_blank" rel="noopener">مقترح</a><a class="btn btn-wa btn-sm" data-wa="لدي شكوى:" target="_blank" rel="noopener">شكوى</a></div>
      <div class="channels">
        <a class="channel no-underline text-inherit" data-wa="لدي استفسار:" target="_blank" rel="noopener"><span class="ico bg-[#1fa855]"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg></span><div><b>واتساب الخدمة</b><span class="wa-num"></span></div></a>
        <a class="channel soc-x no-underline text-inherit" target="_blank" rel="noopener"><span class="ico bg-[#0b0f14] text-white"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M4 4l16 16M20 4L4 20"/></svg></span><div><b>إكس (تويتر) الجمعية</b><span class="soc-label">يُضاف معرّف الحساب</span></div></a>
        <a class="channel soc-tt no-underline text-inherit" target="_blank" rel="noopener"><span class="ico bg-[#111] text-white"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5"/><path d="M14 3c.5 2.5 2.5 4.5 5 4.8"/></svg></span><div><b>تيك توك الجمعية</b><span class="soc-label">يُضاف معرّف الحساب</span></div></a>
      </div>
      <p class="license">خدمة الدعم والمساندة لمرضى الرعاية التلطيفية<br><span class="small muted">الدعم الديني والروحي لمرضى الرعاية التلطيفية</span><br>هذه الخدمة تابعة لجمعية الدعم الديني والروحي لمرضى الطب التلطيفي، ترخيص <span class="num">1000630400</span></p>
      <p class="urgent">الخدمة لا تقدّم خدمات طبية أو طوارئ. عند تدهور مفاجئ اتصل بالرقم <b class="num">997</b> أو توجّه إلى أقرب طوارئ.</p>
    </div>
  </div>
</section>
</div>

<!-- ================= SPIRITUAL PORTAL ================= -->
<div data-view="spiritual" hidden>
  <section class="portal">
    <div class="wrap">
      <nav class="crumbs"><a href="#home">الرئيسية</a><span>الدعم الديني والروحي</span></nav>
      <div class="portal-hero mt-5">
        <svg class="emblem" viewBox="0 0 200 200" role="img" aria-label="شعار الدعم الديني والروحي: الملاذ الآمن للروح">
          <circle cx="100" cy="100" r="96" fill="var(--spirit-soft)"/>
          <path d="M52 168V96a48 48 0 0 1 96 0v72z" fill="var(--spirit)"/>
          <path d="M66 168V100a34 34 0 0 1 68 0v68z" fill="var(--bg)"/>
          <path d="M100 76v12" stroke="var(--sun)" stroke-width="3" stroke-linecap="round"/>
          <path d="M88 92h24l-4 34H92z" fill="var(--sun)"/>
          <circle cx="100" cy="110" r="5" fill="#fff"/>
          <path d="M60 168h80" stroke="var(--spirit)" stroke-width="4" stroke-linecap="round"/>
        </svg>
        <div class="grid gap-3">
          <p class="eyebrow">الدعم الديني والروحي</p>
          <h1>الملاذ الآمن للروح</h1>
          <p class="lead">مرحلة المرض مرحلة قلق وأسئلة، عن المعنى والأجر والمصير. والدعم الروحي فيها هو الملاذ الذي تأوي إليه الروح لتطمئن. نرافقك بجلسات إرشاد وتدبّر ورقية، وبرامج تعين المريض على استثمار أيامه، وتواسي الأسرة عند الفقد.</p>
          <p class="verse">﴿الَّذِينَ آمَنُوا وَتَطْمَئِنُّ قُلُوبُهُم بِذِكْرِ اللَّهِ ۗ أَلَا بِذِكْرِ اللَّهِ تَطْمَئِنُّ الْقُلُوبُ﴾<small>سورة الرعد، الآية ٢٨</small></p>
        </div>
      </div>
      <div class="tiles" id="sp-tiles"></div>
    </div>
  </section>
</div>

<!-- ================= SPIRITUAL SUPPORT (scale + booking) ================= -->
<div data-view="spiritual-support" hidden>
  <div class="wrap pb-15">
    <nav class="crumbs"><a href="#home">الرئيسية</a><span><a href="#spiritual">الدعم الروحي</a></span><span>جلسات الدعم الروحي</span></nav>
    <div class="vhead">
      <h2>جلسات الدعم الروحي</h2>
      <p class="lead">جلسات فردية مع مرشد ديني وروحي، تُطلب عبر واتساب، وتختار طريقة البدء التي تناسبك.</p>
      <p class="pnote">(تنويه: يُطلب الدعم الروحي عبر واتساب. ويمكن البدء بالمقياس القبلي الذي يرسله المرشد ليحدد الجلسة المناسبة، أو اختيار جلسة مباشرة وإجراء المقياس لاحقاً.)</p>
    </div>
    <div class="paths">
      <div class="path cursor-default"><span class="rec">موصى به</span><b>ابدأ بالمقياس القبلي</b><span class="d">يرسل لك المرشد مقياساً قصيراً عبر واتساب، ويطّلع على نتيجتك ويحدد لك الجلسة المناسبة وخطتها.</span><a class="btn btn-wa btn-sm justify-self-start" data-wa="أرغب في البدء بالمقياس القبلي لجلسات الدعم الروحي" target="_blank" rel="noopener"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>اطلب المقياس عبر واتساب</a></div>
      <div class="path cursor-default"><b>اختر جلسة مباشرة</b><span class="d">اختر نوع الجلسة من القائمة أدناه واطلبها عبر واتساب، وتجري المقياس لاحقاً.</span><button class="btn btn-ghost btn-sm justify-self-start" type="button" id="go-types">اعرض أنواع جلسات الدعم الديني والروحي</button></div>
    </div>
    <div class="sec-h scroll-mt-[80px]" id="ss-types-d"><h3>أنواع جلسات الدعم الديني والروحي</h3></div>
    <p class="info mb-3.5" id="ssd-demo" hidden><span class="demo-tag">تشغيل تجريبي</span> الحجوزات في هذا الوضع للتجربة فقط، وللأرقام المصرح بها.</p>
    <p class="info mb-3.5" id="ssd-closed" hidden>الحجز عبر الموقع غير متاح حاليًا. يمكنك طلب الجلسة عبر واتساب.</p>
    <div class="stypes" id="ssd-types"></div>
  </div>
</div>

<!-- ================= TADABBUR ================= -->
<div data-view="tadabbur" hidden>
  <div class="wrap pb-15">
    <nav class="crumbs"><a href="#home">الرئيسية</a><span><a href="#spiritual">الدعم الروحي</a></span><span>جلسات التدبر</span></nav>
    <div class="vhead">
      <h2>جلسات التدبر</h2>
      <p class="lead">لقاءات جماعية مرئية في تدبّر آيات الصبر والرجاء والطمأنينة. اختر الموضوع واطلب الانضمام عبر واتساب، ونبلغك بالموعد عند تحديده.</p>
    </div>
    <div class="cards" id="tad-list"></div>
  </div>
</div>

<!-- ================= RUQYA ================= -->
<div data-view="ruqya" hidden>
  <div class="wrap pb-15">
    <nav class="crumbs"><a href="#home">الرئيسية</a><span><a href="#spiritual">الدعم الروحي</a></span><span>كيف ترقي نفسك</span></nav>
    <div class="vhead">
      <h2>كيف ترقي نفسك</h2>
      <p class="lead">الرقية دعاء وقرآن، يقرؤها المريض على نفسه، أو يقرؤها عليه مرافقه إن شقّ عليه ذلك. وهي لا تغني عن العلاج الطبي، فالأخذ بالأسباب من التوكل.</p>
    </div>
    <div class="ruqya">
      <div class="rstep"><span class="n">قبل أن تبدأ</span><h3>حضور القلب واليقين</h3><p class="muted">اقرأ وأنت موقن أن الشفاء من الله، حاضر القلب لمعاني ما تقرأ. ويُستحب أن تكون على طهارة، ولا يُشترط ذلك للمريض العاجز.</p></div>
      <div class="rstep"><span class="n">الخطوة الأولى</span><h3>اقرأ من القرآن</h3><p class="muted">اقرأ سورة الفاتحة، وآية الكرسي، وخواتيم سورة البقرة، ثم سورة الإخلاص والفلق والناس ثلاث مرات. وانفث في كفيك وامسح بهما ما استطعت من جسدك.</p><p class="src">كان النبي ﷺ إذا اشتكى يقرأ على نفسه بالمعوّذات وينفث. متفق عليه.</p></div>
      <div class="rstep"><span class="n">الخطوة الثانية</span><h3>ضع يدك على موضع الألم</h3><p class="dua">«ضَعْ يَدَكَ عَلَى الَّذِي تَأَلَّمَ مِنْ جَسَدِكَ، وَقُلْ: بِاسْمِ اللهِ ثَلَاثًا، وَقُلْ سَبْعَ مَرَّاتٍ: أَعُوذُ بِاللهِ وَقُدْرَتِهِ مِنْ شَرِّ مَا أَجِدُ وَأُحَاذِرُ»</p><p class="src">رواه مسلم من حديث عثمان بن أبي العاص رضي الله عنه.</p></div>
      <div class="rstep"><span class="n">الخطوة الثالثة</span><h3>ادعُ بدعاء الشفاء</h3><p class="dua">«اللَّهُمَّ رَبَّ النَّاسِ، أَذْهِبِ الْبَأْسَ، اشْفِ أَنْتَ الشَّافِي، لَا شِفَاءَ إِلَّا شِفَاؤُكَ، شِفَاءً لَا يُغَادِرُ سَقَمًا»</p><p class="src">متفق عليه.</p></div>
      <div class="rstep"><span class="n">للمرافق والزائر</span><h3>ما يقوله عند المريض</h3><p class="dua">«أَسْأَلُ اللهَ الْعَظِيمَ، رَبَّ الْعَرْشِ الْعَظِيمِ، أَنْ يَشْفِيَكَ» سبع مرات</p><p class="src">رواه أبو داود والترمذي.</p></div>
      <div class="rstep bg-spirit-soft border-transparent"><h3>تحتاج من يرقيك أو يجيب عن سؤالك؟</h3><p class="muted">احجز جلسة دعم روحي، وسيرافقك المرشد في الرقية والدعاء.</p><a class="btn btn-spirit justify-self-start" href="#spiritual-support">احجز جلسة دعم روحي</a></div>
    </div>
  </div>
</div>

<!-- ================= ZAD ================= -->
<div data-view="zad" hidden>
  <div class="wrap pb-15">
    <nav class="crumbs"><a href="#home">الرئيسية</a><span><a href="#spiritual">الدعم الروحي</a></span><span>زاد المريض</span></nav>
    <div class="vhead">
      <h2>زاد المريض</h2>
      <p class="lead">مجموعة متنوعة من البرامج تلامس احتياج المريض وتزيد إيمانه. اختر البرنامج، واشترك فيه عبر واتساب.</p>
    </div>
    <div class="zbig" role="tablist" aria-label="أقسام زاد المريض">
      <button type="button" class="zb on" data-z="omr" role="tab"><span class="zi bg-accent">${I.clock}</span><b>استثمار العمر</b><span>ختمات وحلقات وصدقة جارية</span></button>
      <button type="button" class="zb" data-z="baq" role="tab"><span class="zi bg-spirit">${I.leaf}</span><b>الباقيات الصالحات</b><span>برنامج يومي لمدة شهر</span></button>
    </div>

    <div data-zp="omr">
      <section class="zsec">
        <h3>١. ختمة القرآن</h3>
        <p class="muted">جدول متابعة لختم القرآن في مدة تناسب قدرتك، ويصلك وِرد كل يوم على واتساب حتى تتم الختمة بإذن الله.</p>
        <fieldset class="fs"><legend>نوع الختمة</legend>
          <div class="stypes" id="kh-type">
            <label class="stype" for="kh-t1"><input type="radio" name="kh-t" id="kh-t1" value="ختمة تلاوة" checked><b>ختمة تلاوة</b><span class="d">يصلك الحزب اليومي للقراءة أو الاستماع.</span></label>
            <label class="stype" for="kh-t2"><input type="radio" name="kh-t" id="kh-t2" value="ختمة مع تفسير"><b>ختمة مع تفسير</b><span class="d">يصلك الحزب مع تفسيره الميسّر.</span></label>
            <label class="stype" for="kh-t3"><input type="radio" name="kh-t" id="kh-t3" value="ختمة مع غريب القرآن"><b>ختمة مع غريب القرآن</b><span class="d">يصلك الحزب مع بيان معاني ألفاظه الغريبة.</span></label>
          </div>
        </fieldset>
        <fieldset class="fs"><legend>مدة الختمة</legend>
          <div class="seg">
            <label for="kh-d1"><input type="radio" name="kh-d" id="kh-d1" value="شهر">خلال شهر</label>
            <label for="kh-d2"><input type="radio" name="kh-d" id="kh-d2" value="شهرين" checked>خلال شهرين</label>
            <label for="kh-d3"><input type="radio" name="kh-d" id="kh-d3" value="3 أشهر">خلال ٣ أشهر</label>
          </div>
        </fieldset>
        <div class="khres"><div><b id="kh-sum"></b><p class="small muted" id="kh-det"></p></div><a class="btn btn-wa" id="kh-go" target="_blank" rel="noopener"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>اشترك في الختمة</a></div>
      </section>

      <section class="zsec">
        <h3>٢. حلقات القرآن</h3>
        <div class="cards">
          <div class="sess"><h4>حلقة تصحيح التلاوة</h4><p class="muted small">تقرأ على معلم أو معلمة عن بُعد، فيصحح لك التلاوة بهدوء، وبقدر ما يسمح به جهدك.</p><a class="btn btn-wa btn-sm justify-self-start" data-wa="أرغب في الالتحاق بحلقة تصحيح التلاوة" target="_blank" rel="noopener"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>التحق بالحلقة</a></div>
          <div class="sess"><h4>حلقة الحفظ</h4><p class="muted small">مقدار يسير تحفظه وتسمّعه، يناسب قدرتك وحالتك الصحية.</p><a class="btn btn-wa btn-sm justify-self-start" data-wa="أرغب في الالتحاق بحلقة الحفظ" target="_blank" rel="noopener"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>التحق بالحلقة</a></div>
        </div>
      </section>

      <section class="zsec">
        <h3>٣. صدقتي الجارية</h3>
        <p class="muted">ثلاثة أبواب للصدقة، اختر ما يناسبك منها.</p>
        <div class="cards">
          <div class="sess">
            <h4>أفكار للصدقة اليومية</h4>
            <p class="muted small">يصلك كل يوم عمل يسير تتصدق به ولو كنت على فراشك، ومن ذلك:</p>
            <ul class="zlist">
              <li><b>مساعدة الآخرين:</b> «كُلُّ مَعْرُوفٍ صَدَقَةٌ» <span class="src">رواه البخاري</span></li>
              <li><b>الابتسامة:</b> «تَبَسُّمُكَ فِي وَجْهِ أَخِيكَ لَكَ صَدَقَةٌ» <span class="src">رواه الترمذي</span></li>
              <li><b>سنة الضحى:</b> «وَيُجْزِئُ مِنْ ذَلِكَ رَكْعَتَانِ يَرْكَعُهُمَا مِنَ الضُّحَى» <span class="src">رواه مسلم</span></li>
            </ul>
            <div class="flex flex-wrap gap-2"><a class="btn btn-wa btn-sm" data-wa="أرغب في الاشتراك في أفكار الصدقة اليومية" target="_blank" rel="noopener"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>اشترك في الأفكار اليومية</a></div>
          </div>
          <div class="sess">
            <h4>صدقة عنك أو عن والديك</h4>
            <p class="muted small">صدقة تقوم بها لنفسك، أو تجعل أجرها لوالديك. نعينك على اختيار الصدقة المناسبة وإيصالها إلى أهلها.</p>
            <p class="small">«إِذَا مَاتَ الْإِنْسَانُ انْقَطَعَ عَنْهُ عَمَلُهُ إِلَّا مِنْ ثَلَاثَةٍ: إِلَّا مِنْ صَدَقَةٍ جَارِيَةٍ، أَوْ عِلْمٍ يُنْتَفَعُ بِهِ، أَوْ وَلَدٍ صَالِحٍ يَدْعُو لَهُ» <span class="src">رواه مسلم</span></p>
            <div class="flex flex-wrap gap-2"><a class="btn btn-wa btn-sm" data-wa="أرغب في صدقة عن نفسي" target="_blank" rel="noopener"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>صدقة عن نفسي</a><a class="btn btn-ghost btn-sm" data-wa="أرغب في صدقة عن والديّ" target="_blank" rel="noopener">صدقة عن والديّ</a></div>
          </div>
          <div class="sess">
            <h4>أمنية وأثر</h4>
            <p class="muted small">نحقق رغبتك في صدقة يبقى أثرها، ويتم العمل باسمك أو باسم من تحب، ومن ذلك:</p>
            <div class="chips"><span class="chip">وقف كرسي متحرك</span><span class="chip">توزيع ماء</span><span class="chip">كفالة</span></div>
            <a class="btn btn-wa btn-sm justify-self-start" data-wa="أرغب في التسجيل في أمنية وأثر (وقف كرسي / توزيع ماء / كفالة)" target="_blank" rel="noopener"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>سجّل رغبتك</a>
          </div>
        </div>
      </section>
    </div>

    <div data-zp="baq" hidden>
      <section class="zsec">
        <p class="dua text-[1.25rem]">﴿وَالْبَاقِيَاتُ الصَّالِحَاتُ خَيْرٌ عِندَ رَبِّكَ ثَوَابًا وَخَيْرٌ أَمَلًا﴾<span class="src block font-body">سورة الكهف، الآية ٤٦</span></p>
        <h3>برنامج الباقيات الصالحات</h3>
        <p class="muted">برنامج لمدة شهر، يصلك فيه كل يوم على واتساب برنامج متكامل لليوم، يسير على المريض ويملأ يومه بالخير.</p>
        <div class="card grid gap-2.5 bg-spirit-soft border-transparent">
          <b class="font-display">مثال لبرنامج يوم واحد</b>
          <ol class="side-steps text-ink">
            <li><b>آية اليوم:</b> آية قصيرة مع تأمل في معناها.</li>
            <li><b>ورد الذكر:</b> سبحان الله، والحمد لله، ولا إله إلا الله، والله أكبر.</li>
            <li><b>دعاء اليوم:</b> دعاء مأثور يردده المريض.</li>
            <li><b>عمل صالح يسير:</b> صدقة أو صلة أو كلمة طيبة.</li>
            <li><b>وقفة تأمل:</b> سؤال قصير يتأمله في نعم الله.</li>
          </ol>
          <div class="chips"><span class="chip">٣٠ يوماً</span><span class="chip">رسالة يومية على واتساب</span><span class="chip">للمريض والمرافق</span></div>
        </div>
        <a class="btn btn-wa mt-3.5" data-wa="أرغب في الاشتراك في برنامج الباقيات الصالحات" target="_blank" rel="noopener"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>اشترك في البرنامج</a>
      </section>
    </div>
  </div>
</div>

<!-- ================= FIQH ================= -->
<div data-view="fiqh" hidden>
  <div class="wrap pb-15">
    <nav class="crumbs"><a href="#home">الرئيسية</a><span><a href="#spiritual">الدعم الروحي</a></span><span>الاستشارة الفقهية</span></nav>
    <div class="vhead">
      <h2>الاستشارة الفقهية</h2>
      <p class="lead">المرض لا يُسقط عن المسلم صلته بربه، لكنه يفتح له أبواب الرخصة والتيسير. يجيبك مرشد فقهي عن أحكام عبادتك في مرضك، بما يناسب حالتك الصحية.</p>
      <p class="verse font-naskh text-[1.3rem]">﴿فَاتَّقُوا اللَّهَ مَا اسْتَطَعْتُمْ﴾<span class="src block font-body">سورة التغابن، الآية ١٦</span></p>
    </div>
    <div class="two">
      <div class="card grid gap-3 content-start">
        <h3>مما نجيب عنه</h3>
        <ul class="side-steps text-ink">
          <li>الطهارة والتيمم للمريض، ومع القسطرة والجروح والجبائر.</li>
          <li>الصلاة قاعداً أو على جنب أو بالإيماء، والجمع بين الصلاتين.</li>
          <li>الصيام والفطر والفدية والقضاء.</li>
          <li>الحج والعمرة عن المريض أو بالإنابة.</li>
          <li>أحكام التداوي والأدوية والأجهزة الطبية.</li>
          <li>أحكام المرافق في عبادته ورعايته للمريض.</li>
        </ul>
      </div>
      <div class="card grid gap-3.5 content-start bg-spirit-soft border-transparent">
        <h3>كيف تطلب الاستشارة؟</h3>
        <div class="flex flex-wrap gap-2"><a class="btn btn-wa" id="bot-ask" target="_blank" rel="noopener"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>أرسل سؤالك للبوت</a><a class="btn btn-ghost" data-wa="أرغب في طلب جلسة استشارة فقهية" target="_blank" rel="noopener">اطلب جلسة عبر واتساب</a></div>
        <ol class="side-steps text-ink">
          <li>ترسل سؤالك إلى البوت الفقهي عبر واتساب.</li>
          <li>يجيبك البوت فوراً إن وُجد الجواب في المرجع الفقهي المعتمد.</li>
          <li>إن لم يوجد الجواب، يُحال سؤالك إلى المستشار الفقهي.</li>
          <li>يصلك رد المستشار على واتساب.</li>
        </ol>
      </div>
    </div>
  </div>
</div>

<!-- ================= WILLS ================= -->
<div data-view="wills" hidden>
  <div class="wrap pb-15">
    <nav class="crumbs"><a href="#home">الرئيسية</a><span><a href="#spiritual">الدعم الروحي</a></span><span>استشارة الوصايا</span></nav>
    <div class="vhead">
      <h2>استشارة الوصايا <span class="text-[.6em] font-medium text-spirit">(بالشراكة مع مركز واقف)</span></h2>
      <p class="lead">الوصية طمأنينة للقلب وحفظ للحقوق، ويستحب للمسلم أن يكتبها صحيحاً كان أو مريضاً. نعينك على كتابتها على الوجه الشرعي، بهدوء ودون استعجال.</p>
      <p class="dua text-[1.15rem]">«مَا حَقُّ امْرِئٍ مُسْلِمٍ لَهُ شَيْءٌ يُوصِي فِيهِ، يَبِيتُ لَيْلَتَيْنِ إِلَّا وَوَصِيَّتُهُ مَكْتُوبَةٌ عِنْدَهُ»<span class="src block font-body">متفق عليه</span></p>
    </div>
    <div class="two">
      <div class="card grid gap-3 content-start">
        <h3>مما نعينك فيه</h3>
        <ul class="side-steps text-ink">
          <li>صيغة الوصية وما يُكتب فيها.</li>
          <li>الوصية بالثلث فأقل في الصدقة والوقف لغير الوارث.</li>
          <li>توثيق الديون والحقوق التي لك وعليك.</li>
          <li>المسامحة ورد المظالم وطلب الحِل.</li>
          <li>الوصية بالأهل والأولاد في دينهم ورعايتهم.</li>
          <li>الإرشاد إلى توثيق الوصية لدى الجهات المختصة.</li>
        </ul>
        <p class="info">الاستشارة إرشادية، وتوثيق الوصية رسمياً يكون لدى الجهات المختصة.</p>
      </div>
      <div class="card grid gap-3.5 content-start bg-spirit-soft border-transparent">
        <h3>كيف تطلب الاستشارة؟</h3>
        <p class="muted small">اطلب جلسة، ويمكن أن يحضرها أحد أفراد أسرتك إن رغبت، أو أرسل سؤالك مكتوباً، ويصلك الرد عبر واتساب.</p>
        <div class="flex flex-wrap gap-2"><a class="btn btn-wa" data-wa="أرغب في طلب جلسة استشارة الوصايا" target="_blank" rel="noopener"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>اطلب جلسة عبر واتساب</a><a class="btn btn-ghost" data-wa="لدي سؤال في الوصايا:" target="_blank" rel="noopener">أرسل سؤالك</a></div>
      </div>
    </div>
  </div>
</div>

<!-- ================= LOSS ================= -->
<div data-view="loss" hidden>
  <div class="wrap pb-15">
    <nav class="crumbs"><a href="#home">الرئيسية</a><span><a href="#spiritual">الدعم الروحي</a></span><span>الفقد والمواساة</span></nav>
    <div class="vhead">
      <h2>الفقد والمواساة</h2>
      <p class="lead">نرافق الأسرة بعد رحيل من تحب، بالكلمة الصادقة والتعزية المشروعة، وبمساحة آمنة للحزن.</p>
      <p class="verse font-naskh text-[1.3rem]">﴿الَّذِينَ إِذَا أَصَابَتْهُم مُّصِيبَةٌ قَالُوا إِنَّا لِلَّهِ وَإِنَّا إِلَيْهِ رَاجِعُونَ﴾<span class="src block font-body">سورة البقرة، الآية ١٥٦</span></p>
    </div>
    <div class="cards">
      <div class="sess">
        <span class="ico w-11 h-11 rounded-xl grid place-items-center bg-spirit-soft text-spirit">${I.drop}</span>
        <h3>جلسة مواساة</h3>
        <p class="muted">جلسة فردية أو عائلية مع مرشد مختص بالفقد، مرئية أو صوتية.</p>
        <a class="btn btn-wa justify-self-start" data-wa="أرغب في طلب جلسة مواساة" target="_blank" rel="noopener"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>اطلب جلسة عبر واتساب</a>
      </div>
      <div class="sess">
        <span class="ico w-11 h-11 rounded-xl grid place-items-center bg-accent-soft text-accent">${I.send}</span>
        <h3>برنامج الفقد والمواساة</h3>
        <p class="muted">برنامج مستمر: رسائل تعزية، ولقاءات دورية، ومجتمع يفهم ما تمرّ به.</p>
        <a class="btn btn-wa justify-self-start" data-wa="أرغب في الانضمام إلى برنامج الفقد والمواساة" target="_blank" rel="noopener"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>اطلب الانضمام عبر واتساب</a>
      </div>
    </div>
  </div>
</div>


</main>

<footer class="relative border-t border-line bg-surface text-ink">
  <div class="h-1 bg-[linear-gradient(90deg,var(--spirit),var(--accent),var(--grape))]" aria-hidden="true"></div>
  <div class="wrap pt-14 pb-6">
    <div class="grid grid-cols-2 gap-x-6 gap-y-10 lg:grid-cols-[1.5fr_1fr_1fr_1.3fr] lg:gap-12">

      <!-- brand -->
      <div class="col-span-2 grid content-start gap-4 lg:col-span-1">
        <a class="flex items-center gap-3 no-underline" href="#home">
          <svg class="flex-none" width="48" height="48" viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="20" r="20" fill="var(--spirit)"/><path d="M11 32V19a9 9 0 0 1 18 0v13z" fill="#fff"/><path d="M15 32V20a5 5 0 0 1 10 0v12z" fill="var(--spirit)"/><circle cx="20" cy="23" r="2.4" fill="var(--sun)"/></svg>
          <span class="font-display text-[1.05rem] leading-snug font-bold">خدمة الدعم والمساندة<span class="block text-[.8rem] font-normal text-muted">لمرضى الرعاية التلطيفية</span></span>
        </a>
        <p class="max-w-[38ch] text-[.92rem] leading-[1.9] text-muted">خدمة متخصصة في الدعم الديني والروحي لمرضى الرعاية التلطيفية وأسرهم، عن بُعد.</p>
        <p class="flex items-start gap-2.5 rounded-xl border border-line bg-bg px-3.5 py-3 text-[.84rem] leading-[1.8]">
          <svg class="mt-1 flex-none text-spirit" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.5-7 10-4-1.5-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/></svg>
          <span>تابعة لجمعية الدعم الديني والروحي لمرضى الطب التلطيفي<span class="mt-0.5 block text-muted">ترخيص رقم <span class="num font-semibold text-ink">1000630400</span></span></span>
        </p>
        <div class="flex gap-2.5" aria-label="حسابات الجمعية">
          <a class="grid size-10 place-items-center rounded-full border border-line bg-bg text-muted transition hover:-translate-y-0.5 hover:border-wa hover:bg-wa hover:text-white" data-wa="أرغب في طلب خدمة" target="_blank" rel="noopener" title="واتساب" aria-label="واتساب"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg></a>
          <a class="soc-x grid size-10 place-items-center rounded-full border border-line bg-bg text-muted transition hover:-translate-y-0.5 hover:border-ink hover:bg-ink hover:text-bg" target="_blank" rel="noopener" title="إكس (تويتر)" aria-label="إكس (تويتر)"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M4 4l16 16M20 4L4 20"/></svg></a>
          <a class="soc-tt grid size-10 place-items-center rounded-full border border-line bg-bg text-muted transition hover:-translate-y-0.5 hover:border-ink hover:bg-ink hover:text-bg" target="_blank" rel="noopener" title="تيك توك" aria-label="تيك توك"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5"/><path d="M14 3c.5 2.5 2.5 4.5 5 4.8"/></svg></a>
        </div>
      </div>

      <!-- services -->
      <nav class="[--c:var(--mint)]" aria-label="خدماتنا">
        <h4 class="foot-h">خدماتنا</h4>
        <ul class="foot-links">
          <li><a href="#spiritual-support">جلسات الدعم الروحي</a></li>
          <li><a href="#tadabbur">جلسات التدبر</a></li>
          <li><a href="#fiqh">الاستشارة الفقهية</a></li>
          <li><a href="#wills">استشارة الوصايا</a></li>
          <li><a href="#loss">الفقد والمواساة</a></li>
        </ul>
      </nav>

      <!-- links -->
      <nav class="[--c:var(--sun)]" aria-label="روابط مهمة">
        <h4 class="foot-h">روابط مهمة</h4>
        <ul class="foot-links">
          <li><a href="#blog">المدونة</a></li>
          <li><a href="#faq">الأسئلة الشائعة</a></li>
          <li><a href="#contact">راسلنا</a></li>
          <li><a href="#ruqya">كيف ترقي نفسك</a></li>
          <li><a href="#zad">زاد المريض</a></li>
          <li><a href="{{ route('login') }}">دخول المستفيد</a></li>
          <li><a href="{{ route('staff.login') }}">دخول فريق العمل</a></li>
        </ul>
      </nav>

      <!-- request -->
      <div class="col-span-2 [--c:var(--grape)] lg:col-span-1">
        <h4 class="foot-h">اطلب الخدمة</h4>
        <div class="grid gap-3 rounded-card border border-line bg-bg p-5">
          <p class="text-[.9rem] leading-[1.8] text-muted">كل الطلبات والحجوزات والمتابعة تتم عبر واتساب، ونردّ خلال يوم عمل واحد.</p>
          <a class="btn btn-wa w-full" data-wa="أرغب في طلب خدمة من خدمة الدعم والمساندة لمرضى الرعاية التلطيفية" target="_blank" rel="noopener"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>راسلنا على واتساب</a>
          <p class="text-center text-[.8rem] text-muted">رقم واتساب الخدمة: <span class="num wa-num"></span></p>
        </div>
      </div>
    </div>

    <div class="mt-12 flex flex-col gap-2 border-t border-line pt-6 text-center text-[.8rem] leading-[1.8] text-muted lg:flex-row lg:items-center lg:justify-between lg:text-start">
      <span>© ٢٠٢٦ خدمة الدعم والمساندة لمرضى الرعاية التلطيفية. جميع الحقوق محفوظة. · <a class="link" href="{{ route('privacy') }}">سياسة الخصوصية</a></span>
      <span class="lg:max-w-[60ch] lg:text-end">المحتوى التوعوي لا يغني عن سؤال أهل العلم والطبيب المختص.</span>
    </div>
  </div>
</footer>

<nav class="mbar" aria-label="تنقل سريع">
  <a href="#home" data-nav="home"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 11l9-7 9 7v9H3z"/></svg>الرئيسية</a>
  <a href="#services" data-nav="services"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/></svg>خدماتنا</a>
  <a href="#spiritual" data-nav="spiritual" class="sp"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 21V11a7 7 0 0 1 14 0v10z"/></svg>الدعم الروحي</a>
  <a href="#blog" data-nav="blog"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16v16H4zM8 9h8M8 13h8M8 17h5"/></svg>المدونة</a>
  <a class="wa" data-wa="أرغب في طلب خدمة من خدمة الدعم والمساندة لمرضى الرعاية التلطيفية" target="_blank" rel="noopener"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6z"/></svg>واتساب</a>
</nav>

<div class="overlay" id="doc-modal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="d-title">
    <header><h3 id="d-title"></h3><button class="x" type="button" id="d-close" aria-label="إغلاق">×</button></header>
    <div class="doc-body" id="d-body"></div>
  </div>
</div>

<div class="overlay" id="modal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="m-title">
    <header><h3 id="m-title"></h3><button class="x" type="button" id="m-close" aria-label="إغلاق">×</button></header>
    <p class="info" id="m-demo" hidden><span class="demo-tag">تشغيل تجريبي</span> هذا الحجز للتجربة فقط.</p>
    <div class="stepper mb-0" id="m-steps"><span>١ الموعد</span><span>٢ بياناتك</span><span>٣ التحقق</span></div>
    <p class="urgent mt-0" id="m-alert" role="alert" hidden></p>
    <p class="info text-ink" id="m-picked" hidden></p>

    <form class="grid gap-3.5" id="m-slot-form" novalidate>
      <label for="m-service">الخدمة<select id="m-service"></select></label>
      <div class="row">
        <label for="m-day">اليوم<select id="m-day"></select></label>
        <label for="m-time">الوقت<select id="m-time"></select></label>
      </div>
      <p class="empty" id="m-none" hidden>لا توجد مواعيد متاحة لهذه الخدمة حاليًا.</p>
      <p class="small muted">طريقة الجلسة: عن بُعد. الأوقات بتوقيت الرياض.</p>
      <button class="btn btn-primary" type="submit" id="m-next" disabled>التالي</button>
    </form>

    <form class="grid gap-3.5" id="m-form" novalidate hidden>
      <label for="m-name">الاسم<input id="m-name" maxlength="150" autocomplete="name"><span class="err" id="me-name" role="alert"></span></label>
      <div class="row">
        <label for="m-phone">رقم الجوال (واتساب)<input id="m-phone" type="tel" inputmode="tel" dir="ltr" autocomplete="tel" placeholder="05XXXXXXXX"><span class="err" id="me-phone" role="alert"></span></label>
        <label for="m-email">البريد الإلكتروني<input id="m-email" type="email" dir="ltr" maxlength="191" autocomplete="email"><span class="err" id="me-email" role="alert"></span></label>
      </div>
      <div class="row">
        <label for="m-city">المدينة<input id="m-city" maxlength="150"><span class="err" id="me-city" role="alert"></span></label>
        <label for="m-hospital">المستشفى التابع له<input id="m-hospital" maxlength="150"><span class="err" id="me-hospital" role="alert"></span></label>
      </div>
      <div class="row">
        <label for="m-age">العمر<input id="m-age" inputmode="numeric" maxlength="3"><span class="err" id="me-age" role="alert"></span></label>
        <label for="m-gender">الجنس<select id="m-gender"><option value="">اختر</option><option value="male">ذكر</option><option value="female">أنثى</option></select><span class="err" id="me-gender" role="alert"></span></label>
      </div>
      <button class="btn btn-primary" type="submit" id="m-submit">احجز الموعد وأرسل رمز التحقق</button>
      <button class="btn btn-ghost btn-sm justify-self-start" type="button" id="m-back">تغيير الموعد</button>
    </form>

    <form class="grid gap-3.5" id="m-code-form" novalidate hidden>
      <p class="small muted" id="m-code-info"></p>
      <label for="m-code">رمز التحقق<input class="num text-center" id="m-code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr"><span class="err" id="me-code" role="alert"></span></label>
      <p class="small muted">الموعد محجوز لك مؤقتًا، ويتبقى <b class="num text-ink" id="m-left"></b></p>
      <button class="btn btn-primary" type="submit" id="m-confirm">أكّد الحجز</button>
      <div class="flex flex-wrap gap-2">
        <button class="btn btn-ghost btn-sm" type="button" id="m-resend" disabled>إعادة إرسال الرمز</button>
        <button class="btn btn-ghost btn-sm" type="button" id="m-change">تغيير الموعد أو البيانات</button>
      </div>
    </form>

    <div class="ok-msg" id="m-ok" tabindex="-1" hidden>
      <b>تم تأكيد حجزك</b><br>
      الرقم المرجعي: <b class="num" id="m-ok-ref"></b><br>
      <span id="m-ok-service"></span><br>
      <span id="m-ok-when"></span><br>
      <span class="small muted">حجزك مؤكد وبانتظار إسناد مقدم الخدمة. احتفظ بالرقم المرجعي.</span>
    </div>
  </div>
</div>
</div>
</body>
</html>
