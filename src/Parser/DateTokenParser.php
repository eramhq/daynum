<?php

declare(strict_types=1);

namespace Eram\Daynum\Parser;

use Eram\Daynum\Calendar;
use Eram\Daynum\CivilDateTime;
use Eram\Daynum\Exception\DaynumException;
use Eram\Daynum\Exception\InvalidArgumentException;
use Eram\Daynum\Exception\InvalidDateException;
use Eram\Daynum\Exception\ParseException;
use Eram\Daynum\Formatter\DigitTransliterator;
use Eram\Daynum\Internal\NameNormalizer;
use Eram\Daynum\Locale\LocaleData;
use Eram\Daynum\Locale\LocaleRegistry;

/**
 * Exact-format date/time parser backing {@see \Eram\Daynum\CalendarView::parseExact()}.
 *
 * Mirror of {@see \Eram\Daynum\Formatter\DateTokenFormatter}: takes a
 * {@see Calendar} and parses a string strictly against a PHP `date()`-style
 * format pattern, validating calendar dates, weekday agreement, and
 * conflicting repeated tokens.
 */
final class DateTokenParser
{
    /**
     * Tokens that can be parsed: each maps to a field name.
     *
     * Fixed-width tokens (m, d, H, h, i, s) consume exactly 2 digits.
     * Variable-width tokens (n, j, G, g) consume 1-2 digits greedily.
     * Name tokens (F, M, l, D) match the parse locale's month/weekday names.
     */
    private const PARSE_TOKENS = [
        'Y' => 'year',
        'm' => 'month',
        'n' => 'month',
        'F' => 'month',
        'M' => 'month',
        'l' => 'weekday',
        'D' => 'weekday',
        'd' => 'day',
        'j' => 'day',
        'H' => 'hour',
        'G' => 'hour',
        'h' => 'hour12',
        'g' => 'hour12',
        'i' => 'minute',
        's' => 'second',
        'a' => 'meridiem',
        'A' => 'meridiem',
        'P' => 'tzOffsetP',
        'p' => 'tzOffsetP',
        'O' => 'tzOffsetO',
    ];

    /** Tokens recognized by the formatter but NOT supported for parsing. */
    private const FORMAT_ONLY_TOKENS = [
        'y' => true, 'z' => true,
        'N' => true, 'w' => true,
        'W' => true, 'o' => true, 't' => true, 'L' => true,
        'T' => true, 'e' => true, 'S' => true,
        'u' => true, 'v' => true,
        'U' => true,
        'Z' => true, 'I' => true, 'r' => true,
    ];

    /**
     * AM/PM markers every parse locale accepts, on top of its own: Latin
     * am/pm, Persian ق.ظ/ب.ظ and Arabic ص/م. Value 1 means PM.
     */
    private const MERIDIEM_FALLBACKS = [
        ['am', 0], ['pm', 1],
        ['ق.ظ', 0], ['ب.ظ', 1],
        ['ص', 0], ['م', 1],
    ];

    /** @var \WeakMap<LocaleData, array<string, list<array{string, int}>|null>>|null */
    private static ?\WeakMap $nameCache = null;

    /** @var array<string, list<array{type: 'literal'|'token', value: string}>> */
    private static array $formatCache = [];

    /**
     * Parse a date/time string in the given format for `$calendar`.
     *
     * @param ?string $locale tag whose month/weekday names `F M l D` and
     *                        AM/PM markers `a A` match; defaults to `en`
     *
     * @throws ParseException on format mismatch, unsupported tokens, conflicting
     *                        tokens, or invalid date
     * @throws InvalidArgumentException on an unknown locale tag
     */
    public static function parseExact(
        Calendar $calendar,
        string $text,
        string $format,
        ?string $tzLabel = null,
        ?string $locale = null,
    ): CivilDateTime {
        $localeData = LocaleRegistry::get($locale ?? 'en');

        // Normalize non-Latin digits to ASCII
        $text = DigitTransliterator::toLatin($text);

        $parts = self::tokenizeFormat($format);
        $pos = 0;
        $fields = [];
        $isPm = null;
        $tzOffset = null;

        $partCount = count($parts);
        foreach ($parts as $idx => $part) {
            if ($part['type'] === 'literal') {
                $literal = $part['value'];
                $len = strlen($literal);
                if (substr($text, $pos, $len) !== $literal) {
                    throw ParseException::forFormat(
                        $text,
                        $format,
                        sprintf('expected literal "%s" at position %d', $literal, $pos),
                    );
                }
                $pos += $len;
                continue;
            }

            // Token extraction
            $token = $part['value'];
            $fieldName = self::PARSE_TOKENS[$token] ?? null;
            if ($fieldName === null) {
                throw ParseException::forFormat(
                    $text,
                    $format,
                    sprintf('token "%s" is not supported for parsing (format-only)', $token),
                );
            }

            if ($token === 'Y') {
                // When the next part is another token (no literal separator),
                // limit year to exactly 4 digits to avoid greedily consuming
                // the next field's digits.
                $nextIsToken = ($idx + 1 < $partCount && $parts[$idx + 1]['type'] === 'token');
                $extracted = self::extractYear($text, $pos, $nextIsToken);
                if ($extracted === null) {
                    throw ParseException::forFormat($text, $format, "expected year at position {$pos}");
                }
                self::setField($fields, 'year', $extracted['value'], $text, $format);
                $pos = $extracted['end'];
            } elseif ($token === 'a' || $token === 'A') {
                $extracted = self::extractMeridiem($text, $pos, $localeData);
                if ($extracted === null) {
                    throw ParseException::forFormat($text, $format, "expected am/pm at position {$pos}");
                }
                if ($isPm !== null && $isPm !== $extracted['value']) {
                    throw ParseException::forFormat($text, $format, sprintf(
                        'conflicting values for meridiem: %s and %s',
                        $isPm ? 'PM' : 'AM',
                        $isPm ? 'AM' : 'PM',
                    ));
                }
                $isPm = $extracted['value'];
                $pos = $extracted['end'];
            } elseif ($fieldName === 'weekday' || $token === 'F' || $token === 'M') {
                $names = $fieldName === 'weekday'
                    ? self::weekdayNames($localeData)
                    : self::monthNames($localeData, $calendar->localeFamily());
                if ($names === null) {
                    throw ParseException::forFormat($text, $format, sprintf(
                        'locale "%s" has no %s month names',
                        $localeData->tag(),
                        $calendar->localeFamily(),
                    ));
                }
                $extracted = self::extractName($text, $pos, $names);
                if ($extracted === null) {
                    throw ParseException::forFormat($text, $format, sprintf(
                        'expected a %s name for "%s" at position %d',
                        $fieldName === 'weekday' ? 'weekday' : 'month',
                        $token,
                        $pos,
                    ));
                }
                self::setField($fields, $fieldName, $extracted['value'], $text, $format);
                $pos = $extracted['end'];
            } elseif ($token === 'n' || $token === 'j' || $token === 'G' || $token === 'g') {
                // Variable-width (1-2 digit) tokens
                $nextPart = $parts[$idx + 1] ?? null;
                $nextIsToken = $nextPart !== null && $nextPart['type'] === 'token';
                if ($nextIsToken) {
                    throw ParseException::forFormat(
                        $text,
                        $format,
                        sprintf('variable-width token "%s" cannot be followed directly by another token without a literal separator', $token),
                    );
                }
                $extracted = self::extractVariableWidth($text, $pos);
                if ($extracted === null) {
                    throw ParseException::forFormat(
                        $text,
                        $format,
                        sprintf('expected 1-2 digits for "%s" at position %d', $token, $pos),
                    );
                }
                self::setField($fields, $fieldName, $extracted['value'], $text, $format);
                $pos = $extracted['end'];
            } elseif ($token === 'P' || $token === 'p') {
                $extracted = self::extractTzOffset($text, $pos, '/^[+-]\d{2}:\d{2}/', allowZ: true);
                if ($extracted === null) {
                    throw ParseException::forFormat(
                        $text,
                        $format,
                        sprintf('expected timezone offset (+HH:MM or Z) for "%s" at position %d', $token, $pos),
                    );
                }
                self::setTzOffset($tzOffset, $extracted['value'], $text, $format);
                $pos = $extracted['end'];
            } elseif ($token === 'O') {
                $extracted = self::extractTzOffset($text, $pos, '/^[+-]\d{4}/');
                if ($extracted === null) {
                    throw ParseException::forFormat(
                        $text,
                        $format,
                        sprintf('expected timezone offset (+HHMM) for "O" at position %d', $pos),
                    );
                }
                // +HHMM → +HH:MM, so `c O` with the same offset agrees.
                self::setTzOffset($tzOffset, substr_replace($extracted['value'], ':', 3, 0), $text, $format);
                $pos = $extracted['end'];
            } else {
                // Fixed 2-digit numeric token
                if ($pos + 2 > strlen($text)) {
                    throw ParseException::forFormat(
                        $text,
                        $format,
                        sprintf('expected 2 digits for "%s" at position %d, but input is too short', $token, $pos),
                    );
                }
                $digits = substr($text, $pos, 2);
                if (!ctype_digit($digits)) {
                    throw ParseException::forFormat(
                        $text,
                        $format,
                        sprintf('expected 2 digits for "%s" at position %d, got "%s"', $token, $pos, $digits),
                    );
                }
                self::setField($fields, $fieldName, (int) $digits, $text, $format);
                $pos += 2;
            }
        }

        if ($pos !== strlen($text)) {
            throw ParseException::forFormat(
                $text,
                $format,
                sprintf('trailing input after position %d: "%s"', $pos, substr($text, $pos)),
            );
        }

        // Resolve 12-hour to 24-hour (rejecting disagreement with any H/G token)
        if (isset($fields['hour12'])) {
            if ($isPm === null) {
                throw ParseException::forFormat(
                    $text,
                    $format,
                    'h token (12h) requires a/A meridiem token to resolve ambiguity',
                );
            }
            $h12 = $fields['hour12'];
            if ($h12 < 1 || $h12 > 12) {
                throw ParseException::forFormat($text, $format, "12-hour value {$h12} out of range 1-12");
            }
            self::setField($fields, 'hour', self::resolve12Hour($h12, $isPm), $text, $format);
            unset($fields['hour12']);
        }

        // Defaults
        $year = $fields['year'] ?? null;
        $month = $fields['month'] ?? null;
        $day = $fields['day'] ?? null;

        if ($year === null || $month === null || $day === null) {
            throw ParseException::forFormat(
                $text,
                $format,
                'format must include at least Y, m/n, and d/j tokens',
            );
        }

        $hour = $fields['hour'] ?? 0;
        $minute = $fields['minute'] ?? 0;
        $second = $fields['second'] ?? 0;

        if ($hour > 23 || $minute > 59 || $second > 59) {
            throw ParseException::forFormat($text, $format, sprintf(
                'time component out of range: hour=%d, minute=%d, second=%d',
                $hour,
                $minute,
                $second,
            ));
        }

        // Reject a 24-hour H/G value that contradicts an explicit a/A meridiem.
        if ($isPm !== null && isset($fields['hour']) && ($hour >= 12) !== $isPm) {
            throw ParseException::forFormat($text, $format, sprintf(
                'conflicting values for hour and meridiem: hour %d is %s, not %s',
                $hour,
                $hour >= 12 ? 'PM' : 'AM',
                $isPm ? 'PM' : 'AM',
            ));
        }

        // A parsed timezone offset overrides the $tzLabel parameter
        $parsedTz = $tzOffset ?? $tzLabel;

        // Validate via the calendar's toJdn (reuses all existing validation)
        try {
            $jdn = $calendar->toJdn($year, $month, $day);
        } catch (DaynumException $e) {
            throw ParseException::forFormat($text, $format, $e->getMessage());
        }

        if (isset($fields['weekday'])) {
            $actual = (($jdn + 1) % 7 + 7) % 7;   // PHP `w`: Sunday = 0
            if ($actual !== $fields['weekday']) {
                throw ParseException::forFormat($text, $format, sprintf(
                    'weekday "%s" does not match the date, which is a %s',
                    $localeData->weekdayName($fields['weekday']),
                    $localeData->weekdayName($actual),
                ));
            }
        }

        try {
            return new CivilDateTime($jdn, $hour * 3600 + $minute * 60 + $second, $parsedTz);
        } catch (InvalidDateException $e) {
            throw ParseException::forFormat($text, $format, $e->getMessage());
        }
    }

    /**
     * Break a format string into a sequence of literal and token parts.
     *
     * @return list<array{type: 'literal'|'token', value: string}>
     */
    private static function tokenizeFormat(string $format): array
    {
        if (isset(self::$formatCache[$format])) {
            return self::$formatCache[$format];
        }

        $parts = [];
        $len = strlen($format);
        $literal = '';

        for ($i = 0; $i < $len; $i++) {
            $ch = $format[$i];

            if ($ch === '\\') {
                // Escaped character → literal
                if ($i + 1 < $len) {
                    $literal .= $format[$i + 1];
                    $i++;
                }
                continue;
            }

            // Composite token expansion: `c` → `Y-m-d\TH:i:sP`
            if ($ch === 'c') {
                if ($literal !== '') {
                    $parts[] = ['type' => 'literal', 'value' => $literal];
                    $literal = '';
                }
                // Expand inline — the `\T` becomes a literal "T" separator
                $parts[] = ['type' => 'token', 'value' => 'Y'];
                $parts[] = ['type' => 'literal', 'value' => '-'];
                $parts[] = ['type' => 'token', 'value' => 'm'];
                $parts[] = ['type' => 'literal', 'value' => '-'];
                $parts[] = ['type' => 'token', 'value' => 'd'];
                $parts[] = ['type' => 'literal', 'value' => 'T'];
                $parts[] = ['type' => 'token', 'value' => 'H'];
                $parts[] = ['type' => 'literal', 'value' => ':'];
                $parts[] = ['type' => 'token', 'value' => 'i'];
                $parts[] = ['type' => 'literal', 'value' => ':'];
                $parts[] = ['type' => 'token', 'value' => 's'];
                $parts[] = ['type' => 'token', 'value' => 'P'];
                continue;
            }

            if (isset(self::PARSE_TOKENS[$ch]) || isset(self::FORMAT_ONLY_TOKENS[$ch])) {
                if ($literal !== '') {
                    $parts[] = ['type' => 'literal', 'value' => $literal];
                    $literal = '';
                }
                $parts[] = ['type' => 'token', 'value' => $ch];
            } else {
                $literal .= $ch;
            }
        }

        if ($literal !== '') {
            $parts[] = ['type' => 'literal', 'value' => $literal];
        }

        if (count(self::$formatCache) >= 64) {
            self::$formatCache = [];
        }

        return self::$formatCache[$format] = $parts;
    }

    /**
     * Extract a year value (optional `-` prefix, then 4+ digits).
     *
     * When $fixedWidth is true (next part is a token with no separator),
     * exactly 4 digits are consumed. Otherwise, all consecutive digits
     * are consumed (to handle years > 9999 when delimited).
     *
     * @return array{value: int, end: int}|null
     */
    private static function extractYear(string $text, int $pos, bool $fixedWidth): ?array
    {
        $negative = false;
        $p = $pos;

        if ($p < strlen($text) && $text[$p] === '-') {
            $negative = true;
            $p++;
        }

        if ($fixedWidth) {
            // Exactly 4 digits
            if ($p + 4 > strlen($text)) {
                return null;
            }
            $digits = substr($text, $p, 4);
            if (!ctype_digit($digits)) {
                return null;
            }
            $value = (int) $digits;
            $p += 4;
        } else {
            $start = $p;
            while ($p < strlen($text) && ctype_digit($text[$p])) {
                $p++;
            }
            if ($p - $start < 4) {
                return null;
            }
            $value = (int) substr($text, $start, $p - $start);
        }

        if ($negative) {
            $value = -$value;
        }

        return ['value' => $value, 'end' => $p];
    }

    /**
     * Extract an AM/PM marker: the parse locale's own (either case), or one
     * of {@see MERIDIEM_FALLBACKS}. Matches like names: case-insensitive,
     * longest first, ending at a word boundary.
     *
     * @return array{value: bool, end: int}|null  value = true for PM
     */
    private static function extractMeridiem(string $text, int $pos, LocaleData $locale): ?array
    {
        $extracted = self::extractName($text, $pos, self::meridiemNames($locale));
        return $extracted === null
            ? null
            : ['value' => $extracted['value'] === 1, 'end' => $extracted['end']];
    }

    /**
     * Normalized AM/PM markers for a locale (own + fallbacks), longest first.
     *
     * @return list<array{string, int}>
     */
    private static function meridiemNames(LocaleData $locale): array
    {
        $cache = self::$nameCache ??= new \WeakMap();
        $entry = $cache[$locale] ?? [];
        if (!isset($entry["\0meridiem"])) {
            $markers = self::MERIDIEM_FALLBACKS;
            foreach ([false, true] as $isPm) {
                foreach ([false, true] as $uppercase) {
                    $markers[] = [NameNormalizer::normalize($locale->meridiem($isPm, $uppercase)), (int) $isPm];
                }
            }
            $entry["\0meridiem"] = self::longestFirst($markers);
            $cache[$locale] = $entry;
        }
        return $entry["\0meridiem"];
    }

    /**
     * Extract a 1-or-2 digit value for variable-width tokens (n, j, G, g).
     *
     * @return array{value: int, end: int}|null
     */
    private static function extractVariableWidth(string $text, int $pos): ?array
    {
        if ($pos >= strlen($text) || !ctype_digit($text[$pos])) {
            return null;
        }
        // Greedy: take 2 digits if available
        if ($pos + 1 < strlen($text) && ctype_digit($text[$pos + 1])) {
            return ['value' => (int) substr($text, $pos, 2), 'end' => $pos + 2];
        }
        return ['value' => (int) $text[$pos], 'end' => $pos + 1];
    }

    /**
     * Extract a timezone offset matching `$regex`, with optional `Z` support.
     *
     * @return array{value: string, end: int}|null
     */
    private static function extractTzOffset(string $text, int $pos, string $regex, bool $allowZ = false): ?array
    {
        if ($allowZ && $pos < strlen($text) && $text[$pos] === 'Z') {
            return ['value' => '+00:00', 'end' => $pos + 1];
        }
        if (preg_match($regex, substr($text, $pos), $m)) {
            $raw = $m[0];
            // Real-world IANA range: -12:00 (Baker Island) to +14:00 (Kiribati)
            $sign = $raw[0];
            $h = (int) substr($raw, 1, 2);
            $min = (int) substr($raw, -2);   // +HH:MM and +HHMM both end in MM
            $maxH = $sign === '-' ? 12 : 14;
            if ($h > $maxH || $min > 59 || ($h === $maxH && $min !== 0)) {
                return null;
            }
            return ['value' => $raw, 'end' => $pos + strlen($raw)];
        }
        return null;
    }

    /**
     * Convert 12-hour + PM flag to 24-hour value.
     */
    private static function resolve12Hour(int $hour12, bool $isPm): int
    {
        if ($hour12 === 12) {
            return $isPm ? 12 : 0;
        }
        return $isPm ? $hour12 + 12 : $hour12;
    }

    /**
     * Store a parsed field, rejecting a second token that disagrees with the
     * first (e.g. `F` and `m` naming different months).
     *
     * @param array<string, int> $fields
     */
    private static function setField(array &$fields, string $name, int $value, string $text, string $format): void
    {
        if (isset($fields[$name]) && $fields[$name] !== $value) {
            throw ParseException::forFormat($text, $format, sprintf(
                'conflicting values for %s: %d and %d',
                $name,
                $fields[$name],
                $value,
            ));
        }
        $fields[$name] = $value;
    }

    /**
     * Store a parsed `+HH:MM` offset, rejecting a second offset token that
     * names a different one.
     *
     * @param-out string $tzOffset
     */
    private static function setTzOffset(?string &$tzOffset, string $value, string $text, string $format): void
    {
        if ($tzOffset !== null && $tzOffset !== $value) {
            throw ParseException::forFormat($text, $format, sprintf(
                'conflicting values for UTC offset: %s and %s',
                $tzOffset,
                $value,
            ));
        }
        $tzOffset = $value;
    }

    /**
     * Long and short month names of a locale family as [normalized name,
     * month] pairs, longest first; null when the locale lacks the family.
     *
     * @return list<array{string, int}>|null
     */
    private static function monthNames(LocaleData $locale, string $family): ?array
    {
        $cache = self::$nameCache ??= new \WeakMap();
        $entry = $cache[$locale] ?? [];
        if (!array_key_exists($family, $entry)) {
            $names = [];
            try {
                // 13 leaves room for calendars with a leap month.
                for ($m = 1; $m <= 13; $m++) {
                    $names[] = [NameNormalizer::normalize($locale->monthName($family, $m)), $m];
                    $names[] = [NameNormalizer::normalize($locale->monthNameShort($family, $m)), $m];
                }
            } catch (InvalidArgumentException) {
                // Unknown family (first call) or past the last month.
            }
            $entry[$family] = $names === [] ? null : self::longestFirst($names);
            $cache[$locale] = $entry;
        }
        return $entry[$family];
    }

    /**
     * Long and short weekday names as [normalized name, PHP `w`] pairs.
     *
     * @return list<array{string, int}>
     */
    private static function weekdayNames(LocaleData $locale): array
    {
        $cache = self::$nameCache ??= new \WeakMap();
        $entry = $cache[$locale] ?? [];
        if (!isset($entry["\0weekday"])) {
            $names = [];
            for ($w = 0; $w <= 6; $w++) {
                $names[] = [NameNormalizer::normalize($locale->weekdayName($w)), $w];
                $names[] = [NameNormalizer::normalize($locale->weekdayNameShort($w)), $w];
            }
            $entry["\0weekday"] = self::longestFirst($names);
            $cache[$locale] = $entry;
        }
        return $entry["\0weekday"];
    }

    /**
     * @param list<array{string, int}> $names
     * @return list<array{string, int}>
     */
    private static function longestFirst(array $names): array
    {
        $names = array_values(array_unique($names, SORT_REGULAR));
        usort($names, static fn(array $a, array $b): int => strlen($b[0]) <=> strlen($a[0]));
        return $names;
    }

    /**
     * Match the longest name at `$pos` that ends at a word boundary,
     * comparing normalized forms and mapping the match back to a byte
     * offset in the original text.
     *
     * @param list<array{string, int}> $names normalized, longest first
     * @return array{value: int, end: int}|null
     */
    private static function extractName(string $text, int $pos, array $names): ?array
    {
        $maxLength = strlen($names[0][0] ?? '');
        // Normalize the input one UTF-8 character at a time, recording where
        // each normalized length ends in the original text.
        $normalized = '';
        $endAt = [];
        $offset = $pos;
        $length = strlen($text);
        while (
            $offset < $length
            && strlen($normalized) < $maxLength
        ) {
            $charLength = self::utf8CharLength($text, $offset);
            $normalized .= NameNormalizer::normalize(substr($text, $offset, $charLength));
            $offset += $charLength;
            $endAt[strlen($normalized)] = $offset;
        }

        foreach ($names as [$name, $value]) {
            if ($name !== '' && str_starts_with($normalized, $name) && isset($endAt[strlen($name)])) {
                $end = $endAt[strlen($name)];
                // Swallow trailing characters that normalize away (ZWNJ,
                // ezafe, tashkeel).
                while ($end < $length) {
                    $charLength = self::utf8CharLength($text, $end);
                    if (NameNormalizer::normalize(substr($text, $end, $charLength)) !== '') {
                        break;
                    }
                    $end += $charLength;
                }
                // A name must end at a word boundary: "Aprl" is not "Apr" + "l".
                if ($end < $length
                    && preg_match('/\p{L}/u', substr($text, $end, self::utf8CharLength($text, $end))) === 1
                ) {
                    continue;
                }
                return ['value' => $value, 'end' => $end];
            }
        }
        return null;
    }

    private static function utf8CharLength(string $text, int $offset): int
    {
        $byte = ord($text[$offset]);
        return match (true) {
            $byte >= 0xF0 => 4,
            $byte >= 0xE0 => 3,
            $byte >= 0xC0 => 2,
            default => 1,
        };
    }
}
