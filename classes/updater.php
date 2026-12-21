<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner;

defined('MOODLE_INTERNAL') || die();

final class updater {
    public const COMPONENT = 'local_assignmentcleaner';
    public const REPO = 'lvlahti/lvl-Moodle-AssignmentCleaner';
    private const LIMIT = 16777216;

    private static function tls(): array {
        $options = ['CURLOPT_SSL_VERIFYPEER' => true, 'CURLOPT_SSL_VERIFYHOST' => 2];
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $options['CURLOPT_SSL_OPTIONS'] = CURLSSLOPT_NATIVE_CA;
        }
        return $options;
    }

    public static function refresh(): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $client = new \curl();
        $client->setHeader(['Accept: application/vnd.github+json', 'User-Agent: Moodle-AssignmentCleaner']);
        $response = $client->get('https://api.github.com/repos/' . self::REPO . '/releases', ['per_page' => 100],
            ['CURLOPT_FOLLOWLOCATION' => false, 'CURLOPT_TIMEOUT' => 25, 'CURLOPT_CONNECTTIMEOUT' => 8] + self::tls());
        $releases = json_decode((string)$response, true);
        if (($client->get_info()['http_code'] ?? 0) != 200 || !is_array($releases) || !array_is_list($releases)) {
            set_config('checkstatus', 'checkfailed', self::COMPONENT);
            throw new \moodle_exception('checkfailed', self::COMPONENT);
        }
        $installed = \core_plugin_manager::instance()->get_plugin_info(self::COMPONENT)->release;
        $version = task\check_updates::newer($releases, $installed);
        $info = ['version' => $version, 'digest' => '', 'notes' => ''];
        foreach ($releases as $release) {
            if (!$version || ($release['tag_name'] ?? '') !== 'v' . $version || !empty($release['draft'])) {
                continue;
            }
            $info['notes'] = \core_text::substr((string)($release['body'] ?? ''), 0, 3000);
            foreach ($release['assets'] ?? [] as $asset) {
                if (($asset['name'] ?? '') === 'assignmentcleaner.zip' && ($asset['state'] ?? '') === 'uploaded'
                        && ($asset['size'] ?? 0) > 0 && $asset['size'] <= self::LIMIT
                        && preg_match('/^sha256:([a-f0-9]{64})$/D', $asset['digest'] ?? '', $m)) {
                    $info['digest'] = $m[1];
                }
            }
            break;
        }
        set_config('releaseinfo', json_encode($info, JSON_THROW_ON_ERROR), self::COMPONENT);
        set_config('lastchecked', time(), self::COMPONENT);
        set_config('checkstatus', 'checked', self::COMPONENT);
        return $info;
    }

    public static function blocked(): bool {
        global $CFG;
        $manager = \core_plugin_manager::instance();
        $local = $manager->get_plugin_info(self::COMPONENT);
        return !empty($CFG->disableupdateautodeploy) || !empty($CFG->upgraderunning) ||
            !empty($CFG->outagelessupgrade) || !class_exists(\ZipArchive::class) ||
            !$local || $local->versiondisk != $local->versiondb || is_dir($local->rootdir . '/.git') ||
            !$manager->is_remote_plugin_installable(self::COMPONENT, $local->versiondisk, $reason, false);
    }

    public static function validate(string $path, string $digest, string $version, int $installed): void {
        $error = new \moodle_exception('badpackage', self::COMPONENT);
        if (!is_file($path) || filesize($path) > self::LIMIT || !hash_equals($digest, hash_file('sha256', $path))) {
            throw $error;
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CHECKCONS) !== true) {
            throw $error;
        }
        try {
            $size = 0;
            $seen = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $name = $entry['name'];
                $size += $entry['size'];
                if (!str_starts_with($name, 'assignmentcleaner/') || isset($seen[strtolower($name)]) ||
                        preg_match('~(^|/)\.{1,2}(/|$)|[\\\\:\x00]~', $name) || $size > 4 * self::LIMIT ||
                        !$zip->getExternalAttributesIndex($i, $os, $attr) || (($attr >> 16) & 0170000) === 0120000) {
                    throw $error;
                }
                $seen[strtolower($name)] = true;
            }
            $source = $zip->getFromName('assignmentcleaner/version.php');
            if (!$source || !isset($seen['assignmentcleaner/index.php'], $seen['assignmentcleaner/classes/updater.php']) ||
                    !preg_match('~\$plugin->component\s*=\s*\'local_assignmentcleaner\'\s*;~', $source) ||
                    !preg_match('~\$plugin->version\s*=\s*(\d+)\s*;~', $source, $build) ||
                    (int)$build[1] <= $installed ||
                    !preg_match('~\$plugin->release\s*=\s*\'([^\']+)\'\s*;~', $source, $release) ||
                    $release[1] !== $version) {
                throw $error;
            }
        } finally {
            $zip->close();
        }
    }

    public static function install(string $digest): void {
        global $CFG;
        require_capability('moodle/site:config', \context_system::instance());
        require_sesskey();
        if (!is_siteadmin() || !defined('AJAX_SCRIPT') || !AJAX_SCRIPT || $_SERVER['REQUEST_METHOD'] !== 'POST' || self::blocked()) {
            throw new \moodle_exception('deployblocked', self::COMPONENT);
        }
        $lock = \core\lock\lock_config::get_lock_factory(self::COMPONENT)->get_lock('delete', 0);
        if (!$lock) {
            throw new \moodle_exception('deploybusy', self::COMPONENT);
        }
        try {
            $info = self::refresh();
            if (!$info['version'] || !$info['digest'] || !hash_equals($info['digest'], $digest)) {
                throw new \moodle_exception('badpackage', self::COMPONENT);
            }
            $path = make_request_directory() . '/assignmentcleaner.zip';
            $url = 'https://github.com/' . self::REPO . '/releases/download/v' . $info['version'] . '/assignmentcleaner.zip';
            $client = new \curl();
            $client->setHeader(['User-Agent: Moodle-AssignmentCleaner']);
            $data = $client->get($url, [], ['CURLOPT_TIMEOUT' => 60, 'CURLOPT_CONNECTTIMEOUT' => 10,
                'CURLOPT_FOLLOWLOCATION' => true, 'CURLOPT_MAXREDIRS' => 4, 'CURLOPT_MAXFILESIZE' => self::LIMIT,
                'CURLOPT_REDIR_PROTOCOLS' => CURLPROTO_HTTPS] + self::tls());
            if (($client->get_info()['http_code'] ?? 0) != 200 || !is_string($data) || strlen($data) > self::LIMIT ||
                    file_put_contents($path, $data) !== strlen($data)) {
                throw new \moodle_exception('downloadfailed', self::COMPONENT);
            }
            $manager = \core_plugin_manager::instance();
            $local = $manager->get_plugin_info(self::COMPONENT);
            self::validate($path, $digest, $info['version'], $local->versiondisk);
            if (moodle_needs_upgrading(false) || self::blocked()) {
                throw new \moodle_exception('deploybusy', self::COMPONENT);
            }
            require_once($CFG->libdir . '/environmentlib.php');
            [$ok] = check_moodle_environment($CFG->release, ENV_SELECT_RELEASE);
            if (!$ok) {
                throw new \moodle_exception('envfailed', self::COMPONENT);
            }
            $package = (object)['component' => self::COMPONENT, 'zipfilepath' => $path];
            if (!$manager->install_plugins([$package], true, true) ||
                    !is_file($local->rootdir . '/index.php') || !is_file($local->rootdir . '/version.php')) {
                throw new \moodle_exception('install_plugins_failed', 'core_plugin');
            }
        } finally {
            $lock->release();
        }
    }
}
