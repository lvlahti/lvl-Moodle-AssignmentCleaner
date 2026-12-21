<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner;

defined('MOODLE_INTERNAL') || die();

final class cleaner_test extends \advanced_testcase {
    public function test_feedback_includes_editpdf_files(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $user = $gen->create_user();
        $assign = $gen->create_module('assign', ['course' => $course->id, 'teamsubmission' => 0]);
        $context = \context_module::instance($assign->cmid);
        $base = ['assignment' => $assign->id, 'userid' => $user->id, 'timecreated' => time(), 'timemodified' => time()];
        $DB->insert_record('assign_submission', $base + ['attemptnumber' => 0, 'latest' => 0, 'status' => 'submitted']);
        $sid = $DB->insert_record('assign_submission', $base + ['attemptnumber' => 1, 'latest' => 1, 'status' => 'submitted']);
        $gid = $DB->insert_record('assign_grades', $base + ['attemptnumber' => 1, 'grade' => 75, 'grader' => get_admin()->id]);
        $DB->insert_record('assignfeedback_file', ['assignment' => $assign->id, 'grade' => $gid, 'numfiles' => 1]);
        $fs = get_file_storage();
        $file = ['contextid' => $context->id, 'filepath' => '/', 'itemid' => $gid, 'component' => 'assignfeedback_editpdf'];
        foreach (['download', 'combined', 'partial', 'pages', 'readonlypages', 'stamps', 'tmp_jpg_to_pdf', 'tmp_rotated_jpg'] as $area) {
            $fs->create_file_from_string(['filearea' => $area, 'filename' => $area . '.PDF'] + $file, 'test');
        }
        $fs->create_file_from_string(['filearea' => 'importhtml', 'itemid' => $sid, 'filename' => 'import.html'] + $file, 'html');
        $fs->create_file_from_string(['component' => 'assignfeedback_file', 'filearea' => 'feedback_files',
            'filename' => 'review.txt'] + $file, 'review');
        $other = $fs->create_file_from_string(['filearea' => 'download', 'itemid' => $gid + 999,
            'filename' => 'other.pdf'] + $file, 'other');
        $filter = ['courses' => [$course->id], 'types' => ['feedbackfiles'], 'mode' => 'all',
            'before' => 0, 'minimum' => 0, 'exclude' => []];
        $this->assertSame(2, cleaner::scan(['exclude' => ['pdf']] + $filter)['files']);
        $this->assertSame(0, cleaner::scan(['mode' => 'older'] + $filter)['files']);
        $uploads = ['types' => ['teacheruploads']] + $filter;
        $pdf = ['types' => ['pdffiles']] + $filter;
        $this->assertSame(1, cleaner::scan($uploads)['files']);
        $this->assertSame(9, cleaner::scan($pdf)['files']);
        $this->assertSame(10, cleaner::scan(['types' => cleaner::FEEDBACK_TYPES] + $filter)['files']);
        $plan = cleaner::scan($filter);
        $this->assertSame(10, $plan['files']);
        $this->assertSame(10, cleaner::remove($filter, $plan['snapshot']));
        $this->assertSame(0, cleaner::scan($filter)['files']);
        $this->assertNotFalse($fs->get_file_by_id($other->get_id()));
        // The marking layer can outlive the source PDF.
        foreach (['pen', 'oval', 'line', 'rectangle', 'highlight', 'stamp'] as $type) {
            $DB->insert_record('assignfeedback_editpdf_annot', ['gradeid' => $gid, 'type' => $type,
                'draft' => (int)($type === 'line'), 'path' => '0,0:5,5']);
        }
        $note = $DB->insert_record('assignfeedback_editpdf_cmnt', ['gradeid' => $gid, 'rawtext' => 'Note']);
        $DB->insert_record('assignfeedback_editpdf_rot', ['gradeid' => $gid, 'pathnamehash' => 'test', 'degree' => 90]);
        $all = ['types' => cleaner::FEEDBACK_TYPES] + $filter;
        $this->assertSame(8, cleaner::scan($all)['count']);
        $this->assertSame(0, cleaner::scan($filter)['count']);
        $pen = ['types' => ['pdfpen']] + $filter;
        $this->assertSame(1, cleaner::remove($pen, cleaner::scan($pen)['snapshot']));
        $this->assertTrue($DB->record_exists('assignfeedback_editpdf_cmnt', ['id' => $note]));
        $this->assertSame(7, cleaner::remove($all, cleaner::scan($all)['snapshot']));
        $this->assertSame(0, cleaner::scan($all)['count']);
        $this->assertEquals(75, $DB->get_field('assign_grades', 'grade', ['id' => $gid]));
        $this->assertSame('submitted', $DB->get_field('assign_submission', 'status', ['id' => $sid]));
    }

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
        $this->assertSame($rows['snapshot'], $rows['parts'][0]['snapshot']);
        $report = report::build($filter);
        $this->assertCount(5, $report['stats']);
        foreach (report::GROUPS as $group) {
            $this->assertCount(1, $report['groups'][$group]);
            $top = $report['groups'][$group][0];
            $preview = cleaner::scan(['group' => $group, 'keys' => [$top['key']]] + $filter);
            $this->assertSame($top['bytes'], $preview['bytes']);
            $this->assertSame(1, $preview['files']);
        }
        $this->assertEquals(1, cleaner::remove($filter, $rows['snapshot']));
        $this->assertSame(0, cleaner::scan($filter)['count']);
        $this->assertEquals(1, $DB->get_field('assignsubmission_file', 'numfiles', ['submission' => $id]));
        $this->assertEquals('submitted', $DB->get_field('assign_submission', 'status', ['id' => $id]));
        $this->assertSame(['txt' => 1], cleaner::extensions($filter));
        $filter['exclude'] = [];
        $this->assertSame(1, cleaner::scan($filter)['files']);
    }
}
