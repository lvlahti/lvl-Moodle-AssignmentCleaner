<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_assignmentcleaner;
defined('MOODLE_INTERNAL') || die();

final class storage_test extends \advanced_testcase {
    public function test_shared_content_and_duplicates(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $record = ['contextid' => \context_system::instance()->id, 'component' => 'local_assignmentcleaner',
            'filearea' => 'sample', 'itemid' => 1, 'filepath' => '/'];
        $storage = new storage();
        $body = random_string(80);
        foreach (['one.pdf', 'two.jpg'] as $filename) {
            $file = get_file_storage()->create_file_from_string(['filename' => $filename] + $record, $body);
            $storage->add((object)['filename' => $filename, 'filesize' => 80,
                'contenthash' => $file->get_contenthash()], $filename);
        }
        $key = get_string('recoverable', 'local_assignmentcleaner');
        $result = $storage->calculate();
        $this->assertSame(display_size(80), $result['stats'][$key]);
        $this->assertSame(2, $result['duplicates'][0]['uses']);
        get_file_storage()->create_file_from_string(['filename' => 'outside.txt'] + $record, $body);
        $result = $storage->calculate();
        $this->assertSame(display_size(0), $result['stats'][$key]);
        $this->assertSame(3, $result['duplicates'][0]['total']);
    }
}
