<?php
// SPDX-License-Identifier: GPL-3.0-or-later

defined('MOODLE_INTERNAL') || die();
$tasks = [[
    'classname' => '\\local_assignmentcleaner\\task\\check_updates',
    'blocking' => 0, 'minute' => 'R', 'hour' => '4',
    'day' => '*', 'month' => '*', 'dayofweek' => '*',
]];
