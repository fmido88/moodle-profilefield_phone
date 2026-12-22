<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace profilefield_phone\task;

use advanced_testcase;
use profilefield_phone\local\metadata;

/**
 * Tests for the task updating the numbering rules.
 *
 * @package    profilefield_phone
 * @covers     \profilefield_phone\task\update_phone_data
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class update_phone_data_test extends advanced_testcase {
    /**
     * Start without any downloaded file.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->remove_updated_file();
    }

    /**
     * Leave no downloaded file.
     */
    public function tearDown(): void {
        $this->remove_updated_file();
        parent::tearDown();
    }

    /**
     * Delete the downloaded file and forget the loaded data.
     */
    private function remove_updated_file(): void {
        if (file_exists(metadata::updated_file())) {
            unlink(metadata::updated_file());
        }
        metadata::reset();
    }

    /**
     * A task which gets the given content instead of downloading it.
     *
     * @param  string            $content
     * @return update_phone_data
     */
    private function get_task(string $content): update_phone_data {
        $task = new class extends update_phone_data {
            /** @var string the downloaded content. */
            public string $content = '';

            /**
             * No request is sent.
             * @return string
             */
            protected function download(): string {
                return $this->content;
            }
        };
        $task->content = $content;

        return $task;
    }

    /**
     * The task has a name.
     */
    public function test_get_name(): void {
        $this->assertSame(get_string('updatephonedata', 'profilefield_phone'), $this->get_task('')->get_name());
    }

    /**
     * A newer file is saved.
     */
    public function test_newer_version_is_saved(): void {
        $data = json_decode(file_get_contents(metadata::bundled_file()), true);
        $data['version'] = '999.0.0';
        $this->expectOutputRegex('/Updated to version 999\.0\.0/');

        $this->get_task(json_encode($data))->execute();

        $this->assertFileExists(metadata::updated_file());
        $this->assertSame('999.0.0', metadata::get_version());
    }

    /**
     * Nothing is saved if it is not newer.
     */
    public function test_not_newer_version(): void {
        $this->expectOutputRegex('/Already up to date/');

        $this->get_task(file_get_contents(metadata::bundled_file()))->execute();

        $this->assertFileDoesNotExist(metadata::updated_file());
    }

    /**
     * Invalid content fails the task and keeps the data.
     */
    public function test_invalid_content(): void {
        $version = metadata::get_version();

        try {
            $this->get_task('<html></html>')->execute();
            $this->fail('An exception is expected.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invaliddata', $e->errorcode);
        }

        $this->assertFileDoesNotExist(metadata::updated_file());
        metadata::reset();
        $this->assertSame($version, metadata::get_version());
    }
}
