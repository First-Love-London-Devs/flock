<?php

namespace App\Support\Benmp;

/**
 * The search box on the BENMP pages (web and app), as on Poimen.
 *
 * One box over every registration: name, gathering service, phone numbers,
 * amount, mode of payment and partner status. Case-insensitive and partial,
 * with spaces squashed, so "  ama   OWU " finds "Ama Owusu".
 *
 * Phone numbers are compared on their digits, whatever the spacing or
 * brackets. Europe's numbers come in many country codes, so instead of
 * Poimen's UK-only +44 handling, leading zeros (0471 ..., 0032 ...) are
 * dropped from the search and it is matched anywhere in the stored digits:
 * "0471 23 45 67" finds "+32 471 23 45 67".
 */
class BenmpSearch
{
    public const MAX_LENGTH = 100;

    private const MIN_PHONE_DIGITS = 3;

    /** @return array{raw: string, text: string, phone: ?string}|null */
    public static function prepare(?string $search): ?array
    {
        $raw = trim(mb_substr((string) $search, 0, self::MAX_LENGTH));
        $text = self::text($raw);
        if ($text === '') {
            return null;
        }

        $phone = null;
        if (preg_match('/^\+?[0-9 ().\-\/]+$/', $raw)) {
            $digits = ltrim(preg_replace('/\D/', '', $raw), '0');
            if (strlen(preg_replace('/\D/', '', $raw)) >= self::MIN_PHONE_DIGITS && $digits !== '') {
                $phone = $digits;
            }
        }

        return ['raw' => $raw, 'text' => $text, 'phone' => $phone];
    }

    /**
     * @param  array<string, string|null>  $values  the registration's searchable text
     * @param  string[]  $phones  its phone numbers
     */
    public static function matches(array $search, array $values, array $phones): bool
    {
        foreach ($values as $value) {
            if ($value !== null && $value !== '' && str_contains(self::text($value), $search['text'])) {
                return true;
            }
        }

        if ($search['phone'] !== null) {
            foreach ($phones as $phone) {
                if (str_contains(preg_replace('/\D/', '', (string) $phone), $search['phone'])) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function text(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower($value)));
    }
}
