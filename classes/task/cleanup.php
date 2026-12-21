<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner\task;

defined('MOODLE_INTERNAL') || die();

class cleanup extends \core\task\adhoc_task {
    public function execute() {
        $data = $this->get_custom_data();
        if (empty($data->filter->courses) || empty($data->filter->types) ||
                (array_diff($data->filter->types, ['uploads']) && !has_capability('local/assignmentcleaner:content',
                    \context_system::instance(), $this->get_userid())) || time() > $data->expires || !has_capability('local/assignmentcleaner:manage',
                \context_system::instance(), $this->get_userid())) {
            if (!empty($data->job)) {
                \local_assignmentcleaner\progress::state($data->job, ['status' => 'expired']);
            }
            mtrace('Assignment Cleaner: cancelled (expired or permission revoked).');
            return;
        }
        if (!empty($data->job)) {
            \local_assignmentcleaner\progress::run($data);
            return;
        }
        try {
            $count = \local_assignmentcleaner\cleaner::remove((array)$data->filter, $data->snapshot);
            mtrace("Assignment Cleaner: deleted $count items. Operator " . $this->get_userid());
        } catch (\moodle_exception $error) {
            if ($error->errorcode !== 'changed') {
                throw $error;
            }
            mtrace('Assignment Cleaner: cancelled. Refresh preview.');
        }
    }
}
