<?php
// SPDX-License-Identifier: GPL-3.0-or-later

use local_assignmentcleaner\cleaner;
use local_assignmentcleaner\filters;
use local_assignmentcleaner\report;
use local_assignmentcleaner\progress;
use local_assignmentcleaner\updater;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_login();
admin_externalpage_setup('local_assignmentcleaner');
require_capability('local/assignmentcleaner:manage', context_system::instance());
$t = fn($key) => get_string($key, 'local_assignmentcleaner');
$url = new moodle_url('/local/assignmentcleaner/index.php');
$action = optional_param('action', '', PARAM_ALPHA);
if ($action === 'checkupdate') {
    require_sesskey();
    require_capability('moodle/site:config', context_system::instance());
    if (!is_siteadmin() || !data_submitted()) {
        throw new invalid_parameter_exception();
    }
    updater::refresh();
    redirect($url);
}
$job = optional_param('job', '', PARAM_ALPHANUM);
$jobs = $SESSION->acjobs ?? [];
if (!$job && $jobs) {
    $job = array_key_last($jobs);
}
$active = $jobs[$job] ?? null;
if ($active && $active['owner'] !== (int)$USER->id) {
    $active = null;
}
if (in_array($action, ['track', 'pause', 'resume'], true)) {
    require_sesskey();
    if (!$active || !data_submitted()) {
        throw new moodle_exception('changed', 'local_assignmentcleaner');
    }
    $state = progress::state($job);
    if ($action === 'pause' && in_array($state['status'], ['waiting', 'running', 'checking'], true)) {
        $state = progress::state($job, ['pause' => true]);
    }
    if ($action === 'resume' && $state['status'] === 'paused') {
        $active['expires'] = time() + 3600;
        $state = progress::state($job, ['status' => 'waiting', 'pause' => false]);
        try {
            progress::enqueue($active);
        } catch (Throwable $e) {
            progress::state($job, ['status' => 'paused', 'pause' => true]);
            throw $e;
        }
    }
    $state['label'] = $t($state['pause'] && in_array($state['status'], ['waiting', 'running', 'checking'], true)
        ? 'pausing' : $state['status']);
    $state['volume'] = display_size($state['bytes'] + ($state['partialbytes'] ?? 0)) . ' / ' . display_size($state['totalbytes']);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($state, JSON_THROW_ON_ERROR);
    exit;
}
$state = $SESSION->local_assignmentcleaner ?? null;
$filter = ['courses' => [], 'types' => ['uploads'], 'mode' => 'all', 'minimum' => 0, 'before' => 0, 'exclude' => []];
$date = '';
$size = '0';
$unit = 'kb';
$plan = null;
$extended = has_capability('local/assignmentcleaner:content', context_system::instance());
if ($action) {
    require_sesskey();
    if (!data_submitted()) {
        throw new invalid_parameter_exception();
    }
    if (in_array($action, ['preview', 'extensions', 'rankexport'], true)) {
        $date = optional_param('before', '', PARAM_RAW_TRIMMED);
        try {
            $cutoff = filters::cutoff($date, core_date::get_user_timezone_object());
            $size = optional_param('minimum', '', PARAM_RAW_TRIMMED);
            $unit = optional_param('unit', 'kb', PARAM_ALPHA);
            $minimum = filters::minimum($size, $unit);
        } catch (moodle_exception $error) {
            if ($action !== 'extensions') {
                throw $error;
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => $error->getMessage()]);
            exit;
        }
        $ids = required_param('courses', PARAM_RAW);
        $excluded = json_decode(required_param('exclude', PARAM_RAW), true);
        if (!preg_match('/^[1-9]\d*(,[1-9]\d*)*$/D', $ids) || !is_array($excluded) ||
                array_filter($excluded, fn($value) => !is_string($value))) {
            throw new invalid_parameter_exception();
        }
        $group = optional_param('group', '', PARAM_ALPHA);
        $keys = json_decode(optional_param('keys', '[]', PARAM_RAW), true);
        if (!is_array($keys) || ($group !== '' && (!in_array($group, report::GROUPS, true) ||
                count($keys) !== 1 || !is_string($keys[0] ?? null)))) {
            throw new invalid_parameter_exception();
        }
        $filter = [
            'group' => $group, 'keys' => $keys, 'focusname' => optional_param('focusname', '', PARAM_RAW),
            'courses' => array_map('intval', explode(',', $ids)),
            'types' => array_values(array_unique(required_param_array('types', PARAM_ALPHA))),
            'mode' => required_param('mode', PARAM_ALPHA),
            'exclude' => array_values($excluded),
            'minimum' => $minimum,
            'before' => $cutoff,
        ];
    } else {
        if (!$state || time() > $state->expires || !hash_equals($state->token, required_param('token', PARAM_ALPHANUM))) {
            throw new moodle_exception('changed', 'local_assignmentcleaner');
        }
        $filter = $state->filter;
    }
    if (array_diff($filter['types'], ['uploads'])) {
        require_capability('local/assignmentcleaner:content', context_system::instance());
    }
    if ($action === 'rankexport') {
        \core\session\manager::write_close();
        \core_php_time_limit::raise(0);
        \local_assignmentcleaner\rankbook::download(report::build($filter, null, 0, true));
        exit;
    }
    $stream = in_array($action, ['extensions', 'preview'], true) && optional_param('stream', false, PARAM_BOOL);
    $tick = null;
    if ($stream) {
        header('Content-Type: application/x-ndjson; charset=utf-8');
        header('X-Accel-Buffering: no');
        header('Cache-Control: no-store');
        $tick = static function($done, $total, $phase) {
            static $last = 0;
            if ($done < $total && microtime(true) - $last < 0.2) {
                return;
            }
            $last = microtime(true);
            echo json_encode(compact('done', 'total', 'phase')) . "\n";
            if (ob_get_level()) {
                @ob_flush();
            }
            flush();
        };
    }
    if ($action === 'extensions') {
        \core\session\manager::write_close();
        if (!$stream) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(report::build($filter, $tick, optional_param('allranks', false, PARAM_BOOL) ? 0 : 100), JSON_THROW_ON_ERROR);
        exit;
    }
    $storage = $action === 'preview' ? new \local_assignmentcleaner\storage() : null;
    $plan = cleaner::scan($filter, $storage ? fn($row) => $storage->add($row) : null, $tick);
    if ($storage) {
        $space = $storage->calculate($tick);
    }
    if ($action === 'preview') {
        unset($SESSION->local_assignmentcleaner);
        if ($plan['count']) {
            $state = $SESSION->local_assignmentcleaner = (object)[
                'filter' => $filter, 'snapshot' => $plan['snapshot'],
                'token' => random_string(32), 'expires' => time() + 900,
            ];
        }
    } else {
        if (!hash_equals($state->snapshot, $plan['snapshot'])) {
            throw new moodle_exception('changed', 'local_assignmentcleaner');
        }
        if ($action === 'queue' && required_param('confirm', PARAM_RAW) === 'DELETE ' . $plan['count']
                && required_param('backup', PARAM_BOOL)) {
            progress::start($filter, $plan);
            unset($SESSION->local_assignmentcleaner);
            redirect($url, $t('queued'));
        }
        if ($action !== 'export') {
            throw new moodle_exception('changed', 'local_assignmentcleaner');
        }
    }
}
$headers = array_map($t, array_merge(['branch', 'course', 'files', 'size'], $filter['types']));
$records = [];
foreach ($plan['summary'] ?? [] as $line) {
    $records[] = array_merge([$line['branch'], $line['course'], $line['files'], $line['size']],
        array_map(fn($type) => $line['counts'][$type] ?? 0, $filter['types']));
}
if ($action === 'export') {
    \core\dataformat::download_data('assignment-summary', 'excel', $headers, $records);
    exit;
}
if (!empty($stream)) {
    ob_start();
    $start = '<form method="post" action="' . $url->out() . '"><input type="hidden" name="sesskey" value="' . sesskey() . '">';
    require(__DIR__ . '/preview.php');
    echo json_encode(['html' => ob_get_clean()], JSON_THROW_ON_ERROR);
    exit;
}
$PAGE->requires->js_init_code(file_get_contents(__DIR__ . '/tree.js'));
echo $OUTPUT->header();
echo $OUTPUT->heading($t('pluginname'));
if (is_siteadmin()) {
    echo html_writer::link(new moodle_url('/local/assignmentcleaner/trash.php'), $t('trash'),
        ['class' => 'btn btn-outline-secondary mb-3', 'id' => 'ac-trash']);
    $config = get_config('local_assignmentcleaner');
    $installed = core_plugin_manager::instance()->get_plugin_info('local_assignmentcleaner')->release;
    $status = $config->checkstatus ?? 'pendingcheck';
    $last = empty($config->lastchecked) ? '' : ' · ' . userdate($config->lastchecked);
    $info = json_decode($config->releaseinfo ?? '{}', true);
    $available = $info['version'] ?? '';
    $startupdate = '<form method="post" class="d-inline" action="' . $url->out() .
        '"><input type="hidden" name="sesskey" value="' . sesskey() . '">';
    echo '<section class="border rounded p-3 mb-3"><div class="d-flex flex-wrap align-items-center justify-content-between">' .
        '<strong>Assignment Cleaner <bdi>' . s($installed) . '</bdi></strong>' . $startupdate .
        '<button class="btn btn-outline-primary btn-sm" name="action" value="checkupdate">' .
        $t('checknow') . '</button></form></div>';
    echo html_writer::div($t($status) . $last, 'small text-muted my-2');
    if ($available && version_compare($available, $installed, '>')) {
        echo html_writer::link(\local_assignmentcleaner\task\check_updates::link($available),
            get_string('newversion', 'local_assignmentcleaner', s($available)));
        echo '<div class="my-2" style="white-space:pre-wrap;overflow-wrap:anywhere">' . s($info['notes'] ?? '') . '</div>';
        if (empty($info['digest']) || updater::blocked()) {
            echo $OUTPUT->notification($t(empty($info['digest']) ? 'badpackage' : 'deployblocked'), 'warning');
        } else {
            $upgrade = new moodle_url('/admin/index.php', ['cache' => 0, 'confirmrelease' => 1, 'confirmplugincheck' => 1]);
            echo '<p class="small">' . $t('updatehint') . '</p>' .
                '<button class="btn btn-primary" id="ac-install" disabled type="button" data-digest="' . s($info['digest']) .
                '" data-next="' . $upgrade->out() . '" data-busy="' . s($t('installing')) . '">' .
                $t('installnow') . ' <bdi>' . s($available) . '</bdi></button>';
            $PAGE->requires->js_init_code(<<<'JS'
require(['core/ajax', 'core/notification'], function(Ajax, Notification) {
    const install = document.getElementById('ac-install');
    install.disabled = false;
    install.addEventListener('click', async function() {
        const title = install.textContent;
        install.disabled = true;
        install.textContent = install.dataset.busy;
        try {
            await Ajax.call([{methodname: 'local_assignmentcleaner_install_update',
                args: {digest: install.dataset.digest}}])[0];
            window.location.assign(install.dataset.next);
        } catch (error) {
            install.disabled = false;
            install.textContent = title;
            Notification.exception(error);
        }
    });
});
JS
            );
        }
    } else if ($status === 'checked' && isset($info['version'])) {
        echo html_writer::div($t('currentversion'), 'text-success');
    }
    echo '</section>';
}

if ($active) {
    if (count($jobs) > 1) {
        foreach (array_reverse($jobs, true) as $key => $entry) {
            $link = new moodle_url($url, ['job' => $key]);
            $label = userdate($entry['expires'] - 3600, '%H:%M:%S') . ' · ' . s($entry['parts'][0]['name']);
            echo html_writer::link($link, $label, ['class' => 'btn btn-sm mx-1 ' .
                ($job === $key ? 'btn-primary' : 'btn-outline-secondary')]);
        }
    }
    echo '<section class="border rounded p-3 my-3" id="ac-job" data-job="' . s($job) . '">' .
        '<h4>' . $t('progress') . '</h4><div aria-live="polite" id="ac-status" data-error="' . s($t('trackerror')) . '"></div>' .
        '<progress class="w-100 my-2" max="100" value="0"></progress><div class="d-flex flex-wrap">';
    foreach (['coursecount', 'filecount', 'totalvolume', 'items', 'errors'] as $metric) {
        echo '<div class="mx-2">' . $t($metric) . ' <bdi id="ac-' . $metric . '"></bdi></div>';
    }
    foreach (['pause', 'resume'] as $control) {
        echo '<button type="button" hidden class="btn btn-secondary mx-2" id="ac-' . $control . '">' . $t($control) . '</button>';
    }
    echo '</div><small>' . $t('pausehelp') . '</small></section>';
}
echo $OUTPUT->notification($t('warning'), 'warning');
$start = '<form method="post" action="' . $url->out() . '"><input type="hidden" name="sesskey" value="' . sesskey() . '">';
echo str_replace('<form ', '<form id="ac-filter" ', $start);
echo '<input type="hidden" name="courses"><input type="hidden" name="exclude" value="' .
    s(json_encode($filter['exclude'])) . '">';
$categories = $courses = [];
foreach ($DB->get_records('course_categories', null, 'sortorder', 'id,name,parent,visible') as $cat) {
    $categories[$cat->parent][] = $cat;
}
foreach ($DB->get_records_select('course', 'id <> ?', [SITEID], 'sortorder', 'id,fullname,category,visible,shortname') as $course) {
    $courses[$course->category][] = $course;
}
$selected = array_flip($filter['courses']);
$tree = function($parent) use (&$tree, $categories, $courses, $selected, $t) {
    echo '<ul class="list-unstyled mx-3">';
    foreach ($categories[$parent] ?? [] as $cat) {
        echo '<li class="my-2"><details><summary><label><input type="checkbox" data-branch> ' .
            format_string($cat->name) . ($cat->visible ? '' : ' · ' . $t('hiddenitem')) . '</label></summary>';
        $tree($cat->id);
        echo '</details></li>';
    }
    foreach ($courses[$parent] ?? [] as $course) {
        echo '<li><label><input type="checkbox" data-course value="' . (int)$course->id . '" ' .
            (isset($selected[$course->id]) ? 'checked' : '') . '> ' . format_string($course->fullname) .
            ' <small class="text-muted">' . s($course->shortname) . ($course->visible ? '' : ' · ' . $t('hiddenitem')) .
            '</small></label></li>';
    }
    echo '</ul>';
};
echo '<div class="row"><div class="col-lg-6"><fieldset class="border rounded p-3 mb-3"><legend>' .
    $t('category') . ' · <span id="ac-count"></span> ' . $t('courses') . '</legend><div style="max-height:30rem;overflow:auto">';
$tree(0);
echo '</div></fieldset></div><div class="col-lg-6"><h3>' . $t('targets') . '</h3>';
foreach (cleaner::GROUPS as $group => $types) {
    echo '<fieldset class="border rounded mb-2 p-2"><legend class="h5">' . $t($group) . '</legend>';
    foreach ($types as $type) {
        if ($type === 'feedbackfiles') {
            $chosen = array_intersect(cleaner::FEEDBACK_TYPES, $filter['types']);
            if (in_array($type, $filter['types'], true)) {
                $chosen = array_merge(['teacheruploads', 'pdffiles'], $chosen);
            }
            $expanded = !empty($chosen);
            echo '<div class="d-flex align-items-center flex-wrap"><label class="mx-2 mb-0">' .
                '<input type="checkbox" id="ac-feedback" ' .
                (count($chosen) === count(cleaner::FEEDBACK_TYPES) ? 'checked ' : '') . (!$extended ? 'disabled' : '') .
                '> ' . $t($type) . '</label><button type="button" class="btn btn-sm btn-link" id="ac-pdf-toggle" ' .
                'aria-controls="ac-pdf-options" aria-expanded="' . ($expanded ? 'true' : 'false') . '">' .
                '<span aria-hidden="true">' . ($expanded ? '▴' : '▾') . '</span> ' . $t('pdfdetails') .
                ' <bdi id="ac-pdf-count">' . count($chosen) . ' / ' . count(cleaner::FEEDBACK_TYPES) . '</bdi></button></div>';
            echo '<div class="mx-3 my-2 border rounded p-2" id="ac-pdf-options" ' . ($expanded ? '' : 'hidden') . '>';
            foreach (cleaner::FEEDBACK_TYPES as $child) {
                echo '<label class="d-block mx-2"><input type="checkbox" name="types[]" value="' . $child . '" ' .
                    (in_array($child, $chosen, true) ? 'checked ' : '') . (!$extended ? 'disabled' : '') .
                    '> ' . $t($child) . '</label>';
            }
            echo '<div class="small text-muted">' . $t('pdfhint') . '</div></div>';
            continue;
        }
        echo '<label class="mx-2"><input type="checkbox" name="types[]" value="' . $type . '" ' .
            (in_array($type, $filter['types']) ? 'checked' : '') . (!$extended && $type !== 'uploads' ? ' disabled' : '') .
            '> ' . $t($type) . '</label>';
    }
    if ($group === 'teacher') {
        echo html_writer::div($t('feedbackscope'), 'small text-muted');
    }
    echo '</fieldset>';
}
echo '</div></div>';
echo '<div class="row mb-3"><div class="col-lg-4"><label>' . $t('mode') . '<br>';
echo html_writer::select(['draft' => $t('draft'), 'older' => $t('older'), 'all' => $t('all')],
    'mode', $filter['mode'], false) . '</label><p class="small text-muted">' . $t('modehelp') . '</p></div>';
echo '<div class="col-lg-4"><label for="ac-open">' . $t('beforefilter') . '</label>';
echo '<input type="hidden" name="before" value="' . s($date) . '">';
echo '<div class="d-flex"><button id="ac-open" type="button" class="btn btn-outline-primary flex-grow-1" ' .
    'aria-haspopup="dialog" data-empty="' . s($t('alldates')) . '"><i class="fa fa-calendar mx-2" aria-hidden="true"></i>' .
    '<bdi>' . s($date ?: $t('alldates')) . '</bdi></button>' .
    '<button type="button" class="btn btn-link" id="ac-clear">' . $t('cleardate') . '</button></div>' .
    '<p class="small text-muted">' . $t('datehelp') . '</p></div>';
echo '<div class="col-lg-4"><label for="ac-size">' . $t('minimumfilter') . '</label><div class="d-flex">' .
    '<input id="ac-size" class="form-control" type="text" dir="ltr" name="minimum" inputmode="numeric" ' .
    'maxlength="12" value="' . s($size) . '" style="min-width:0">' .
    html_writer::select(['kb' => $t('kb'), 'mb' => $t('mb'), 'gb' => $t('gb')], 'unit', $unit, false,
        ['aria-label' => $t('sizeunit'), 'class' => 'form-select mx-1', 'style' => 'width:auto']) .
    '</div><p class="small text-muted">' . $t('sizehelp') . '</p></div>';
echo '</div><fieldset class="border rounded p-3 mb-3"><legend>' . $t('exclude') . '</legend>';
echo '<div id="ac-ext" aria-live="polite" data-empty="' . s($t('noext')) . '" data-loading="' . s($t('loading')) .
    '" data-retry="' . s($t('retry')) . '" data-failed="' . s($t('failed')) . '" data-none="' . s($t('nosuffix')) . '"></div></fieldset>';
echo '<input type="hidden" name="group" value="' . s($filter['group'] ?? '') . '">' .
    '<input type="hidden" name="keys" value="' . s(json_encode($filter['keys'] ?? [])) . '">' .
    '<input type="hidden" name="focusname" value="' . s($filter['focusname'] ?? '') . '">';
$labels = array_combine($keys = ['scanning', 'hashes', 'elapsed', 'eta', 'livestats', 'preview'], array_map($t, $keys));
echo '<div id="ac-meter" data-failed="' . s($t('scanfailed')) . '" hidden class="alert alert-info shadow-sm" style="position:fixed;bottom:2rem;inset-inline-start:5%;width:min(90%,32rem);z-index:1050" data-labels="' .
    s(json_encode($labels)) . '"><div role="status"></div><progress max="100" class="w-100"></progress></div>';
echo '<section class="border rounded p-3 mb-3" id="ac-live" hidden><h4>' . $t('livestats') . '</h4>' .
    '<div id="ac-stats" class="d-flex flex-wrap mb-3" aria-live="polite"></div>' .
    '<p class="small">' . $t('spacehelp') . '</p><details class="mb-3"><summary>' . $t('duplicates') .
    '</summary><p>' . $t('duphelp') . '</p><div id="ac-dups" data-empty="' . s($t('nodups')) .
    '" style="max-height:24rem;overflow:auto"></div></details>' .
    '<div id="ac-focus" hidden><strong></strong> <button type="button" class="btn btn-link">' . $t('resetfocus') .
    '</button></div><details><summary>' . $t('topusage') . '</summary><p class="small">' . $t('tophelp') . '</p>' .
    '<div class="d-flex flex-wrap align-items-center gap-2 mb-2"><select id="ac-ranking" aria-label="' . $t('topusage') . '" class="form-select w-auto mb-2">';
foreach (report::GROUPS as $key) {
    echo '<option value="' . $key . '">' . $t($key) . '</option>';
}
echo '</select><label class="d-flex align-items-center mx-2">' . $t('ranklimit') .
    '<select class="form-select w-auto mx-2" id="ac-limit"><option>20</option><option>50</option><option>100</option>' .
    '<option value="0">' . $t('rankall') . '</option></select></label>' .
    '<button class="btn btn-outline-success mb-2" type="button" id="ac-rankexport">' . $t('rankexcel') .
    '</button></div><div class="table-responsive" style="max-height:60vh"><table class="table table-sm"><thead><tr><th>' . $t('rankname') .
    '</th><th>' . $t('filecount') . '</th><th>' . $t('volume') . '</th><th>' . $t('selectrow') . '</th></tr></thead>' .
    '<tbody id="ac-ranks" data-select="' . s($t('selectrow')) . '"></tbody></table></div></details></section>';
echo '<button class="btn btn-primary" disabled id="ac-preview" name="action" value="preview">' .
    $t('preview') . '</button></form>';
require(__DIR__ . '/preview.php');
$calendar = filters::calendar(core_date::get_user_timezone_object());
echo '<dialog id="ac-calendar" class="rounded border shadow p-3" dir="rtl" aria-labelledby="ac-title" ' .
    'style="width:23rem;max-width:94vw" data-calendar="' . s(json_encode($calendar)) . '">' .
    '<h4 id="ac-title">' . $t('beforefilter') . '</h4><div class="d-flex align-items-center justify-content-between">' .
    '<button type="button" id="ac-prev" class="btn btn-light" aria-label="' . $t('prevmonth') . '">❯</button>' .
    '<select id="ac-month" class="form-select w-auto" aria-label="' . $t('monthname') . '"></select>' .
    '<select id="ac-year" class="form-select w-auto" aria-label="' . $t('yearname') . '"></select>' .
    '<button type="button" id="ac-next" class="btn btn-light" aria-label="' . $t('nextmonth') . '">❮</button></div>' .
    '<div id="ac-days" class="my-3 text-center" style="display:grid;grid-template-columns:repeat(7,1fr);gap:2px"></div>' .
    '<div class="d-flex justify-content-between"><button type="button" class="btn btn-outline-primary" id="ac-today">' .
    $t('today') . '</button><button type="button" class="btn btn-secondary" id="ac-cancel">' . get_string('cancel') .
    '</button></div></dialog>';
echo $OUTPUT->footer();
