<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner;

defined('MOODLE_INTERNAL') || die();

final class progress {
    // Shared Moodle temporary storage stays visible while the course transaction is open.
    public static function state(string $job, array $changes = []): array {
        if (!preg_match('/^[a-zA-Z0-9]{32}$/D', $job)) {
            throw new \moodle_exception('changed', 'local_assignmentcleaner');
        }
        $handle = fopen(make_temp_directory('local_assignmentcleaner') . '/' . $job . '.json', 'c+b');
        if (!$handle || !flock($handle, LOCK_EX)) {
            throw new \moodle_exception('changed', 'local_assignmentcleaner');
        }
        try {
            $data = json_decode(stream_get_contents($handle), true) ?: [];
            if (!$data && !isset($changes['total'])) {
                throw new \moodle_exception('changed', 'local_assignmentcleaner');
            }
            if ($changes) {
                $data = $changes + $data;
                $line = json_encode($data, JSON_THROW_ON_ERROR);
                rewind($handle);
                if (!ftruncate($handle, 0) || fwrite($handle, $line) !== strlen($line)) {
                    throw new \moodle_exception('changed', 'local_assignmentcleaner');
                }
                fflush($handle);
            }
            return $data;
        } finally {
            fclose($handle);
        }
    }

    public static function enqueue(array $data): void {
        global $USER;
        $task = new task\cleanup();
        $task->set_userid($USER->id);
        $task->set_custom_data($data);
        \core\task\manager::queue_adhoc_task($task);
    }

    public static function start(array $filter, array $plan): void {
        global $SESSION, $USER;
        $job = random_string(32);
        self::state($job, ['status' => 'waiting', 'total' => $plan['count'], 'totalfiles' => $plan['files'],
            'totalbytes' => $plan['bytes'], 'totalcourses' => count($plan['parts']), 'courses' => 0,
            'done' => 0, 'files' => 0, 'bytes' => 0, 'errors' => 0, 'pause' => false, 'current' => '']);
        $data = ['job' => $job, 'filter' => $filter, 'parts' => $plan['parts'], 'expires' => time() + 3600,
            'owner' => (int)$USER->id];
        self::enqueue($data);
        $SESSION->acjobs[$job] = $data;
    }

    public static function run(\stdClass $data): void {
        $job = $data->job;
        $lock = \core\lock\lock_config::get_lock_factory('local_assignmentcleaner')->get_lock($job, 0);
        if (!$lock) {
            return;
        }
        try {
            $state = self::state($job);
            if ($state['status'] !== 'waiting') {
                return;
            }
            $state = self::state($job, ['status' => 'checking']);
            $parts = array_slice($data->parts, $state['courses']);
            $filter = (array)$data->filter;
            $filter['courses'] = array_column($parts, 'id');
            if (cleaner::scan($filter)['parts'] !== array_map(fn($part) => (array)$part, $parts)) {
                throw new \moodle_exception('changed', 'local_assignmentcleaner');
            }
            foreach ($parts as $part) {
                if (self::state($job)['pause']) {
                    self::state($job, ['status' => 'paused', 'current' => '']);
                    return;
                }
                $filter['courses'] = [$part->id];
                self::state($job, ['status' => 'running', 'current' => $part->name]);
                $last = 0;
                cleaner::remove($filter, $part->snapshot, function($done, $files, $bytes) use ($job, $state, &$last) {
                    if (microtime(true) - $last >= 0.5) {
                        self::state($job, ['inprogress' => $done, 'partialfiles' => $files, 'partialbytes' => $bytes]);
                        $last = microtime(true);
                    }
                });
                $state = self::state($job, ['done' => $state['done'] + $part->count, 'courses' => $state['courses'] + 1,
                    'files' => $state['files'] + $part->files, 'bytes' => $state['bytes'] + $part->bytes,
                    'inprogress' => 0, 'partialfiles' => 0, 'partialbytes' => 0]);
            }
            self::state($job, ['status' => 'finished', 'current' => '']);
        } catch (\Throwable $e) {
            self::state($job, ['status' => 'failedjob', 'errors' => 1, 'inprogress' => 0, 'partialfiles' => 0, 'partialbytes' => 0]);
            throw $e;
        } finally {
            $lock->release();
        }
    }
}
