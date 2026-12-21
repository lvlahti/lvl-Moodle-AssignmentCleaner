<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner;

defined('MOODLE_INTERNAL') || die();

final class updater_test extends \advanced_testcase {
    public function test_validation(): void {
        $path = make_request_directory() . '/test.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('assignmentcleaner/version.php', <<<'SOURCE'
<?php
$plugin->component = 'local_assignmentcleaner';
$plugin->version = 2026122106;
$plugin->release = '0.3.0-alpha';
SOURCE);
        $zip->addFromString('assignmentcleaner/index.php', '<?php');
        $zip->addFromString('assignmentcleaner/classes/updater.php', '<?php');
        $zip->close();
        $hash = hash_file('sha256', $path);
        updater::validate($path, $hash, '0.3.0-alpha', 2026122105);
        foreach ([['bad', '0.3.0-alpha', 0], [$hash, '0.2.0-alpha', 0], [$hash, '0.3.0-alpha', 2026122106]] as $args) {
            try {
                updater::validate($path, ...$args);
                $this->fail('Invalid package accepted');
            } catch (\moodle_exception $error) {
                $this->assertSame('badpackage', $error->errorcode);
            }
        }
    }
}
