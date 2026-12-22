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

namespace profilefield_phone\local;

use profilefield_phone\data;

/**
 * Numbering plans of all regions.
 *
 * The rules are a JSON copy of the libphonenumber metadata. One copy comes with the plugin and a newer
 * one may be placed in the data directory by the weekly scheduled task.
 *
 * @package    profilefield_phone
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class metadata {
    /**
     * Version of the file format this code understands.
     * @var int
     */
    public const SCHEMA = 1;

    /**
     * A download with less regions than this is considered broken.
     * @var int
     */
    protected const MIN_REGIONS = 200;

    /**
     * The longest accepted regular expression, the longest known one is about 3000 characters.
     * @var int
     */
    protected const MAX_PATTERN_LENGTH = 20000;

    /**
     * The loaded data.
     * @var ?array
     */
    protected static ?array $data = null;

    /**
     * Regions merged with the names from the data class, indexed by the alpha2 code.
     * @var ?array
     */
    protected static ?array $regions = null;

    /**
     * Path of the file delivered with the plugin.
     * @return string
     */
    public static function bundled_file(): string {
        return dirname(__DIR__, 2) . '/data/phonedata.json';
    }

    /**
     * Path of the file saved by the scheduled task.
     * @return string
     */
    public static function updated_file(): string {
        global $CFG;
        return $CFG->dataroot . '/profilefield_phone/phonedata.json';
    }

    /**
     * Version of the metadata in use.
     * @return string
     */
    public static function get_version(): string {
        return self::load()['version'];
    }

    /**
     * All regions with their numbering rules, indexed by the alpha2 code.
     * @return array[]
     */
    public static function get_regions(): array {
        if (self::$regions !== null) {
            return self::$regions;
        }

        $rules = self::load()['regions'];
        $regions = [];
        foreach (data::PHONE_DATA as $alpha2 => $country) {
            if (isset($rules[$alpha2])) {
                // The calling code stays a string as it always was in the data class.
                $regions[$alpha2] = $country + $rules[$alpha2];
            }
        }

        return self::$regions = $regions;
    }

    /**
     * Rules of a single region.
     * @param  string     $alpha2
     * @return array|null
     */
    public static function get_region(string $alpha2): ?array {
        return self::get_regions()[strtoupper($alpha2)] ?? null;
    }

    /**
     * Regions sharing a calling code, the main region is the first one.
     * @param  int     $code
     * @return array[]
     */
    public static function get_regions_by_calling_code(int $code): array {
        $regions = array_filter(self::get_regions(), fn(array $region): bool => (int)$region['country_code'] === $code);
        uasort($regions, fn(array $a, array $b): int => (int)$b['main'] <=> (int)$a['main']);

        return $regions;
    }

    /**
     * Forget the loaded data.
     * @return void
     */
    public static function reset(): void {
        self::$data = null;
        self::$regions = null;
    }

    /**
     * Load the newest valid data.
     * @return array
     */
    protected static function load(): array {
        if (self::$data !== null) {
            return self::$data;
        }

        $data = json_decode(file_get_contents(self::bundled_file()), true);

        $file = self::updated_file();
        if (is_readable($file)) {
            // Fully checked before it was saved, so only make sure that it is ours and it is newer.
            $updated = json_decode((string)file_get_contents($file), true);
            if (
                is_array($updated)
                && ($updated['schema'] ?? null) === self::SCHEMA
                && !empty($updated['regions'])
                && version_compare($updated['version'] ?? '0', $data['version'], '>')
            ) {
                $data = $updated;
            }
        }

        return self::$data = $data;
    }

    /**
     * Check downloaded content and save it in the data directory.
     *
     * @param  string $json
     * @return bool   true if saved, false if it is not newer than the data in use.
     * @throws \UnexpectedValueException if the content is not acceptable.
     */
    public static function save(string $json): bool {
        global $CFG;

        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new \UnexpectedValueException('not a valid JSON file');
        }
        self::check($data);

        if (!version_compare($data['version'], self::get_version(), '>')) {
            return false;
        }

        $file = self::updated_file();
        if (!check_dir_exists(dirname($file))) {
            throw new \UnexpectedValueException('cannot create the directory ' . dirname($file));
        }

        // Write then rename, so no request could read a half written file.
        $temp = $file . '.' . random_string(10);
        if (file_put_contents($temp, $json) !== strlen($json) || !rename($temp, $file)) {
            @unlink($temp);
            throw new \UnexpectedValueException('cannot write the file ' . $file);
        }
        @chmod($file, $CFG->filepermissions);
        self::reset();

        return true;
    }

    /**
     * Check the structure of the data and that every pattern works.
     *
     * @param  array $data
     * @return void
     * @throws \UnexpectedValueException
     */
    public static function check(array $data): void {
        if (($data['schema'] ?? null) !== self::SCHEMA) {
            throw new \UnexpectedValueException('unknown file format');
        }

        if (!is_string($data['version'] ?? null) || !preg_match('/^\d+(\.\d+){1,3}$/D', $data['version'])) {
            throw new \UnexpectedValueException('invalid version');
        }

        if (!is_array($data['regions'] ?? null) || count($data['regions']) < self::MIN_REGIONS) {
            throw new \UnexpectedValueException('missing regions');
        }

        $patterns = ['prefix', 'leading_digits', 'general', 'mobile', 'fixed', 'other'];
        $strings = array_merge($patterns, ['prefix_transform', 'example_mobile', 'example_fixed']);

        foreach ($data['regions'] as $alpha2 => $region) {
            $valid = preg_match('/^[A-Z]{2}$/D', (string)$alpha2)
                && is_array($region)
                && is_int($region['country_code'] ?? null)
                && $region['country_code'] > 0
                && $region['country_code'] < 1000
                && is_bool($region['main'] ?? null);

            foreach ($strings as $key) {
                $valid = $valid && is_string($region[$key] ?? null) && strlen($region[$key]) <= self::MAX_PATTERN_LENGTH;
            }

            foreach (['mobile_lengths', 'fixed_lengths'] as $key) {
                $valid = $valid && is_array($region[$key] ?? null) && $region[$key] === array_filter($region[$key], 'is_int');
            }

            foreach ($patterns as $key) {
                // The result is false if the pattern cannot be compiled.
                $valid = $valid && @preg_match(numbering::regex($region[$key]), '') !== false;
            }

            $valid = $valid && $region['general'] !== '';
            foreach (['mobile', 'fixed'] as $type) {
                $example = $valid ? $region["example_$type"] : '';
                $valid = $valid && ($example === '' || numbering::matches($region[$type], $example));
            }

            if (!$valid) {
                throw new \UnexpectedValueException('invalid data for the region ' . clean_param((string)$alpha2, PARAM_ALPHA));
            }
        }
    }
}
