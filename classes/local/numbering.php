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

use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\ValidationResult;
use profilefield_phone\helper;

/**
 * Resolves what the users type to a region and a national number.
 *
 * Moodle 4.5 and later include libphonenumber, which is asked first. The plugin's own metadata is used if the
 * library does not exist, and also to accept numbers which are newer than the library included in Moodle.
 *
 * Every resolved number is an array of:
 *  - alpha2:       (string) the region owning the number.
 *  - country_code: (int) the calling code.
 *  - number:       (string) the national number without the trunk prefix.
 *  - formatted:    (string) the number in the international format.
 *
 * @package    profilefield_phone
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class numbering {
    /**
     * The number must be a valid mobile number.
     * @var string
     */
    public const MOBILE = 'mobile';

    /**
     * The number must be a valid number of any type.
     * @var string
     */
    public const VALID = 'valid';

    /**
     * Only the length of the number is checked.
     * @var string
     */
    public const POSSIBLE = 'possible';

    /**
     * Resolve a number written for a given region, with or without the trunk prefix or the calling code.
     *
     * The region of the result may be another one sharing the same calling code (e.g. a Canadian number for US).
     *
     * @param  string     $input
     * @param  string     $alpha2
     * @param  string     $level  one of the class constants.
     * @return array|null
     */
    public static function resolve_national(string $input, string $alpha2, string $level): ?array {
        $input = self::clean($input);
        $region = metadata::get_region($alpha2);
        if ($input === null || $region === null) {
            return null;
        }

        $result = self::resolve_by_library($input, $region['alpha2'], $level)
            ?: self::resolve_by_metadata($input, $region['alpha2'], $level);

        // A number of another country cannot be accepted for this one.
        if ($result && $result['country_code'] === (int)$region['country_code']) {
            return $result;
        }

        return null;
    }

    /**
     * Resolve a number which should include the calling code.
     *
     * With neither + nor 00 the number could be a local one or an international one, so both are tried and
     * the valid one wins.
     *
     * @param  string     $input
     * @param  string     $level          one of the class constants.
     * @param  ?string    $defaultcountry alpha2 code
     * @return array|null
     */
    public static function resolve_whole(string $input, string $level, ?string $defaultcountry = null): ?array {
        $input = self::clean($input);
        if ($input === null) {
            return null;
        }

        if ($input[0] === '+') {
            return self::resolve_by_library($input, null, $level) ?: self::resolve_by_metadata($input, null, $level);
        }

        $levels = $level === self::POSSIBLE ? [self::VALID, self::POSSIBLE] : [$level];
        foreach ($levels as $try) {
            if (!empty($defaultcountry) && ($result = self::resolve_national($input, $defaultcountry, $try))) {
                return $result;
            }

            if ($result = self::resolve_whole('+' . $input, $try)) {
                return $result;
            }
        }

        return null;
    }

    /**
     * Resolve by the library included in Moodle.
     *
     * @param  string           $input
     * @param  ?string          $alpha2
     * @param  string           $level
     * @return array|false|null false if the number is refused, null if the library does not exist or cannot read the number.
     */
    public static function resolve_by_library(string $input, ?string $alpha2, string $level): array|false|null {
        $util = helper::get_helper();
        $phone = $util ? helper::parse($input, $alpha2) : null;
        if (!$phone) {
            return null;
        }

        if ($level === self::POSSIBLE) {
            // Numbers without the area code are possible only for local calls, so they are not accepted.
            $reason = $util->isPossibleNumberForTypeWithReason($phone, PhoneNumberType::FIXED_LINE_OR_MOBILE);
            $accepted = $reason === ValidationResult::IS_POSSIBLE;
        } else {
            $accepted = $util->isValidNumber($phone);
        }

        if ($accepted && $level === self::MOBILE) {
            $mobiles = [PhoneNumberType::MOBILE, PhoneNumberType::FIXED_LINE_OR_MOBILE];
            $accepted = in_array($util->getNumberType($phone), $mobiles, true);
        }

        if (!$accepted) {
            return false;
        }

        $region = $util->getRegionCodeForNumber($phone);
        if ($region === null) {
            // Only possible, so no region owns it.
            $region = self::same_calling_code($alpha2, $phone->getCountryCode())
                ? $alpha2 : $util->getRegionCodeForCountryCode($phone->getCountryCode());
        }

        if (metadata::get_region($region) === null) {
            // Not a country, like the satellite phones.
            return false;
        }

        return [
            'alpha2'       => $region,
            'country_code' => (int)$phone->getCountryCode(),
            'number'       => $util->getNationalSignificantNumber($phone),
            'formatted'    => $util->format($phone, PhoneNumberFormat::INTERNATIONAL),
        ];
    }

    /**
     * Resolve by the plugin's own metadata.
     *
     * @param  string     $input  digits, may start with + or 00
     * @param  ?string    $alpha2
     * @param  string     $level
     * @return array|null
     */
    public static function resolve_by_metadata(string $input, ?string $alpha2, string $level): ?array {
        $input = self::clean($input);
        if ($input === null) {
            return null;
        }

        if ($input[0] === '+') {
            if ($input[1] === '0') {
                return null;
            }

            // No calling code is a prefix of another one.
            for ($length = 1; $length <= 3; $length++) {
                $regions = metadata::get_regions_by_calling_code((int)substr($input, 1, $length));
                if ($regions) {
                    return self::match_regions(substr($input, $length + 1), $regions, $alpha2, $level);
                }
            }

            return null;
        }

        $region = $alpha2 === null ? null : metadata::get_region($alpha2);
        if ($region === null) {
            return null;
        }

        $code = (string)$region['country_code'];
        $regions = metadata::get_regions_by_calling_code((int)$code);

        if ($result = self::match_regions($input, $regions, $alpha2, $level)) {
            return $result;
        }

        // The calling code may be typed without the plus sign.
        if (strpos($input, $code) === 0) {
            return self::match_regions(substr($input, strlen($code)), $regions, $alpha2, $level);
        }

        return null;
    }

    /**
     * Find which of the regions sharing a calling code owns the number.
     *
     * @param  string     $digits
     * @param  array[]    $regions the main one is the first.
     * @param  ?string    $alpha2  the expected region.
     * @param  string     $level
     * @return array|null
     */
    protected static function match_regions(string $digits, array $regions, ?string $alpha2, string $level): ?array {
        $expected = $regions[strtoupper((string)$alpha2)] ?? reset($regions);
        $number = self::strip_trunk_prefix($digits, $expected);

        $owner = null;
        foreach ($regions as $region) {
            if ($region['leading_digits'] !== '' && !preg_match(self::regex($region['leading_digits'], false), $number)) {
                continue;
            }

            if (self::is_mobile($number, $region) || self::is_valid($number, $region)) {
                $owner = $region;
                break;
            }
        }

        if ($level === self::MOBILE && ($owner === null || !self::is_mobile($number, $owner))) {
            return null;
        }

        if ($owner === null) {
            $lengths = array_merge($expected['mobile_lengths'], $expected['fixed_lengths']);
            if ($level !== self::POSSIBLE || !in_array(strlen($number), $lengths, true)) {
                return null;
            }
            $owner = $expected;
        }

        return [
            'alpha2'       => $owner['alpha2'],
            'country_code' => (int)$owner['country_code'],
            'number'       => $number,
            'formatted'    => "+{$owner['country_code']} {$number}",
        ];
    }

    /**
     * Remove the prefix used only for calls inside the country, like the first zero in many countries.
     *
     * @param  string $digits
     * @param  array  $region
     * @return string
     */
    protected static function strip_trunk_prefix(string $digits, array $region): string {
        if ($region['prefix'] === '' || !preg_match(self::regex($region['prefix'], false), $digits, $matches)) {
            return $digits;
        }

        $last = end($matches);
        if ($region['prefix_transform'] !== '' && count($matches) > 1 && $last !== '') {
            $stripped = preg_replace(self::regex($region['prefix'], false), $region['prefix_transform'], $digits, 1);
        } else {
            $stripped = substr($digits, strlen($matches[0]));
        }

        // Do not break a number which is right as it is.
        if (self::matches($region['general'], $digits) && !self::matches($region['general'], $stripped)) {
            return $digits;
        }

        return $stripped;
    }

    /**
     * If this is a mobile number in the region.
     * @param  string $number
     * @param  array  $region
     * @return bool
     */
    protected static function is_mobile(string $number, array $region): bool {
        return self::matches($region['general'], $number) && self::matches($region['mobile'], $number);
    }

    /**
     * If this is a number of any known type in the region.
     * @param  string $number
     * @param  array  $region
     * @return bool
     */
    protected static function is_valid(string $number, array $region): bool {
        if (!self::matches($region['general'], $number)) {
            return false;
        }

        foreach (['mobile', 'fixed', 'other'] as $type) {
            if (self::matches($region[$type], $number)) {
                return true;
            }
        }

        return false;
    }

    /**
     * If a region uses this calling code.
     * @param  ?string $alpha2
     * @param  int     $code
     * @return bool
     */
    protected static function same_calling_code(?string $alpha2, int $code): bool {
        $region = $alpha2 === null ? null : metadata::get_region($alpha2);
        return $region !== null && (int)$region['country_code'] === $code;
    }

    /**
     * If the whole number matches the pattern, nothing matches an empty pattern.
     * @param  string $pattern
     * @param  string $number
     * @return bool
     */
    public static function matches(string $pattern, string $number): bool {
        return $pattern !== '' && preg_match(self::regex($pattern), $number) === 1;
    }

    /**
     * Regular expression from a metadata pattern.
     * @param  string $pattern
     * @param  bool   $whole   match the whole number not only its start.
     * @return string
     */
    public static function regex(string $pattern, bool $whole = true): string {
        return '~^(?:' . str_replace('~', '\~', $pattern) . ')' . ($whole ? '$~D' : '~');
    }

    /**
     * Keep only the digits, with a leading + for the international numbers.
     *
     * @param  string      $input
     * @return string|null null if there are characters which are not used in writing phone numbers.
     */
    public static function clean(string $input): ?string {
        $input = self::western_digits(trim($input));

        // Spaces, invisible direction marks, dashes, dots, slashes and brackets are used as separators.
        if (!preg_match('~^[\p{Z}\p{Cf}\t(]*\+?[0-9\p{Z}\p{Cf}\p{Pd}\t()./]+$~uD', $input)) {
            return null;
        }

        $international = strpos($input, '+') !== false;
        $digits = preg_replace('/[^0-9]/', '', $input);
        if (!$international && strpos($digits, '00') === 0) {
            $international = true;
            $digits = substr($digits, 2);
        }

        // The longest number is 15 digits, some more are allowed for prefixes.
        if ($digits === '' || strlen($digits) > 20) {
            return null;
        }

        return ($international ? '+' : '') . $digits;
    }

    /**
     * Replace Arabic and Persian digits with the western ones.
     * @param  string $input
     * @return string
     */
    public static function western_digits(string $input): string {
        $western = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $input = str_replace(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], $western, $input);
        return str_replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], $western, $input);
    }
}
