<?php

/*
| Terms & conditions and cancellation policy, in English and Arabic: config('cruise.terms') (required from
| config/cruise.php, like dial_codes.php). The one source for the terms pop-up (core.js SC.ui.openTerms), the /terms
| page (TermsController), the booking review checkbox and the assistant (GetPolicies), read through App\Support\Terms.
|
| Based on AROYA Cruises' passenger transport terms and conditions (aroyacruise.touri.sa/terms, Arabic version, 21
| sections), adapted for Safer Cruise as AROYA's booking agency: offline payment, the unpaid hold, passport and visa
| rules of the pre-boarding guide, and the cabin rules of the booking form.
|
|   text / text_ar                       intro paragraphs, shown first
|   sections / sections_ar               [title, items]; an item is a string, or [text, items] for a nested list
|   cancellation / cancellation_ar       [period before departure, penalty] (Admin booking page: rows 0–3 by days)
|   cancellation_notes / _ar             lines under the cancellation table
|   deposit_cancellation / _ar           step 63: the same periods for a booking paid by deposit (checkout, voucher,
|                                        booking email), [period, penalty]; deposit_note / _ar the line under it
|   email                                what the booking email's short policy takes from the above (Terms::emailPolicy):
|                                        notes = which cancellation_notes (by index), changes_section = the section
|                                        (by index) whose nested list gives the change rules
|
| Placeholders filled in by App\Support\Terms: :contact_hours (cruise.payment_contact_hours) and :hold_hours
| (cruise.hold_hours).
*/

return [
    'updated' => '2026-12-01',

    'text' => [
        'By completing this reservation you agree to these terms and conditions and to the cancellation policy below.',
        'Safer Cruise (cruises.safer.travel) is a booking agency for AROYA Cruises. Your cruise is operated by AROYA Cruises Limited, which carries you under its passenger transport terms and conditions. These terms summarise those conditions and add the rules of booking with Safer Cruise. Please read them before you confirm your booking.',
    ],
    'text_ar' => [
        'بإتمام هذا الحجز فإنك توافق على هذه الشروط والأحكام وعلى سياسة الإلغاء الواردة أدناه.',
        'Safer Cruise ‏(cruises.safer.travel) وكالة حجز لرحلات أرويا البحرية. تُشغِّل رحلتك شركة أرويا للرحلات البحرية المحدودة، وتنقلك وفق شروط وأحكام نقل الركاب الخاصة بها. تلخّص هذه الشروط تلك الأحكام وتضيف إليها قواعد الحجز عبر Safer Cruise، لذا يُرجى قراءتها قبل تأكيد حجزك.',
    ],

    'sections' => [
        ['Definitions', [
            '"Safer Cruise", "we" and "us" mean the booking agency that operates cruises.safer.travel. "AROYA" or "the Carrier" means AROYA Cruises Limited, which operates the ship and the cruise.',
            '"Guest" means every person named on the booking. A "minor" is anyone under 18 years of age.',
            'The cruise fare covers your cabin and the cruise. Port & departure taxes, when they apply, are shown as a separate line of your booking total. Drinks, specialty dining, service charges, gratuities, shore excursions and fuel surcharges are not included unless your booking says otherwise.',
            'Booking prices are charged in US dollars (USD). Charges set by AROYA, such as change fees and fines, are stated in Saudi riyals (SAR).',
        ]],
        ['Booking & payment', [
            'Your booking is confirmed as soon as you submit it, and you receive a booking reference by email. There is no online payment on this website.',
            'Our team contacts you within :contact_hours hours to arrange payment by bank transfer, cash, card or a payment link.',
            'Each new booking is held for :hold_hours hours. If no payment has been received by the end of the hold, the booking is cancelled automatically, its cabins are released, and we email you to let you know.',
            'Prices, availability and itineraries may change until your booking is confirmed.',
            'After confirmation, and no later than 60 days before departure, AROYA may add a fuel surcharge if fuel costs rise. If the increase is more than 8%, you may cancel and receive a full refund.',
            'Goods and services charged to you on board must be paid before the end of the cruise.',
            'Promotional fares and offers may have their own conditions, which apply in addition to these terms.',
        ]],
        ['Passports, visas & travel documents', [
            'Every guest must carry their original passport, valid for at least six months. Saudi citizens on sailings that call only at Saudi ports may travel with their Saudi national ID instead.',
            'You are responsible for obtaining every visa needed for the ports on your itinerary (for example Türkiye, Egypt or the Schengen area). Safer Cruise and AROYA do not arrange visas: see the pre-boarding guide.',
            'Guests without the required documents are denied boarding without a refund. Any fines or costs caused by missing documents are charged to the guest.',
            'Parents and guardians are responsible for the documents of the minors travelling with them.',
            'AROYA may check and record your documents, but this does not confirm that they are valid. AROYA may cancel the booking of anyone who is not eligible to travel or does not hold the required documents.',
        ]],
        ['Check-in, boarding & security', [
            'Every guest must check in in person at the port, within the check-in times given in the pre-boarding guide and your booking documents, to complete the pre-boarding, security and safety checks.',
            'Guests who do not reach the port by the boarding time are treated as no-shows: there is no refund for a missed departure or an unused cruise.',
            'You agree to security searches of yourself, your luggage and your belongings, locked or not. AROYA may search any cabin or area of the ship at any time for safety reasons.',
            'Dangerous goods are not allowed on board and will be confiscated. AROYA is not responsible for any loss or damage caused by carrying them.',
        ]],
        ['Luggage & prohibited items', [
            'Please limit your luggage to 2 checked bags and 2 carry-on bags per guest, securely packed and clearly labelled.',
            'On repositioning cruises, the luggage of one cabin must not exceed 100 kg or 8 pieces in total for all its guests.',
            'Keep your luggage in your cabin without blocking any exit, and never leave it unattended: unattended luggage may be removed or destroyed.',
            'Flammable or dangerous items, weapons, narcotics, shisha tobacco and shisha devices are prohibited. The full list is in the pre-boarding guide.',
            'Food and drinks may not be brought on board, except personal hygiene and cleaning products, liquid medicines, baby food and children\'s equipment, and food prescribed by a doctor. Anything else is confiscated.',
            'Animals and pets are not allowed on board without AROYA\'s written permission; animals brought without it are landed at the next port at the guest\'s cost. Recognised assistance dogs must meet every health, vaccination, training and travel rule, and their owners must hold the required documents.',
            'If amounts owed on board remain unpaid, AROYA may hold a guest\'s belongings and sell them to recover the amount.',
        ]],
        ['Cabins & changes to your booking', [
            'A cabin booked for one guest is charged at the single price. AROYA may move guests to another cabin and adjust the fare where needed.',
            'Your booking is valid only for the guests named on it and cannot be transferred or sold.',
            ['Changes are made through Safer Cruise, up to 48 hours before departure, and AROYA\'s fees apply:', [
                'Change of guest (name change): SAR 570 + VAT per guest, from 120 days until 48 hours before departure.',
                'Adding a guest to the same cabin: the full fare of the added guest.',
                'Removing a guest from a confirmed booking: the cancellation policy applies.',
                'Upgrading to a higher cabin category: the price difference.',
                'Downgrading to a lower cabin category: not permitted.',
            ]],
        ]],
        ['Changes & cancellation by AROYA', [
            'Sailings depend on weather and sea conditions, mechanical problems, port and government decisions, and the duty to help other ships in an emergency.',
            'AROYA does not guarantee calls at every advertised port, or any set route or timetable. The captain and AROYA may change the itinerary, skip or replace ports, or use a substitute ship without prior notice. Dates and times in itineraries are approximate.',
            'If the ship is prevented from sailing, AROYA may transfer guests to a similar ship or to other transport.',
            'AROYA may cancel or end a cruise up to 6 months before departure if it cannot be operated for reasons beyond its control, and at any time, even without notice, when needed for the safety of the ship or its guests.',
            ['If AROYA makes a major change to your cruise, you may:', [
                'accept the change;',
                'transfer to another cruise of an equal or higher grade;',
                'transfer to a lower grade and receive the fare difference; or',
                'cancel and receive a full refund.',
            ]],
            'AROYA may overbook cabins and shore excursions. A guest who is then denied boarding or loses an excursion receives a full or partial refund, or a credit towards a future cruise.',
        ]],
        ['Health, pregnancy & accessibility', [
            'By booking, you confirm that every guest is fit to travel by sea and that their health will not put the ship or others at risk. Otherwise AROYA may refuse boarding, disembark the guest at any port, move them to another cabin or transfer them to a medical facility, at the guest\'s cost.',
            'Guests must follow AROYA\'s health protocols, set on the advice of the Saudi Ministry of Health. These may include a health questionnaire, tests and temperature checks before boarding, masks, distancing, hand sanitising, limits on shore excursions and isolation in a quarantine cabin. Guests who do not comply may be refused boarding or disembarked without a refund.',
            'AROYA cannot carry guests who have reached, or will reach by the end of the cruise, the 24th week of pregnancy. Pregnant guests should seek medical advice before travelling; the ship\'s doctor cannot provide obstetric or delivery care.',
            'The ship has a limited number of accessible cabins. Please tell us at booking about any certified disability or special needs.',
            'Wheelchair users must bring their own standard-size wheelchair and confirm space for it at booking; the ship\'s wheelchairs are for emergencies only. If mobility equipment is lost or damaged through AROYA\'s fault, AROYA\'s liability covers up to 2 mobility aids or medical devices per cabin, to a total value of SAR 11,250.',
        ]],
        ['Infants & children', [
            'Infants must be at least 6 months old on the first day of the cruise, and at least 12 months old on cruises with 3 or more consecutive days at sea. Infants travel free but count towards the cabin\'s maximum number of guests.',
            'Minors cannot travel alone: every cabin needs at least one adult, and minors must be supervised by their parent or guardian at all times.',
            'Guests aged 18 or over travelling with a minor are responsible for any loss or damage the minor causes.',
            'Children aged 12 and under wear a coloured wristband matching their assembly station. The kids\' club welcomes children aged 3–6 and 7–12, with strict sign-in and sign-out.',
        ]],
        ['Conduct, smoking & dress code', [
            'Smoking, including cigarettes, cigars, pipes and e-cigarettes, is allowed only in the designated outdoor deck areas. All cabins and balconies are non-smoking: each violation is fined SAR 1,000.',
            'Narcotics and illegal substances are strictly prohibited. Guests found with them are reported to the authorities and may be disembarked immediately, without a refund.',
            'Gambling of any kind is not permitted on board, and guests may not approach others for commercial or illegal purposes.',
            'Clothing must be modest and free of images, symbols or words that offend public decency. AROYA may confiscate such items, or disembark the guest without a refund.',
            'Guests must respect the safety, culture and privacy of others. Illegal, disruptive or offensive behaviour is not tolerated, and the guests concerned may be confined or disembarked.',
            'Outdoor decks can be slippery when wet: please wear non-slip shoes.',
        ]],
        ['On-board services & shore excursions', [
            'Meals in the main restaurants are included in the cruise fare. Specialty restaurants, drinks, medical care, spa and beauty services, photography, shops and shore excursions are charged extra.',
            'Some services on board (hairdressers, beauty and nail technicians, massage therapists, photographers, tour hosts, fitness trainers and shops) are run by independent contractors. AROYA is not responsible for their services or products.',
            'Hotels, transfers and any transport other than the ship are provided by AROYA or by independent contractors. Shore excursions and activities booked with third parties are not AROYA\'s responsibility.',
            'Make sure any shore excursion or activity suits your health and fitness before you book it.',
        ]],
        ['Liability & governing terms', [
            'Safer Cruise acts as a booking agent for AROYA Cruises. Your carriage on the ship is provided by AROYA under its passenger transport terms and conditions; where they differ from these terms on a matter of carriage, AROYA\'s terms prevail.',
            'Neither Safer Cruise nor AROYA is responsible for delays, changes or cancellations caused by events beyond their control, or for services provided by independent contractors and third parties.',
            'These terms, together with your booking confirmation, form the whole agreement and replace any earlier written or verbal statements. They can be changed only in writing.',
            'If you have a question about these terms, please contact us before you book.',
        ]],
    ],

    'sections_ar' => [
        ['التعريفات', [
            'يُقصد بـ «Safer Cruise» و«نحن» وكالة الحجز التي تدير موقع cruises.safer.travel، ويُقصد بـ «أرويا» أو «الناقل» شركة أرويا للرحلات البحرية المحدودة التي تُشغِّل السفينة والرحلة.',
            'يُقصد بـ «الضيف» كل شخص مذكور اسمه في الحجز، و«القاصر» كل من لم يبلغ 18 عامًا.',
            'تشمل أجرة الرحلة المقصورة والرحلة البحرية. تظهر ضرائب الميناء والمغادرة، عند تطبيقها، بندًا مستقلًا في إجمالي الحجز. ولا تشمل الأجرة المشروبات والمطاعم المتخصصة ورسوم الخدمة والإكراميات والرحلات الشاطئية ورسوم الوقود الإضافية ما لم يُذكر خلاف ذلك في حجزك.',
            'تُحتسب أسعار الحجز بالدولار الأمريكي. أما الرسوم التي تحددها أرويا، مثل رسوم التعديل والغرامات، فهي بالريال السعودي.',
        ]],
        ['الحجز والدفع', [
            'يُؤكَّد حجزك فور إرساله، ويصلك رقم مرجعي للحجز عبر البريد الإلكتروني. لا يتوفر الدفع الإلكتروني على هذا الموقع.',
            'يتواصل معك فريقنا خلال :contact_hours ساعة لترتيب الدفع عبر التحويل البنكي أو نقدًا أو بالبطاقة أو عبر رابط دفع.',
            'يُحجز كل حجز جديد لمدة :hold_hours ساعة، فإن لم يُستلم أي مبلغ حتى نهاية هذه المدة يُلغى الحجز تلقائيًا وتُتاح مقصوراته للبيع، ونُبلغك بذلك عبر البريد الإلكتروني.',
            'الأسعار والتوافر وبرامج الرحلات قابلة للتغيير حتى تأكيد حجزك.',
            'يحق لأرويا بعد تأكيد الحجز، وقبل 60 يومًا على الأقل من المغادرة، فرض رسوم وقود إضافية إذا ارتفعت تكاليف الوقود. وإذا تجاوزت الزيادة 8% يحق لك إلغاء الحجز واسترداد المبلغ كاملًا.',
            'يجب سداد قيمة السلع والخدمات المحتسبة عليك على متن السفينة قبل نهاية الرحلة.',
            'قد تخضع الأسعار والعروض الترويجية لشروط خاصة بها تُطبَّق إلى جانب هذه الشروط.',
        ]],
        ['جوازات السفر والتأشيرات ووثائق السفر', [
            'يجب أن يحمل كل ضيف جواز سفره الأصلي صالحًا لمدة ستة أشهر على الأقل، ويجوز للمواطنين السعوديين في الرحلات التي لا تتوقف إلا في موانئ سعودية السفر بالهوية الوطنية السعودية بدلًا منه.',
            'أنت مسؤول عن الحصول على جميع التأشيرات اللازمة لموانئ برنامج رحلتك (مثل تركيا أو مصر أو منطقة شنغن). لا تتولى Safer Cruise ولا أرويا استخراج التأشيرات، فراجع دليل ما قبل الصعود.',
            'يُمنع من الصعود من لا يحمل الوثائق المطلوبة دون استرداد أي مبلغ، ويتحمل الضيف أي غرامات أو تكاليف تنتج عن نقص وثائقه.',
            'يتحمل الوالدان أو الأوصياء مسؤولية وثائق القاصرين المسافرين معهم.',
            'يحق لأرويا التحقق من وثائقك وتسجيلها، ولا يعني ذلك تأكيد صلاحيتها. كما يحق لها إلغاء حجز أي شخص غير مؤهل للسفر أو لا يحمل الوثائق المطلوبة.',
        ]],
        ['تسجيل الوصول والصعود والأمن', [
            'يجب على كل ضيف تسجيل الوصول شخصيًا في الميناء خلال مواعيد تسجيل الوصول المذكورة في دليل ما قبل الصعود ووثائق حجزك، لإتمام إجراءات ما قبل الصعود والفحوص الأمنية وإجراءات السلامة.',
            'يُعامَل من لا يصل إلى الميناء بحلول موعد الصعود معاملة المتغيب، ولا يُسترد أي مبلغ عن رحلة فائتة أو غير مستخدمة.',
            'توافق على تفتيشك وتفتيش أمتعتك وممتلكاتك، مقفلة كانت أم لا، ويحق لأرويا تفتيش أي مقصورة أو مكان على السفينة في أي وقت لدواعي السلامة.',
            'يُمنع إدخال البضائع الخطرة إلى السفينة وتُصادَر، ولا تتحمل أرويا مسؤولية أي خسارة أو ضرر ينتج عن حملها.',
        ]],
        ['الأمتعة والمواد المحظورة', [
            'يُرجى الاكتفاء بحقيبتين للشحن وحقيبتين للمقصورة لكل ضيف، محزومة بإحكام وعليها بطاقة تعريف واضحة.',
            'في رحلات إعادة التموضع، يجب ألا تتجاوز أمتعة المقصورة الواحدة 100 كجم أو 8 قطع لجميع ضيوفها مجتمعين.',
            'احتفظ بأمتعتك داخل مقصورتك دون أن تسد أي مخرج، ولا تتركها دون مراقبة؛ فقد تُزال الأمتعة المتروكة أو تُتلف.',
            'يُحظر إدخال المواد القابلة للاشتعال أو الخطرة والأسلحة والمخدرات وتبغ الشيشة وأجهزتها. القائمة الكاملة في دليل ما قبل الصعود.',
            'يُمنع إدخال الأطعمة والمشروبات إلى السفينة، باستثناء منتجات النظافة الشخصية ومواد التنظيف والأدوية السائلة وأغذية الرُّضّع ومستلزمات الأطفال والأطعمة الموصوفة طبيًا، ويُصادَر ما عدا ذلك.',
            'لا يُسمح بالحيوانات والحيوانات الأليفة على متن السفينة دون إذن كتابي من أرويا، وتُنزَل الحيوانات التي تُجلب دون إذن في الميناء التالي على نفقة الضيف. وتخضع كلاب المساعدة المعتمدة لجميع قواعد الصحة والتطعيم والتدريب والسفر، وعلى أصحابها حمل الوثائق اللازمة.',
            'إذا بقيت مبالغ مستحقة على متن السفينة دون سداد، يحق لأرويا الاحتفاظ بممتلكات الضيف وبيعها لاستيفاء المبلغ.',
        ]],
        ['المقصورات وتعديل الحجز', [
            'تُحتسب المقصورة المحجوزة لضيف واحد بسعر الفرد. ويحق لأرويا نقل الضيوف إلى مقصورة أخرى وتعديل الأجرة عند الحاجة.',
            'الحجز صالح للضيوف المذكورة أسماؤهم فيه فقط، ولا يجوز التنازل عنه أو بيعه.',
            ['تتم التعديلات عبر Safer Cruise حتى 48 ساعة قبل المغادرة، وتُطبَّق رسوم أرويا التالية:', [
                'تغيير الضيف (تغيير الاسم): 570 ريالًا سعوديًا + ضريبة القيمة المضافة لكل ضيف، من 120 يومًا حتى 48 ساعة قبل المغادرة.',
                'إضافة ضيف إلى المقصورة نفسها: الأجرة الكاملة للضيف المضاف.',
                'إزالة ضيف من حجز مؤكد: تُطبَّق سياسة الإلغاء.',
                'الترقية إلى فئة مقصورة أعلى: فرق السعر.',
                'الانتقال إلى فئة مقصورة أدنى: غير مسموح.',
            ]],
        ]],
        ['التغيير والإلغاء من جانب أرويا', [
            'تخضع الرحلات لأحوال الطقس والبحر والأعطال الفنية وقرارات الموانئ والجهات الحكومية وواجب مساعدة السفن الأخرى في حالات الطوارئ.',
            'لا تضمن أرويا التوقف في كل ميناء معلن أو الالتزام بمسار أو جدول زمني محدد. ويحق للقبطان ولأرويا تغيير برنامج الرحلة أو تجاوز موانئ أو استبدالها أو استخدام سفينة بديلة دون إشعار مسبق. والتواريخ والأوقات الواردة في البرامج تقريبية.',
            'إذا مُنعت السفينة من الإبحار، يحق لأرويا نقل الضيوف إلى سفينة مماثلة أو وسيلة نقل أخرى.',
            'يحق لأرويا إلغاء الرحلة أو إنهاؤها حتى 6 أشهر قبل المغادرة إذا تعذّر تشغيلها لأسباب خارجة عن إرادتها، وفي أي وقت ولو دون إشعار إذا اقتضت ذلك سلامة السفينة أو ضيوفها.',
            ['إذا أجرت أرويا تغييرًا جوهريًا على رحلتك، يحق لك:', [
                'قبول التغيير؛',
                'الانتقال إلى رحلة أخرى من الدرجة نفسها أو أعلى؛',
                'الانتقال إلى درجة أدنى واسترداد فرق الأجرة؛',
                'أو إلغاء الحجز واسترداد المبلغ كاملًا.',
            ]],
            'يحق لأرويا قبول حجوزات زائدة على المقصورات والرحلات الشاطئية، ويحصل الضيف الذي يُمنع من الصعود أو تُلغى رحلته الشاطئية لهذا السبب على استرداد كلي أو جزئي، أو رصيد لرحلة مستقبلية.',
        ]],
        ['الصحة والحمل وتيسير الوصول', [
            'بإتمام الحجز تؤكد أن كل ضيف لائق صحيًا للسفر بحرًا وأن حالته الصحية لا تعرّض السفينة أو الآخرين للخطر، وإلا يحق لأرويا رفض صعوده أو إنزاله في أي ميناء أو نقله إلى مقصورة أخرى أو إلى منشأة طبية على نفقته.',
            'يلتزم الضيوف ببروتوكولات أرويا الصحية الموضوعة بناءً على توصيات وزارة الصحة السعودية، وقد تشمل استبيانًا صحيًا وفحوصًا وقياس الحرارة قبل الصعود وارتداء الكمامات والتباعد وتعقيم اليدين وقيودًا على الرحلات الشاطئية والعزل في مقصورة حجر صحي. ويجوز رفض صعود من لا يلتزم بها أو إنزاله دون استرداد أي مبلغ.',
            'لا تستطيع أرويا نقل الحوامل اللواتي بلغن، أو سيبلغن بنهاية الرحلة، الأسبوع الرابع والعشرين من الحمل. ويُنصح الحوامل باستشارة الطبيب قبل السفر، علمًا بأن طبيب السفينة غير مؤهل لتقديم خدمات التوليد.',
            'عدد المقصورات المهيأة لذوي الإعاقة على السفينة محدود، فيُرجى إبلاغنا عند الحجز بأي إعاقة موثقة أو احتياجات خاصة.',
            'على مستخدمي الكراسي المتحركة إحضار كراسيهم بالمقاس القياسي وتأكيد توفر مكان لها عند الحجز، فكراسي السفينة مخصصة للطوارئ فقط. وإذا فُقدت معدات التنقل أو تضررت بسبب أرويا، تغطي مسؤوليتها ما يصل إلى قطعتين من أدوات التنقل أو الأجهزة الطبية لكل مقصورة بقيمة إجمالية لا تتجاوز 11,250 ريالًا سعوديًا.',
        ]],
        ['الرُّضّع والأطفال', [
            'يجب ألا يقل عمر الرضيع عن 6 أشهر في اليوم الأول من الرحلة، وعن 12 شهرًا في الرحلات التي تتضمن 3 أيام متتالية أو أكثر في البحر. ويسافر الرُّضّع مجانًا لكنهم يُحتسبون ضمن الحد الأقصى لعدد ضيوف المقصورة.',
            'لا يُسمح للقاصرين بالسفر بمفردهم: يجب أن يكون في كل مقصورة بالغ واحد على الأقل، وأن يكون القاصرون تحت إشراف والديهم أو أوصيائهم في جميع الأوقات.',
            'يتحمل الضيف البالغ 18 عامًا فأكثر المسافر مع قاصر مسؤولية أي خسارة أو ضرر يتسبب فيه القاصر.',
            'يرتدي الأطفال في سن 12 عامًا فأقل سوارًا ملونًا يطابق نقطة تجمعهم. ويستقبل نادي الأطفال الأعمار من 3 إلى 6 ومن 7 إلى 12 عامًا وفق إجراءات صارمة لتسجيل الدخول والخروج.',
        ]],
        ['السلوك والتدخين واللباس', [
            'يُسمح بالتدخين، بما في ذلك السجائر والسيجار والغليون والسجائر الإلكترونية، في المناطق المخصصة على السطح الخارجي فقط. ويُمنع التدخين في جميع المقصورات وشرفاتها، وغرامة كل مخالفة 1,000 ريال سعودي.',
            'يُحظر تمامًا حيازة المخدرات أو المواد غير المشروعة، ويُبلَّغ عن حائزيها السلطات المختصة ويجوز إنزالهم فورًا دون استرداد أي مبلغ.',
            'يُحظر القمار بجميع أشكاله على متن السفينة، ولا يجوز للضيوف التعرّض للآخرين لأغراض تجارية أو غير مشروعة.',
            'يجب أن يكون اللباس محتشمًا وخاليًا من الصور أو الرموز أو العبارات المخلة بالآداب العامة، ويحق لأرويا مصادرة ما يخالف ذلك أو إنزال الضيف دون استرداد أي مبلغ.',
            'على الضيوف احترام سلامة الآخرين وثقافتهم وخصوصيتهم، ولا يُتسامح مع أي سلوك غير قانوني أو مزعج أو مسيء، ويجوز احتجاز المعنيين أو إنزالهم من السفينة.',
            'قد تكون الأسطح الخارجية زلقة عند البلل، فيُرجى انتعال أحذية مانعة للانزلاق.',
        ]],
        ['الخدمات على متن السفينة والرحلات الشاطئية', [
            'الوجبات في المطاعم الرئيسية مشمولة في أجرة الرحلة، أما المطاعم المتخصصة والمشروبات والرعاية الطبية وخدمات السبا والتجميل والتصوير والمتاجر والرحلات الشاطئية فبرسوم إضافية.',
            'يقدّم بعض الخدمات على متن السفينة (مصففو الشعر وأخصائيو التجميل والأظافر والتدليك والمصورون ومرشدو الجولات ومدربو اللياقة والمتاجر) مقاولون مستقلون، ولا تتحمل أرويا مسؤولية خدماتهم أو منتجاتهم.',
            'تُقدَّم الفنادق والتنقلات وأي وسيلة نقل غير السفينة من أرويا أو من مقاولين مستقلين، ولا تتحمل أرويا مسؤولية الرحلات الشاطئية والأنشطة المحجوزة لدى أطراف أخرى.',
            'تأكد من ملاءمة أي رحلة شاطئية أو نشاط لحالتك الصحية ولياقتك قبل حجزه.',
        ]],
        ['المسؤولية والشروط الحاكمة', [
            'تعمل Safer Cruise وكيلَ حجز لرحلات أرويا البحرية، وتتولى أرويا نقلك على متن السفينة وفق شروط وأحكام نقل الركاب الخاصة بها، وتسري شروط أرويا عند اختلافها عن هذه الشروط في أي من مسائل النقل.',
            'لا تتحمل Safer Cruise ولا أرويا مسؤولية التأخير أو التغيير أو الإلغاء الناتج عن ظروف خارجة عن إرادتهما، ولا عن الخدمات التي يقدّمها المقاولون المستقلون والأطراف الأخرى.',
            'تشكّل هذه الشروط مع تأكيد حجزك الاتفاق الكامل، وتحل محل أي بيانات سابقة مكتوبة أو شفهية، ولا يجوز تعديلها إلا كتابيًا.',
            'إذا كان لديك أي سؤال عن هذه الشروط، يُرجى التواصل معنا قبل الحجز.',
        ]],
    ],

    // [period before departure, penalty]: AROYA's table, per guest (Admin\BookingController::cancellationRule() reads rows 0–3)
    'cancellation' => [
        ['121 days or more before departure', 'No penalty'],
        ['61–120 days before departure', 'Full deposit amount'],
        ['15–60 days before departure', '50% of total price'],
        ['14 days or fewer before departure', '100% of total price'],
    ],
    'cancellation_ar' => [
        ['121 يومًا أو أكثر قبل المغادرة', 'بدون غرامة'],
        ['من 61 إلى 120 يومًا قبل المغادرة', 'كامل مبلغ العربون'],
        ['من 15 إلى 60 يومًا قبل المغادرة', '50% من السعر الإجمالي'],
        ['14 يومًا أو أقل قبل المغادرة', '100% من السعر الإجمالي'],
    ],
    // Step 63: bookings paid by a :deposit_percent% deposit (App\Support\Terms::depositCancellation())
    'deposit_cancellation' => [
        ['121 days or more before departure', 'No cancellation fee: the deposit is refunded in full'],
        ['61–120 days before departure', 'The full deposit (:deposit_percent%) is kept'],
        ['15–60 days before departure', '50% of the total trip price'],
        ['14 days or fewer before departure', '100% of the total trip price'],
    ],
    'deposit_cancellation_ar' => [
        ['121 يومًا أو أكثر قبل المغادرة', 'بدون غرامة إلغاء: يُسترد العربون بالكامل'],
        ['من 61 إلى 120 يومًا قبل المغادرة', 'يُخصم كامل مبلغ العربون (:deposit_percent%)'],
        ['من 15 إلى 60 يومًا قبل المغادرة', 'يُخصم 50% من السعر الإجمالي للرحلة'],
        ['14 يومًا أو أقل قبل المغادرة', 'يُخصم 100% من السعر الإجمالي للرحلة'],
    ],
    'deposit_note' => 'If the balance is not paid :balance_days days before departure, the booking is cancelled and the deposit is kept.',
    'deposit_note_ar' => 'في حال عدم سداد باقي المبلغ قبل موعد الرحلة بـ :balance_days يومًا، يُلغى الحجز ويُخصم مبلغ العربون.',
    'cancellation_notes' => [
        'Penalties are charged per guest, from the total fare.',
        'To cancel, please write to us by email.',
        'There is no refund for no-shows, late arrival at the port, or unused parts of the cruise.',
        'Some promotional fares have their own cancellation conditions: please check the terms of your offer.',
        'We strongly recommend travel insurance that covers cruise cancellation.',
    ],
    // Booking email (step 43): penalties per guest + how to cancel; change rules from "Cabins & changes to your booking"
    'email' => ['notes' => [0, 1], 'changes_section' => 5],
    'cancellation_notes_ar' => [
        'تُحتسب الغرامات لكل ضيف من إجمالي الأجرة.',
        'لإلغاء الحجز يُرجى مراسلتنا كتابيًا عبر البريد الإلكتروني.',
        'لا يُسترد أي مبلغ في حال التغيّب أو الوصول المتأخر إلى الميناء أو عن الأجزاء غير المستخدمة من الرحلة.',
        'لبعض العروض الترويجية شروط إلغاء خاصة بها، فيُرجى مراجعة شروط عرضك.',
        'ننصح بشدة بالحصول على تأمين سفر يغطي إلغاء الرحلة البحرية.',
    ],
];
