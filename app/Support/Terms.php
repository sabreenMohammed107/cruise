<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Terms & conditions and cancellation policy in the page language, from config('cruise.terms')
 * (config/cruise_terms.php). The one reader for the terms pop-up (SC_DATA.terms + GET /terms/data), the /terms page
 * and the assistant (GetPolicies), so they always show the same text.
 */
final class Terms
{
    /**
     * Intro and cancellation table only: small enough for SC_DATA on every page. The pop-up loads the sections from
     * route terms.data when it opens.
     *
     * @return array{text: list<string>, cancellation: list<array{0: string, 1: string}>, notes: list<string>, url: string, dataUrl: string}
     */
    public static function summary(?bool $ar = null): array
    {
        $ar ??= Bi::isArabic();

        return [
            'text' => self::pick('text', $ar),
            'cancellation' => self::pick('cancellation', $ar),
            'notes' => self::pick('cancellation_notes', $ar),
            'url' => route('terms.index'),
            'dataUrl' => route('terms.data'),
        ];
    }

    /**
     * Everything: intro, numbered sections, cancellation table and its notes, date of the last update.
     *
     * @return array{text: list<string>, sections: list<array{title: string, items: list<string|array{text: string, items: list<string>}>}>, cancellation: list<array{0: string, 1: string}>, notes: list<string>, updated: ?Carbon}
     */
    public static function full(?bool $ar = null): array
    {
        $ar ??= Bi::isArabic();
        $item = fn ($i) => is_array($i) ? ['text' => $i[0], 'items' => $i[1]] : $i;

        return [
            'text' => self::pick('text', $ar),
            'sections' => array_map(fn ($s) => ['title' => $s[0], 'items' => array_map($item, $s[1])], self::pick('sections', $ar)),
            'cancellation' => self::pick('cancellation', $ar),
            'notes' => self::pick('cancellation_notes', $ar),
            'updated' => ($date = config('cruise.terms.updated')) ? Carbon::parse($date) : null,
        ];
    }

    /**
     * The short "Cancellation & modification policy" of the booking email (step 43): the cancellation table, the
     * notes picked in config email.notes, and the change rules (the first nested list of section email.changes_section,
     * "Cabins & changes to your booking"), with the link to the full policy on /terms in the same language.
     *
     * @return array{cancellation: list<array{0: string, 1: string}>, notes: list<string>, changes: ?array{text: string, items: list<string>}, url: string}
     */
    public static function emailPolicy(bool $ar): array
    {
        $pick = config('cruise.terms.email', []);
        $notes = self::pick('cancellation_notes', $ar);
        $section = self::pick('sections', $ar)[$pick['changes_section'] ?? -1] ?? null;
        $changes = null;
        foreach ($section[1] ?? [] as $item) {
            if (is_array($item)) {
                $changes = ['text' => $item[0], 'items' => $item[1]];
                break;
            }
        }

        return [
            'cancellation' => self::pick('cancellation', $ar),
            'notes' => array_values(array_intersect_key($notes, array_flip($pick['notes'] ?? []))),
            'changes' => $changes,
            'url' => route('terms.index', ['lang' => $ar ? 'ar' : 'en']).'#cancellation',
        ];
    }

    /**
     * Step 63: the cancellation policy of a booking paid by deposit, for the checkout's deposit card, the voucher and
     * the booking emails: rows [period, penalty] and the line about the balance.
     *
     * @return array{rows: list<array{0: string, 1: string}>, note: string}
     */
    public static function depositCancellation(?bool $ar = null): array
    {
        $ar ??= Bi::isArabic();
        $terms = config('cruise.terms');
        $note = ($ar ? ($terms['deposit_note_ar'] ?? null) : null) ?? $terms['deposit_note'] ?? '';

        return [
            'rows' => self::pick('deposit_cancellation', $ar),
            'note' => self::fill([$note])[0],
        ];
    }

    /** The Arabic key (…_ar) on the Arabic site when there is one, with the placeholders filled in. */
    private static function pick(string $key, bool $ar): array
    {
        $terms = config('cruise.terms');
        $value = ($ar ? ($terms[$key.'_ar'] ?? null) : null) ?? $terms[$key] ?? [];

        return self::fill($value);
    }

    private static function fill(array $value): array
    {
        $vars = [
            ':contact_hours' => (string) (int) config('cruise.payment_contact_hours'),
            ':hold_hours' => (string) (int) config('cruise.hold_hours'),
            ':deposit_percent' => rtrim(rtrim(number_format((float) config('cruise.deposit.percentage'), 2), '0'), '.'),
            ':balance_days' => (string) (int) config('cruise.deposit.balance_days'),
        ];

        array_walk_recursive($value, function (&$v) use ($vars) {
            $v = is_string($v) ? strtr($v, $vars) : $v;
        });

        return $value;
    }
}
