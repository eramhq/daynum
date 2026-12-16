---
title: "آشنایی با Daynum"
description: "انتخاب تقویم و پیدا کردن راهنمای مناسب برای کار شما."
---
# آشنایی با Daynum

Daynum یک کتابخانه تغییرناپذیر PHP برای تبدیل، نمایش و محاسبه تاریخ در تقویم میلادی، شمسی و دو نوع تقویم قمری است. به PHP 8.1 یا بالاتر نیاز دارد، وابستگی Composer برای اجرا ندارد و بدون `ext-intl` کار می‌کند.

## وضعیت انتشار

این راهنماها همراه نسخه [v1.0.0-beta.5](https://github.com/eramhq/daynum/releases/tag/v1.0.0-beta.5) به تاریخ ۱۶ دسامبر ۲۰۲۶ هستند. این نسخه آزمایشی است و هنوز نسخه پایدار 1.0 نیست. در این نسخه enum `DigitScript`، تکمیل رابط `CalendarView` (`Stringable`، `parseExact()`، `locale()`، `digitScript()`، `withDateTime()`)، getterهای مستقل از تقویم روی `CivilDateTime`، متد `LocaleRegistry::reset()`، تفکیک `DateTokenParser`، محاسبه O(1) و امن ماه‌ها و بهبودهای کارایی و parsing قرار دارند. [changelog نسخه](../../CHANGELOG.md#100-beta5--2026-12-16) را ببینید.

## از کجا شروع کنیم

- [نصب و اجرای اولین مثال](getting-started.md).
- [آشنایی با مقدار تاریخ، view و تبدیل تقویم](concepts.md).
- [نمایش تاریخ با زبان دلخواه](formatting.md) یا [خواندن ورودی کاربر](parsing.md).
- [اضافه کردن ماه، مقایسه تاریخ و پیدا کردن ابتدا و انتهای بازه](arithmetic.md).
- [تبدیل منطقه زمانی و محاسبه زمان سپری‌شده](timezones.md).
- [ذخیره تاریخ](serialization.md)، [مدیریت خطا](exceptions.md) و [مثال‌های کاربردی](cookbook.md).
- [مهاجرت از morilog/jalali](migration-from-morilog-jalali.md)، [مرجع API](api-reference.md) و [الگوریتم‌ها و محدودیت‌ها](algorithms-and-attribution.md).

## انتخاب تقویم

| تقویم | متدهای ساخت و نمایش | سال‌های مجاز برای ساخت تاریخ |
|---|---|---|
| [میلادی](calendars/gregorian.md) | `fromGregorian()` / `gregorian()` | -9999 تا 9999، شامل سال صفر |
| [شمسی](calendars/jalali.md) | `fromJalali()` / `jalali()` | 1 تا 3177 |
| [قمری ام‌القری](calendars/hijri-umm-al-qura.md) | `fromHijri()` / `hijri()` | 1300 تا 1600 قمری |
| [قمری محاسباتی](calendars/hijri-civil.md) | `fromHijriCivil()` / `hijriCivil()` | 1 تا 9666 قمری |

`CivilDateTime` روز، ساعت محلی و یک برچسب اختیاری منطقه زمانی را نگه می‌دارد. تبدیل تقویم، ساعت و این برچسب را حفظ می‌کند و زمان یک لحظه را به منطقه زمانی دیگری تبدیل نمی‌کند. برای این کار از `DateTimeImmutable` در PHP یا timestamp استفاده کنید؛ جزئیات در [راهنمای منطقه زمانی](timezones.md) آمده است.
