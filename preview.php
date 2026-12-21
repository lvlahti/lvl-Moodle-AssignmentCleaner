<?php
// SPDX-License-Identifier: GPL-3.0-or-later
use local_assignmentcleaner\cleaner;
defined('MOODLE_INTERNAL') || die();
if ($plan) {
    echo '<section id="ac-results" class="mt-4"><h3>' . $t('preview') . ' · ' . $plan['count'] . ' ' . $t('items') .
        ' · ' . $plan['files'] . ' ' . $t('files') . ' · ' . display_size($plan['bytes']) . '</h3>';
    foreach ($space['stats'] as $label => $value) {
        echo html_writer::div(s($label . ' · ' . $value), 'd-inline-block border rounded p-2 m-1');
    }
    echo html_writer::div($t('spacehelp'), 'small mb-2');
    echo html_writer::div($t('exclude') . ' — ' . s(implode(', ', array_map(fn($e) => $e === '' ?
        $t('nosuffix') : $e, $filter['exclude'])) ?: '—'), 'mb-2');
    if (!empty($filter['group'])) {
        echo html_writer::div($t($filter['group']) . ' — ' . s($filter['focusname']), 'alert alert-info');
    }
    echo html_writer::div($t('pausehelp'), 'small mb-2');
    if (array_intersect(cleaner::PDF_TYPES, $filter['types'])) {
        echo $OUTPUT->notification($t('pdfhint'), 'warning');
    }
    if (array_intersect(['feedbackfiles', 'teacheruploads', 'pdffiles'], $filter['types'])) {
        echo $OUTPUT->notification($t('feedbackscope'), 'warning');
    }
    $table = new html_table();
    $headers[3] = $t('volume');
    $table->head = $headers;
    foreach ($records as $record) {
        $record[3] = display_size($record[3]);
        $table->data[] = array_map('s', $record);
    }
    echo '<div class="table-responsive">' . html_writer::table($table) . '</div>';
    if ($plan['count']) {
        $form = $start . '<input type="hidden" name="token" value="' . s($state->token) . '">';
        echo $form . '<button class="btn btn-secondary" name="action" value="export">Excel</button></form>';
        echo $form . '<p><label><input required type="checkbox" name="backup" value="1"> ' . $t('backup') . '</label></p>';
        $phrase = 'DELETE ' . $plan['count'];
        echo '<label>' . $t('confirm') . ' <bdi>' . $phrase . '</bdi> <input required dir="ltr" name="confirm" pattern="' .
            $phrase . '"></label> <button class="btn btn-danger" name="action" value="queue">' . $t('queue') . '</button></form>';
    } else {
        echo $OUTPUT->notification($t('empty'), 'info');
    }
    echo '</section>';
}
