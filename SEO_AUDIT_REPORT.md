# تقرير تدقيق SEO — SaferCruise (`cruises.safer.travel`)

**التاريخ:** 8 ديسمبر 2026 · **النطاق:** كود المشروع (Laravel، commit `09c5395`) + زحف الموقع الحي بـ User-Agent جوجل.
**حدود الفحص:** لا يوجد وصول لـ Google Search Console أو Analytics، ولم يُشغَّل Lighthouse (قيست السرعة بزمن الاستجابة وحجم الملفات عبر `curl`)، وأحجام البحث للكلمات المفتاحية تقديرية لا مقاسة.

---

## 1. الملخص التنفيذي والتقييم العام

| المحور | الدرجة | الحكم |
|---|---|---|
| 1. الفهرسة والزحف | **30/100** | لا sitemap، لا canonical، صفحات الرحلات شبه غير مرتبطة في HTML |
| 2. تعدد اللغات (AR/EN) | **15/100** | اللغة بالكوكي على نفس الرابط ← جوجل لا يرى النسخة الإنجليزية إطلاقاً |
| 3. السيو الداخلي والـ Meta | **50/100** | عناوين وأوصاف موجودة ومميزة، لكن H1 صفحة الرحلة فارغ ولا Open Graph |
| 4. البيانات المنظمة | **20/100** | BreadcrumbList فقط؛ لا Organization ولا TouristTrip/Offer |
| 5. الأداء والصحة التقنية | **30/100** | TTFB من 3.5 إلى 5 ثوانٍ، HTML حجمه 1.65MB، Tailwind CDN يحجب العرض |
| **الإجمالي (موزون)** | **≈ 31/100** | أساس جيد لكن عوائق فهرسة حرجة تمنع الاستفادة منه |

### أهم 6 نتائج
1. **لا يوجد `sitemap.xml`** (الرابط يرجع 404)، و`robots.txt` لا يشير لأي sitemap. صفحات الرحلات (75 رحلة) لا تُربط في HTML الخام إلا من صفحة `/destinations`. الصفحة الرئيسية وصفحة `/cruises` ترسم روابط الرحلات بالجافاسكربت فقط.
2. **اللغة الإنجليزية غير مرئية لجوجل:** اللغة تُختار بكوكي `sc_lang` على نفس الرابط (`app/Http/Middleware/SetLocale.php`). Googlebot لا يحتفظ بالكوكيز، فيرى العربية فقط. لا `hreflang` ولا `canonical` في أي صفحة.
3. **محتوى صفحة الرحلة يُرسم بالجافاسكربت:** الـ `<h1 id="d-name">` يصل **فارغاً** في HTML، وكذلك الوصف والبرنامج اليومي والأسعار والصور، فكلها تُبنى من JSON حجمه 1.6MB (`SC_DATA`). ولا توجد أي وسوم Open Graph، فمشاركة رابط رحلة على واتساب أو فيسبوك تظهر بلا صورة وبلا وصف.
4. **خطر في التقييمات:** حقول `rating` و`reviews_count` تُدخل يدوياً من لوحة التحكم، ومنها رحلة تعرض **5.0 من 20,000 تقييم** بينما قاعدة البيانات فيها **9 آراء فقط**. إضافة `AggregateRating` بهذه الأرقام تخالف سياسة جوجل للبيانات المنظمة وقد تجلب عقوبة يدوية (Manual Action). يجب حل مصدر الأرقام قبل أي Schema للتقييم.
5. **بطء شديد من الخادم:** زمن أول بايت (TTFB) **5.1 ثانية للرئيسية** و3.6 ثانية لـ `/cruises`. صفحة HTML العربية حجمها **1.65MB** (256KB بعد ضغط brotli) لأن كل صفحة تحمل بيانات الرحلات الـ75 كاملة، ولأن العربية مُرمَّزة `\uXXXX` (حوالي 220 ألف رمز مُرمَّز، أي قرابة 880KB هدر يمكن إزالته بخيار واحد).
6. **75 رابطاً لعدد محدود من المسارات:** كل موعد إبحار رحلة مستقلة بتاريخ داخل الـ slug، فهناك نحو 10 مسارات متكررة أسبوعياً بمحتوى شبه مكرر. وبعد موعد الإبحار تعطي الصفحة **404**، فتضيع الروابط المؤرشفة وأي backlinks تشير إليها.

### نقاط قوة موجودة (يُبنى عليها)
- `lang` و`dir` صحيحان في `<html>`، والعناوين والأوصاف مختلفة لكل صفحة رئيسية (`lang/{ar,en}/pages.php`).
- `BreadcrumbList` موجود في كل الصفحات الداخلية (`resources/views/partials/breadcrumb.blade.php`).
- خط إنتاج صور WebP متجاوبة جاهز (`app/Support/ResponsiveImage.php`)، والـ hero يستخدم `srcset` مع `fetchpriority="high"`، وصور الصفحات المرسومة من الخادم لها `alt`.
- HTTPS مع تحويل 301 من http، وضغط brotli مفعل، وصفحة `/destinations` تُرسم من الخادم.
- H1 واحد في معظم الصفحات، وفي الفوتر بيانات ثقة قوية (ترخيص وزارة السياحة رقم 49 لسنة 1958، والتبعية لمينا تورز).

---

## 2. جدول المشاكل الحالية

### المحور 1: الفهرسة والزحف
| # | المشكلة | المكان | الخطورة |
|---|---|---|---|
| C1 | لا يوجد sitemap.xml (404)، ولا route أو package له | `routes/web.php`، الموقع الحي | **Critical** |
| C2 | لا canonical في أي صفحة، وهذه كلها تعطي 200 كنسخ مكررة: `?sailing=`، `?lang=en`، `?port=`، الـ slug بحروف صغيرة، `/cruises/` بشرطة مائلة، `/index.php/cruises` | `layouts/app.blade.php` | **Critical** |
| C3 | روابط الرحلات غير موجودة في HTML الخام للرئيسية و`/cruises` (مرسومة بـ JS)، والفوتر لا يربط أي رحلة | `pages/home.blade.php`، `pages/catalog.blade.php`، `partials/footer.blade.php` | **High** |
| C4 | `robots.txt` فارغ (`Disallow:`)، بلا سطر `Sitemap:`، ولا يمنع `/admin` و`/assistant/` و`/terms/data` | `public/robots.txt` | **High** |
| C5 | صفحات الخدمات قابلة للفهرسة: `/booking` (200، 1.6MB)، `/login`، `/register`، `/forgot-password`، `/account`. لا يوجد `meta robots` في الـ layout | `layouts/app.blade.php` | **High** |
| C6 | الرحلة تعطي 404 بعد انتهاء مواعيدها (`abort_unless(... upcoming()->exists(), 404)`)، فتضيع الصفحات المؤرشفة | `CruiseController::show` | **High** |
| C7 | صفحة 404 هي صفحة Laravel الافتراضية بالإنجليزية بلا قائمة تنقل (لا يوجد `errors/404.blade.php`) | `resources/views/errors/` | Medium |
| C8 | الخادم IIS (Plesk) فقاعدة إعادة توجيه الشرطة المائلة في `.htaccess` لا تعمل؛ يلزم `web.config` | `public/.htaccess` | Medium |

### المحور 2: تعدد اللغات
| # | المشكلة | المكان | الخطورة |
|---|---|---|---|
| I1 | اللغة بالكوكي على نفس الرابط، فجوجل يفهرس العربية فقط (النسخة الإنجليزية غير قابلة للأرشفة عملياً) | `SetLocale.php` | **Critical** |
| I2 | لا وسوم `hreflang` (ar / en / x-default) | `layouts/app.blade.php` | **Critical** |
| I3 | `?lang=en` يُنتج نسخة مكررة ويغيّر الكوكي، وليس رابطاً بديلاً حقيقياً | `SetLocale.php` | High |
| I4 | زر تبديل اللغة `<button data-dir-toggle>` بالجافاسكربت وليس `<a href>` إلى رابط النسخة الأخرى | `partials/header.blade.php` | Medium |
| I5 | العناوين لا تحتوي كلمات البحث الأعلى نية: «كروز»، «حجز»، «من الإسكندرية»، «أسعار»، والاسم التجاري في أول العنوان | `lang/ar/pages.php` | High |
| I6 | عناوين الرحلات بالعربية تستخدم الأرقام الهندية (٧ ليالٍ … ١٢ ديسمبر ٢٠٢٦)، والمستخدم المصري يكتب غالباً «كروز 7 ليالي». يُنصح بالأرقام العربية الغربية في العنوان والوصف | بيانات `name_ar` | Low |

### المحور 3: السيو الداخلي
| # | المشكلة | المكان | الخطورة |
|---|---|---|---|
| O1 | صفحة الرحلة: H1 فارغ في HTML، والوصف والبرنامج والأسعار والصور كلها JS. النص المرئي في HTML الخام نحو 3,000 حرف أغلبه قوائم وعناوين | `pages/cruise-show.blade.php`، `assets/js/pages/details.js` | **Critical** |
| O2 | لا Open Graph ولا Twitter Cards في أي صفحة، ومشاركة واتساب (القناة الأهم في مصر) تظهر بلا صورة | `layouts/app.blade.php` | **High** |
| O3 | عنوان الرحلة = اسم الرحلة مع التاريخ + ` \| Safer Cruise`: طويل (70 حرفاً أو أكثر)، وبالإنجليزية «12 december» بحرف صغير، والوصف قالب واحد لكل الـ75 صفحة | `lang/*/pages.php` → `cruise.title/description` | High |
| O4 | وصف صفحة الوجهات خاطئ: يذكر «السعودية ومصر والأردن» (نص قديم من البحر الأحمر) بينما الموانئ هي الإسكندرية وإسطنبول والمسارات إلى تركيا واليونان وإيطاليا | `lang/{ar,en}/pages.php` → `destinations.description` | High |
| O5 | صفحة `/cruises` تعرض في HTML الخام `<h2>0 رحلة</h2>` حتى يحدّثه JS، فيرى الزاحف «0 رحلة» | `pages/catalog.blade.php` | Medium |
| O6 | صفحة الوجهات تغطي ميناءين فقط، بينما المسارات تزور نحو 15 ميناء (مرمريس، كوشاداسي، بودروم، أنطاليا، كاش، رودس، ميكونوس، أثينا، نافبليو، إيطاليا…) بلا صفحات | `DestinationsPage` | Medium |
| O7 | صور بلا `width`/`height` (خطر CLS)، و`<img id="cs-main" src="" alt="">` فارغ في الرئيسية، والأصل PNG للـ hero 2.2MB وصورة الإسكندرية 1.46MB (fallback) | `pages/home.blade.php`، `uploads/` | Medium |
| O8 | صورة الغلاف لرحلة 12 ديسمبر هي `guide-head-*.png` العامة لا صورة خاصة بالرحلة | بيانات الرحلات | Low |
| O9 | الـ slugs غير متسقة: حروف كبيرة وصغيرة، و`4Nights` مقابل `4-Nights`، و`30MAY2027`، و`Alexandria21August2027`، وحرف `ü` في `Türkiyes` | بيانات `cruises.slug` | Medium |

### المحور 4: البيانات المنظمة
| # | المشكلة | المكان | الخطورة |
|---|---|---|---|
| S1 | أرقام التقييم يدوية وغير مدعومة بآراء حقيقية (5.0 من 20,000، و4.9 من 300…) مقابل 9 آراء فقط. **لا تُضف `AggregateRating` قبل إصلاح ذلك** (وعرضها للزائر مضلل أيضاً) | `Cruise::$fillable` (`rating`, `reviews_count`)، `ScDataPresenter:339` | **Critical (مخاطرة)** |
| S2 | لا `TouristTrip` / `Product` / `Offer` لصفحات الرحلات | `pages/cruise-show.blade.php` | High |
| S3 | لا `Organization` / `TravelAgency` ولا `WebSite` في الرئيسية | `pages/home.blade.php` | High |
| S4 | لا `FAQPage` في صفحتي السفينة والدليل رغم وجود أسئلة شائعة (ملاحظة: جوجل حصر نتائج FAQ المميزة منذ 2023 في المواقع الحكومية والصحية، لكنه يبقى مفيداً لـ Bing ولإجابات الذكاء الاصطناعي) | `pages/ship.blade.php`، `pages/pre-boarding-guide.blade.php` | Low |
| S5 | `BreadcrumbList` سليم ✔. لا يُستخدم `Event` للرحلات: جوجل يمنعه صراحة لباقات السفر | — | — |

### المحور 5: الأداء والصحة التقنية
| # | المشكلة | المكان | الخطورة |
|---|---|---|---|
| P1 | TTFB: الرئيسية 5.1s، `/cruises` 3.6s، `/destinations` 1.8s، صفحة الرحلة ~4s. السبب بناء `SC_DATA` لكل الرحلات في كل طلب بلا كاش | `App\Support\ScDataPresenter::make` | **Critical** |
| P2 | HTML العربي 1.65MB (الإنجليزي 0.65MB): `@json($scData)` بلا `JSON_UNESCAPED_UNICODE`، فكل حرف عربي يصبح 6 بايت بدل 2. وصفحة الرحلة تحمل الـ75 رحلة بينما تحتاج واحدة | `layouts/app.blade.php:39` | **Critical** |
| P3 | Tailwind Play CDN (126KB، يحجب العرض، ويولد CSS داخل المتصفح، وغير مخصص للإنتاج) يؤخر FCP وLCP ويسبب وميض تنسيق؛ وقد احتاج ترقيعاً لمشكلة iOS | `partials/tailwind.blade.php` | High |
| P4 | الملفات الثابتة بلا `Cache-Control`/`Expires` (فقط ETag) رغم أن روابطها مُرقّمة `?v=` | إعدادات IIS (`web.config`) | Medium |
| P5 | لا `<link rel="preload">` لصورة الـ hero، وصفحات بها `intl-tel-input` من CDN خارجي (مقبول في التواصل والوكلاء فقط) | `pages/home.blade.php` | Low |

---

## 3. أمثلة عملية قبل وبعد

### 3.1 العناوين والأوصاف
**الصفحة الرئيسية (AR)**
- قبل: `Safer Cruise | رحلات البحر المتوسط على متن أرويا`
- بعد: `حجز كروز من الإسكندرية وإسطنبول | رحلات أرويا البحرية – Safer Cruise`
- الوصف بعد: `احجز رحلات كروز أرويا من الإسكندرية إلى تركيا واليونان وإيطاليا، من 4 إلى 14 ليلة، بأسعار واضحة بالجنيه والدولار. فريق مصري يرد عليك على واتساب.`

**الصفحة الرئيسية (EN)**
- قبل: `Safer Cruise | Mediterranean cruises aboard AROYA`
- بعد: `AROYA Cruises from Alexandria & Istanbul | Book Online – Safer Cruise`

**قائمة الرحلات (AR)**
- قبل: `كل الرحلات | Safer Cruise`
- بعد: `مواعيد وأسعار كروز أرويا 2026–2027 من الإسكندرية وإسطنبول | Safer Cruise`

**صفحة الرحلة: قالب ديناميكي (AR)**
- قبل: `٧ ليالٍ بين روائع وثقافات البحر المتوسط ١٢ ديسمبر ٢٠٢٦ | Safer Cruise`
- بعد (القالب): `كروز {N} ليالٍ من {ميناء المغادرة}: {أهم ميناءين} | {التاريخ} – Safer Cruise`
- مثال: `كروز 7 ليالٍ من إسطنبول: الإسكندرية ومرمريس | 12 ديسمبر 2026`
- الوصف (القالب): `رحلة أرويا {N} ليالٍ تغادر {الميناء} يوم {التاريخ} وتزور {الموانئ}. الأسعار من {السعر} للشخص. اختر كابينتك واحجز أونلاين أو تواصل معنا على واتساب.`

**صفحة الرحلة (EN)**
- مثال: `7-Night AROYA Cruise from Istanbul: Alexandria & Marmaris | 12 Dec 2026`

**الوجهات (AR)**: تصحيح الوصف الخاطئ إلى:
`الموانئ التي تبحر منها أرويا وإليها: الإسكندرية وإسطنبول وبودروم ومرمريس والجزر اليونانية وإيطاليا، مع نصائح التأشيرة والرحلات القادمة لكل ميناء.`

### 3.2 هيكل الروابط
| | قبل | بعد (مقترح) |
|---|---|---|
| لغة | نفس الرابط + كوكي `sc_lang` أو `?lang=en` | العربية على الجذر `/...` (الافتراضي الحالي، فلا تتغير روابطها)، والإنجليزية تحت `/en/...` |
| رحلة | `/cruises/7-Nights-of-Mediterranean-Culture-and-Charm-12-December-2026?sailing=12-DEC-2026-7N` | `/cruises/7-nights-mediterranean-culture-charm-2026-12-12` (حروف صغيرة، تاريخ ISO، بلا `?sailing=` في الـ canonical) |
| رحلة EN | — | `/en/cruises/7-nights-mediterranean-culture-charm-2026-12-12` |
| فلتر | `/cruises?port=Alexandria` | صفحة هبوط حقيقية `/cruises/from-alexandria` (مفهرسة)، وأي فلتر آخر `noindex,follow` + canonical إلى `/cruises` |
| رحلة منتهية | 404 | 301 إلى أقرب موعد قادم لنفس المسار، وإلا إلى `/cruises` |
| حالة الأحرف | `/cruises/7-nights-of-…` (حروف صغيرة) يعطي 200 مكرر | 301 إلى الـ slug الأصلي |

> الـ slugs تبقى لاتينية للغتين: الروابط العربية تُرمَّز `%D8%...` وتظهر مشوهة عند المشاركة.

### 3.3 وسوم `<head>` المقترحة (الـ layout)
```html
<link rel="canonical" href="https://cruises.safer.travel/cruises/7-nights-mediterranean-culture-charm-2026-12-12">
<link rel="alternate" hreflang="ar" href="https://cruises.safer.travel/cruises/7-nights-mediterranean-culture-charm-2026-12-12">
<link rel="alternate" hreflang="en" href="https://cruises.safer.travel/en/cruises/7-nights-mediterranean-culture-charm-2026-12-12">
<link rel="alternate" hreflang="x-default" href="https://cruises.safer.travel/cruises/7-nights-mediterranean-culture-charm-2026-12-12">

<meta property="og:type" content="website">
<meta property="og:site_name" content="Safer Cruise">
<meta property="og:locale" content="ar_EG">
<meta property="og:locale:alternate" content="en_US">
<meta property="og:title" content="كروز 7 ليالٍ من إسطنبول: الإسكندرية ومرمريس | 12 ديسمبر 2026">
<meta property="og:description" content="رحلة أرويا 7 ليالٍ… الأسعار من {{ السعر }} للشخص.">
<meta property="og:url" content="https://cruises.safer.travel/cruises/7-nights-mediterranean-culture-charm-2026-12-12">
<meta property="og:image" content="https://cruises.safer.travel/uploads/media/…-1200.jpg"> <!-- 1200×630، أقل من 300KB لواتساب -->
<meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">

<!-- صفحات الخدمات فقط: booking, login, register, password, account, assistant/reports -->
<meta name="robots" content="noindex,follow">
```

### 3.4 Schema — الصفحة الرئيسية (`TravelAgency`)
```json
{
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "TravelAgency",
      "@id": "https://cruises.safer.travel/#org",
      "name": "Safer Cruise",
      "alternateName": "سافر كروز",
      "url": "https://cruises.safer.travel/",
      "logo": "https://cruises.safer.travel/apple-touch-icon.png",
      "description": "أول منصة مصرية متخصصة في حجز الرحلات البحرية، تابعة لشركة مينا تورز مصر، ترخيص وزارة السياحة رقم 49 لسنة 1958.",
      "parentOrganization": { "@type": "Organization", "name": "Mena Tours Egypt", "url": "https://safer.travel" },
      "telephone": "{{ رقم الهاتف من إعدادات الفوتر }}",
      "address": { "@type": "PostalAddress", "addressCountry": "EG", "addressLocality": "{{ المدينة }}", "streetAddress": "{{ العنوان }}" },
      "areaServed": ["EG", "SA", "AE", "KW", "QA", "BH", "OM", "JO"],
      "sameAs": [
        "https://www.facebook.com/SaferbyMenaTours/",
        "https://www.instagram.com/SaferTourismOfficial",
        "https://www.youtube.com/@SaferTourismOfficial",
        "https://www.tiktok.com/@safertourismofficial"
      ]
    },
    {
      "@type": "WebSite",
      "@id": "https://cruises.safer.travel/#website",
      "url": "https://cruises.safer.travel/",
      "name": "Safer Cruise",
      "inLanguage": ["ar", "en"],
      "publisher": { "@id": "https://cruises.safer.travel/#org" }
    }
  ]
}
```

### 3.5 Schema — صفحة الرحلة (`TouristTrip` + `Product` + `Offer`)
```json
{
  "@context": "https://schema.org",
  "@type": ["TouristTrip", "Product"],
  "@id": "https://cruises.safer.travel/cruises/7-nights-mediterranean-culture-charm-2026-12-12#trip",
  "name": "كروز 7 ليالٍ على متن أرويا: إسطنبول – الإسكندرية – مرمريس – كوشاداسي",
  "description": "{{ summary_ar }}",
  "image": ["{{ صورة الغلاف }}", "{{ صور المعرض }}"],
  "brand": { "@type": "Brand", "name": "AROYA Cruises" },
  "touristType": ["Families", "Couples"],
  "itinerary": {
    "@type": "ItemList",
    "numberOfItems": 5,
    "itemListElement": [
      { "@type": "ListItem", "position": 1, "item": { "@type": "Place", "name": "Istanbul" } },
      { "@type": "ListItem", "position": 2, "item": { "@type": "Place", "name": "Alexandria" } },
      { "@type": "ListItem", "position": 3, "item": { "@type": "Place", "name": "Marmaris" } },
      { "@type": "ListItem", "position": 4, "item": { "@type": "Place", "name": "Kusadasi" } },
      { "@type": "ListItem", "position": 5, "item": { "@type": "Place", "name": "Istanbul" } }
    ]
  },
  "offers": {
    "@type": "AggregateOffer",
    "priceCurrency": "USD",
    "lowPrice": "{{ أقل سعر للشخص من PricingService }}",
    "highPrice": "{{ أعلى سعر للشخص }}",
    "offerCount": "{{ عدد فئات الكبائن المتاحة }}",
    "availability": "https://schema.org/InStock",
    "validThrough": "2026-12-12",
    "url": "https://cruises.safer.travel/cruises/7-nights-mediterranean-culture-charm-2026-12-12",
    "seller": { "@id": "https://cruises.safer.travel/#org" }
  },
  "provider": { "@id": "https://cruises.safer.travel/#org" }
}
```
- يُبنى من نفس بيانات `ScDataPresenter` (الأسعار والمسار والصور) بحيث تطابق ما يراه الزائر.
- `aggregateRating` **لا يُضاف** إلا بعد ربط التقييم بآراء حقيقية معروضة في نفس الصفحة (البند S1).
- `availability` تصبح `SoldOut` إذا نفدت كل الفئات.

### 3.6 Schema — `FAQPage` (السفينة والدليل)
```json
{ "@context": "https://schema.org", "@type": "FAQPage",
  "mainEntity": [
    { "@type": "Question", "name": "هل يحتاج المصريون تأشيرة لرحلة كروز إلى تركيا؟",
      "acceptedAnswer": { "@type": "Answer", "text": "{{ نص الإجابة كما يظهر في الصفحة }}" } }
  ] }
```

---

## 4. خارطة الطريق

### المرحلة أ: Quick Wins (خلال يومين، عالية الأثر وقليلة المخاطرة)
| # | الإجراء | الملفات | يعالج |
|---|---|---|---|
| 1 | إضافة `JSON_UNESCAPED_UNICODE` (مع إبقاء `JSON_HEX_TAG`) عند طباعة `SC_DATA`، فيوفر نحو 880KB من كل صفحة عربية | `layouts/app.blade.php:39` | P2 |
| 2 | stacks في الـ layout: `canonical` (الرابط بلا query وبحروف صغيرة)، و`meta robots`، وOG/Twitter بقيم افتراضية تُستبدل لكل صفحة | `layouts/app.blade.php` | C2، O2 |
| 3 | `noindex,follow` لـ booking وlogin وregister وforgot/reset password وaccount وassistant reports | الـ views المعنية | C5 |
| 4 | `robots.txt`: `Disallow: /admin`، `/assistant/`، `/terms/data`، `/flash-offer/` + `Sitemap: https://cruises.safer.travel/sitemap.xml` (بدون حظر الصفحات التي عليها noindex حتى يرى جوجل الوسم) | `public/robots.txt` | C4 |
| 5 | `sitemap.xml` ديناميكي: الصفحات الثابتة + كل رحلة نشطة لها موعد قادم مع `lastmod` (Controller بسيط + كاش ساعة)، ثم تقديمه في Search Console | route + controller جديد | C1 |
| 6 | طباعة H1 الرحلة واسمها وملخصها وصورة الغلاف من الخادم في Blade (يبقى `details.js` يكمل الباقي) | `pages/cruise-show.blade.php` | O1 |
| 7 | إعادة كتابة العناوين والأوصاف (الأمثلة في 3.1)، وتصحيح وصف الوجهات، وإزالة «0 رحلة» من HTML الخام | `lang/{ar,en}/pages.php`، `pages/catalog.blade.php` | I5، O3، O4، O5 |
| 8 | Schema `TravelAgency` + `WebSite` في الرئيسية | `pages/home.blade.php` | S3 |
| 9 | `web.config` لـ IIS: `Cache-Control: max-age=31536000, immutable` لـ `/assets` و`/uploads`، وتحويل 301 للشرطة المائلة الأخيرة و`/index.php/...` | `public/web.config` | P4، C8 |
| 10 | صفحة `errors/404.blade.php` بتصميم الموقع وروابط للرحلات | view جديد | C7 |
| 11 | **قرار إداري:** إخفاء النجوم وعدد التقييمات من واجهة الرحلات حتى تُربط بآراء حقيقية | `details.js`، `catalog.js` | S1 |

### المرحلة ب: تحسينات هيكلية (2 إلى 6 أسابيع)
1. **روابط اللغة:** العربية على الجذر و`/en` للإنجليزية (route group بـ prefix)، و`SetLocale` يقرأ اللغة من الرابط أولاً. يبقى الكوكي لاقتراح اللغة فقط، **بلا تحويل تلقائي للزواحف**. و`?lang=en` يحوّل 301 إلى `/en/...`، وزر اللغة يصبح `<a href>`. (I1، I3، I4)
2. **`hreflang`** (ar، en، x-default ← العربية) في كل صفحة وداخل الـ sitemap بـ `xhtml:link`. (I2)
3. **Schema الرحلات** `TouristTrip`/`Product`/`AggregateOffer` (3.5) و`FAQPage` للسفينة والدليل، ثم الفحص بـ Rich Results Test. (S2، S4)
4. **الأداء:**
   - `SC_DATA` لكل صفحة حسب حاجتها: صفحة الرحلة تحمل رحلتها فقط، والقائمة تحمل بيانات البطاقات المختصرة.
   - كاش `Cache::remember` بمفتاح (اللغة، العملة، فئة الوكيل) يُمسح عند حفظ رحلة أو سعر من لوحة التحكم. الهدف TTFB أقل من 800ms. (P1)
   - استبدال Tailwind CDN بملف CSS مبني (Tailwind CLI أو Vite، وهو مخطط أصلاً «phase 7»)، مع `width/height` للصور و`preload` للـ hero. (P3، O7، P5)
5. **روابط داخلية قابلة للزحف:** رسم بطاقات الرحلات في `/cruises` والرئيسية من الخادم (أو على الأقل قائمة `<a href>`)، وفي الفوتر روابط «كروز من الإسكندرية» و«كروز من إسطنبول» وأهم الوجهات، وفي صفحة الرحلة قسم «مواعيد أخرى لنفس المسار» و«رحلات مشابهة». (C3)
6. **دورة حياة الرحلة:**
   - الرحلة المنتهية تُحوَّل 301 إلى الموعد القادم لنفس المسار (المطابقة بالاسم بعد حذف التاريخ أو بحقل «مسار» جديد)، وإلا إلى `/cruises`.
   - توحيد الـ slugs بحروف صغيرة مع 301 من القديم (جدول redirects).
   - middleware يحوّل أي slug بحروف مختلفة إلى الأصلي. (C6، O9)
7. **تجميع المسارات (اختياري، أثره كبير):** صفحة لكل مسار (مثلاً «كروز 7 ليالٍ: ثقافة وسحر المتوسط») تعرض كل مواعيده وتكون هي الـ canonical المستهدفة بالكلمات، بينما صفحات المواعيد المفردة تشير لها. هذا يحل التكرار بين الـ75 صفحة ويثبّت روابط لا تنتهي.

### المرحلة ج: استراتيجية المحتوى والكلمات المفتاحية
**مجموعات الكلمات المستهدفة وصفحات الهبوط المقترحة:**

| المجموعة (AR / EN) | النية | الصفحة المستهدفة |
|---|---|---|
| كروز من الإسكندرية · رحلات بحرية من الإسكندرية · كروز من مصر لتركيا / cruise from Alexandria | حجز | `/cruises/from-alexandria` (جديدة) |
| كروز من إسطنبول · رحلة بحرية من تركيا / cruise from Istanbul | حجز | `/cruises/from-istanbul` (جديدة) |
| أرويا كروز · أسعار أرويا كروز · سفينة أرويا / AROYA cruise price | علامة + سعر | `/ship` + قسم أسعار محدث |
| كروز تركيا · كروز بودروم · كروز مرمريس · كروز أنطاليا | وجهة | `/destinations/{port}` لكل ميناء |
| كروز الجزر اليونانية · كروز اليونان من مصر · كروز إيطاليا | وجهة | `/destinations/greece`، `/destinations/italy` |
| كروز رأس السنة 2027 · كروز الكريسماس · عروض كروز الصيف · كروز عيد الفطر / عيد الأضحى 2027 | موسمي | صفحات مواسم تربط بالتواريخ المطابقة (الأعياد تقريبية: الفطر حوالي 9–10 مارس 2027، والأضحى حوالي 16 مايو 2027) |
| كروز للعائلات · كروز مع الأطفال · كروز شهر العسل | فئة | صفحات فئات من الـ tags الموجودة (`Christmas`، `Winter-Cruises`…) |
| فيزا تركيا للمصريين للكروز · هل أحتاج تأشيرة لرحلة كروز · ماذا آخذ معي في الكروز | معلوماتي | مقالات دليل (تُشتق من `pre-boarding-guide`) |
| حفلة هاكان ألطون على الكروز / Hakan Altun cruise | حدث | صفحة هبوط لرحلة 19 ديسمبر |
| عمولة وكلاء سفر كروز · B2B cruise agent Egypt | B2B | `/agents` (موجودة، تحتاج محتوى أطول) |

**خطة المحتوى (أول 90 يوماً):**
1. **صفحات الهبوط** (من الإسكندرية، من إسطنبول، تركيا، اليونان، 4 إلى 6 وجهات منفردة): نص فريد 600–900 كلمة بالعربية والإنجليزية، وجدول المواعيد القادمة مرسوم من الخادم، وأسئلة شائعة، وصور WebP بـ alt وصفي.
2. **قسم دليل/مدونة `/guides`:** 10 مقالات أولية. أمثلة: «دليل أول رحلة كروز للمصريين»، «تأشيرة تركيا واليونان لركاب الكروز»، «الفرق بين كبائن أرويا وأسعارها»، «أفضل وقت لكروز البحر المتوسط»، «كروز مع الأطفال: السياسات والأعمار»، «ماذا تشمل تذكرة الكروز وما لا تشمل»، «محطة الإسكندرية البحرية: الوصول والإجراءات». كل مقال يربط بصفحات الرحلات المناسبة.
3. **الآراء الحقيقية:** جمع تقييمات بعد الرحلة بالبريد (الحجوزات المؤكدة موجودة في النظام) ونشرها في صفحة الرحلة؛ عندها فقط يُفعَّل `AggregateRating`.
4. **السلطة الخارجية:** روابط من `safer.travel` الرئيسي إلى صفحات الهبوط، وGoogle Business Profile لمكتب مينا تورز، وذكر الموقع في صفحات السوشيال الحالية.
5. **القياس:**
   - Google Search Console (Domain property) + Bing Webmaster.
   - تقديم الـ sitemap ومتابعة تقرير الفهرسة أسبوعياً، ومتابعة الكلمات الـ10 الرئيسية شهرياً.
   - مؤشرات النجاح خلال 3 أشهر: كل الرحلات النشطة مفهرسة، والنسخة الإنجليزية مفهرسة، وTTFB أقل من 800ms، وLCP على الموبايل أقل من 2.5s، وظهور نتائج الأسعار (Price snippets) لصفحات الرحلات.

---

## 5. ترتيب الأولويات المقترح للاعتماد
1. **أولاً (يومان):** بنود المرحلة أ من 1 إلى 11. أكبر أثر مقابل أقل جهد، بلا تغيير في هيكل الروابط.
2. **ثانياً:** روابط اللغة `/en` + hreflang + الـ sitemap متعدد اللغات (المرحلة ب 1–2). هذا التغيير الوحيد الذي يمس الروابط، ويحتاج قراراً منكم.
3. **ثالثاً:** الأداء (المرحلة ب 4)، ثم Schema الرحلات، ثم دورة حياة الرحلة وتجميع المسارات.
4. **بالتوازي:** المحتوى وصفحات الهبوط (المرحلة ج)، وتبدأ بعد أن تصبح صفحات الرحلات قابلة للفهرسة.
