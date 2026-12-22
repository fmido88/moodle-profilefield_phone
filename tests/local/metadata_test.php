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

namespace profilefield_phone\local;

use advanced_testcase;

/**
 * Tests for loading and saving the numbering rules.
 *
 * @package    profilefield_phone
 * @covers     \profilefield_phone\local\metadata
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class metadata_test extends advanced_testcase {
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
     * Content of the bundled file.
     *
     * @return array
     */
    private static function bundled(): array {
        return json_decode(file_get_contents(metadata::bundled_file()), true);
    }

    /**
     * A newer copy of the bundled data, with more mobile numbers in Egypt.
     *
     * @param  string $version
     * @return array
     */
    private static function changed(string $version): array {
        $data = self::bundled();
        $data['version'] = $version;
        $data['regions']['EG']['general'] .= '|19\d{8}';
        $data['regions']['EG']['mobile'] .= '|19\d{8}';

        return $data;
    }

    /**
     * Put a file in the data directory without any check.
     *
     * @param string $content
     */
    private function write_updated_file(string $content): void {
        check_dir_exists(dirname(metadata::updated_file()));
        file_put_contents(metadata::updated_file(), $content);
        metadata::reset();
    }

    /**
     * The bundled file is acceptable.
     */
    public function test_check_accepts_the_bundled_file(): void {
        metadata::check(self::bundled());

        $this->assertSame(self::bundled()['version'], metadata::get_version());
        $this->assertNotEmpty(metadata::get_region('eg'));
        $this->assertNull(metadata::get_region('ZZ'));
    }

    /**
     * Content which must be refused.
     *
     * @return array[]
     */
    public static function invalid_content_provider(): array {
        return [
            'Not JSON'                => ['json'],
            'Wrong schema'            => ['schema'],
            'Invalid version'         => ['version'],
            'Few regions'             => ['regions'],
            'Broken regex'            => ['regex'],
            'Example does not match'  => ['example'],
        ];
    }

    /**
     * Unacceptable content is refused and nothing changes.
     *
     * @dataProvider invalid_content_provider
     * @param string $problem
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_content_provider')]
    public function test_save_refuses_invalid_content(string $problem): void {
        $data = self::changed('999.0.0');
        switch ($problem) {
            case 'schema':
                $data['schema'] = metadata::SCHEMA + 1;
                break;
            case 'version':
                $data['version'] = 'latest';
                break;
            case 'regions':
                $data['regions'] = array_slice($data['regions'], 0, 10, true);
                break;
            case 'regex':
                $data['regions']['EG']['fixed'] = '(\d';
                break;
            case 'example':
                $data['regions']['EG']['example_mobile'] = '1';
                break;
        }
        $content = $problem === 'json' ? '<html>Not found</html>' : json_encode($data);
        $version = metadata::get_version();

        try {
            metadata::save($content);
            $this->fail('The content should be refused.');
        } catch (\UnexpectedValueException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->assertFileDoesNotExist(metadata::updated_file());
        metadata::reset();
        $this->assertSame($version, metadata::get_version());
    }

    /**
     * The same version is not saved again.
     */
    public function test_save_same_version(): void {
        $this->assertFalse(metadata::save(file_get_contents(metadata::bundled_file())));
        $this->assertFileDoesNotExist(metadata::updated_file());
    }

    /**
     * A newer version is saved and used.
     */
    public function test_save_newer_version(): void {
        $this->assertNull(numbering::resolve_by_metadata('1999999999', 'EG', numbering::MOBILE));

        $this->assertTrue(metadata::save(json_encode(self::changed('999.0.0'))));

        $this->assertFileExists(metadata::updated_file());
        $this->assertSame('999.0.0', metadata::get_version());
        $this->assertNotNull(numbering::resolve_by_metadata('1999999999', 'EG', numbering::MOBILE));
        // The newer rules are accepted even if the library of Moodle does not know them.
        $this->assertNotNull(numbering::resolve_national('1999999999', 'EG', numbering::MOBILE));
    }

    /**
     * A corrupted file is ignored.
     */
    public function test_corrupted_file_is_ignored(): void {
        $this->write_updated_file('{"schema": 1, "version": "999.0.0", "regions":');

        $this->assertSame(self::bundled()['version'], metadata::get_version());
        $this->assertNotEmpty(metadata::get_region('EG'));
    }

    /**
     * An older file, like after upgrading the plugin, is ignored.
     */
    public function test_older_file_is_ignored(): void {
        $this->write_updated_file(json_encode(self::changed('0.0.1')));

        $this->assertSame(self::bundled()['version'], metadata::get_version());
        $this->assertNull(numbering::resolve_by_metadata('1999999999', 'EG', numbering::MOBILE));
    }
}
