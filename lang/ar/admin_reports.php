<?php

// كلمات لوحة التحكم ← التقارير (اللوحة تُعرض بالإنجليزية حاليًا؛ الإنجليزية في lang/en/admin_reports.php). الخطوة 44: تقرير الوكلاء.
return [
    'agents' => [
        'title' => 'الوكلاء',
        'description' => 'كل وكيل مع حجوزاته وصافي مبيعاته وعمولته: من يحجز ومن لم يحجز بعد. ملف Excel بكل الوكلاء مع الإجماليات.',
        'all_time' => 'كل الفترات',

        // الفلاتر
        'activity' => 'النشاط',
        'activity_all' => 'كل الوكلاء',
        'activity_with' => 'لديهم حجوزات',
        'activity_without' => 'بدون حجوزات',
        'search' => 'بحث',
        'search_placeholder' => 'الاسم أو الوكالة أو البريد أو الهاتف',
        'table_filters' => 'فلاتر الجدول',

        // الكروت
        'kpi_agents' => 'إجمالي الوكلاء',
        'kpi_agents_hint' => 'حسابات الوكلاء المسجلة',
        'kpi_with' => 'وكلاء لديهم حجوزات',
        'kpi_with_hint' => ':percent من الوكلاء حجزوا في هذه الفترة',
        'kpi_without' => 'وكلاء بدون حجوزات',
        'kpi_without_hint' => 'لا يوجد حجز في هذه الفترة',
        'kpi_bookings' => 'حجوزات الوكلاء',
        'kpi_bookings_hint' => ':confirmed مؤكد · :cancelled ملغي',
        'kpi_revenue' => 'مبيعات الوكلاء (صافي)',
        'kpi_revenue_hint' => 'بعد العمولة، بدون الحجوزات الملغاة',
        'kpi_commission' => 'عمولة الوكلاء',
        'kpi_commission_hint' => 'بدون الحجوزات الملغاة',

        // الجدول
        'table_title' => 'الوكلاء',
        'table_note' => 'الحجوزات التي تمت في الفترة. صافي المبيعات والعمولة بدون الحجوزات الملغاة. ملف Excel يضم كل الوكلاء المطابقين مع الإجماليات.',
        'col_agent' => 'الوكيل',
        'col_agency' => 'الوكالة',
        'col_type' => 'نوع الوكيل',
        'col_email' => 'البريد الإلكتروني',
        'col_phone' => 'الهاتف',
        'col_contact' => 'البريد والهاتف',
        'col_activity' => 'النشاط',
        'col_bookings' => 'الحجوزات',
        'col_revenue' => 'صافي المبيعات',
        'col_commission' => 'العمولة',
        'col_last_booking' => 'آخر حجز',
        'col_joined' => 'تاريخ التسجيل',
        'col_dates' => 'آخر حجز · التسجيل',
        'active' => 'نشط',
        'inactive' => 'بدون حجوزات',
        'confirmed' => 'مؤكد',
        'cancelled' => 'ملغي',
        'never' => 'لم يحجز',
        'total' => 'الإجمالي',
        'total_agents' => '{1} الإجمالي: :count وكيل|[0,*] الإجمالي: :count وكلاء',
        'showing' => 'عرض :from–:to من :total وكيل',
        'none' => 'لا يوجد وكلاء مطابقون لهذه الفلاتر.',

        // Excel
        'sheet_summary' => 'الملخص',
        'sheet_agents' => 'الوكلاء',
        'key_figures' => 'الأرقام الرئيسية',
    ],
];
