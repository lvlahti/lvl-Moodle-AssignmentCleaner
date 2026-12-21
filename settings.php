<?php
// SPDX-License-Identifier: GPL-3.0-or-later

defined('MOODLE_INTERNAL') || die();
if (has_capability('local/assignmentcleaner:manage', context_system::instance())) {
    $ADMIN->add('reports', new admin_externalpage('local_assignmentcleaner',
        get_string('pluginname', 'local_assignmentcleaner'),
        new moodle_url('/local/assignmentcleaner/index.php'), 'local/assignmentcleaner:manage'));
}
