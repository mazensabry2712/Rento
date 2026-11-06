<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#123b35">
    <meta name="description" content="SMS Ark تساعدك تكتشف خيارات السكن، تقارن تفاصيل العقارات، وتحفظ اختياراتك وتتابع طلبات الحجز في تجربة واحدة منظمة.">
    <meta property="og:title" content="SMS Ark | سكنك المناسب يبدأ من هنا">
    <meta property="og:description" content="اكتشف تجربة أوضح للبحث عن السكن ومتابعة طلبات الحجز.">
    <title>SMS Ark | سكنك المناسب يبدأ من هنا</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/sms-ark-landing.css') }}">
    <script src="{{ asset('js/sms-ark-landing.js') }}" defer></script>
</head>
<body>
    <a class="skip-link" href="#main">انتقل إلى المحتوى</a>
    <header class="site-header">
        <div class="container header-inner">
            <a class="brand" href="#home" aria-label="SMS Ark - الرئيسية">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 48 48" fill="none"><path d="M7 21.5 24 8l17 13.5v18a2.5 2.5 0 0 1-2.5 2.5h-29A2.5 2.5 0 0 1 7 39.5v-18Z" stroke="currentColor" stroke-width="2.8" stroke-linejoin="round"/><path d="M18 42V27h12v15M13 21h22" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <span class="brand-copy"><strong>SMS <b>Ark</b></strong><small>مساحتك للسكن الأفضل</small></span>
            </a>
            <button class="menu-toggle" type="button" aria-label="فتح القائمة" aria-controls="navigation" aria-expanded="false" data-menu-toggle><i></i><i></i><i></i></button>
            <nav class="navigation" id="navigation" aria-label="القائمة الرئيسية" data-navigation>
                <a class="nav-link active" href="#home">الرئيسية</a>
                <a class="nav-link" href="#features">مميزات المنصة</a>
                <a class="nav-link" href="#steps">كيف تعمل؟</a>
                <a class="nav-link" href="#owners">لأصحاب العقارات</a>
                <a class="nav-link" href="#faq">الأسئلة الشائعة</a>
            </nav>
            <a class="header-cta" href="#steps">اكتشف المنصة <span aria-hidden="true">←</span></a>
        </div>
    </header>

    <main id="main">
        <section class="hero" id="home">
            <div class="hero-pattern" aria-hidden="true"></div>
            <div class="container hero-grid">
                <div class="hero-copy">
                    <span class="eyebrow"><i></i> بداية أسهل لرحلة سكن جديدة</span>
                    <h1>مشوار السكن<br>يبدأ من <em>اختيار صح.</em></h1>
                    <p class="hero-text">بتدور على سكن قريب من جامعتك أو مكان يناسب احتياجاتك؟ مع SMS Ark اكتشف العقارات، راجع التفاصيل، واحفظ اختياراتك وتابع طلبات الحجز في تجربة واحدة منظمة.</p>
                    <div class="hero-actions">
                        <a class="button button-primary" href="#features">اكتشف مميزات SMS Ark <span>←</span></a>
                        <a class="button button-link" href="#owners">أنا صاحب عقار <span>↙</span></a>
                    </div>
                    <div class="hero-assurances">
                        <span><i class="check">✓</i> تفاصيل واضحة للعقارات</span>
                        <span><i class="check">✓</i> إعلانات تراجع قبل النشر</span>
                    </div>
                </div>
                <div class="hero-visual">
                    <div class="hero-photo">
                        <img src="https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=1250&q=88" alt="مساحة معيشة عصرية ومضيئة" fetchpriority="high">
                        <div class="photo-gradient"></div>
                        <div class="photo-caption"><small>مساحتك الجديدة</small><strong>اختيار يليق ببدايتك</strong><span>ابحث بهدوء، وراجع التفاصيل، وخد قرارك.</span></div>
                    </div>
                    <div class="float-card float-card-top">
                        <span class="float-icon green-icon"><svg viewBox="0 0 24 24" fill="none"><circle cx="10.8" cy="10.8" r="6.8" stroke="currentColor" stroke-width="1.8"/><path d="m16 16 4.5 4.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span>
                        <span><b>اختيارات أوضح</b><small>تفاصيل تساعدك تقرر</small></span>
                    </div>
                    <div class="float-card float-card-bottom">
                        <span class="float-icon sand-icon"><svg viewBox="0 0 24 24" fill="none"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1V10Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg></span>
                        <span><b>للطالب والمالك</b><small>تجربة تناسب الطرفين</small></span>
                    </div>
                    <span class="hero-ring" aria-hidden="true"></span>
                </div>
            </div>
            <div class="container hero-bottom"><span>مساحة واحدة لرحلة سكن أكثر تنظيمًا</span><i></i><a href="#features">اكتشف المزيد <b>↓</b></a></div>
        </section>

        <section class="intro-band" aria-label="رحلة البحث عن السكن">
            <div class="container intro-grid">
                <div class="intro-title"><small>SMS ARK EXPERIENCE</small><strong>من أول بحثك<br>لحد متابعة طلبك.</strong></div>
                <div class="intro-item"><b>01</b><span><strong>اكتشف</strong><small>ابحث عن العقار المناسب.</small></span></div>
                <div class="intro-item"><b>02</b><span><strong>اختار</strong><small>راجع الصور والتفاصيل.</small></span></div>
                <div class="intro-item"><b>03</b><span><strong>تابع</strong><small>أرسل طلبك وتابع حالته.</small></span></div>
            </div>
        </section>

        <section class="section features" id="features">
            <div class="container">
                <div class="section-heading centered">
                    <small class="section-kicker">WHY SMS ARK</small>
                    <h2>كل اللي يهمك في<br><em>تجربة سكن واحدة.</em></h2>
                    <p>بدل ما تفاصيل البحث تبقى متفرقة، خليك متابع رحلتك من مكان واحد.</p>
                </div>
                <div class="feature-grid">
                    <article class="feature-card feature-card-highlight">
                        <div class="card-top"><span class="feature-icon icon-green"><svg viewBox="0 0 24 24" fill="none"><circle cx="10.8" cy="10.8" r="6.8" stroke="currentColor" stroke-width="1.8"/><path d="m16 16 4.5 4.5M8 10.8h5.6M10.8 8v5.6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span><small>01</small></div>
                        <h3>ابحث بالطريقة اللي تناسبك</h3>
                        <p>فلتر النتائج حسب نوع العقار والسعر وعدد الغرف والسعة والمنطقة، ووصل لاختيارات أقرب لاحتياجك.</p>
                        <div class="filter-art" aria-hidden="true"><span>نوع السكن</span><span>السعر المناسب</span><span>عدد الغرف</span></div>
                    </article>
                    <article class="feature-card">
                        <div class="card-top"><span class="feature-icon icon-sand"><svg viewBox="0 0 24 24" fill="none"><rect x="4" y="3" width="16" height="18" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="M8 8h8M8 12h5M8 16h8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span><small>02</small></div>
                        <h3>تفاصيل تساعدك تختار</h3>
                        <p>شوف الصور والسعر والغرف والمرافق ومعلومات العقار قبل ما تبعت طلبك.</p>
                        <div class="feature-photo"><img src="https://images.unsplash.com/photo-1600210492486-724fe5c67fb0?auto=format&fit=crop&w=640&q=82" alt="مساحة داخلية مريحة" loading="lazy"><span>تفاصيل أوضح قبل القرار</span></div>
                    </article>
                    <article class="feature-card">
                        <div class="card-top"><span class="feature-icon icon-rose"><svg viewBox="0 0 24 24" fill="none"><path d="M20.8 8.8c0 4.2-8.8 10-8.8 10S3.2 13 3.2 8.8A4.6 4.6 0 0 1 12 6.3a4.6 4.6 0 0 1 8.8 2.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg></span><small>03</small></div>
                        <h3>احتفظ باختياراتك المفضلة</h3>
                        <p>اجمع العقارات اللي لفتت انتباهك في قائمة واحدة وارجع لها وقت ما تحب.</p>
                        <div class="favorite-art" aria-hidden="true"><span class="house-shape"></span><b>♥</b><i></i></div>
                    </article>
                    <article class="feature-card">
                        <div class="card-top"><span class="feature-icon icon-blue"><svg viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="M7 3v4m10-4v4M3 10h18m-13 4h4m-4 3h7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span><small>04</small></div>
                        <h3>طلبات حجز منظمة</h3>
                        <p>قدم طلبك للعقار المتاح، وتابع حالته من حسابك بدل الاعتماد على رسائل متفرقة.</p>
                        <div class="booking-art" aria-hidden="true"><span>✓</span><div><b>طلب الحجز</b><small>تم إرسال الطلب</small></div><strong>متابعة</strong></div>
                    </article>
                    <article class="feature-card feature-card-wide">
                        <div class="wide-copy">
                            <div class="card-top"><span class="feature-icon icon-violet"><svg viewBox="0 0 24 24" fill="none"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span><small>05</small></div>
                            <h3>خليك على اطلاع</h3>
                            <p>استقبل إشعارات داخل التطبيق عن تحديثات طلبات الحجز وقرارات مراجعة العقارات.</p>
                        </div>
                        <div class="notification-art" aria-hidden="true"><span class="bell">♧</span><i></i><div class="notice-line"><b></b><small></small></div><div class="notice-line second"><b></b><small></small></div></div>
                    </article>
                </div>
            </div>
        </section>

        <section class="section journey" id="steps">
            <div class="container journey-grid">
                <div class="journey-photo"><img src="https://images.unsplash.com/photo-1600566753086-00f18fb6b3ea?auto=format&fit=crop&w=1100&q=86" alt="شقة عصرية بإضاءة طبيعية" loading="lazy"><div class="journey-caption"><small>SMS ARK</small><strong>خطوات بسيطة،<br>واختيار أهدى.</strong></div></div>
                <div class="journey-copy">
                    <small class="section-kicker">YOUR JOURNEY</small>
                    <h2>من أول خطوة،<br><em>الصورة بتبقى أوضح.</em></h2>
                    <p class="journey-lead">سواء بتدور على مكان تسكن فيه أو بتعرض عقارك، لكل طرف رحلة واضحة.</p>
                    <div class="tabs" role="group" aria-label="اختيار طريقة الاستخدام">
                        <button type="button" class="tab is-active" data-tab="seeker" aria-pressed="true">بدور على سكن</button>
                        <button type="button" class="tab" data-tab="owner" aria-pressed="false">عندي عقار</button>
                    </div>
                    <div class="steps-panel is-active" data-panel="seeker">
                        <div class="step"><b>01</b><span><strong>اختار احتياجك</strong><small>حدد نوع السكن والميزانية والتفاصيل اللي تهمك.</small></span></div>
                        <div class="step"><b>02</b><span><strong>استكشف العقارات</strong><small>راجع الإعلانات المعتمدة والصور والمرافق ومعلومات كل عقار.</small></span></div>
                        <div class="step"><b>03</b><span><strong>ابعت طلب الحجز</strong><small>قدم طلبك وتابع حالته لحد ما المالك يرد عليك.</small></span></div>
                    </div>
                    <div class="steps-panel" data-panel="owner" hidden>
                        <div class="step"><b>01</b><span><strong>أنشئ حسابك</strong><small>سجل كمالك وانتظر اعتماد الحساب.</small></span></div>
                        <div class="step"><b>02</b><span><strong>أضف بيانات العقار</strong><small>اكتب التفاصيل وارفع الصور وحدد المرافق المتاحة.</small></span></div>
                        <div class="step"><b>03</b><span><strong>تابع طلبات المهتمين</strong><small>بعد مراجعة الإعلان ونشره، تابع طلبات الحجز واتخذ قرارك.</small></span></div>
                    </div>
                </div>
            </div>
        </section>

        <section class="section audiences" id="owners">
            <div class="container">
                <div class="section-heading"><small class="section-kicker">MADE FOR BOTH SIDES</small><h2>مكانك في SMS Ark<br><em>حسب احتياجك.</em></h2></div>
                <div class="audience-grid">
                    <article class="audience-card audience-seeker">
                        <div class="audience-top"><span>للطلبة والمستأجرين</span><b>01</b></div>
                        <div class="audience-copy"><h3>دور على سكن<br>يشبه احتياجك.</h3><p>اكتشف العقارات، استخدم الفلاتر، احفظ اختياراتك، وقدم طلب الحجز وتابع تحديثاته.</p><a href="#steps">اعرف خطوات البحث <b>←</b></a></div>
                        <div class="window-art" aria-hidden="true"><span></span><i></i><b></b></div>
                    </article>
                    <article class="audience-card audience-owner">
                        <div class="audience-top"><span>لأصحاب العقارات</span><b>02</b></div>
                        <div class="audience-copy"><h3>اعرض عقارك<br>بشكل منظم.</h3><p>أضف بيانات العقار وصوره ومرافقه، أرسله للمراجعة، وتابع طلبات الحجز من حسابك.</p><a href="#steps">اعرف خطوات عرض عقارك <b>←</b></a></div>
                        <img class="owner-photo" src="https://images.unsplash.com/photo-1600607687920-4e2a09cf159d?auto=format&fit=crop&w=850&q=82" alt="تصميم داخلي لشقة عصرية" loading="lazy">
                    </article>
                </div>
            </div>
        </section>

        <section class="trust">
            <div class="container trust-grid">
                <div class="trust-copy"><small class="section-kicker light-kicker">A CLEARER EXPERIENCE</small><h2>الراحة مش في المكان بس.<br><em>في وضوح الرحلة كمان.</em></h2><p>اختيار السكن قرار مهم. عشان كده بنهتم إن خطوات البحث والتقديم والمتابعة تكون مفهومة ومنظمة.</p></div>
                <div class="trust-list">
                    <div><span>✓</span><p><b>مراجعة قبل الظهور</b><small>الإعلان لا يظهر للعامة قبل مراجعة الإدارة واعتماده.</small></p></div>
                    <div><span>⌕</span><p><b>تفاصيل في مكان واحد</b><small>السعر والصور والمرافق وبيانات العقار في تجربة منظمة.</small></p></div>
                    <div><span>◈</span><p><b>خصوصية وصلاحيات واضحة</b><small>كل حساب يتعامل مع بياناته وطلباته وفق دوره وصلاحياته.</small></p></div>
                </div>
                <span class="trust-watermark" aria-hidden="true">SMS ARK</span>
            </div>
        </section>

        <section class="section faq" id="faq">
            <div class="container faq-grid">
                <div class="faq-heading"><small class="section-kicker">NEED TO KNOW</small><h2>أسئلة بتدور<br><em>في بالك؟</em></h2><p>إجابات سريعة تساعدك تفهم طريقة استخدام المنصة.</p></div>
                <div class="faq-list">
                    <details open><summary>هل SMS Ark للطلبة فقط؟<i></i></summary><p>لا. المنصة تدعم الطالب والمستأجر العادي في البحث عن العقارات، كما تتيح لأصحاب العقارات عرض وحداتهم وإدارة طلبات الحجز.</p></details>
                    <details><summary>هل العقار بيظهر بمجرد ما المالك يضيفه؟<i></i></summary><p>لا. المالك يرسل الإعلان للمراجعة، ولا يظهر في نتائج البحث العامة إلا بعد اعتماد الإدارة له.</p></details>
                    <details><summary>هل طلب الحجز معناه إن الإيجار اتأكد؟<i></i></summary><p>طلب الحجز هو طلب يُرسل للمالك. المالك يقدر يقبله أو يرفضه، وتقدر تتابع حالة الطلب من حسابك.</p></details>
                    <details><summary>هل أقدر أتابع العقارات اللي عجبتني؟<i></i></summary><p>أيوه. تقدر تضيف العقارات للمفضلة وترجع لها لاحقًا من حسابك.</p></details>
                </div>
            </div>
        </section>

        <section class="final-cta">
            <div class="container"><div class="cta-box"><span class="cta-orb" aria-hidden="true"></span><div><small class="section-kicker light-kicker">YOUR NEXT STEP STARTS HERE</small><h2>خلي بداية سكنك<br>أبسط وأوضح.</h2><p>اختار المسار المناسب ليك، وخد أول خطوة في رحلتك مع SMS Ark.</p></div><div class="cta-actions"><a class="button button-light" href="#steps">أنا بدور على سكن <b>←</b></a><a class="button button-outline" href="#owners">أنا عندي عقار <b>←</b></a></div></div></div>
        </section>
    </main>

    <footer class="footer">
        <div class="container footer-main">
            <div class="footer-about"><a class="brand" href="#home"><span class="brand-mark"><svg viewBox="0 0 48 48" fill="none"><path d="M7 21.5 24 8l17 13.5v18a2.5 2.5 0 0 1-2.5 2.5h-29A2.5 2.5 0 0 1 7 39.5v-18Z" stroke="currentColor" stroke-width="2.8" stroke-linejoin="round"/><path d="M18 42V27h12v15M13 21h22" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span class="brand-copy"><strong>SMS <b>Ark</b></strong><small>مساحتك للسكن الأفضل</small></span></a><p>منصة تساعدك تكتشف خيارات السكن وتتابع تفاصيل رحلتك، وتمنح أصحاب العقارات طريقة أكثر تنظيمًا لعرض وحداتهم.</p></div>
            <div class="footer-links"><b>استكشف</b><a href="#features">مميزات المنصة</a><a href="#steps">كيف تعمل؟</a><a href="#owners">لأصحاب العقارات</a><a href="#faq">الأسئلة الشائعة</a></div>
            <div class="footer-links"><b>SMS Ark</b><a href="#home">الرئيسية</a><a href="/admin/login">دخول الإدارة</a></div>
        </div>
        <div class="container footer-bottom"><span>© {{ now()->year }} SMS Ark. جميع الحقوق محفوظة.</span><a href="#home">العودة للأعلى ↑</a></div>
    </footer>
</body>
</html>