<?php
// SPDX-License-Identifier: GPL-3.0-or-later

use local_assignmentcleaner\cleaner;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_login();
admin_externalpage_setup('local_assignmentcleaner');
require_capability('local/assignmentcleaner:manage', context_system::instance());
$t = fn($key) => get_string($key, 'local_assignmentcleaner');
$url = new moodle_url('/local/assignmentcleaner/index.php');
$action = optional_param('action', '', PARAM_ALPHA);
$rows = [];
$state = $SESSION->local_assignmentcleaner ?? null;
if ($action) {
    require_sesskey();
    if (!data_submitted()) {
        throw new invalid_parameter_exception();
    }
    if ($action === 'preview') {
        unset($SESSION->local_assignmentcleaner);
        $date = optional_param('before', '', PARAM_RAW_TRIMMED);
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, core_date::get_user_timezone_object());
        $ext = strtolower(optional_param('extension', '', PARAM_RAW_TRIMMED));
        if (($date && (!$day || $day->format('Y-m-d') !== $date)) || !preg_match('/^[a-z0-9]{0,15}$/D', $ext)) {
            throw new invalid_parameter_exception('YYYY-MM-DD / pdf');
        }
        $filter = [
            'categories' => array_values(array_unique(required_param_array('categories', PARAM_INT))),
            'course' => optional_param('course', 0, PARAM_INT),
            'mode' => required_param('mode', PARAM_ALPHA),
            'extension' => $ext,
            'minimum' => max(0, optional_param('minimum', 0, PARAM_INT)) * 1024,
            'before' => $day ? $day->getTimestamp() : 0,
        ];
        $rows = cleaner::scan($filter);
        if ($rows && count($rows) <= cleaner::LIMIT) {
            $state = $SESSION->local_assignmentcleaner = (object)[
                'filter' => $filter, 'snapshot' => cleaner::snapshot($rows),
                'token' => random_string(32), 'expires' => time() + 900,
            ];
        }
    } else {
        if (!$state || time() > $state->expires || !hash_equals($state->token, required_param('token', PARAM_ALPHANUM))) {
            throw new moodle_exception('changed', 'local_assignmentcleaner');
        }
        $filter = $state->filter;
        $date = $filter['before'] ? (new DateTimeImmutable('@' . $filter['before']))->setTimezone(core_date::get_user_timezone_object())->format('Y-m-d') : '';
        $rows = cleaner::scan($filter);
        if (cleaner::snapshot($rows) !== $state->snapshot) {
            throw new moodle_exception('changed', 'local_assignmentcleaner');
        }
        if ($action === 'queue' && required_param('confirm', PARAM_RAW) === 'DELETE ' . count($rows)
                && required_param('backup', PARAM_BOOL)) {
            unset($SESSION->local_assignmentcleaner);
            $task = new \local_assignmentcleaner\task\cleanup();
            $task->set_userid($USER->id);
            $task->set_custom_data(['filter' => $filter, 'snapshot' => $state->snapshot, 'expires' => time() + 3600]);
            \core\task\manager::queue_adhoc_task($task);
            redirect($url, $t('queued'));
        }
        if ($action !== 'export') {
            throw new moodle_exception('changed', 'local_assignmentcleaner');
        }
    }
}
$headers = array_map($t, ['course', 'activity', 'submission', 'attempt', 'status', 'file', 'size', 'modified']);
$data = [];
foreach ($rows as $r) {
    $data[] = [$r->fullname, $r->activity, $r->submission, $r->attemptnumber + 1, $r->status, $r->filename,
        $r->filesize, userdate($r->timemodified)];
}
if ($action === 'export') {
    $records = array_map(fn($row) => (object)array_combine(array_keys($headers), $row), $data);
    \core\dataformat::download_data('assignment-files', 'excel', $headers, $records);
    exit;
}
echo $OUTPUT->header();
echo $OUTPUT->heading($t('pluginname'));
if (is_siteadmin()) {
    $config = get_config('local_assignmentcleaner');
    $installed = core_plugin_manager::instance()->get_plugin_info('local_assignmentcleaner')->release;
    $status = $config->checkstatus ?? 'pendingcheck';
    $last = empty($config->lastchecked) ? '' : ' · ' . userdate($config->lastchecked);
    echo html_writer::div('Assignment Cleaner ' . s($installed) . ' · ' . $t($status) . $last, 'small mb-2');
    if (!empty($config->available) && version_compare($config->available, $installed, '>')) {
        $link = \local_assignmentcleaner\task\check_updates::link($config->available);
        echo $OUTPUT->notification(html_writer::link($link,
            get_string('newversion', 'local_assignmentcleaner', s($config->available))), 'info');
    }
}
echo $OUTPUT->notification($t('warning'), 'warning');
$filter = $filter ?? [];
$categories = [];
foreach ($DB->get_records('course_categories', null, 'sortorder', 'id,name,parent,visible') as $cat) {
    $categories[$cat->parent][] = $cat;
}
$tree = function($parent) use (&$tree, $categories, $filter, $t) {
    echo '<ul class="list-unstyled mx-3">';
    foreach ($categories[$parent] ?? [] as $cat) {
        $branch = isset($categories[$cat->id]);
        echo '<li class="my-1">';
        if ($branch) {
            echo '<details open><summary>';
        }
        $checked = in_array($cat->id, $filter['categories'] ?? []) ? 'checked' : '';
        echo '<label><input type="checkbox" name="categories[]" value="' . (int)$cat->id . '" ' . $checked . '> ' .
            format_string($cat->name) . ' (#' . (int)$cat->id . ')' . ($cat->visible ? '' : ' 👁‍🗨') . '</label>';
        if ($branch) {
            echo ' <button type="button" class="btn btn-sm btn-outline-secondary" data-branch="1">' .
                $t('children') . '</button></summary>';
            $tree($cat->id);
            echo '</details>';
        }
        echo '</li>';
    }
    echo '</ul>';
};
$PAGE->requires->js_init_code("document.querySelectorAll('[data-branch]').forEach(function(button) {
    button.addEventListener('click', function(event) {
        event.preventDefault();
        var boxes = Array.from(button.closest('details').querySelectorAll('input[type=checkbox]'));
        var value = !boxes.every(function(box) {return box.checked;});
        boxes.forEach(function(box) {box.checked = value;});
        boxes[0].dispatchEvent(new Event('input', {bubbles:true}));
    });
});");
$start = '<form method="post" action="' . $url->out() . '"><input type="hidden" name="sesskey" value="' . sesskey() . '">';
echo str_replace('<form ', '<form id="cleaner-filters" ', $start);
echo '<fieldset class="border p-2 mb-3" style="max-height:22rem;overflow:auto"><legend>' . $t('category') . '</legend>';
$tree(0);
echo '</fieldset>';
echo html_writer::label($t('mode'), 'menumode');
echo html_writer::select(['draft' => $t('draft'), 'older' => $t('older'), 'all' => $t('all')],
    'mode', $filter['mode'] ?? 'draft', false);
foreach (['course' => 'number', 'before' => 'date', 'extension' => 'text', 'minimum' => 'number'] as $key => $type) {
    $value = $key === 'before' ? ($date ?? '') : ($filter[$key] ?? '');
    if ($key === 'minimum' && $value !== '') {
        $value /= 1024;
    }
    echo '<div class="my-2"><label>' . $t($key . 'filter') . ' <input class="form-control" type="' .
        $type . '" name="' . $key . '" value="' . s((string)$value) . '"></label></div>';
}
echo '<button class="btn btn-primary" name="action" value="preview">' . $t('preview') . '</button></form>';
if (count($rows) > cleaner::LIMIT) {
    echo $OUTPUT->notification($t('limit'), 'warning');
} else if ($rows) {
    echo $OUTPUT->heading(count($rows) . ' ' . $t('files') . ' / ' . display_size(array_sum(array_column($rows, 'filesize'))), 3);
    $table = new html_table();
    $table->head = $headers;
    $table->data = array_map(fn($row) => array_map('s', $row), $data);
    echo '<div class="table-responsive">' . html_writer::table($table) . '</div>';
    $form = $start . '<input type="hidden" name="token" value="' . s($state->token) . '">';
    echo $form . '<button class="btn btn-secondary" name="action" value="export">Excel</button></form>';
    $PAGE->requires->js_init_code("document.getElementById('cleaner-filters').addEventListener('input', function() {
        document.getElementById('cleaner-delete').hidden = true;
    });");
    echo str_replace('<form ', '<form id="cleaner-delete" ', $form) .
        '<p><label><input required type="checkbox" name="backup" value="1"> ' . $t('backup') . '</label></p>';
    $phrase = 'DELETE ' . count($rows);
    echo '<label>' . $t('confirm') . ' <bdi>' . $phrase . '</bdi> <input required dir="ltr" name="confirm" pattern="' .
        $phrase . '"></label> <button class="btn btn-danger" name="action" value="queue">' . $t('queue') . '</button></form>';
} else if ($action) {
    echo $OUTPUT->notification($t('empty'), 'info');
}
echo $OUTPUT->footer();
