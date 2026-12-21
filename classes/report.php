<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner;

defined('MOODLE_INTERNAL') || die();

final class report {
    public const GROUPS = ['bycourse', 'byactivity', 'bystudent', 'byfile', 'bysuffix'];

    public static function matches(\stdClass $row, array $filter): bool {
        $group = $filter['group'] ?? '';
        if (!$group) {
            return true;
        }
        if (!isset($row->filename)) {
            return false;
        }
        $key = match ($group) {
            'bycourse' => $row->course,
            'byactivity' => $row->aid,
            'bystudent' => $row->kind === 'uploads' ? $row->userid : null,
            'byfile' => $row->id,
            'bysuffix' => cleaner::extension($row->filename),
            default => null,
        };
        return $key !== null && in_array((string)$key, $filter['keys'], true);
    }

    public static function build(array $filter, ?callable $tick = null, int $limit = 20, bool $export = false): array {
        global $DB;
        $t = fn($key) => get_string($key, 'local_assignmentcleaner');
        $courses = cleaner::courses($filter['courses']);
        $groups = array_fill_keys(self::GROUPS, []);
        $extensions = $activities = $used = [];
        $marks = array_fill_keys(array_intersect(cleaner::PDF_TYPES, $filter['types']), 0);
        $files = $bytes = $feedback = 0;
        $all = ['exclude' => [], 'group' => ''] + $filter;
        $add = function($group, $id, $label, $size) use (&$groups) {
            $groups[$group][$id] ??= ['key' => (string)$id, 'label' => $label, 'files' => 0, 'bytes' => 0];
            $groups[$group][$id]['files']++;
            $groups[$group][$id]['bytes'] += $size;
        };
        $sort = fn($a, $b) => $b['bytes'] <=> $a['bytes'] ?: strcmp($a['key'], $b['key']);
        $storage = $export ? null : new storage();
        cleaner::scan($all, function($row) use ($filter, $courses, &$groups, &$extensions, &$activities,
                &$used, &$files, &$bytes, &$feedback, $storage, &$marks, $add, $sort, $t, $limit) {
            if (isset($row->filename)) {
                $ext = cleaner::extension($row->filename);
                $extensions[$ext] = ($extensions[$ext] ?? 0) + 1;
                if (in_array($ext, $filter['exclude'], true)) {
                    return;
                }
            }
            if (!self::matches($row, $filter)) {
                return;
            }
            $used[$row->course] = $activities[$row->aid] = true;
            if (isset($marks[$row->kind])) {
                $marks[$row->kind]++;
            }
            if (!isset($row->filename)) {
                return;
            }
            $files++;
            $size = (int)$row->filesize;
            $bytes += $size;
            $course = $courses[$row->course];
            $activity = $row->name . ' · ' . $course->shortname;
            $storage?->add($row, $row->filename . ' · ' . $activity . ' · ' . $t($row->kind));
            if (in_array($row->kind, ['feedbackfiles', 'teacheruploads', 'pdffiles'], true)) {
                $feedback += $size;
            }
            if ($row->kind === 'uploads') {
                $add('bystudent', $row->userid, '', $size);
            }
            $add('bycourse', $row->course, $course->fullname . ' · ' . $course->shortname, $size);
            $add('byactivity', $row->aid, $activity, $size);
            $add('bysuffix', $ext, $ext === '' ? $t('nosuffix') : $ext, $size);
            $add('byfile', $row->id, $row->filename . ' · ' . $activity . ' · ' . $t($row->kind), $size);
            if ($limit && count($groups['byfile']) >= 2 * $limit + 100) {
                uasort($groups['byfile'], $sort);
                $groups['byfile'] = array_slice($groups['byfile'], 0, $limit, true);
            }
        }, $tick);
        $space = $storage?->calculate($tick);
        foreach (array_keys($groups) as $key) {
            usort($groups[$key], $sort);
            if ($limit) {
                $groups[$key] = array_slice($groups[$key], 0, $limit);
            }
        }
        if ($groups['bystudent']) {
            $fields = \core_user\fields::for_name()->get_sql()->selects;
            foreach (array_chunk($groups['bystudent'], 500, true) as $batch) {
                $users = $DB->get_records_list('user', 'id', array_column($batch, 'key'), '', 'id' . $fields);
                foreach ($batch as $i => $entry) {
                    $user = $users[$entry['key']] ?? null;
                    $groups['bystudent'][$i]['label'] = $user ? fullname($user) : $t('student');
                }
            }
        }
        if ($export) {
            return $groups;
        }
        ksort($extensions, SORT_NATURAL);
        $stats = [$t('totalvolume') => display_size($bytes), $t('filecount') => $files,
            $t('assigncount') => count($activities), $t('coursecount') => count($used),
            $t('feedbackvolume') => display_size($feedback)];
        foreach ($marks as $kind => $count) {
            $stats[$t($kind)] = $count;
        }
        foreach ($groups as &$rows) {
            foreach ($rows as &$entry) {
                $entry['size'] = display_size($entry['bytes']);
            }
            unset($entry);
        }
        unset($rows);
        return ['extensions' => (object)$extensions, 'stats' => $stats + $space['stats'], 'duplicates' => $space['duplicates'], 'groups' => $groups];
    }
}
