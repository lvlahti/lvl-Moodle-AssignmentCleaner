<?php
// SPDX-License-Identifier: GPL-3.0-or-later

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_assignmentcleaner_install_update' => [
        'classname' => \local_assignmentcleaner\external\install_update::class,
        'methodname' => 'execute',
        'description' => 'Install the verified Assignment Cleaner release as site administrator.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/site:config',
    ],
];
