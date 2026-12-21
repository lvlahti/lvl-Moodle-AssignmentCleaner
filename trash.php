<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_login();
admin_externalpage_setup('local_assignmentcleaner');
require_capability('local/assignmentcleaner:manage', context_system::instance());
require_capability('moodle/site:config', context_system::instance());
if (!is_siteadmin()) {
    throw new invalid_parameter_exception();
}
$t = fn($key) => get_string($key, 'local_assignmentcleaner');
$back = new moodle_url('/local/assignmentcleaner/index.php');
$url = new moodle_url('/local/assignmentcleaner/trash.php');
$root = $CFG->dataroot . '/trashdir';
if (!empty($CFG->alternative_file_system_class) || !empty($CFG->trashdir) && $CFG->trashdir !== $root ||
        is_link($root) || (file_exists($root) && realpath($root) !== realpath($CFG->dataroot) . DIRECTORY_SEPARATOR . 'trashdir')) {
    throw new moodle_exception('unsupportedtrash', 'local_assignmentcleaner');
}
$scan = static function() use ($root) {
    $files = [];
    if (is_dir($root)) {
        foreach (new DirectoryIterator($root) as $a) {
            if (!preg_match('/^[a-f0-9]{2}$/D', $a->getFilename()) || $a->isLink() || !$a->isDir()) {
                continue;
            }
            foreach (new DirectoryIterator($a->getPathname()) as $b) {
                if (!preg_match('/^[a-f0-9]{2}$/D', $b->getFilename()) || $b->isLink() || !$b->isDir()) {
                    continue;
                }
                foreach (new DirectoryIterator($b->getPathname()) as $file) {
                    $hash = $file->getFilename();
                    if (preg_match('/^[a-f0-9]{40}$/D', $hash) && str_starts_with($hash, $a->getFilename() . $b->getFilename())
                            && !$file->isLink() && $file->isFile()) {
                        $files[$hash] = $file->getSize();
                    }
                }
            }
        }
    }
    ksort($files);
    return $files;
};
$disk = static function() use ($CFG, $t) {
    $bytes = @disk_free_space($CFG->dataroot);
    return $bytes === false ? $t('unknownsize') : display_size($bytes);
};
$manifest = static fn($token) => make_temp_directory('local_assignmentcleaner/trash') . '/' . $token . '.json';
$purge = data_submitted();
if ($purge) {
    require_sesskey();
    $preview = $SESSION->actrash ?? null;
    unset($SESSION->actrash);
    if (!$preview || $preview->expires < time() || $preview->owner != $USER->id ||
            !hash_equals($preview->token, required_param('token', PARAM_ALPHANUM)) ||
            required_param('phrase', PARAM_RAW) !== 'EMPTY ' . $preview->count || !required_param('ack', PARAM_BOOL)) {
        throw new moodle_exception('changed', 'local_assignmentcleaner', $url);
    }
    $path = $manifest($preview->token);
    $previous = json_decode((string)@file_get_contents($path), true);
    if (!is_array($previous) || count($previous) !== $preview->count) {
        throw new moodle_exception('changed', 'local_assignmentcleaner', $url);
    }
    @unlink($path);
}
$files = $scan();
$before = $disk();
if ($purge) {
    $removed = $failed = $skipped = 0;
    foreach (array_chunk(array_keys($files), 400) as $batch) {
        [$in, $params] = $DB->get_in_or_equal($batch);
        $refs = $DB->get_fieldset_sql("SELECT DISTINCT contenthash FROM {files} WHERE contenthash $in", $params);
        foreach ($batch as $hash) {
            $path = $root . '/' . substr($hash, 0, 2) . '/' . substr($hash, 2, 2) . '/' . $hash;
            clearstatcache(true, $path);
            if (!isset($previous[$hash]) || $previous[$hash] !== $files[$hash] ||
                    in_array($hash, $refs, true) || is_link($path) || !is_file($path) ||
                    realpath($path) !== realpath($CFG->dataroot) . DIRECTORY_SEPARATOR . 'trashdir' .
                    str_replace('/', DIRECTORY_SEPARATOR, substr($path, strlen($root)))) {
                $skipped++;
                continue;
            }
            if (@unlink($path)) {
                $removed++;
            } else {
                $failed++;
            }
        }
    }
    $after = $disk();
    $msg = $t('removedtrash') . " $removed · " . $t('skippedtrash') . " $skipped · " . $t('failedtrash') .
        " $failed · " . $t('diskbefore') . " $before · " . $t('diskafter') . " $after";
    redirect($url, $msg, null, ($failed || $skipped) ? 'warning' : 'success');
}
echo $OUTPUT->header();
echo html_writer::link($back, $t('pluginname'));
echo $OUTPUT->heading($t('trash'));
echo html_writer::div($t('filecount') . ' ' . count($files) . ' · ' . $t('volume') . ' ' .
    display_size(array_sum($files)) . ' · ' . $t('diskfree') . ' ' . $before, 'alert alert-info');
if ($files) {
    $token = random_string(32);
    $json = json_encode($files, JSON_THROW_ON_ERROR);
    if (file_put_contents($manifest($token), $json, LOCK_EX) !== strlen($json)) {
        throw new moodle_exception('changed', 'local_assignmentcleaner', $url);
    }
    if (!empty($SESSION->actrash->token)) {
        @unlink($manifest($SESSION->actrash->token));
    }
    $SESSION->actrash = (object)['count' => count($files), 'owner' => $USER->id,
        'expires' => time() + 900, 'token' => $token];
    $phrase = 'EMPTY ' . count($files);
    echo html_writer::div($t('trashwarn'), 'alert alert-danger');
    echo '<form method="post" action="' . $url->out() . '"><input type="hidden" name="sesskey" value="' . sesskey() .
        '"><input type="hidden" name="token" value="' . $token . '"><label><input type="checkbox" required name="ack" value="1"> ' .
        $t('trashack') . '</label><p><label>' . $t('confirm') . ' <bdi>' . $phrase .
        '</bdi> <input dir="ltr" required name="phrase" pattern="' . $phrase . '"></label></p><button class="btn btn-danger">' .
        $t('emptytrash') . '</button></form>';
}
echo $OUTPUT->footer();
