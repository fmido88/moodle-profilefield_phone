<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace profilefield_phone\task;

use profilefield_phone\local\metadata;

/**
 * Download the latest numbering rules to the data directory.
 *
 * The file is built weekly in the plugin's repository from the libphonenumber metadata. It is data only,
 * nothing in it is executed.
 *
 * @package    profilefield_phone
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_phone_data extends \core\task\scheduled_task {
    /**
     * Address of the latest file.
     * @var string
     */
    public const URL = 'https://raw.githubusercontent.com/fmido88/moodle-profilefield_phone/main/data/phonedata.json';

    /**
     * Task name.
     * @return string
     */
    public function get_name() {
        return get_string('updatephonedata', 'profilefield_phone');
    }

    /**
     * Download the file, check it then save it. The current data are kept if anything goes wrong.
     * @return void
     */
    public function execute() {
        $content = $this->download();

        try {
            $saved = metadata::save($content);
        } catch (\UnexpectedValueException $e) {
            throw new \moodle_exception('invaliddata', 'profilefield_phone', '', null, $e->getMessage());
        }

        mtrace(($saved ? 'Updated to version ' : 'Already up to date, version ') . metadata::get_version());
    }

    /**
     * Get the content of the latest file.
     * @return string
     */
    protected function download(): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $curl = new \curl();
        $content = $curl->get(self::URL, [], [
            'CURLOPT_CONNECTTIMEOUT' => 20,
            'CURLOPT_TIMEOUT'        => 60,
        ]);

        $info = $curl->get_info();
        if ($curl->get_errno() || (int)($info['http_code'] ?? 0) !== 200) {
            $reason = $curl->error ?: 'HTTP ' . ($info['http_code'] ?? 0);
            throw new \moodle_exception('cannotdownloaddata', 'profilefield_phone', '', null, 'Phone data download failed: ' . $reason);
        }

        return $content;
    }
}
