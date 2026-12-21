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

    public static function minimum(string $value): int {
        $value = self::digits($value);
        if ($value === '') {
            return 0;
        }
        if (!preg_match('/^[0-9]{1,12}$/D', $value)) {
            throw new \moodle_exception('invalidsize', 'local_assignmentcleaner');
        }
        return (int)$value * 1024;
    }
}
