<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner;

defined('MOODLE_INTERNAL') || die();

final class cleaner {
    public const PDF_TYPES = ['pdfpen', 'pdfshapes', 'pdfnotes', 'pdfrotation'];
    public const FEEDBACK_TYPES = ['teacheruploads', 'pdffiles', ...self::PDF_TYPES];
    private const PDF_TABLES = [
        'pdfpen' => 'assignfeedback_editpdf_annot',
        'pdfshapes' => 'assignfeedback_editpdf_annot',
        'pdfnotes' => 'assignfeedback_editpdf_cmnt',
        'pdfrotation' => 'assignfeedback_editpdf_rot',
    ];

    // Keep raw handwriting and comments out of the temporary deletion manifest.
    private static function markhash(\stdClass $record): string {
        $values = (array)$record;
        ksort($values);
        return hash('sha256', serialize($values));
    }

    public const GROUPS = [
        'student' => ['uploads', 'grades', 'answers'],
        'teacher' => ['feedbackfiles', 'comments'],
        'assignment' => ['attachments', 'description'],
    ];
    // Only per-grade artefacts. Shared system stamps never belong to a cleanup.
    private const PDF_AREAS = [
        'download', 'combined', 'partial', 'pages', 'readonlypages', 'stamps', 'tmp_jpg_to_pdf', 'tmp_rotated_jpg',
    ];
    private const AREAS = [
        'uploads' => ['assignsubmission_file', 'submission_files', 'submission'],
        'teacheruploads' => ['assignfeedback_file', 'feedback_files', 'grade'],
        'pdffiles' => ['assignfeedback_editpdf', 'download', null],
        // Preserve the combined file selection for existing previews and queued jobs.
        'feedbackfiles' => ['assignfeedback_file', 'feedback_files', 'grade'],
        'attachments' => ['mod_assign', 'introattachment', null],
    ];

    public static function extension(string $name): string {
        return \core_text::strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }

    public static function courses(array $ids): array {
        global $DB;
        $result = [];
        if (!$ids) {
            throw new \invalid_parameter_exception('courses');
        }
        $categories = $DB->get_records('course_categories', null, '', 'id,name,path');
        foreach (array_chunk(array_unique($ids), 400) as $chunk) {
            foreach ($DB->get_records_list('course', 'id', $chunk, '', 'id,category,fullname,shortname') as $course) {
                $cat = $categories[$course->category] ?? null;
                if (!$cat || $course->id == SITEID) {
                    throw new \invalid_parameter_exception('course');
                }
                $course->branch = implode(' / ', array_map(fn($id) => $categories[$id]->name,
                    explode('/', trim($cat->path, '/'))));
                $result[$course->id] = $course;
            }
        }
        if (count($result) !== count(array_unique($ids))) {
            throw new \moodle_exception('changed', 'local_assignmentcleaner');
        }
        ksort($result);
        return $result;
    }

    // Execute bounded queries, including when a single course contains many thousands of files.
    private static function items(int $course, string $type, array $filter, bool $html = false): \Generator {
        global $DB;
        // Imported online text uses the submission ID, even if no grade has been created yet.
        if (in_array($type, ['feedbackfiles', 'pdffiles'], true) && !$html) {
            yield from self::items($course, $type, $filter, true);
        }
        $params = ['course' => $course, 'level' => CONTEXT_MODULE];
        $from = " FROM {assign} a
                   JOIN {course_modules} cm ON cm.instance = a.id AND cm.course = a.course
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
                   JOIN {context} cx ON cx.instanceid = cm.id AND cx.contextlevel = :level";
        $where = ' WHERE a.course = :course AND cm.deletioninprogress = 0';
        $fields = 'a.id AS aid, a.name, cx.id AS ctx';
        $id = 'a.id';
        $date = 'a.timemodified';
        $ismark = isset(self::PDF_TABLES[$type]);
        $graded = !$html && ($ismark || in_array($type, ['grades', 'comments', 'feedbackfiles', 'teacheruploads', 'pdffiles'], true));
        if (!in_array($type, ['attachments', 'description'], true)) {
            $from .= ' JOIN {assign_submission} s ON s.assignment = a.id';
            $where .= " AND a.teamsubmission = 0 AND s.userid > 0 AND s.groupid = 0 AND s.status IN ('submitted','draft')";
            $where .= match ($filter['mode']) {
                'all' => '',
                'older' => ' AND s.latest = 0',
                'draft' => " AND s.status = 'draft'",
                default => throw new \invalid_parameter_exception('mode'),
            };
            $fields .= ', s.id AS sid, s.userid, s.latest, s.status, s.attemptnumber, s.timemodified AS submitted';
            $date = 's.timemodified';
            if ($graded) {
                $from .= ' JOIN {assign_grades} g ON g.assignment = a.id AND g.userid = s.userid
                            AND g.attemptnumber = s.attemptnumber';
                $fields .= ', g.id AS gid, g.timemodified AS graded';
                if ($filter['before']) {
                    $where .= ' AND g.timemodified < :gradecut';
                    $params['gradecut'] = $filter['before'];
                }
            }
        }
        if (isset(self::AREAS[$type])) {
            [$component, $area] = self::AREAS[$type];
            $item = match ($type) {
                'uploads' => 's.id', 'teacheruploads' => 'g.id', 'pdffiles', 'feedbackfiles' => $html ? 's.id' : 'g.id', 'attachments' => '0',
            };
            $from .= " JOIN {files} f ON f.contextid = cx.id AND f.itemid = $item";
            $match = '(f.component = :component AND f.filearea = :area)';
            if (in_array($type, ['feedbackfiles', 'pdffiles'], true)) {
                $fields .= ', f.component AS sourcecomponent, f.filearea AS sourcearea';
                if ($html) {
                    $component = 'assignfeedback_editpdf';
                    $area = 'importhtml';
                } else {
                    [$in, $pdfparams] = $DB->get_in_or_equal(self::PDF_AREAS, SQL_PARAMS_NAMED, 'pdfarea');
                    $params += $pdfparams + ['pdfcomponent' => 'assignfeedback_editpdf'];
                    $pdfmatch = "(f.component = :pdfcomponent AND f.filearea $in)";
                    $match = $type === 'pdffiles' ? $pdfmatch : "($match OR $pdfmatch)";
                }
            }
            $from .= " AND $match";
            if ($type !== 'pdffiles' || $html) {
                $params += ['component' => $component, 'area' => $area];
            }
            $params['minimum'] = $filter['minimum'];
            $where .= " AND f.filename <> '.' AND f.filesize >= :minimum";
            if ($filter['before']) {
                $where .= ' AND f.timemodified < :filecut';
                $params['filecut'] = $filter['before'];
            }
            $id = 'f.id';
            $fields .= ', f.filename, f.filepath, f.filesize, f.contenthash, f.itemid, f.timemodified AS uploaded';
        } else if ($ismark) {
            $table = self::PDF_TABLES[$type];
            $from .= " JOIN {{$table}} mark ON mark.gradeid = g.id";
            $id = 'mark.id';
            if ($type === 'pdfpen') {
                $where .= " AND mark.type = 'pen'";
            } else if ($type === 'pdfshapes') {
                $where .= " AND mark.type IN ('line','oval','rectangle','rect','highlight','stamp')";
            }
        } else if ($type === 'answers') {
            $from .= ' JOIN {assignsubmission_onlinetext} ot ON ot.submission = s.id AND ot.assignment = a.id';
            $id = 'ot.id';
            $fields .= ', ot.onlinetext AS payload';
        } else if ($type === 'comments') {
            $from .= ' JOIN {assignfeedback_comments} fc ON fc.grade = g.id AND fc.assignment = a.id';
            $id = 'fc.id';
            $fields .= ', fc.commenttext AS payload';
        } else if ($type === 'grades') {
            $id = 'g.id';
            $fields .= ', g.grade AS payload';
            $where .= ' AND g.grade >= 0';
        } else if ($type === 'description') {
            $fields .= ', a.intro AS payload';
        } else {
            throw new \invalid_parameter_exception('type');
        }
        if ($filter['before']) {
            $where .= " AND $date < :cutoff";
            $params['cutoff'] = $filter['before'];
        }
        $selection = $ismark ? 'mark.*' : "$id AS id";
        $sql = "SELECT $selection, $date AS modified, $fields $from $where AND $id > :cursor ORDER BY $id";
        $cursor = 0;
        do {
            $page = $DB->get_records_sql($sql, $params + ['cursor' => $cursor], 0, 250);
            foreach ($page as $row) {
                $cursor = $row->id;
                if ($ismark) {
                    $meta = ['modified', 'aid', 'name', 'ctx', 'sid', 'userid', 'latest', 'status',
                        'attemptnumber', 'submitted', 'gid', 'graded'];
                    $values = array_diff_key((array)$row, array_flip($meta));
                    $row = (object)array_intersect_key((array)$row, array_flip($meta));
                    $row->id = $cursor;
                    $row->markhash = self::markhash((object)$values);
                } else if (isset($row->filename)) {
                    $ext = self::extension($row->filename);
                    if (in_array($ext, $filter['exclude'], true)) {
                        continue;
                    }
                } else if (trim((string)$row->payload) === '') {
                    continue;
                }
                $row->kind = $type;
                $row->course = $course;
                if (empty($filter['group']) || report::matches($row, $filter)) {
                    yield $row;
                }
            }
        } while (count($page) === 250);
    }

    public static function scan(array $filter, ?callable $visit = null, ?callable $tick = null): array {
        if (in_array('feedbackfiles', $filter['types'] ?? [], true) &&
                array_intersect(['teacheruploads', 'pdffiles'], $filter['types'])) {
            throw new \invalid_parameter_exception('types');
        }
        if (empty($filter['types']) || array_diff($filter['types'], self::FEEDBACK_TYPES, ...array_values(self::GROUPS))) {
            throw new \invalid_parameter_exception('types');
        }
        $digest = hash_init('sha256');
        $summary = $parts = [];
        $count = $bytes = $files = 0;
        $courses = self::courses($filter['courses']);
        $units = count($courses) * count($filter['types']);
        $done = 0;
        foreach ($courses as $course) {
            $part = hash_init('sha256');
            hash_update($part, serialize($course));
            hash_update($digest, serialize($course));
            $line = ['branch' => $course->branch, 'course' => $course->fullname . ' (' . $course->shortname . ')',
                'files' => 0, 'size' => 0, 'counts' => []];
            foreach ($filter['types'] as $type) {
                foreach (self::items($course->id, $type, $filter) as $row) {
                    hash_update($part, serialize($row));
                    hash_update($digest, serialize($row));
                    $count++;
                    $line['counts'][$type] = ($line['counts'][$type] ?? 0) + 1;
                    if (isset($row->filename)) {
                        $files++;
                        $line['files']++;
                        $line['size'] += $row->filesize;
                        $bytes += $row->filesize;
                    }
                    if ($visit) {
                        $visit($row);
                    }
                }
                if ($tick) {
                    $tick(++$done, $units, 'scanning');
                }
            }
            if ($line['counts']) {
                $parts[] = ['id' => (int)$course->id, 'name' => $course->fullname, 'snapshot' => hash_final($part),
                    'count' => array_sum($line['counts']), 'files' => $line['files'], 'bytes' => $line['size']];
            }
            $summary[] = $line;
        }
        $snapshot = hash_final($digest);
        return compact('snapshot', 'summary', 'parts', 'count', 'files', 'bytes');
    }

    public static function extensions(array $filter): array {
        $filter['types'] = array_values(array_intersect($filter['types'], array_keys(self::AREAS)));
        if (!$filter['types']) {
            return [];
        }
        $filter['exclude'] = [];
        $list = [];
        self::scan($filter, function($row) use (&$list) {
            $key = self::extension($row->filename);
            $list[$key] = ($list[$key] ?? 0) + 1;
        });
        ksort($list, SORT_NATURAL);
        return $list;
    }

    private static function apply(\stdClass $row): void {
        global $DB, $CFG;
        $type = $row->kind;
        if (isset(self::PDF_TABLES[$type])) {
            $table = self::PDF_TABLES[$type];
            $key = ['id' => $row->id, 'gradeid' => $row->gid];
            $record = $DB->get_record($table, $key);
            if (!$record || !hash_equals($row->markhash, self::markhash($record))) {
                throw new \moodle_exception('changed', 'local_assignmentcleaner');
            }
            $DB->delete_records($table, $key);
            return;
        }
        if (isset(self::AREAS[$type])) {
            [$component, $area, $field] = self::AREAS[$type];
            if (in_array($type, ['feedbackfiles', 'pdffiles'], true) && $row->sourcecomponent === 'assignfeedback_editpdf') {
                $component = 'assignfeedback_editpdf';
                $area = $row->sourcearea;
                $field = null;
                $expected = $area === 'importhtml' ? $row->sid : ($row->gid ?? null);
                if (!$expected || $expected != $row->itemid ||
                        ($area !== 'importhtml' && !in_array($area, self::PDF_AREAS, true))) {
                    throw new \moodle_exception('changed', 'local_assignmentcleaner');
                }
            }
            $fs = get_file_storage();
            $file = $fs->get_file_by_id($row->id);
            if (!$file || $file->get_contextid() != $row->ctx || $file->get_itemid() != $row->itemid ||
                    $file->get_component() !== $component || $file->get_filearea() !== $area ||
                    $file->get_filename() !== $row->filename || $file->get_contenthash() !== $row->contenthash ||
                    $file->is_directory() || !$file->delete()) {
                throw new \moodle_exception('changed', 'local_assignmentcleaner');
            }
            if ($field) {
                $left = $DB->count_records_select('files',
                    'contextid = ? AND component = ? AND filearea = ? AND itemid = ? AND filename <> ?',
                    [$row->ctx, $component, $area, $row->itemid, '.']);
                $DB->set_field($component, 'numfiles', $left, [$field => $row->itemid, 'assignment' => $row->aid]);
            }
            return;
        }
        [$table, $column] = match ($type) {
            'answers' => ['assignsubmission_onlinetext', 'onlinetext'],
            'grades' => ['assign_grades', 'grade'],
            'comments' => ['assignfeedback_comments', 'commenttext'],
            'description' => ['assign', 'intro'],
        };
        $key = ['id' => $row->id];
        if (hash('sha256', (string)$DB->get_field($table, $column, $key, MUST_EXIST)) !== $row->payloadhash) {
            throw new \moodle_exception('changed', 'local_assignmentcleaner');
        }
        $DB->set_field($table, $column, $type === 'grades' ? -1 : '', $key);
        if ($type === 'description') {
            rebuild_course_cache($row->course, true);
        }
        if (in_array($type, ['grades', 'comments'], true) && $row->latest) {
            require_once($CFG->libdir . '/gradelib.php');
            $book = $DB->get_record_sql("SELECT gg.id, gg.feedback, gg.locked, gg.overridden, gi.locked AS itemlocked
                                           FROM {grade_items} gi
                                           JOIN {grade_grades} gg ON gg.itemid = gi.id
                                          WHERE gi.courseid = ? AND gi.itemtype = 'mod' AND gi.itemmodule = 'assign'
                                            AND gi.iteminstance = ? AND gi.itemnumber = 0 AND gg.userid = ?",
                [$row->course, $row->aid, $row->userid]);
            // Never overwrite independent feedback entered directly in the gradebook.
            if (!$book || ($type === 'comments' && hash('sha256', (string)$book->feedback) !== $row->payloadhash)) {
                return;
            }
            if ($book->locked || $book->itemlocked || $book->overridden) {
                throw new \moodle_exception('changed', 'local_assignmentcleaner');
            }
            $grade = ['userid' => $row->userid];
            if ($type === 'grades') {
                $grade['rawgrade'] = null;
            } else {
                $grade['feedback'] = '';
                $grade['feedbackformat'] = FORMAT_PLAIN;
            }
            if (grade_update('mod/assign', $row->course, 'mod', 'assign', $row->aid, 0, $grade) !== GRADE_UPDATE_OK) {
                throw new \moodle_exception('changed', 'local_assignmentcleaner');
            }
        }
    }

    public static function remove(array $filter, string $snapshot, ?callable $update = null): int {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('local_assignmentcleaner')->get_lock('delete', 10);
        if (!$lock) {
            throw new \moodle_exception('changed', 'local_assignmentcleaner');
        }
        try {
            $stream = fopen('php://temp/maxmemory:2097152', 'w+b');
            $plan = self::scan($filter, function($row) use ($stream) {
                if (isset($row->payload)) {
                    $row->payloadhash = hash('sha256', (string)$row->payload);
                    unset($row->payload);
                }
                $line = json_encode($row, JSON_THROW_ON_ERROR) . "\n";
                if (fwrite($stream, $line) !== strlen($line)) {
                    throw new \moodle_exception('changed', 'local_assignmentcleaner');
                }
            });
            if (!$plan['count'] || !hash_equals($snapshot, $plan['snapshot'])) {
                throw new \moodle_exception('changed', 'local_assignmentcleaner');
            }
            rewind($stream);
            $transaction = $DB->start_delegated_transaction();
            try {
                $done = $files = $bytes = 0;
                while (($line = fgets($stream)) !== false) {
                    $row = json_decode($line, false, 512, JSON_THROW_ON_ERROR);
                    self::apply($row);
                    $done++;
                    if (isset($row->filename)) {
                        $files++;
                        $bytes += $row->filesize;
                    }
                    if ($update) {
                        $update($done, $files, $bytes);
                    }
                }
                if ($done !== $plan['count']) {
                    throw new \moodle_exception('changed', 'local_assignmentcleaner');
                }
                $transaction->allow_commit();
                return $done;
            } catch (\Throwable $error) {
                $transaction->rollback($error);
            }
        } finally {
            if (isset($stream) && is_resource($stream)) {
                fclose($stream);
            }
            $lock->release();
        }
    }
}
