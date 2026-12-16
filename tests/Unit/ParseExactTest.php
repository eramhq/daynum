<?php

declare(strict_types=1);

namespace Eram\Daynum\Tests\Unit;

use Eram\Daynum\Calendar\Gregorian\GregorianView;
use Eram\Daynum\Calendar\Hijri\HijriCivilView;
use Eram\Daynum\Calendar\Hijri\HijriUmmAlQuraView;
use Eram\Daynum\Calendar\Jalali\JalaliView;
use Eram\Daynum\Exception\ParseException;
use PHPUnit\Framework\TestCase;

final class ParseExactTest extends TestCase
{
    // ─── Gregorian ───────────────────────────────────────────────────

    public function testGregorianDateOnly(): void
    {
        $i = GregorianView::parseExact('2026-04-08', 'Y-m-d');
        $g = $i->gregorian();

        $this->assertSame(2026, $g->year());
        $this->assertSame(4, $g->month());
        $this->assertSame(8, $g->day());
        $this->assertSame(0, $g->hour());
        $this->assertSame(0, $g->minute());
        $this->assertSame(0, $g->second());
    }

    public function testGregorianWithTime24h(): void
    {
        $i = GregorianView::parseExact('2026-04-08 14:30:45', 'Y-m-d H:i:s');
        $g = $i->gregorian();

        $this->assertSame(14, $g->hour());
        $this->assertSame(30, $g->minute());
        $this->assertSame(45, $g->second());
    }

    public function testGregorianWithTime12hAm(): void
    {
        $i = GregorianView::parseExact('2026-04-08 08:15:00 am', 'Y-m-d h:i:s a');
        $this->assertSame(8, $i->gregorian()->hour());
    }

    public function testGregorianWithTime12hPm(): void
    {
        $i = GregorianView::parseExact('2026-04-08 02:30:00 PM', 'Y-m-d h:i:s A');
        $this->assertSame(14, $i->gregorian()->hour());
    }

    public function testGregorianMidnight12h(): void
    {
        $i = GregorianView::parseExact('2026-04-08 12:00:00 am', 'Y-m-d h:i:s a');
        $this->assertSame(0, $i->gregorian()->hour());
    }

    public function testGregorianNoon12h(): void
    {
        $i = GregorianView::parseExact('2026-04-08 12:00:00 pm', 'Y-m-d h:i:s a');
        $this->assertSame(12, $i->gregorian()->hour());
    }

    public function testGregorianNegativeYear(): void
    {
        $i = GregorianView::parseExact('-0500-06-15', 'Y-m-d');
        $this->assertSame(-500, $i->gregorian()->year());
        $this->assertSame(6, $i->gregorian()->month());
        $this->assertSame(15, $i->gregorian()->day());
    }

    public function testGregorianLeapDay(): void
    {
        $i = GregorianView::parseExact('2024-02-29', 'Y-m-d');
        $this->assertSame(29, $i->gregorian()->day());
    }

    public function testGregorianSlashSeparator(): void
    {
        $i = GregorianView::parseExact('2026/04/08', 'Y/m/d');
        $this->assertSame(2026, $i->gregorian()->year());
    }

    public function testGregorianNoSeparator(): void
    {
        $i = GregorianView::parseExact('20260408', 'Ymd');
        $this->assertSame(2026, $i->gregorian()->year());
        $this->assertSame(4, $i->gregorian()->month());
        $this->assertSame(8, $i->gregorian()->day());
    }

    public function testTimezonePassthrough(): void
    {
        $i = GregorianView::parseExact('2026-04-08', 'Y-m-d', 'Asia/Tehran');
        $this->assertSame('Asia/Tehran', $i->tzLabel);
    }

    public function testTimezoneNullByDefault(): void
    {
        $i = GregorianView::parseExact('2026-04-08', 'Y-m-d');
        $this->assertNull($i->tzLabel);
    }

    // ─── Jalali ──────────────────────────────────────────────────────

    public function testJalaliDateOnly(): void
    {
        $i = JalaliView::parseExact('1405/01/19', 'Y/m/d');
        $j = $i->jalali();

        $this->assertSame(1405, $j->year());
        $this->assertSame(1, $j->month());
        $this->assertSame(19, $j->day());
    }

    public function testJalaliWithTime(): void
    {
        $i = JalaliView::parseExact('1405/01/19 14:30:00', 'Y/m/d H:i:s');
        $j = $i->jalali();

        $this->assertSame(14, $j->hour());
        $this->assertSame(30, $j->minute());
    }

    public function testJalaliPersianDigits(): void
    {
        $i = JalaliView::parseExact('۱۴۰۵/۰۱/۱۹', 'Y/m/d');
        $j = $i->jalali();

        $this->assertSame(1405, $j->year());
        $this->assertSame(1, $j->month());
        $this->assertSame(19, $j->day());
    }

    public function testJalaliArabicIndicDigits(): void
    {
        $i = JalaliView::parseExact('١٤٠٥/٠١/١٩', 'Y/m/d');
        $j = $i->jalali();

        $this->assertSame(1405, $j->year());
    }

    public function testJalaliLeapDay(): void
    {
        // 1403 is a Jalali leap year — Esfand 30 is valid
        $i = JalaliView::parseExact('1403/12/30', 'Y/m/d');
        $this->assertSame(30, $i->jalali()->day());
    }

    // ─── Hijri Umm al-Qura ──────────────────────────────────────────

    public function testHijriUmmAlQuraDateOnly(): void
    {
        $i = HijriUmmAlQuraView::parseExact('1447/10/21', 'Y/m/d');
        $h = $i->hijri();

        $this->assertSame(1447, $h->year());
        $this->assertSame(10, $h->month());
        $this->assertSame(21, $h->day());
    }

    // ─── Hijri Civil ─────────────────────────────────────────────────

    public function testHijriCivilDateOnly(): void
    {
        $i = HijriCivilView::parseExact('1447/10/21', 'Y/m/d');
        $h = $i->hijriCivil();

        $this->assertSame(1447, $h->year());
        $this->assertSame(10, $h->month());
        $this->assertSame(21, $h->day());
    }

    // ─── Round-trip: format → parseExact ─────────────────────────────

    public function testGregorianRoundTrip(): void
    {
        $original = \Eram\Daynum\CivilDateTime::fromGregorian(2026, 4, 8, 14, 30, 45);
        $formatted = $original->gregorian()->format('Y-m-d H:i:s');
        $parsed = GregorianView::parseExact($formatted, 'Y-m-d H:i:s');

        $this->assertTrue($original->equals($parsed));
    }

    public function testJalaliRoundTrip(): void
    {
        $original = \Eram\Daynum\CivilDateTime::fromJalali(1405, 1, 19, 8, 0, 0);
        $formatted = $original->jalali()->format('Y/m/d H:i:s');
        $parsed = JalaliView::parseExact($formatted, 'Y/m/d H:i:s');

        $this->assertTrue($original->equals($parsed));
    }

    public function testHijriRoundTrip(): void
    {
        $original = \Eram\Daynum\CivilDateTime::fromHijri(1447, 10, 21);
        $formatted = $original->hijri()->format('Y/m/d');
        $parsed = HijriUmmAlQuraView::parseExact($formatted, 'Y/m/d');

        $this->assertTrue($original->equals($parsed));
    }

    // ─── tryParseExact ─────────────────────────────────────────────────

    public function testTryParseExactReturnsCivilDateTimeForValidInput(): void
    {
        $i = GregorianView::tryParseExact('2026-04-10', 'Y-m-d');
        $this->assertNotNull($i);
        $this->assertSame(2026, $i->gregorian()->year());
    }

    public function testTryParseExactReturnsNullForInvalidFormat(): void
    {
        $this->assertNull(GregorianView::tryParseExact('not-a-date', 'Y-m-d'));
    }

    public function testTryParseExactReturnsNullForInvalidDate(): void
    {
        $this->assertNull(GregorianView::tryParseExact('2026-02-30', 'Y-m-d'));
    }

    public function testTryParseExactReturnsNullForUnsupportedToken(): void
    {
        // `y` is format-only, so this should return null
        $this->assertNull(GregorianView::tryParseExact('26-04-08', 'y-m-d'));
    }

    public function testTryParseExactPassesThroughTimezone(): void
    {
        $i = GregorianView::tryParseExact('2026-04-10', 'Y-m-d', 'UTC');
        $this->assertNotNull($i);
        $this->assertSame('UTC', $i->tzLabel);
    }

    public function testTryParseExactWorksAcrossCalendars(): void
    {
        $i = JalaliView::tryParseExact('1405/01/21', 'Y/m/d');
        $this->assertNotNull($i);
        $this->assertSame(1405, $i->jalali()->year());
    }

    // ─── Error cases ─────────────────────────────────────────────────

    public function testRejectsInvalidGregorianDate(): void
    {
        $this->expectException(ParseException::class);
        GregorianView::parseExact('2026-02-30', 'Y-m-d');
    }

    public function testRejectsInvalidJalaliDate(): void
    {
        $this->expectException(ParseException::class);
        JalaliView::parseExact('1405/13/01', 'Y/m/d');
    }

    public function testRejectsHijriOutOfRange(): void
    {
        $this->expectException(ParseException::class);
        HijriUmmAlQuraView::parseExact('1200/01/01', 'Y/m/d');
    }

    public function testRejectsFormatMismatch(): void
    {
        $this->expectException(ParseException::class);
        GregorianView::parseExact('2026/04/08', 'Y-m-d');
    }

    public function testRejectsTrailingInput(): void
    {
        $this->expectException(ParseException::class);
        GregorianView::parseExact('2026-04-08 extra', 'Y-m-d');
    }

    public function testRejectsUnsupportedToken(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('not supported for parsing');
        // `y` is format-only (2-digit year is ambiguous for parsing)
        GregorianView::parseExact('26-04-08', 'y-m-d');
    }

    public function testRejects12hWithoutMeridiem(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('requires a/A meridiem');
        GregorianView::parseExact('2026-04-08 02:30:00', 'Y-m-d h:i:s');
    }

    public function testRejectsMissingYear(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('must include at least Y');
        GregorianView::parseExact('04-08', 'm-d');
    }

    public function testRejectsTooShortInput(): void
    {
        $this->expectException(ParseException::class);
        GregorianView::parseExact('2026-04', 'Y-m-d');
    }

    public function testRejectsNonDigitInNumericField(): void
    {
        $this->expectException(ParseException::class);
        GregorianView::parseExact('2026-AB-08', 'Y-m-d');
    }

    // ─── Escaped characters in format ────────────────────────────────

    public function testEscapedTokenTreatedAsLiteral(): void
    {
        // \Y in format should match literal "Y", not the year token
        $i = GregorianView::parseExact('Y2026-04-08', '\YY-m-d');
        $this->assertSame(2026, $i->gregorian()->year());
    }

    // ─── Persian meridiem ────────────────────────────────────────────

    public function testPersianMeridiemPm(): void
    {
        $i = GregorianView::parseExact('2026-04-08 02:30:00 ب.ظ', 'Y-m-d h:i:s a');
        $this->assertSame(14, $i->gregorian()->hour());
    }

    public function testPersianMeridiemAm(): void
    {
        $i = GregorianView::parseExact('2026-04-08 08:30:00 ق.ظ', 'Y-m-d h:i:s a');
        $this->assertSame(8, $i->gregorian()->hour());
    }

    // ─── Arabic meridiem ─────────────────────────────────────────────

    public function testArabicMeridiemPm(): void
    {
        $i = GregorianView::parseExact('2026-04-08 02:30:00 م', 'Y-m-d h:i:s a');
        $this->assertSame(14, $i->gregorian()->hour());
    }

    public function testArabicMeridiemAm(): void
    {
        $i = GregorianView::parseExact('2026-04-08 08:30:00 ص', 'Y-m-d h:i:s a');
        $this->assertSame(8, $i->gregorian()->hour());
    }

    public function testArabicMeridiemRoundTrip(): void
    {
        $original = \Eram\Daynum\CivilDateTime::fromGregorian(2026, 4, 8, 14, 30, 0);
        $formatted = $original->gregorian()->withLocale('ar')->format('Y-m-d h:i:s a');
        $parsed = GregorianView::parseExact($formatted, 'Y-m-d h:i:s a');

        $this->assertSame(14, $parsed->gregorian()->hour());
        $this->assertSame(30, $parsed->gregorian()->minute());
    }

    // ─── Variable-width tokens (n, j, G, g) ─────────────────────────

    public function testVariableWidthSingleDigitMonthDay(): void
    {
        $i = GregorianView::parseExact('2026/4/8', 'Y/n/j');
        $g = $i->gregorian();
        $this->assertSame(2026, $g->year());
        $this->assertSame(4, $g->month());
        $this->assertSame(8, $g->day());
    }

    public function testVariableWidthTwoDigitMonth(): void
    {
        $i = GregorianView::parseExact('2026-12-08', 'Y-n-d');
        $g = $i->gregorian();
        $this->assertSame(12, $g->month());
        $this->assertSame(8, $g->day());
    }

    public function testVariableWidthHour24(): void
    {
        $i = GregorianView::parseExact('2026-04-08 9:05:30', 'Y-m-d G:i:s');
        $g = $i->gregorian();
        $this->assertSame(9, $g->hour());
        $this->assertSame(5, $g->minute());
        $this->assertSame(30, $g->second());
    }

    public function testVariableWidthHour12(): void
    {
        $i = GregorianView::parseExact('2026-04-08 2:30 pm', 'Y-m-d g:i a');
        $this->assertSame(14, $i->gregorian()->hour());
    }

    public function testVariableWidthRoundTrip(): void
    {
        $original = \Eram\Daynum\CivilDateTime::fromGregorian(2026, 4, 8);
        $formatted = $original->gregorian()->format('Y/n/j');
        $this->assertSame('2026/4/8', $formatted);
        $parsed = GregorianView::parseExact($formatted, 'Y/n/j');
        $this->assertTrue($original->equals($parsed));
    }

    public function testVariableWidthAmbiguousThrows(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('variable-width token');
        GregorianView::parseExact('2026048', 'Ynj');
    }

    public function testVariableWidthPersianDigits(): void
    {
        $i = JalaliView::parseExact('۱۴۰۵/۱/۱۹', 'Y/n/j');
        $j = $i->jalali();
        $this->assertSame(1405, $j->year());
        $this->assertSame(1, $j->month());
        $this->assertSame(19, $j->day());
    }

    public function testTryParseExactVariableWidthReturnsCivilDateTime(): void
    {
        $i = GregorianView::tryParseExact('2026/4/8', 'Y/n/j');
        $this->assertNotNull($i);
        $this->assertSame(4, $i->gregorian()->month());
    }

    // ─── Timezone offset parsing (P, O, c) ──────────────────────────

    public function testParsePTokenWithOffset(): void
    {
        $i = GregorianView::parseExact('2026-04-08 14:30:45+03:30', 'Y-m-d H:i:sP');
        $this->assertSame('+03:30', $i->tzLabel);
        $this->assertSame(14, $i->gregorian()->hour());
    }

    public function testParseOTokenWithOffset(): void
    {
        $i = GregorianView::parseExact('2026-04-08 14:30:45 +0330', 'Y-m-d H:i:s O');
        $this->assertSame('+03:30', $i->tzLabel);
    }

    public function testParsePTokenWithZ(): void
    {
        $i = GregorianView::parseExact('2026-04-08 14:30:45Z', 'Y-m-d H:i:sP');
        $this->assertSame('+00:00', $i->tzLabel);
    }

    public function testParsePLowercaseTokenWithZ(): void
    {
        $i = GregorianView::parseExact('2026-04-08T14:30:45Z', 'Y-m-d\TH:i:sp');
        $this->assertSame('+00:00', $i->tzLabel);
        $this->assertSame(14, $i->gregorian()->hour());
    }

    public function testParsePLowercaseTokenWithOffset(): void
    {
        $i = GregorianView::parseExact('2026-04-08 14:30:45+03:30', 'Y-m-d H:i:sp');
        $this->assertSame('+03:30', $i->tzLabel);
    }

    public function testParseCFormatRoundTrip(): void
    {
        $i = GregorianView::parseExact('2026-04-08T14:30:45+03:30', 'c');
        $g = $i->gregorian();
        $this->assertSame(2026, $g->year());
        $this->assertSame(4, $g->month());
        $this->assertSame(8, $g->day());
        $this->assertSame(14, $g->hour());
        $this->assertSame(30, $g->minute());
        $this->assertSame(45, $g->second());
        $this->assertSame('+03:30', $i->tzLabel);
    }

    public function testParseCFormatUTC(): void
    {
        $i = GregorianView::parseExact('2026-04-08T00:00:00+00:00', 'c');
        $this->assertSame('+00:00', $i->tzLabel);
    }

    public function testParsedTzOverridesParameter(): void
    {
        // $tzLabel parameter is 'UTC' but text contains +03:30
        $i = GregorianView::parseExact('2026-04-08 14:30:45+03:30', 'Y-m-d H:i:sP', 'UTC');
        $this->assertSame('+03:30', $i->tzLabel);
    }

    public function testParsedTzFallsBackToParameter(): void
    {
        // No tz token in format — $tzLabel parameter used
        $i = GregorianView::parseExact('2026-04-08', 'Y-m-d', 'UTC');
        $this->assertSame('UTC', $i->tzLabel);
    }

    // ─── Timezone offset validation ─────────────────────────────────

    public function testRejectsInvalidOffsetRange(): void
    {
        $this->expectException(ParseException::class);
        GregorianView::parseExact('2026-04-08 14:30:45+99:99', 'Y-m-d H:i:sP');
    }

    public function testRejectsOffsetHoursTooHigh(): void
    {
        $this->expectException(ParseException::class);
        GregorianView::parseExact('2026-04-08 14:30:45+15:00', 'Y-m-d H:i:sP');
    }

    public function testRejectsOffsetMinutesTooHigh(): void
    {
        $this->expectException(ParseException::class);
        GregorianView::parseExact('2026-04-08 14:30:45+00:60', 'Y-m-d H:i:sP');
    }

    public function testAcceptsMaxValidOffset(): void
    {
        $i = GregorianView::parseExact('2026-04-08 14:30:45+14:00', 'Y-m-d H:i:sP');
        $this->assertSame('+14:00', $i->tzLabel);
    }

    public function testAcceptsChathamIslandsOffset(): void
    {
        $i = GregorianView::parseExact('2026-04-08 14:30:45+13:45', 'Y-m-d H:i:sP');
        $this->assertSame('+13:45', $i->tzLabel);
    }

    public function testRejectsInvalidOFormatOffset(): void
    {
        $this->expectException(ParseException::class);
        GregorianView::parseExact('2026-04-08 14:30:45 +9999', 'Y-m-d H:i:s O');
    }

    // ─── Time component validation ──────────────────────────────────

    /**
     * @dataProvider invalidTimeProvider
     */
    public function testRejectsInvalidTimeComponent(string $input, string $format): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('time component out of range');
        GregorianView::parseExact($input, $format);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidTimeProvider(): iterable
    {
        yield 'hour 24'        => ['2026-04-08 24:00:00', 'Y-m-d H:i:s'];
        yield 'hour 25'        => ['2026-04-08 25:00:00', 'Y-m-d H:i:s'];
        yield 'hour 99'        => ['2026-04-08 99:00:00', 'Y-m-d H:i:s'];
        yield 'hour G=24'      => ['2026/4/8 24:00:00',   'Y/n/j G:i:s'];
        yield 'minute 60'      => ['2026-04-08 12:60:00', 'Y-m-d H:i:s'];
        yield 'minute 99'      => ['2026-04-08 12:99:00', 'Y-m-d H:i:s'];
        yield 'second 60'      => ['2026-04-08 12:00:60', 'Y-m-d H:i:s'];
        yield 'second 99'      => ['2026-04-08 12:00:99', 'Y-m-d H:i:s'];
        yield 'combined 22:99:99' => ['2026-04-08 22:99:99', 'Y-m-d H:i:s'];
        yield 'ISO 8601'       => ['2026-04-08T22:99:00+03:30', 'c'];
    }

    public function testAcceptsMaxValidTime(): void
    {
        $i = GregorianView::parseExact('2026-04-08 23:59:59', 'Y-m-d H:i:s');
        $g = $i->gregorian();
        $this->assertSame(23, $g->hour());
        $this->assertSame(59, $g->minute());
        $this->assertSame(59, $g->second());
    }

    public function testAcceptsMidnightTime(): void
    {
        $i = GregorianView::parseExact('2026-04-08 00:00:00', 'Y-m-d H:i:s');
        $g = $i->gregorian();
        $this->assertSame(0, $g->hour());
        $this->assertSame(0, $g->minute());
        $this->assertSame(0, $g->second());
    }

    // ─── Timezone offset +14 boundary ───────────────────────────────

    /**
     * @dataProvider invalidOffset14BoundaryProvider
     */
    public function testRejectsOffsetBeyond14Hours(string $offset): void
    {
        $this->expectException(ParseException::class);
        GregorianView::parseExact("2026-04-08 14:30:45{$offset}", 'Y-m-d H:i:sP');
    }

    /** @return iterable<string, array{string}> */
    public static function invalidOffset14BoundaryProvider(): iterable
    {
        yield '+14:01' => ['+14:01'];
        yield '+14:30' => ['+14:30'];
        yield '+14:59' => ['+14:59'];
        yield '-14:01' => ['-14:01'];
        yield '-14:00' => ['-14:00'];
        yield '-13:00' => ['-13:00'];
        yield '-12:01' => ['-12:01'];
    }

    public function testAcceptsMaxValidNegativeOffset(): void
    {
        $i = GregorianView::parseExact('2026-04-08 14:30:45-12:00', 'Y-m-d H:i:sP');
        $this->assertSame('-12:00', $i->tzLabel);
    }

    // ─── Exact rejection reasons ────────────────────────────────────

    /**
     * Each case pins the reason, not just the exception: several bugs
     * would still throw, only later and with a misleading message.
     *
     * @dataProvider rejectionProvider
     */
    public function testRejectionReason(string $text, string $format, string $reason): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage(sprintf('Cannot parse "%s" with format "%s": %s', $text, $format, $reason));
        GregorianView::parseExact($text, $format);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function rejectionProvider(): iterable
    {
        yield 'year directly before a token needs 4 digits' => [
            '15.202', 'd.Ym', 'expected year at position 3',
        ];
        yield 'token after a 4-digit year hits end of input' => [
            '15.2024', 'd.Ym', 'expected 2 digits for "m" at position 7, but input is too short',
        ];
        yield 'year missing at end of input' => ['15.01.', 'd.m.Y', 'expected year at position 6'];
        yield '3-digit year' => ['15.01.999', 'd.m.Y', 'expected year at position 6'];
        yield 'fixed-width token cut short' => [
            '2024-01-1', 'Y-m-d', 'expected 2 digits for "d" at position 8, but input is too short',
        ];
        yield 'fixed-width token not digits' => [
            '2024-01-xx', 'Y-m-d', 'expected 2 digits for "d" at position 8, got "xx"',
        ];
        yield 'trailing input' => ['2026-04-08 extra', 'Y-m-d', 'trailing input after position 10: " extra"'];
        yield 'no day token' => ['2024-01', 'Y-m', 'format must include at least Y, m/n, and d/j tokens'];
        yield 'variable-width token at end of input' => [
            '2024-01-', 'Y-m-j', 'expected 1-2 digits for "j" at position 8',
        ];
        yield 'variable-width token not a digit' => [
            '2024-01-x', 'Y-m-j', 'expected 1-2 digits for "j" at position 8',
        ];
        yield 'O does not accept Z' => [
            '2024-01-15 Z', 'Y-m-d O', 'expected timezone offset (+HHMM) for "O" at position 11',
        ];
        yield 'P at end of input' => [
            '2024-01-15', 'Y-m-dP', 'expected timezone offset (+HH:MM or Z) for "P" at position 10',
        ];
        yield 'O +1401' => ['2024-01-15 +1401', 'Y-m-d O', 'expected timezone offset (+HHMM) for "O" at position 11'];
        yield 'O -1201' => ['2024-01-15 -1201', 'Y-m-d O', 'expected timezone offset (+HHMM) for "O" at position 11'];
        yield 'O minute 60' => ['2024-01-15 +0060', 'Y-m-d O', 'expected timezone offset (+HHMM) for "O" at position 11'];
        yield 'P minute 60' => [
            '2024-01-15+05:60', 'Y-m-dP', 'expected timezone offset (+HH:MM or Z) for "P" at position 10',
        ];
        yield 'meridiem later in the text' => ['2024-01-15 10:00 xpm', 'Y-m-d h:i a', 'expected am/pm at position 17'];
        yield '12-hour value 0' => ['2024-01-15 00:00 am', 'Y-m-d h:i a', '12-hour value 0 out of range 1-12'];
        yield '12-hour value 13' => ['2024-01-15 13:00 pm', 'Y-m-d h:i a', '12-hour value 13 out of range 1-12'];
        yield 'second year token disagrees' => ['2024 2025-01-15', 'Y Y-m-d', 'conflicting values for year: 2024 and 2025'];
        yield 'second meridiem disagrees' => ['10:00 am pm', 'h:i a a', 'conflicting values for meridiem: AM and PM'];
        yield 'second meridiem disagrees, PM first' => ['10:00 PM am', 'h:i A a', 'conflicting values for meridiem: PM and AM'];
        yield 'second offset disagrees' => ['2024-01-15+03:30 +0400', 'Y-m-dP O', 'conflicting values for UTC offset: +03:30 and +04:00'];
        yield '24h and 12h hours disagree' => [
            '2026-04-08 09:03 pm', 'Y-m-d H:h a', 'conflicting values for hour: 9 and 15',
        ];
        yield '24h AM hour disagrees with PM meridiem' => [
            '2026-04-08 09:30 pm', 'Y-m-d H:i a', 'conflicting values for hour and meridiem: hour 9 is AM, not PM',
        ];
        yield '24h PM hour disagrees with AM meridiem' => [
            '2026-04-08 14:30 am', 'Y-m-d H:i a', 'conflicting values for hour and meridiem: hour 14 is PM, not AM',
        ];
    }

    // ─── Accepted edge cases ────────────────────────────────────────

    /**
     * @dataProvider acceptedProvider
     * @param array{int, int, int, int, int, int} $expected
     */
    public function testAcceptedEdgeCase(string $text, string $format, array $expected, ?string $tz = null): void
    {
        $g = GregorianView::parseExact($text, $format)->gregorian();
        $this->assertSame($expected, [$g->year(), $g->month(), $g->day(), $g->hour(), $g->minute(), $g->second()]);
        $this->assertSame($tz, $g->dateTime()->tzLabel);
    }

    /** @return iterable<string, array{0: string, 1: string, 2: array{int, int, int, int, int, int}, 3?: string}> */
    public static function acceptedProvider(): iterable
    {
        yield 'year directly before a token takes 4 digits' => ['15.202403', 'd.Ym', [2024, 3, 15, 0, 0, 0]];
        yield 'delimited year takes every digit' => ['02024-01-15', 'Y-m-d', [2024, 1, 15, 0, 0, 0]];
        yield 'negative 5-digit year' => ['-09999-01-01', 'Y-m-d', [-9999, 1, 1, 0, 0, 0]];
        // (int) "2024e1" would be 20240: the year must stop at its last digit.
        yield 'year followed by e and a digit' => ['15.01.2024e1', 'd.m.Y\\e1', [2024, 1, 15, 0, 0, 0]];
        yield 'variable-width token after a token' => ['0315.2024', 'mj.Y', [2024, 3, 15, 0, 0, 0]];
        yield 'digit literal after a variable-width token' => ['2024-01-150', 'Y-m-j0', [2024, 1, 15, 0, 0, 0]];
        yield '1 pm' => ['2024-01-15 1:05 pm', 'Y-m-d g:i a', [2024, 1, 15, 13, 5, 0]];
        yield '12-hour value 12 pm' => ['2024-01-15 12:00 PM', 'Y-m-d h:i A', [2024, 1, 15, 12, 0, 0]];
        yield 'trailing backslash is ignored' => ['2024-01-15', 'Y-m-d\\', [2024, 1, 15, 0, 0, 0]];
        yield 'escaped final character' => ['2024-01-15T', 'Y-m-d\\T', [2024, 1, 15, 0, 0, 0]];
        yield 'escapes join the literal around them' => ['2024-01-15 at 10:30', 'Y-m-d \\a\\t H:i', [2024, 1, 15, 10, 30, 0]];
        yield 'c between literals' => ['[2024-01-15T10:20:30+03:30]', '[c]', [2024, 1, 15, 10, 20, 30], '+03:30'];
        yield 'O +1400' => ['2024-01-15 +1400', 'Y-m-d O', [2024, 1, 15, 0, 0, 0], '+14:00'];
        yield 'O -1200' => ['2024-01-15 -1200', 'Y-m-d O', [2024, 1, 15, 0, 0, 0], '-12:00'];
        yield 'O minute 59' => ['2024-01-15 +0559', 'Y-m-d O', [2024, 1, 15, 0, 0, 0], '+05:59'];
        yield 'P minute 59' => ['2024-01-15+00:59', 'Y-m-dP', [2024, 1, 15, 0, 0, 0], '+00:59'];
        yield 'repeated meridiem agrees' => ['2024-01-15 1:05 pm PM', 'Y-m-d g:i a A', [2024, 1, 15, 13, 5, 0]];
        yield '24h and 12h hours agree' => ['2026-04-08 15:03 pm', 'Y-m-d H:h a', [2026, 4, 8, 15, 0, 0]];
        yield '24h AM hour agrees with AM meridiem' => ['2026-04-08 09:30 am', 'Y-m-d H:i a', [2026, 4, 8, 9, 30, 0]];
        yield '24h PM hour agrees with PM meridiem' => ['2026-04-08 14:30 pm', 'Y-m-d H:i a', [2026, 4, 8, 14, 30, 0]];
        yield 'c and O agree' => ['2024-01-15T10:20:30+03:30 +0330', 'c O', [2024, 1, 15, 10, 20, 30], '+03:30'];
        yield 'Z and +0000 agree' => ['2024-01-15Z +0000', 'Y-m-dP O', [2024, 1, 15, 0, 0, 0], '+00:00'];
    }

    public function testManyDistinctFormatsEvictCacheCleanly(): void
    {
        for ($i = 0; $i < 70; $i++) {
            $sep = sprintf('-%02d-', $i);
            $dt = GregorianView::parseExact("2026{$sep}04{$sep}08", "Y{$sep}m{$sep}d");
            $this->assertSame([2026, 4, 8], [$dt->gregorian()->year(), $dt->gregorian()->month(), $dt->gregorian()->day()]);
        }
    }
}
