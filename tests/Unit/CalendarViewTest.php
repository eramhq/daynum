<?php

declare(strict_types=1);

namespace Eram\Daynum\Tests\Unit;

use Eram\Daynum\Calendar\Gregorian\GregorianView;
use Eram\Daynum\Calendar\Jalali\JalaliView;
use Eram\Daynum\CalendarView;
use Eram\Daynum\CivilDateTime;
use Eram\Daynum\DigitScript;
use Eram\Daynum\Exception\InvalidDateException;
use Eram\Daynum\Exception\UmmAlQuraOutOfRangeException;
use Eram\Daynum\Locale\PersianLocale;
use Eram\Daynum\Tests\Unit\Support\VariableMonthTestView;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stringable;

/**
 * View behaviour shared by every calendar through AbstractCalendarView.
 */
final class CalendarViewTest extends TestCase
{
    public function testOfUsesTheGivenLocale(): void
    {
        $view = GregorianView::of(CivilDateTime::fromGregorian(2026, 1, 5), 'fa');
        $this->assertSame('ژانویهٔ', $view->format('F'));
    }

    public function testOfDefaultsToEnglish(): void
    {
        $view = GregorianView::of(CivilDateTime::fromGregorian(2026, 1, 5));
        $this->assertSame('January', $view->format('F'));
    }

    /**
     * Each timezone token on its own, and all of them together, must get the
     * DateTimeImmutable the formatter delegates to.
     */
    #[DataProvider('timezonePatternProvider')]
    public function testTimezoneTokensMatchDateTimeImmutable(string $pattern): void
    {
        $expected = (new \DateTimeImmutable('@1704067200'))
            ->setTimezone(new \DateTimeZone('Asia/Tehran'))
            ->format($pattern);

        $this->assertSame(
            $expected,
            CivilDateTime::fromTimestamp(1704067200, 'Asia/Tehran')->gregorian()->format($pattern),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function timezonePatternProvider(): iterable
    {
        foreach (['U', 'O', 'P', 'p', 'Z', 'I', 'c', 'r', 'T'] as $token) {
            yield $token => [$token];
        }
        yield 'all together' => ['U O P p Z I c r T'];
    }

    public function testAddMonthsLandingOnTheLastMonth(): void
    {
        $g = CivilDateTime::fromGregorian(2026, 1, 31)->gregorian()->addMonths(11)->gregorian();
        $this->assertSame([2026, 12, 31], [$g->year(), $g->month(), $g->day()]);
    }

    public function testStartOfMonthIsDayOne(): void
    {
        $g = CivilDateTime::fromGregorian(2026, 5, 17, 9, 30)->gregorian()->startOfMonth()->gregorian();
        $this->assertSame([2026, 5, 1, 9, 30], [$g->year(), $g->month(), $g->day(), $g->hour(), $g->minute()]);
    }

    public function testCalendarViewImplementsStringableAndExposesLocaleDigitsAndWithDateTime(): void
    {
        $d1 = CivilDateTime::fromJalali(1405, 1, 19);
        $view = $d1->jalali()->withLocale('fa')->withDigits(DigitScript::Persian);

        $this->assertInstanceOf(CalendarView::class, $view);
        $this->assertInstanceOf(Stringable::class, $view);
        $this->assertSame('fa', $view->locale()->tag());
        $this->assertSame(DigitScript::Persian, $view->digitScript());
        $this->assertSame('۱۴۰۵/۰۱/۱۹', (string) $view);

        // Reuse view settings with a new CivilDateTime
        $d2 = $view->addMonths(1);
        $reused = $view->withDateTime($d2);
        $this->assertSame('fa', $reused->locale()->tag());
        $this->assertSame(DigitScript::Persian, $reused->digitScript());
        $this->assertSame('۱۴۰۵/۰۲/۱۹', $reused->format('Y/m/d'));

        // LocaleData instance accepted by withLocale() and of()
        $persian = new PersianLocale();
        $this->assertSame($persian, $d1->jalali()->withLocale($persian)->locale());
        $this->assertSame($persian, JalaliView::of($d1, $persian, DigitScript::Arabic)->locale());
        $this->assertSame(DigitScript::Arabic, JalaliView::of($d1, $persian, DigitScript::Arabic)->digitScript());
    }

    /**
     * Huge month/year offsets must fail in O(1) without looping millions of times.
     */
    #[DataProvider('hugeMonthOffsetProvider')]
    public function testAddMonthsWithExtremeOffsetFailsImmediately(int $months): void
    {
        $this->expectException(InvalidDateException::class);
        CivilDateTime::fromGregorian(2026, 4, 8)->gregorian()->addMonths($months);
    }

    /** @return iterable<string, array{int}> */
    public static function hugeMonthOffsetProvider(): iterable
    {
        yield '+1 billion' => [1_000_000_000];
        yield '-1 billion' => [-1_000_000_000];
        yield 'PHP_INT_MAX' => [PHP_INT_MAX];
        yield 'PHP_INT_MIN' => [PHP_INT_MIN];
    }

    public function testAddMonthsExtremeOffsetOnUmmAlQuraThrowsOutOfRange(): void
    {
        $this->expectException(UmmAlQuraOutOfRangeException::class);
        CivilDateTime::fromHijri(1447, 10, 21)->hijri()->addMonths(1_000_000_000);
    }

    public function testAddYearsExtremeOffsetFailsImmediately(): void
    {
        $this->expectException(InvalidDateException::class);
        CivilDateTime::fromJalali(1405, 12, 29)->jalali()->addYears(1_000_000);
    }

    public function testVariableMonthYearCalendarArithmeticAndDiffs(): void
    {
        $calendar = VariableMonthTestView::of(new CivilDateTime(0))->calendar();

        // Year 2 has 13 months: 2-12-15 + 1 month = 2-13-15; + 2 months = 3-01-15
        $y2m12 = new CivilDateTime($calendar->toJdn(2, 12, 15));
        $v = VariableMonthTestView::of($y2m12);
        $this->assertSame([2, 13, 15], $calendar->fromJdn($v->addMonths(1)->jdn));
        $this->assertSame([3, 1, 15], $calendar->fromJdn($v->addMonths(2)->jdn));
        $this->assertSame([1, 12, 15], $calendar->fromJdn($v->subMonths(12)->jdn));

        // Backward from year 3 month 1 lands on year 2 month 13
        $y3m1 = new CivilDateTime($calendar->toJdn(3, 1, 15));
        $v3 = VariableMonthTestView::of($y3m1);
        $this->assertSame([2, 13, 15], $calendar->fromJdn($v3->subMonths(1)->jdn));
        // diffInMonths across 13-month year 2 is 13 (year 2 has 13 months)
        $this->assertSame(13, $v3->diffInMonths(new CivilDateTime($calendar->toJdn(2, 1, 15))));
        $this->assertSame(-13, VariableMonthTestView::of(new CivilDateTime($calendar->toJdn(2, 1, 15)))->diffInMonths($y3m1));

        // Huge offsets stop as soon as year leaves supportedRange
        try {
            $v->addMonths(1_000_000_000);
            $this->fail('Expected InvalidDateException for huge forward offset');
        } catch (InvalidDateException) {
            $this->addToAssertionCount(1);
        }

        try {
            $v->addMonths(-1_000_000_000);
            $this->fail('Expected InvalidDateException for huge backward offset');
        } catch (InvalidDateException) {
            $this->addToAssertionCount(1);
        }
    }
}
