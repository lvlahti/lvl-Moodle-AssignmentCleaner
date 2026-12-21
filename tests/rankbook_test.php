<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_assignmentcleaner;
defined('MOODLE_INTERNAL') || die();

final class rankbook_test extends \advanced_testcase {
    public function test_full_export_preserves_all_labels_as_text(): void {
        $this->resetAfterTest();
        $groups = array_fill_keys(report::GROUPS, []);
        foreach (range(121, 1) as $size) {
            $groups['byfile'][] = ['label' => '=1+1', 'files' => 1, 'bytes' => $size];
        }
        $path = make_request_directory() . '/usage.xlsx';
        rankbook::write($groups, $path);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path) === true);
        $this->assertStringContainsString('Vazirmatn', $zip->getFromName('xl/styles.xml'));
        $xml = $zip->getFromName('xl/worksheets/sheet4.xml');
        $this->assertStringContainsString('B5:F126', $xml);
        $this->assertSame(121, substr_count($xml, '=1+1'));
        $this->assertStringNotContainsString('<f>', $xml);
        $zip->close();
    }
}
