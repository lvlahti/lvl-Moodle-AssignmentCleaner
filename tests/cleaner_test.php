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
        $filter = ['categories' => [$course->category], 'course' => 0,
            'mode' => 'draft', 'before' => 0, 'minimum' => 0, 'extension' => 'pdf'];
        $this->assertEmpty(cleaner::scan($filter));
        $filter['mode'] = 'all';
        $rows = cleaner::scan($filter);
        $this->assertCount(1, $rows);
        $this->assertEquals(1, cleaner::remove($filter, cleaner::snapshot($rows)));
        $this->assertEmpty(cleaner::scan($filter));
        $this->assertEquals(1, $DB->get_field('assignsubmission_file', 'numfiles', ['submission' => $id]));
        $this->assertEquals('submitted', $DB->get_field('assign_submission', 'status', ['id' => $id]));
        $filter['extension'] = '';
        $this->assertCount(1, cleaner::scan($filter));
    }
}
