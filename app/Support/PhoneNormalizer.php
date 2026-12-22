<?php

namespace App\Support;

final class PhoneNormalizer
{
    public const EGYPTIAN_MOBILE_REGEX = '/^01[0125][0-9]{8}$/';

    public static function normalize(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }

        $arabicIndic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $western = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        $digits = str_replace($arabicIndic, $western, trim($raw));
        $digits = preg_replace('/[\s\-\(\)\.]+/', '', $digits) ?? '';

        if (str_starts_with($digits, '+20')) {
            $digits = '0' . substr($digits, 3);
        } elseif (str_starts_with($digits, '0020')) {
            $digits = '0' . substr($digits, 4);
        } elseif (str_starts_with($digits, '20') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 2);
        } elseif (preg_match('/^1[0125][0-9]{8}$/', $digits) === 1) {
            $digits = '0' . $digits;
        }

        return $digits;
    }

    public static function isValidEgyptianMobile(?string $normalized): bool
    {
        if (! $normalized) {
            return false;
        }

        return (bool) preg_match(self::EGYPTIAN_MOBILE_REGEX, $normalized);
    }

    public static function toWhatsApp(string $phone): string
    {
        $normalized = self::normalize($phone);

        if (str_starts_with($normalized, '0')) {
            return '20' . substr($normalized, 1);
        }

        return $normalized;
    }
}
