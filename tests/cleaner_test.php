<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner;

defined('MOODLE_INTERNAL') || die();

final class cleaner_test extends \advanced_testcase {
    public function test_selected_area_only(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $assign = $generator->create_module('assign', ['course' => $course->id]);
        $context = \context_module::instance($assign->cmid);
        $id = $DB->insert_record('assign_submission', [
            'assignment' => $assign->id, 'userid' => $user->id, 'status' => 'submitted',
            'latest' => 1, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $DB->insert_record('assignsubmission_file', ['assignment' => $assign->id, 'submission' => $id, 'numfiles' => 2]);
        $fs = get_file_storage();
        foreach (['one.pdf', 'two.txt'] as $name) {
            $fs->create_file_from_string(['contextid' => $context->id, 'component' => 'assignsubmission_file',
                'filearea' => 'submission_files', 'itemid' => $id, 'filepath' => '/', 'filename' => $name], 'sample');
        }
        $filter = ['courses' => [$course->id], 'types' => ['uploads'],
            'mode' => 'draft', 'before' => 0, 'minimum' => 0, 'exclude' => ['txt']];
        $this->assertSame(0, cleaner::scan($filter)['count']);
        $filter['mode'] = 'all';
        $rows = cleaner::scan($filter);
        $this->assertSame(1, $rows['files']);
        $this->assertEquals(1, cleaner::remove($filter, $rows['snapshot']));
        $this->assertSame(0, cleaner::scan($filter)['count']);
        $this->assertEquals(1, $DB->get_field('assignsubmission_file', 'numfiles', ['submission' => $id]));
        $this->assertEquals('submitted', $DB->get_field('assign_submission', 'status', ['id' => $id]));
        $this->assertSame(['txt' => 1], cleaner::extensions($filter));
        $filter['exclude'] = [];
        $this->assertSame(1, cleaner::scan($filter)['files']);
    }
}
