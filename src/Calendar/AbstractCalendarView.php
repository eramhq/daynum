<?php

declare(strict_types=1);

namespace Eram\Daynum\Calendar;

use Eram\Daynum\Calendar;
use Eram\Daynum\CalendarView;
use Eram\Daynum\CivilDateTime;
use Eram\Daynum\DigitScript;
use Eram\Daynum\Exception\DaynumException;
use Eram\Daynum\Exception\InvalidArgumentException;
use Eram\Daynum\Exception\InvalidDateException;
use Eram\Daynum\Exception\ParseException;
use Eram\Daynum\Exception\WeekAtBoundaryException;
use Eram\Daynum\Formatter\DateTokenFormatter;
use Eram\Daynum\Formatter\DigitTransliterator;
use Eram\Daynum\Formatter\FormatContext;
use Eram\Daynum\Internal\IntMath;
use Eram\Daynum\Locale\LocaleData;
use Eram\Daynum\Locale\LocaleRegistry;
use Eram\Daynum\Parser\DateTokenParser;
use Eram\Daynum\WeekDay;

/**
 * Shared implementation of {@see CalendarView} for calendars whose arithmetic
 * can be expressed entirely through the {@see Calendar} interface.
 *
 * Subclasses only need to supply their backing calendar singleton and their
 * default format pattern. Everything else — component accessors, formatting,
 * parsing, arithmetic, diffs — is implemented here in terms of {@see Calendar}.
 *
 * Subclasses are final and immutable; `withLocale` / `withDigits` /
 * `withDateTime` return a new instance of the same concrete type.
 */
abstract class AbstractCalendarView implements CalendarView
{
    /** @var array{0: int, 1: int, 2: int}|null */
    private ?array $ymdCache = null;

    private ?int $daysInMonthCache = null;

    private ?bool $isLeapYearCache = null;

    final protected function __construct(
        protected readonly CivilDateTime $dateTime,
        protected readonly LocaleData $locale,
        protected readonly DigitScript $digitScript,
    ) {}

    /**
     * Return the calendar singleton without constructing a view.
     * Used by {@see calendar()} and {@see parseExact()}.
     */
    abstract protected static function calendarInstance(): Calendar;

    /** Default format pattern used by `__toString()`. */
    abstract protected function defaultFormat(): string;

    /**
     * Whether every year in this calendar has exactly 12 months.
     *
     * Enables O(1) month arithmetic and diffs. Subclasses for calendars with
     * variable year lengths (e.g. Hebrew's 12-or-13-month years) should
     * override this to return `false`.
     */
    protected function hasFixedTwelveMonthYear(): bool
    {
        return true;
    }

    public function calendar(): Calendar
    {
        return static::calendarInstance();
    }

    // ─── Instance factory (used by CivilDateTime) ───────────────────────────

    /**
     * @return static
     */
    public static function of(
        CivilDateTime $dateTime,
        LocaleData|string|null $locale = null,
        DigitScript|string $digitScript = DigitScript::Latin,
    ): static {
        $resolvedLocale = $locale instanceof LocaleData ? $locale : LocaleRegistry::get($locale ?? 'en');
        return new static($dateTime, $resolvedLocale, DigitTransliterator::resolve($digitScript));
    }

    // ─── Parsing ──────────────────────────────────────────────────────

    /**
     * Parse a date/time string in the given format, returning a CivilDateTime.
     *
     * Delegates to {@see DateTokenParser::parseExact()}.
     *
     * @param ?string $locale tag whose month/weekday names `F M l D` and
     *                        AM/PM markers `a A` match; defaults to `en`
     *
     * @throws ParseException on format mismatch, unsupported tokens, or invalid date
     * @throws InvalidArgumentException on an unknown locale tag
     */
    public static function parseExact(
        string $text,
        string $format,
        ?string $tzLabel = null,
        ?string $locale = null,
    ): CivilDateTime {
        return DateTokenParser::parseExact(static::calendarInstance(), $text, $format, $tzLabel, $locale);
    }

    /**
     * Try to parse the given text; return null instead of throwing.
     *
     * Catches {@see ParseException} only — this covers all failure modes
     * because {@see parseExact()} already wraps calendar-level exceptions
     * (InvalidDateException, UmmAlQuraOutOfRangeException) in ParseException.
     */
    public static function tryParseExact(
        string $text,
        string $format,
        ?string $tzLabel = null,
        ?string $locale = null,
    ): ?CivilDateTime {
        try {
            return static::parseExact($text, $format, $tzLabel, $locale);
        } catch (ParseException) {
            return null;
        }
    }

    // ─── CalendarView interface ───────────────────────────────────────

    public function dateTime(): CivilDateTime
    {
        return $this->dateTime;
    }

    public function locale(): LocaleData
    {
        return $this->locale;
    }

    public function digitScript(): DigitScript
    {
        return $this->digitScript;
    }

    public function year(): int
    {
        return $this->ymd()[0];
    }

    public function month(): int
    {
        return $this->ymd()[1];
    }

    public function day(): int
    {
        return $this->ymd()[2];
    }

    public function hour(): int
    {
        return $this->dateTime->hour();
    }

    public function minute(): int
    {
        return $this->dateTime->minute();
    }

    public function second(): int
    {
        return $this->dateTime->second();
    }

    public function dayOfWeek(): int
    {
        // JDN 0 was a Monday. PHP's w is Sun=0..Sat=6.
        // JDN 0 (Mon) → w=1. Formula: ((jdn + 1) mod 7), normalized.
        $w = ($this->dateTime->jdn + 1) % 7;
        if ($w < 0) {
            $w += 7;
        }
        return $w;
    }

    public function dayOfWeekIso(): int
    {
        return $this->dateTime->weekDay()->value;
    }

    public function dayOfYear(): int
    {
        [$year, $month, $day] = $this->ymd();
        return $this->calendar()->dayOfYear($year, $month, $day);
    }

    public function weekOfYear(): int
    {
        // ISO 8601 week number. A week belongs to the year of its Thursday,
        // and week 1 is the one holding that year's first Thursday, so the
        // Thursday's 0-based day of year divided by 7 is the 0-based week.
        $jdn = $this->dateTime->jdn;
        $isoDow = $this->dayOfWeekIso();           // Mon=1..Sun=7
        $thursdayJdn = $jdn - $isoDow + 4;          // JDN of this week's Thursday
        $calendar = $this->calendar();

        try {
            [$thursdayYear, , ] = $calendar->fromJdn($thursdayJdn);
            $yearStart = $calendar->toJdn($thursdayYear, 1, 1);
        } catch (DaynumException $e) {
            // A sentinel `1` would collide with the real week 1 at the MIN
            // edge and be indistinguishable from the current year's week 1
            // at the MAX edge — throwing is the only non-misleading outcome.
            throw WeekAtBoundaryException::forJdn($thursdayJdn, $e);
        }

        return intdiv($thursdayJdn - $yearStart, 7) + 1;
    }

    public function weekBasedYear(): int
    {
        // ISO 8601 week-based year — the year owning the ISO week of this
        // date's Thursday. Differs from `year()` by ±1 around Jan 1 / Dec 31.
        $jdn = $this->dateTime->jdn;
        $isoDow = $this->dayOfWeekIso();
        $thursdayJdn = $jdn - $isoDow + 4;
        $calendar = $this->calendar();

        try {
            [$thursdayYear, , ] = $calendar->fromJdn($thursdayJdn);
        } catch (DaynumException $e) {
            throw WeekAtBoundaryException::forJdn($thursdayJdn, $e);
        }

        // When the Thursday falls in the view's own year, the year is
        // known-valid by construction. Only early-Jan / late-Dec dates
        // (roughly 4/365) name an adjacent year, and closed-form `fromJdn`
        // implementations (HijriCivil, Jalali, Gregorian) can return a
        // notional out-of-range one that only `toJdn` would reject. Validate
        // it by attempting its first day: any year an ISO week references
        // must itself be a valid year of this calendar.
        if ($thursdayYear !== $this->ymd()[0]) {
            try {
                $calendar->toJdn($thursdayYear, 1, 1);
            } catch (DaynumException $e) {
                throw WeekAtBoundaryException::forYear($thursdayYear, $e);
            }
        }

        return $thursdayYear;
    }

    public function isLeapYear(): bool
    {
        return $this->isLeapYearCache ??= $this->calendar()->isLeapYear($this->ymd()[0]);
    }

    public function daysInMonth(): int
    {
        if ($this->daysInMonthCache !== null) {
            return $this->daysInMonthCache;
        }
        [$year, $month] = $this->ymd();
        return $this->daysInMonthCache = $this->calendar()->daysInMonth($year, $month);
    }

    public function daysInYear(): int
    {
        $calendar = $this->calendar();
        $year = $this->year();
        $total = 0;
        $monthsInYear = $calendar->monthsInYear($year);
        for ($m = 1; $m <= $monthsInYear; $m++) {
            $total += $calendar->daysInMonth($year, $m);
        }
        return $total;
    }

    // ─── Serialization ─────────────────────────────────────────────────

    /**
     * Calendar-specific array representation.
     *
     * @return array{year: int, month: int, day: int, hour: int, minute: int, second: int, tzLabel: ?string}
     */
    public function toArray(): array
    {
        [$year, $month, $day] = $this->ymd();
        return [
            'year' => $year,
            'month' => $month,
            'day' => $day,
            'hour' => $this->hour(),
            'minute' => $this->minute(),
            'second' => $this->second(),
            'tzLabel' => $this->dateTime->tzLabel,
        ];
    }

    // ─── Formatting ───────────────────────────────────────────────────

    public function format(string $pattern): string
    {
        [$year, $month, $day] = $this->ymd();
        $calendar = $this->calendar();
        // Lazy-compute derived values only when their token actually appears
        // unescaped in `$pattern`. The `str_contains` / `strpbrk` pre-checks
        // run in C with zero allocation; if the token is absent, the
        // escape-aware scan and the underlying calculation are skipped.
        $daysInMonth   = str_contains($pattern, 't') && self::patternContainsUnescaped($pattern, 't') ? $this->daysInMonth() : 0;
        $isLeapYear    = str_contains($pattern, 'L') && self::patternContainsUnescaped($pattern, 'L') ? $this->isLeapYear() : false;
        $dayOfYear     = str_contains($pattern, 'z') && self::patternContainsUnescaped($pattern, 'z') ? $this->dayOfYear() : 0;
        $weekOfYear    = str_contains($pattern, 'W') && self::patternContainsUnescaped($pattern, 'W') ? $this->weekOfYear() : 0;
        $weekBasedYear = str_contains($pattern, 'o') && self::patternContainsUnescaped($pattern, 'o') ? $this->weekBasedYear() : 0;

        // Lazily construct DateTimeImmutable only when timezone-dependent
        // tokens are present. The DTI is passed through FormatContext so the
        // formatter can delegate timezone math to PHP.
        $dti = strpbrk($pattern, self::TZ_TOKENS) !== false
            && self::patternContainsUnescaped($pattern, self::TZ_TOKENS)
            ? $this->dateTime->toDateTimeImmutable()
            : null;

        $ctx = new FormatContext(
            locale: $this->locale,
            calendarName: $calendar->localeFamily(),
            year: $year,
            month: $month,
            day: $day,
            hour: $this->hour(),
            minute: $this->minute(),
            second: $this->second(),
            dayOfWeek: $this->dayOfWeek(),
            dayOfWeekIso: $this->dayOfWeekIso(),
            daysInMonth: $daysInMonth,
            dayOfYear: $dayOfYear,
            weekOfYear: $weekOfYear,
            weekBasedYear: $weekBasedYear,
            isLeapYear: $isLeapYear,
            tzLabel: $this->dateTime->tzLabel,
            digitScript: $this->digitScript,
            dateTimeImmutable: $dti,
        );
        return DateTokenFormatter::format($pattern, $ctx);
    }

    /** Format tokens whose output needs a DateTimeImmutable. */
    private const TZ_TOKENS = 'UOPpZIcrT';

    /**
     * Returns true if any character of `$tokens` appears unescaped in
     * `$pattern`. A backslash escapes the next character, so `\W` does not
     * count as a `W`. Runs in O(n) with no regex — roughly 20 ns per short
     * pattern.
     */
    private static function patternContainsUnescaped(string $pattern, string $tokens): bool
    {
        $len = strlen($pattern);
        for ($i = 0; $i < $len; $i++) {
            if ($pattern[$i] === '\\') {
                $i++;
                continue;
            }
            if (str_contains($tokens, $pattern[$i])) {
                return true;
            }
        }
        return false;
    }

    public function __toString(): string
    {
        return $this->format($this->defaultFormat());
    }

    public function withLocale(LocaleData|string $locale): static
    {
        $resolved = $locale instanceof LocaleData ? $locale : LocaleRegistry::get($locale);
        return new static($this->dateTime, $resolved, $this->digitScript);
    }

    public function withDigits(DigitScript|string $script): static
    {
        return new static($this->dateTime, $this->locale, DigitTransliterator::resolve($script));
    }

    public function withDateTime(CivilDateTime $dateTime): static
    {
        return new static($dateTime, $this->locale, $this->digitScript);
    }

    // ─── Arithmetic ───────────────────────────────────────────────────

    public function addDays(int $days): CivilDateTime
    {
        return $this->dateTime->withJdn($this->dateTime->jdn + $days);
    }

    public function subDays(int $days): CivilDateTime
    {
        return $this->addDays(-$days);
    }

    public function addMonths(int $months): CivilDateTime
    {
        [$year, $month, $day] = $this->ymd();
        $calendar = $this->calendar();

        if ($this->hasFixedTwelveMonthYear()) {
            // Split off whole years first so extreme inputs (even PHP_INT_MAX /
            // PHP_INT_MIN) stay inside 64-bit integer bounds and execute in O(1).
            $yearDelta = intdiv($months, 12);
            $monthOffset = ($month - 1) + ($months % 12);
            $yearAdjust = IntMath::floorDiv($monthOffset, 12);
            $month = ($monthOffset - $yearAdjust * 12) + 1;
            $year += $yearDelta + $yearAdjust;
        } else {
            [$year, $month] = self::walkVariableMonths($calendar, $year, $month, $months);
        }

        if (!$calendar->supportsYear($year)) {
            return $this->dateTime->withJdn($calendar->toJdn($year, $month, 1));
        }

        $dim = $calendar->daysInMonth($year, $month);
        $newDay = min($day, $dim);
        return $this->dateTime->withJdn($calendar->toJdn($year, $month, $newDay));
    }

    public function subMonths(int $months): CivilDateTime
    {
        return $this->addMonths(-$months);
    }

    public function addYears(int $years): CivilDateTime
    {
        [$year, $month, $day] = $this->ymd();
        $newYear = $year + $years;
        $calendar = $this->calendar();
        if (!$calendar->supportsYear($newYear)) {
            return $this->dateTime->withJdn($calendar->toJdn($newYear, $month, 1));
        }
        $dim = $calendar->daysInMonth($newYear, $month);
        $newDay = min($day, $dim);
        return $this->dateTime->withJdn($calendar->toJdn($newYear, $month, $newDay));
    }

    public function subYears(int $years): CivilDateTime
    {
        return $this->addYears(-$years);
    }

    public function startOfMonth(): CivilDateTime
    {
        [$year, $month] = $this->ymd();
        return $this->dateTime->withJdn($this->calendar()->toJdn($year, $month, 1));
    }

    public function endOfMonth(): CivilDateTime
    {
        [$year, $month] = $this->ymd();
        return $this->dateTime->withJdn(
            $this->calendar()->toJdn($year, $month, $this->daysInMonth()),
        );
    }

    /**
     * The same date-time with some parts replaced, in this view's calendar.
     * Parts left out (null) keep their current value; the result is
     * validated like a constructor call, so nothing is clamped.
     *
     *     $d->jalali()->with(day: 1);            // first of the month
     *     $d->jalali()->with(month: 7, day: 1);  // 1 Mehr, same year
     *     $d->gregorian()->with(hour: 9, minute: 0, second: 0);
     *
     * @throws InvalidDateException if the resulting date or time is invalid
     *         (e.g. `with(day: 31)` in a 30-day month)
     */
    public function with(
        ?int $year = null,
        ?int $month = null,
        ?int $day = null,
        ?int $hour = null,
        ?int $minute = null,
        ?int $second = null,
    ): CivilDateTime {
        [$curYear, $curMonth, $curDay] = $this->ymd();
        $jdn = $this->calendar()->toJdn($year ?? $curYear, $month ?? $curMonth, $day ?? $curDay);

        return $this->dateTime
            ->withJdn($jdn)
            ->withTime($hour ?? $this->hour(), $minute ?? $this->minute(), $second ?? $this->second());
    }

    /** Quarter of the calendar year, 1–4 (months 1–3 are quarter 1). */
    public function quarter(): int
    {
        return intdiv($this->month() - 1, 3) + 1;
    }

    /** First day of this quarter, time of day kept (like `startOfMonth()`). */
    public function startOfQuarter(): CivilDateTime
    {
        $firstMonth = ($this->quarter() - 1) * 3 + 1;
        return $this->dateTime->withJdn($this->calendar()->toJdn($this->year(), $firstMonth, 1));
    }

    /** Last day of this quarter, time of day kept. */
    public function endOfQuarter(): CivilDateTime
    {
        $year = $this->year();
        $lastMonth = $this->quarter() * 3;
        $lastDay = $this->calendar()->daysInMonth($year, $lastMonth);
        return $this->dateTime->withJdn($this->calendar()->toJdn($year, $lastMonth, $lastDay));
    }

    public function startOfYear(): CivilDateTime
    {
        return $this->dateTime->withJdn($this->calendar()->toJdn($this->year(), 1, 1));
    }

    public function endOfYear(): CivilDateTime
    {
        $year = $this->year();
        $calendar = $this->calendar();
        $lastMonth = $calendar->monthsInYear($year);
        $lastDay = $calendar->daysInMonth($year, $lastMonth);
        return $this->dateTime->withJdn($calendar->toJdn($year, $lastMonth, $lastDay));
    }

    public function startOfWeek(WeekDay|int|null $weekStart = null): CivilDateTime
    {
        $weekStart ??= $this->locale->firstDayOfWeek();
        $weekStart = $weekStart instanceof WeekDay ? $weekStart->value : $weekStart;
        if ($weekStart < 1 || $weekStart > 7) {
            throw new InvalidArgumentException("weekStart must be in [1, 7]; got {$weekStart}.");
        }
        $isoDow = $this->dayOfWeekIso(); // Mon=1..Sun=7
        $offset = ($isoDow - $weekStart + 7) % 7;
        return $this->dateTime->withJdn($this->dateTime->jdn - $offset);
    }

    public function endOfWeek(WeekDay|int|null $weekStart = null): CivilDateTime
    {
        $startJdn = $this->startOfWeek($weekStart)->jdn;
        return $this->dateTime->withJdn($startJdn + 6);
    }

    public function weekDay(): WeekDay
    {
        return $this->dateTime->weekDay();
    }

    public function isWeekend(): bool
    {
        return in_array($this->weekDay(), $this->locale->weekendDays(), true);
    }

    public function isWeekday(): bool
    {
        return !$this->isWeekend();
    }

    public function isInSupportedRange(): bool
    {
        [$min, $max] = $this->calendar()->supportedRange();
        return $this->dateTime->jdn >= $min && $this->dateTime->jdn <= $max;
    }

    public function diffInMonths(CivilDateTime $other): int
    {
        $calendar = $this->calendar();
        [$y1, $m1, $d1] = $this->ymd();
        [$y2, $m2, $d2] = $calendar->fromJdn($other->jdn);

        $months = ($this->hasFixedTwelveMonthYear()
            ? ($y1 - $y2) * 12
            : self::monthsBetween($calendar, $y2, $y1)) + ($m1 - $m2);
        // Pull back one month if the day-of-month hasn't been reached yet in the
        // trailing direction, so that diffing (e.g.) 2026-03-15 ↔ 2026-04-14
        // returns 0, not 1.
        if ($months > 0 && $d1 < $d2) {
            $months--;
        } elseif ($months < 0 && $d1 > $d2) {
            $months++;
        }
        return $months;
    }

    public function diffInYears(CivilDateTime $other): int
    {
        $calendar = $this->calendar();
        [$y1, $m1, $d1] = $this->ymd();
        [$y2, $m2, $d2] = $calendar->fromJdn($other->jdn);

        $years = $y1 - $y2;

        if ($years > 0) {
            if ($m1 < $m2 || ($m1 === $m2 && $d1 < $d2)) {
                $years--;
            }
        } elseif ($years < 0) {
            if ($m1 > $m2 || ($m1 === $m2 && $d1 > $d2)) {
                $years++;
            }
        }

        return $years;
    }

    // ─── Relative time ────────────────────────────────────────────────

    public function diffForHumans(CivilDateTime $other): string
    {
        $seconds = $this->dateTime->diffInSeconds($other);
        if ($seconds === 0) {
            return $this->locale->relativeTimeNow();
        }
        [$value, $unit] = $this->largestWholeUnit($other, abs($seconds));

        return DigitTransliterator::toScript(
            $this->locale->relativeTime($value, $unit, $seconds > 0),
            $this->digitScript,
        );
    }

    public function ago(): string
    {
        return $this->diffForHumans(CivilDateTime::now($this->dateTime->tzLabel));
    }

    /**
     * @return array{int, string} [count, unit]
     */
    private function largestWholeUnit(CivilDateTime $other, int $seconds): array
    {
        // No calendar's month is shorter than 28 days, so closer dates can
        // skip the (comparatively costly) calendar diffs.
        if (abs($this->dateTime->diffInDays($other)) >= 28) {
            $years = $this->wholeUnitsElapsed($other, $this->diffInYears($other), 'addYears');
            if ($years > 0) {
                return [$years, 'year'];
            }
            $months = $this->wholeUnitsElapsed($other, $this->diffInMonths($other), 'addMonths');
            if ($months > 0) {
                return [$months, 'month'];
            }
        }

        return match (true) {
            $seconds >= 86400 * 7 => [intdiv($seconds, 86400 * 7), 'week'],
            $seconds >= 86400     => [intdiv($seconds, 86400), 'day'],
            $seconds >= 3600      => [intdiv($seconds, 3600), 'hour'],
            $seconds >= 60        => [intdiv($seconds, 60), 'minute'],
            default               => [$seconds, 'second'],
        };
    }

    /**
     * `diffInMonths` / `diffInYears` compare dates only. For relative time
     * the time of day matters too: Feb 1 00:30 → Mar 1 00:00 is not yet a
     * whole month. Step `$other` forward by the date-based count and back
     * off by one if that overshoots this value.
     *
     * @param 'addMonths'|'addYears' $add
     * @return int absolute count
     */
    private function wholeUnitsElapsed(CivilDateTime $other, int $count, string $add): int
    {
        $direction = $count <=> 0;
        $anchor = static::of($other)->{$add}($count);
        // Overshooting means the anchor lies past this value in the
        // direction of travel.
        if (CivilDateTime::compare($anchor, $this->dateTime) === $direction) {
            $count -= $direction;
        }
        return abs($count);
    }

    // ─── Internals ────────────────────────────────────────────────────

    /**
     * Walk year-by-year for calendars whose month count varies across years.
     * Stops as soon as `$year` leaves the calendar's supported range so huge
     * offsets cannot hang the process.
     *
     * @return array{0: int, 1: int} [year, month]
     */
    private static function walkVariableMonths(Calendar $calendar, int $year, int $month, int $months): array
    {
        if ($months >= 0) {
            while (true) {
                $monthsInYear = $calendar->monthsInYear($year);
                if ($month + $months <= $monthsInYear) {
                    $month += $months;
                    break;
                }
                $months -= ($monthsInYear - $month + 1);
                $year++;
                $month = 1;
                if (!$calendar->supportsYear($year)) {
                    break;
                }
            }
        } else {
            while (true) {
                if ($month + $months >= 1) {
                    $month += $months;
                    break;
                }
                $months += $month;
                $year--;
                if (!$calendar->supportsYear($year)) {
                    $month = 1;
                    break;
                }
                $month = $calendar->monthsInYear($year);
            }
        }

        return [$year, $month];
    }

    /**
     * Months from the start of `$fromYear` to the start of `$toYear`
     * (negative when `$toYear` is earlier). Walks `monthsInYear()` the same
     * way {@see walkVariableMonths()} does, so the two stay inverse for
     * calendars whose year length varies.
     */
    private static function monthsBetween(Calendar $calendar, int $fromYear, int $toYear): int
    {
        $total = 0;
        for ($y = min($fromYear, $toYear); $y < max($fromYear, $toYear); $y++) {
            $total += $calendar->monthsInYear($y);
        }
        return $toYear >= $fromYear ? $total : -$total;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function ymd(): array
    {
        return $this->ymdCache ??= $this->calendar()->fromJdn($this->dateTime->jdn);
    }
}
