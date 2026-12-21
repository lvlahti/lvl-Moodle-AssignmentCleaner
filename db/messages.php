<?php
// SPDX-License-Identifier: GPL-3.0-or-later

defined('MOODLE_INTERNAL') || die();
$messageproviders = [
    'updates' => [
        'capability' => 'moodle/site:config',
        'defaults' => ['popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED],
    ],
];
