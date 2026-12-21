<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner\task;

defined('MOODLE_INTERNAL') || die();

class cleanup extends \core\task\adhoc_task {
    public function execute() {
        $data = $this->get_custom_data();
        if (time() > $data->expires || !has_capability('local/assignmentcleaner:manage',
                \context_system::instance(), $this->get_userid())) {
            mtrace('Assignment Cleaner: cancelled (expired or permission revoked).');
            return;
        }
        try {
            $count = \local_assignmentcleaner\cleaner::remove((array)$data->filter, $data->snapshot);
            mtrace("Assignment Cleaner: deleted $count files. Operator " . $this->get_userid());
        } catch (\moodle_exception $error) {
            if ($error->errorcode !== 'changed') {
                throw $error;
            }
            mtrace('Assignment Cleaner: cancelled. Refresh preview.');
        }
    }
}
