<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_assignmentcleaner\task;

defined('MOODLE_INTERNAL') || die();

class check_updates extends \core\task\scheduled_task {
    private const COMPONENT = 'local_assignmentcleaner';
    private const REPO = 'lvlahti/lvl-Moodle-AssignmentCleaner';

    public function get_name(): string {
        return get_string('checkupdates', self::COMPONENT);
    }

    public static function newer(array $releases, string $installed): string {
        $best = $installed;
        foreach ($releases as $release) {
            $tag = $release['tag_name'] ?? '';
            if (!empty($release['draft']) || !is_string($tag) ||
                    !preg_match('/^v(\d+\.\d+\.\d+(?:-(?:alpha|beta|rc)\d*)?)$/D', $tag, $match)) {
                continue;
            }
            if (!str_contains($installed, '-') && (!empty($release['prerelease']) || str_contains($tag, '-'))) {
                continue;
            }
            foreach ($release['assets'] ?? [] as $asset) {
                if (($asset['name'] ?? '') === 'assignmentcleaner.zip' && ($asset['state'] ?? '') === 'uploaded'
                        && version_compare($match[1], $best, '>')) {
                    $best = $match[1];
                }
            }
        }
        return $best === $installed ? '' : $best;
    }

    public static function link(string $version): string {
        return 'https://github.com/' . self::REPO . '/releases/tag/v' . rawurlencode($version);
    }

    public function execute() {
        global $CFG;
        $token = getenv('ASSIGNMENTCLEANER_GITHUB_TOKEN');
        if (!$token) {
            unset_config('available', self::COMPONENT);
            set_config('checkstatus', 'notconfigured', self::COMPONENT);
            return;
        }
        require_once($CFG->libdir . '/filelib.php');
        set_config('checkstatus', 'checkfailed', self::COMPONENT);
        $client = new \curl();
        $client->setHeader(['Authorization: Bearer ' . $token, 'Accept: application/vnd.github+json',
            'User-Agent: Moodle-AssignmentCleaner']);
        $result = $client->get('https://api.github.com/repos/' . self::REPO . '/releases', ['per_page' => 100],
            ['CURLOPT_FOLLOWLOCATION' => false, 'CURLOPT_TIMEOUT' => 20, 'CURLOPT_CONNECTTIMEOUT' => 5]);
        $releases = json_decode((string)$result, true);
        if (($client->get_info()['http_code'] ?? 0) != 200 || !is_array($releases) || !array_is_list($releases)) {
            throw new \moodle_exception('checkfailed', self::COMPONENT);
        }
        $installed = \core_plugin_manager::instance()->get_plugin_info(self::COMPONENT)->release;
        $version = self::newer($releases, $installed);
        set_config('available', $version, self::COMPONENT);
        set_config('lastchecked', time(), self::COMPONENT);
        set_config('checkstatus', 'checked', self::COMPONENT);
        if (!$version || get_config(self::COMPONENT, 'notified') === $version) {
            return;
        }
        foreach (get_admins() as $admin) {
            $message = new \core\message\message();
            $message->component = self::COMPONENT;
            $message->name = 'updates';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $admin;
            $message->notification = 1;
            $message->subject = get_string_manager()->get_string('newversion', self::COMPONENT, $version, $admin->lang);
            $message->contexturl = self::link($version);
            $message->contexturlname = 'GitHub Releases';
            $message->fullmessage = $message->subject . "\n" . $message->contexturl;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '';
            $message->smallmessage = $message->subject;
            if (!message_send($message)) {
                throw new \moodle_exception('checkfailed', self::COMPONENT);
            }
        }
        set_config('notified', $version, self::COMPONENT);
    }
}
