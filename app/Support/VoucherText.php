<?php

namespace App\Support;

use App\Models\ItineraryDay;

/**
 * Text typed in the admin, made even for the voucher (booking/confirmation.blade.php), so Arabic and numbers sit
 * well together on the page and in its PDF:
 *   - Arabic-Indic digits (٠-٩, ۰-۹) as Western digits, like the rest of the site ("٢٢ ديسمبر ٢٠٢٦" → "22 ديسمبر 2026");
 *   - times as HH:MM ("6:00" → "06:00", "06:000" → "06:00"), a range with one dash: "10:00 – 16:00";
 *   - a day's time label in Arabic when only the English one was filled: "Full day" → "يوم كامل",
 *     "Arrives 07:00" → "الوصول 07:00", "Departs 20:00" → "المغادرة 20:00".
 * Only how it is shown: the saved text is not changed.
 */
final class VoucherText
{
    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function clean(?string $text): string
    {
        $text = strtr(trim((string) $text), self::DIGITS);
        // HH:MM: two-digit hour, minutes cut to two digits ("06:000" typed with a 0 too many). The Arabic "٫" and a dot
        // are not taken as the colon: "1.5" is not a time.
        $text = preg_replace_callback('/(?<![\d:])(\d{1,2})\s*:\s*(\d{2})\d*(?![\d:])/u',
            fn ($m) => sprintf('%02d:%s', (int) $m[1], $m[2]), $text);
        // A time range: one en dash with a space on each side
        $text = preg_replace('/(\d{2}:\d{2})\s*[-–—~]+\s*(\d{2}:\d{2})/u', '$1 – $2', $text);

        return preg_replace('/[ \t]{2,}/u', ' ', $text);
    }

    /** The day's time label in the page language, cleaned; English-only labels said in Arabic on Arabic pages. */
    public static function timeLabel(ItineraryDay $day): string
    {
        $label = self::clean($day->tr('time_label'));
        if ($label === '' || ! Bi::isArabic() || filled($day->time_label_ar)) {
            return $label;
        }

        return match (true) {
            (bool) preg_match('/^full[\s-]*day$/iu', $label) => __('site.confirmation.time_full_day'),
            (bool) preg_match('/^arriv(?:es|al|e)\b\s*(.*)$/iu', $label, $m) => trim(__('site.confirmation.time_arrives', ['time' => $m[1]])),
            (bool) preg_match('/^depart(?:s|ure)?\b\s*(.*)$/iu', $label, $m) => trim(__('site.confirmation.time_departs', ['time' => $m[1]])),
            default => $label,
        };
    }
}
