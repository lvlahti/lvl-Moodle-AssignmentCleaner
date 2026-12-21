<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner;

defined('MOODLE_INTERNAL') || die();

final class cleaner {
    public const LIMIT = 500;

    public static function scan(array $filter): array {
        global $DB;
        if (empty($filter['categories'])) {
            throw new \invalid_parameter_exception('categories');
        }
        [$in, $params] = $DB->get_in_or_equal($filter['categories'], SQL_PARAMS_NAMED, 'cat');
        $params += ['level' => CONTEXT_MODULE, 'minimum' => $filter['minimum'], 'module' => 'assign',
            'component' => 'assignsubmission_file', 'area' => 'submission_files'];
        $scope = "cc.id $in";
        $sql = "SELECT f.id, f.contenthash, f.filename, f.filesize, f.timemodified, f.contextid,
                       s.id AS submission, s.timemodified AS changed, s.status, s.latest, s.userid,
                       s.attemptnumber, a.name AS activity, c.fullname, c.id AS courseid, cc.id AS categoryid
                  FROM {files} f
                  JOIN {context} ctx ON ctx.id = f.contextid AND ctx.contextlevel = :level
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND cm.deletioninprogress = 0
                  JOIN {modules} m ON m.id = cm.module AND m.name = :module
                  JOIN {assign} a ON a.id = cm.instance AND a.course = cm.course
                  JOIN {course} c ON c.id = a.course
                  JOIN {course_categories} cc ON cc.id = c.category
                  JOIN {assign_submission} s ON s.assignment = a.id AND s.id = f.itemid
                  JOIN {assignsubmission_file} sf ON sf.submission = s.id AND sf.assignment = a.id
                 WHERE ($scope) AND f.component = :component AND f.filearea = :area
                   AND f.filename <> '.' AND f.filesize >= :minimum AND a.teamsubmission = 0
                   AND s.userid > 0 AND s.groupid = 0 AND s.status IN ('submitted','draft')";
        if ($filter['before']) {
            $sql .= ' AND s.timemodified < :cutoff AND f.timemodified < :filecutoff';
            $params['cutoff'] = $params['filecutoff'] = $filter['before'];
        }
        if ($filter['course']) {
            $sql .= ' AND c.id = :course';
            $params['course'] = $filter['course'];
        }
        $sql .= match ($filter['mode']) {
            'draft' => " AND s.status = 'draft'",
            'older' => ' AND s.latest = 0',
            'all' => '',
            default => throw new \invalid_parameter_exception('mode'),
        };
        if ($filter['extension'] !== '') {
            $sql .= ' AND ' . $DB->sql_like('LOWER(f.filename)', ':suffix');
            $params['suffix'] = '%.' . $filter['extension'];
        }
        return $DB->get_records_sql($sql . ' ORDER BY f.id', $params, 0, self::LIMIT + 1);
    }

    public static function snapshot(array $rows): string {
        return hash('sha256', serialize($rows));
    }

    public static function remove(array $filter, string $snapshot): int {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('local_assignmentcleaner')->get_lock('delete', 10);
        if (!$lock) {
            throw new \moodle_exception('changed', 'local_assignmentcleaner');
        }
        try {
            $transaction = $DB->start_delegated_transaction();
            try {
                $rows = self::scan($filter);
                if (!$rows || count($rows) > self::LIMIT || self::snapshot($rows) !== $snapshot) {
                    throw new \moodle_exception('changed', 'local_assignmentcleaner');
                }
                $fs = get_file_storage();
                $areas = [];
                foreach ($rows as $row) {
                    $file = $fs->get_file_by_id($row->id);
                    if (!$file || $file->get_component() !== 'assignsubmission_file' ||
                            $file->get_filearea() !== 'submission_files' || $file->is_directory() ||
                            $file->get_itemid() != $row->submission || $file->get_contextid() != $row->contextid ||
                            $file->get_contenthash() !== $row->contenthash || !$file->delete()) {
                        throw new \moodle_exception('changed', 'local_assignmentcleaner');
                    }
                    $areas[$row->submission] = $row->contextid;
                }
                foreach ($areas as $id => $contextid) {
                    $remaining = $fs->get_area_files($contextid, 'assignsubmission_file', 'submission_files', $id, 'id', false);
                    $DB->set_field('assignsubmission_file', 'numfiles', count($remaining), ['submission' => $id]);
                }
                $transaction->allow_commit();
                return count($rows);
            } catch (\Throwable $error) {
                $transaction->rollback($error);
            }
        } finally {
            $lock->release();
        }
    }
}
