<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_assignmentcleaner;
defined('MOODLE_INTERNAL') || die();

final class storage {
    private array $counts = [];
    private array $sizes = [];
    private array $places = [];
    private int $logical = 0;

    public function add(\stdClass $row, string $place = ''): void {
        if (!isset($row->filename)) {
            return;
        }
        $hash = $row->contenthash;
        $this->sizes[$hash] = (int)$row->filesize;
        $this->logical += $row->filesize;
        $this->counts[$hash] = ($this->counts[$hash] ?? 0) + 1;
        if ($place !== '' && $this->counts[$hash] <= 10) {
            $this->places[$hash] = isset($this->places[$hash]) ? $this->places[$hash] . "\n" . $place : $place;
        }
    }

    public function calculate(?callable $tick = null): array {
        global $DB, $CFG;
        $free = $shared = $done = $duplicates = 0;
        $rows = [];
        $total = count($this->counts);
        foreach (array_chunk(array_keys($this->counts), 500) as $batch) {
            [$in, $params] = $DB->get_in_or_equal($batch);
            $refs = $DB->get_records_sql("SELECT contenthash, COUNT(*) AS numrefs, COUNT(referencefileid) AS aliases
                FROM {files} WHERE contenthash $in GROUP BY contenthash", $params);
            foreach ($batch as $hash) {
                $n = $this->counts[$hash];
                $size = $this->sizes[$hash];
                $refsnum = (int)($refs[$hash]->numrefs ?? 0);
                if ($refsnum === $n && !$refs[$hash]->aliases) {
                    $free += $size;
                } else {
                    $shared += $size;
                }
                if ($n > 1) {
                    $duplicates++;
                    if (isset($this->places[$hash])) {
                        $rows[] = ['uses' => $n, 'total' => $refsnum, 'size' => display_size($size),
                            'bytes' => $size, 'places' => $this->places[$hash]];
                        if (count($rows) > 200) {
                            usort($rows, fn($a, $b) => $b['bytes'] <=> $a['bytes']);
                            $rows = array_slice($rows, 0, 100);
                        }
                    }
                }
            }
            $done += count($batch);
            if ($tick) {
                $tick($done, $total, 'hashes');
            }
        }
        usort($rows, fn($a, $b) => $b['bytes'] <=> $a['bytes']);
        $t = fn($key) => get_string($key, 'local_assignmentcleaner');
        return ['stats' => [$t('repeated') => display_size($this->logical - array_sum($this->sizes)),
            $t('sharedsize') => display_size($shared), $t('recoverable') => empty($CFG->alternative_file_system_class)
                ? display_size($free) : $t('unknownsize'), $t('dupgroups') => $duplicates],
            'duplicates' => array_slice($rows, 0, 100)];
    }
}
