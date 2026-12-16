<?php

declare(strict_types=1);

namespace Eram\Daynum\Tests\Unit\Support;

use Eram\Daynum\Calendar;
use Eram\Daynum\Calendar\AbstractCalendarView;
use Eram\Daynum\Exception\InvalidDateException;

/**
 * Synthetic lunisolar view used to verify AbstractCalendarView's variable-month
 * year path: even years have 13 months, odd years have 12, every month has 30
 * days, and supported years are 1..10.
 */
final class VariableMonthTestView extends AbstractCalendarView
{
    private static ?Calendar $calendar = null;

    protected static function calendarInstance(): Calendar
    {
        return self::$calendar ??= new class implements Calendar {
            public function toJdn(int $year, int $month, int $day): int
            {
                if ($year < 1 || $year > 10) {
                    throw InvalidDateException::forComponents('lunar-test', $year, $month, $day, 'year out of range');
                }
                $maxMonth = $this->monthsInYear($year);
                if ($month < 1 || $month > $maxMonth) {
                    throw InvalidDateException::forComponents('lunar-test', $year, $month, $day, 'month out of range');
                }
                $priorMonths = 0;
                for ($y = 1; $y < $year; $y++) {
                    $priorMonths += $this->monthsInYear($y);
                }
                return ($priorMonths + $month - 1) * 30 + ($day - 1);
            }

            public function fromJdn(int $jdn): array
            {
                $monthIndex = intdiv($jdn, 30);
                $day = ($jdn % 30) + 1;
                $year = 1;
                while ($monthIndex >= $this->monthsInYear($year)) {
                    $monthIndex -= $this->monthsInYear($year);
                    $year++;
                }
                return [$year, $monthIndex + 1, $day];
            }

            public function isLeapYear(int $year): bool
            {
                return $year % 2 === 0;
            }

            public function daysInMonth(int $year, int $month): int
            {
                return 30;
            }

            public function dayOfYear(int $year, int $month, int $day): int
            {
                return ($month - 1) * 30 + $day;
            }

            public function monthsInYear(int $year): int
            {
                return $year % 2 === 0 ? 13 : 12;
            }

            public function name(): string
            {
                return 'lunar-test';
            }

            public function localeFamily(): string
            {
                return 'gregorian';
            }

            public function supportedRange(): array
            {
                return [0, $this->toJdn(10, 13, 30)];
            }

            public function supportsYear(int $year): bool
            {
                return $year >= 1 && $year <= 10;
            }
        };
    }

    protected function defaultFormat(): string
    {
        return 'Y-m-d';
    }

    protected function hasFixedTwelveMonthYear(): bool
    {
        return false;
    }
}
