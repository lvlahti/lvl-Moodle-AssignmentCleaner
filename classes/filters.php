<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner;

defined('MOODLE_INTERNAL') || die();

final class filters {
    public static function digits(string $value): string {
        return strtr(trim($value), array_combine(
            preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY),
            str_split('01234567890123456789')));
    }

    public static function cutoff(string $value, \DateTimeZone $zone): int {
        $value = self::digits($value);
        if ($value === '') {
            return 0;
        }
        if (!preg_match('~^([1-9][0-9]{3})[/-]([0-9]{1,2})[/-]([0-9]{1,2})$~D', $value, $m)) {
            throw new \moodle_exception('invaliddate', 'local_assignmentcleaner');
        }
        $calendar = \IntlCalendar::createInstance('UTC', 'fa_IR@calendar=persian');
        $calendar->clear();
        $calendar->setLenient(false);
        $calendar->set((int)$m[1], (int)$m[2] - 1, (int)$m[3], 0, 0, 0);
        $time = $calendar->getTime();
        if ($time === false || $calendar->getType() !== 'persian') {
            throw new \moodle_exception('invaliddate', 'local_assignmentcleaner');
        }
        $date = gmdate('Y-m-d', (int)($time / 1000));
        return (new \DateTimeImmutable($date . ' 00:00:00', $zone))->getTimestamp();
    }

    public static function calendar(\DateTimeZone $zone): array {
        $calendar = \IntlCalendar::createInstance('UTC', 'fa_IR@calendar=persian');
        $local = new \DateTimeImmutable('now', $zone);
        $calendar->setTime(($local->getTimestamp() + $local->getOffset()) * 1000);
        $today = [$calendar->get(\IntlCalendar::FIELD_YEAR),
            $calendar->get(\IntlCalendar::FIELD_MONTH) + 1, $calendar->get(\IntlCalendar::FIELD_DAY_OF_MONTH)];
        // Derive weekdays and leap years with the same ICU calendar used for validation.
        $years = [];
        for ($year = 1300; $year <= $today[0] + 30; $year++) {
            $calendar->set($year, 0, 1, 0, 0, 0);
            $years[$year] = [$calendar->get(\IntlCalendar::FIELD_DAY_OF_WEEK) % 7,
                $calendar->getActualMaximum(\IntlCalendar::FIELD_DAY_OF_YEAR)];
        }
        return compact('today', 'years');
    }

    public static function minimum(string $value, string $unit = 'kb'): int {
        $factor = match ($unit) {
            'kb' => 1024,
            'mb' => 1024 ** 2,
            'gb' => 1024 ** 3,
            default => throw new \moodle_exception('invalidsize', 'local_assignmentcleaner'),
        };
        $value = self::digits($value);
        if ($value === '') {
            return 0;
        }
        if (!preg_match('/^[0-9]{1,12}$/D', $value) || (int)$value > intdiv(PHP_INT_MAX, $factor)) {
            throw new \moodle_exception('invalidsize', 'local_assignmentcleaner');
        }
        return (int)$value * $factor;
    }
}
