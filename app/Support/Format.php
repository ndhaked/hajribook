<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** How the panel shows money, mobiles and dates (ADMIN_PANEL.md §3). */
class Format
{
    /** 123456 → "₹1,23,456" (Indian grouping). */
    public static function money(int|float|null $amount): string
    {
        $amount = (int) round((float) $amount);
        $sign = $amount < 0 ? '-' : '';
        $digits = (string) abs($amount);

        if (strlen($digits) > 3) {
            $last3 = substr($digits, -3);
            $rest = substr($digits, 0, -3);
            $digits = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;
        }

        return $sign.'₹'.$digits;
    }

    /** "9876543210" → "+91 98765 43210" */
    public static function mobile(?string $mobile): string
    {
        if (! $mobile || strlen($mobile) !== 10) {
            return (string) $mobile;
        }

        return '+91 '.substr($mobile, 0, 5).' '.substr($mobile, 5);
    }

    /** "31 Oct 2026, 4:05 pm" in IST, or "—". */
    public static function dateTime(?CarbonInterface $at): string
    {
        return $at ? $at->copy()->setTimezone('Asia/Kolkata')->format('j M Y, g:i a') : '—';
    }

    /** "31 Oct 2026", or "—". Accepts a Carbon or a "YYYY-MM-DD" string. */
    public static function date(CarbonInterface|string|null $date): string
    {
        if (! $date) {
            return '—';
        }

        return ($date instanceof CarbonInterface ? $date : Carbon::parse($date))->format('j M Y');
    }

    /** "2 days ago" */
    public static function ago(?CarbonInterface $at): string
    {
        return $at ? $at->diffForHumans() : '—';
    }
}
