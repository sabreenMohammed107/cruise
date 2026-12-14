<?php

/*
| رسائل الحجز (App\Mail\BookingConfirmed للضيف، App\Mail\NewBookingForTeam للفريق)، الخطوة 20.
| تُرسل بلغة الموقع التي حجز بها الضيف (bookings.locale). نفس مفاتيح lang/en/emails.php.
*/

return [
    'brand' => 'Safer Cruise',
    'tagline' => 'من :site',

    // للضيف: تأكيد الحجز
    'guest_subject' => 'تم حجز رحلتك البحرية: :ref',
    'guest_title' => 'تم حجز رحلتك البحرية',
    'guest_greeting' => 'مرحبًا :name،',
    'guest_intro' => 'شكرًا لحجزك مع Safer Cruise. استلمنا حجزك والكابينة محجوزة لك.',
    'hold_note' => 'الحجز معلّق لمدة :hours ساعة، حتى :date الساعة :time بتوقيت القاهرة. إذا لم يتم الدفع خلال هذه المدة، يُلغى الحجز تلقائيًا.',
    'next_title' => 'الخطوات التالية',
    'next_contact' => 'سيتواصل معك فريقنا خلال :hours ساعة على الرقم :phone لترتيب الدفع.',
    'next_no_online' => 'لا يوجد أي دفع عبر الإنترنت.',
    'next_documents' => 'أحضر جواز سفر صالحًا لمدة ستة أشهر على الأقل عند تسجيل الوصول.',
    'view_booking' => 'عرض حجزك',
    'questions' => 'لديك سؤال؟ راسلنا عبر واتساب.',
    // سياسة مختصرة في آخر إيميل الحجز للعميل (mail/partials/cancellation-policy، النص من config/cruise_terms.php)
    'policy_title' => 'سياسة الإلغاء والتعديل',
    'policy_changes' => 'تعديل الحجز',
    'policy_link' => 'اقرأ سياسة الإلغاء كاملة',
    'whatsapp' => 'واتساب',

    'cancelled_subject' => 'تم إلغاء حجزك :ref',
    'cancelled_title' => 'تم إلغاء حجزك',
    'cancelled_intro' => 'لم نستلم أي دفعة لهذا الحجز خلال :hours ساعة من الحجز، لذلك تم إلغاؤه تلقائيًا وإتاحة الكابينة للحجز من جديد.',
    'cancelled_again' => 'ما زلت ترغب في الإبحار؟ يمكنك الحجز من جديد في أي وقت حسب التوفر.',
    'cancelled_button' => 'احجز من جديد',
    'cancelled_paid' => 'هل دفعت بالفعل؟ راسلنا على واتساب مع إيصال الدفع وسنتابع الأمر.',
    'cancelled_intro_restored' => 'لم نستلم أي دفعة لهذا الحجز خلال :hours ساعة من استعادته، لذلك تم إلغاؤه تلقائيًا وإتاحة الكابينة للحجز من جديد.',

    // الضيف (والوكيل): استعاد فريقنا الحجز (App\Mail\BookingRestored، الخطوة 57)
    'restored_subject' => 'تمت إعادة تفعيل حجزك :ref',
    'restored_title' => 'تمت إعادة تفعيل حجزك',
    'restored_intro' => 'خبر سار: استعاد فريقنا حجزك رقم :ref. الحجز نشط من جديد بنفس الرقم المرجعي، والكابينة محجوزة لك.',
    'restored_hold_title' => 'مهلة جديدة :hours ساعة لإتمام الدفع',
    'restored_hold' => 'الحجز معلّق لك لمدة :hours ساعة من الآن، حتى :date الساعة :time بتوقيت القاهرة. يرجى إتمام الدفع قبل ذلك: إذا لم يتم الدفع، يُلغى الحجز تلقائيًا.',

    // للفريق: حجز جديد
    'team_subject' => 'حجز جديد :ref: ترتيب الدفع',
    'team_title' => 'حجز جديد :ref',
    'team_intro' => 'تواصل مع الضيف خلال :hours ساعة لترتيب دفع مبلغ :amount.',
    'booked_in' => 'لغة الحجز',
    'language_names' => ['en' => 'الإنجليزية', 'ar' => 'العربية'],
    'booked_at' => 'تاريخ الحجز',
    'account' => 'الحساب',
    'guest_checkout' => 'حجز بدون حساب',
    'open_admin' => 'فتح في لوحة التحكم',
    'call' => 'اتصال',
    'email_guest' => 'بريد',

    // تفاصيل الحجز المشتركة
    'reference' => 'رقم الحجز',
    'status' => 'الحالة',
    'confirmed' => 'مؤكد',
    'trip' => 'رحلتك',
    'trip_team' => 'الرحلة',
    'cruise' => 'الرحلة البحرية',
    'ship' => 'السفينة',
    'sailing_code' => 'موعد الإبحار',
    'departs' => 'المغادرة',
    'returns' => 'العودة',
    'duration' => 'المدة',
    'route' => 'خط السير',
    'cabins_title' => 'الكبائن والضيوف',
    // The packages of the sailing (Admin → Cruises → Packages): :name is the package name
    'package_offer' => 'كما يمكنك الإستفادة من :name',
    'cabin_n' => 'الكابينة :n',
    'travellers' => 'المسافرون',
    'primary' => 'الضيف الرئيسي',
    'born' => 'تاريخ الميلاد :date',
    'contact' => 'التواصل',
    'price_title' => 'السعر',
    'fare' => 'سعر الرحلة',
    'fees' => 'رسوم الميناء والمغادرة',
    'tax_included' => 'شامل الضريبة',
    'discount' => 'الخصم',
    'discount_code' => 'الخصم (:code)',
    // خصم يمنحه الفريق بعد الحجز (الخطوة 46)
    'admin_discount' => 'خصم خاص',
    'offer' => 'عرض: :name',
    'agent_discount' => 'عمولة الوكيل',
    'agent_saved' => 'وفّرت :amount',
    'total' => 'الإجمالي',
    'paid' => 'المدفوع',
    'due' => 'المبلغ المستحق',
    'prices_note' => 'الأسعار بالدولار الأمريكي للرحلة كاملة.',
    'prices_note_display' => 'الأسعار للرحلة كاملة بعملة :currency، بسعر 1 USD = :rate :currency يوم الحجز. المبلغ المستحق بالدولار الأمريكي: :usd.',
    'guest_currency' => 'حجز الضيف وهو يرى الأسعار بعملة :currency: :total بسعر 1 USD = :rate :currency.',

    'reset_subject' => 'إعادة تعيين كلمة مرور Safer Cruise',
    'reset_title' => 'إعادة تعيين كلمة المرور',
    'reset_intro' => 'تلقّينا طلبًا لإعادة تعيين كلمة المرور لحسابك على Safer Cruise. اضغط على الزر أدناه لاختيار كلمة مرور جديدة.',
    'reset_button' => 'اختر كلمة مرور جديدة',
    'reset_expires' => 'تنتهي صلاحية هذا الرابط خلال :minutes دقيقة.',
    'reset_ignore' => 'إذا لم تطلب ذلك، يمكنك تجاهل هذه الرسالة: ستبقى كلمة المرور كما هي.',
    'reset_footer' => 'وصلتك هذه الرسالة لأنه تم طلب إعادة تعيين كلمة المرور لحسابك على Safer Cruise.',

    // وكيل تمت الموافقة عليه: بيانات الدخول (App\Notifications\AgentApproved)
    'agent_subject' => 'حساب الوكيل الخاص بك على Safer Cruise جاهز',
    'agent_title' => 'مرحبًا بك شريكًا لنا',
    'agent_intro' => 'تمت الموافقة على طلب الوكالة الخاص بـ :company. سجّل الدخول على الموقع لترى أسعار الوكلاء على كل الرحلات وتحجز لعملائك.',
    'agent_details' => 'بيانات تسجيل الدخول',
    'agent_email' => 'البريد الإلكتروني',
    'agent_password' => 'كلمة المرور المؤقتة',
    'agent_change_password' => 'لحماية حسابك، غيّر كلمة المرور هذه بعد تسجيل الدخول: حسابي ← كلمة المرور.',
    'agent_button' => 'تسجيل الدخول',
    'agent_footer' => 'وصلتك هذه الرسالة لأنه تمت الموافقة على طلب الوكالة الخاص بك على Safer Cruise.',

    'new_account_title' => 'أهلًا بك على متن Safer Cruise: حسابك جاهز',
    'new_account_intro' => 'أنشأنا لك حسابًا بهذا البريد الإلكتروني، لتتمكن من تسجيل الدخول في أي وقت ومتابعة هذا الحجز وحالة الدفع ورحلاتك القادمة.',
    'new_account_button' => 'تسجيل الدخول إلى حسابي',
    'new_account_change_password' => 'لحماية حسابك، غيّر كلمة المرور هذه بعد تسجيل الدخول: حسابي ← كلمة المرور. نسيتها؟ استخدم "نسيت كلمة المرور؟" في صفحة تسجيل الدخول.',
    'team_account_created' => 'تم إنشاء حساب جديد مع هذا الحجز، وأُرسلت بيانات تسجيل الدخول إلى الضيف.',

    'footer_rights' => '© :year Safer. جميع الحقوق محفوظة.',
    'footer_why' => 'وصلتك هذه الرسالة لأنه تم إجراء حجز على Safer Cruise بهذا البريد الإلكتروني.',
];
