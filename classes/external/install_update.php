<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;
use local_assignmentcleaner\updater;

defined('MOODLE_INTERNAL') || die();

final class install_update extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['digest' => new external_value(PARAM_ALPHANUM, 'Release SHA-256')]);
    }

    public static function execute(string $digest): bool {
        $args = self::validate_parameters(self::execute_parameters(), ['digest' => $digest]);
        self::validate_context(\context_system::instance());
        updater::install($args['digest']);
        return true;
    }

    public static function execute_returns(): external_value {
        return new external_value(PARAM_BOOL, 'Package installed');
    }
}
