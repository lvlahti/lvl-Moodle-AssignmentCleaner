<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner;

defined('MOODLE_INTERNAL') || die();

final class filters_test extends \advanced_testcase {
    public function test_cutoff(): void {
        $zone = new \DateTimeZone('Asia/Tehran');
        $this->assertSame(0, filters::cutoff('', $zone));
        $this->assertSame(1742416200, filters::cutoff('۱۴۰۳/۱۲/۳۰', $zone));
        $this->assertSame(1758573000, filters::cutoff('1404/07/01', $zone));
        $this->expectException(\moodle_exception::class);
        filters::cutoff('۱۴۰۴/۱۲/۳۰', $zone);
    }

    public function test_minimum(): void {
        $this->assertSame(0, filters::minimum(''));
        $this->assertSame(0, filters::minimum('۰'));
        $this->assertSame(1048576, filters::minimum('۱۰۲۴'));
        $this->assertSame(1024, filters::minimum('١'));
        $this->assertSame(1048576, filters::minimum('۱', 'mb'));
        $this->assertSame(1073741824, filters::minimum('1', 'gb'));
        $this->assertSame(0, filters::minimum('', 'gb'));
        $this->expectException(\moodle_exception::class);
        filters::minimum('-1');
    }
}
