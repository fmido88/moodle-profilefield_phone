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

namespace profilefield_phone;

use core_text;
use MoodleQuickForm;
use profilefield_phone\local\metadata;
use profilefield_phone\local\numbering;
use stdClass;

/**
 * Helper class to validate phone number data and handle rendering its field
 * in mform.
 *
 * @package     profilefield_phone
 * @copyright   2024 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class phone {
    /**
     * Reason of invalid is not matching phone number length.
     * @var string
     */
    public const REASON_NUMBER_LENGTH = 'number_length';

    /**
     * Invalid start number for mobile phones.
     * @var string
     */
    public const REASON_MOBILE_START = 'mobile_start';

    /**
     * Invalid country code and no match for data.
     * @var string
     */
    public const REASON_NO_MATCH = 'no_match';

    /**
     * Adding phone elements to a moodle form.
     * @param  \MoodleQuickForm $mform
     * @param  string           $element        The element name in the form.
     * @param  string           $visiblename    The visible name of the form.
     * @param  bool             $required       Add required rule to the element.
     * @param  null|string|int  $defaultcountry The default country.
     * @param  bool             $fullstring     If to display the country names in full string names.
     * @param  bool             $forcecountry   Force specific country and the user cannot change it.
     * @param  bool             $showflags      Show the flag of the selected country.
     * @return void
     */
    public static function add_phone_to_form(
        \MoodleQuickForm &$mform,
        string $element,
        string $visiblename,
        bool $required = false,
        string|int|null $defaultcountry = null,
        bool $fullstring = true,
        bool $forcecountry = false,
        bool $showflags = false,
    ): void {
        global $PAGE;

        $country = $mform->createElement('select', 'code', get_string('countrycode', 'profilefield_phone'));
        $country->addOption(get_string('selectcountry', 'profilefield_phone'), '');

        foreach (self::get_country_codes_options($fullstring) as $alpha2 => $name) {
            $region = metadata::get_region($alpha2);
            $country->addOption($name, $alpha2, [
                'data-code'    => $region['country_code'],
                'data-main'    => (int)$region['main'],
                'data-example' => self::get_example_number($alpha2),
            ]);
        }

        $phoneinput = $mform->createElement('text', 'number', get_string('phonenumber', 'profilefield_phone'), [
            'size'         => 20,
            'maxlength'    => 40,
            'inputmode'    => 'tel',
            'autocomplete' => 'tel',
            'dir'          => 'ltr',
        ]);

        // The styles keep the code before the number in the right to left languages too.
        $group = [$country, $phoneinput];

        $classes = 'profilefield_phone phone-input-group';
        $mform->addGroup($group, $element, $visiblename, null, true, ['class' => $classes]);
        // Not PARAM_INT, it cuts the number at the first space and removes meaningful leading zeros.
        $mform->setType($element . '[number]', PARAM_TEXT);

        if ($required) {
            $strrequired = get_string('required');
            $rules = [
                'number' => [
                    [$strrequired, 'required', null, 'client'],
                ],
            ];

            if (!$forcecountry) {
                $rules['code'] = [
                   [$strrequired, 'required', null, 'client'],
                ];
            }
            $mform->addGroupRule($element, $rules);
        }

        if ($defaultcountry) {
            if (\strlen((string)$defaultcountry) === 3) {
                $defaultcountry = self::swap_alpha($defaultcountry);
            } else if (0 !== ($code = self::normalize_number($defaultcountry))) {
                $defaultcountry = self::get_country_alpha_from_code($code);
            }

            if (\strlen((string)$defaultcountry) === 2) {
                if ($forcecountry) {
                    $mform->setDefault($element, ['code' => $defaultcountry]);
                    $country->freeze();
                    $country->setPersistantFreeze(false);
                    $mform->addElement('hidden', "{$element}[code]", $defaultcountry);
                    $mform->setType("{$element}[code]", PARAM_ALPHA);
                } else {
                    $mform->setDefault("{$element}[code]", $defaultcountry);
                }
            }
        }

        $PAGE->requires->js_call_amd('profilefield_phone/form', 'init', [
            'name'   => $element,
            'formid' => $mform->getAttribute('id'),
            'flags'  => $showflags,
        ]);
    }

    /**
     * Set the form default values from the submitted data.
     *
     * @param  \MoodleQuickForm $mform
     * @param  string           $element
     * @return void
     */
    public static function set_default_phone_form(MoodleQuickForm &$mform, string $element): void {
        if (empty($_REQUEST[$element]) || !$mform->elementExists($element)) {
            return;
        }

        if (is_array($_REQUEST[$element])) {
            $phone = optional_param_array($element, null, PARAM_TEXT);
        } else {
            $phone = optional_param($element, null, PARAM_TEXT);

            if (!empty($phone)) {
                $data = self::validate_whole_number($phone, true);
                $final = [];

                if (false !== $data) {
                    $final['code'] = $data['alpha2'];
                    $final['number'] = $data['number'];
                } else {
                    $final['number'] = $phone;
                }
                $phone = $final;
            }
        }

        if (!empty($phone)) {
            $mform->setDefault($element, $phone);
            $mform->setDefault("{$element}[code]", $phone['code'] ?? '');
            $mform->setDefault("{$element}[number]", $phone['number'] ?? '');
        }
    }

    /**
     * To be used in form validation.
     * @param  array|\stdClass $data
     * @param  string          $invalidstring
     * @param  array           $reasons       array of reasons of invalidation.
     * @return string[]
     */
    public static function validate_phone_from_submitted_data(
        array|stdClass $data,
        string $invalidstring = '',
        array &$reasons = []
    ): array {
        if (empty($invalidstring)) {
            $invalidstring = get_string('invaliddata', 'profilefield_phone');
        }

        $data = (array)$data;
        $errors = [];

        foreach ($data as $key => $value) {
            if (\is_array($value) && isset($value['code'], $value['number'])) {
                $kreasons = [];
                if (!self::validate_number($value['code'], $value['number'], true, false, true, $kreasons)) {
                    $reasons[$key] = $kreasons;
                    $errors[$key] = $invalidstring;
                }
            }
        }

        return $errors;
    }

    /**
     * Concatenate the code and the number from the submitted data.
     * @param  \stdClass|array $data
     * @return void
     */
    public static function normalize_submitted_phone_data(stdClass|array &$data): void {
        foreach ($data as $key => $value) {
            if (\is_object($value)) {
                $value = (array)$value;
            }

            if (\is_array($value) && isset($value['code'], $value['number'])) {
                $phone = self::validate_number($value['code'], $value['number'], false, true, true);
                $code = $phone['country_code'] ?? self::get_phone_code_from_country($value['code']);
                $number = $phone['number'] ?? self::normalize_number($value['number']);

                if (\is_object($data)) {
                    $data->$key = (int)($code . $number);
                } else {
                    $data[$key] = (int)($code . $number);
                }
            }
        }
    }

    /**
     * Get an array of country codes to be used in forms.
     * @param  bool     $fullstring
     * @return string[]
     */
    public static function get_country_codes_options(bool $fullstring = false): array {
        $options = [];

        $strman = get_string_manager();

        foreach (self::data() as $data) {
            if ($fullstring) {
                if ($strman->string_exists($data['alpha2'], 'countries')) {
                    $country = get_string($data['alpha2'], 'countries');
                } else {
                    // Fallback as the string not exist.
                    $country = $data['country_name'];
                }
            } else {
                $country = $data['alpha3'];
            }

            $options[$data['alpha2']] = $country . ' (+' . $data['country_code'] . ')';
        }

        asort($options);

        return $options;
    }

    /**
     * Get the country phone code from country codes like (US or USA).
     * @param  string   $country
     * @return int|null
     */
    public static function get_phone_code_from_country(string $country): ?int {
        $country = strtoupper($country);
        $key = (strlen($country) === 2) ? 'alpha2' : 'alpha3';

        if ($key === 'alpha2' && isset(self::data()[$country])) {
            return (int)(self::data()[$country]['country_code']);
        }

        foreach (self::data() as $data) {
            if ($data[$key] === $country) {
                return (int)$data['country_code'];
            }
        }

        return null;
    }

    /**
     * Get the country alphabetic code from phone number code.
     *
     * Multiple regions can share the same calling code (e.g. +44 covers GB, GG, IM and JE), the main region
     * of the calling code is the one returned.
     *
     * @param  int|string  $code
     * @param  string      $return alpha2 or alpha3
     * @return string|null
     */
    public static function get_country_alpha_from_code(int|string $code, string $return = 'alpha2'): ?string {
        $regions = metadata::get_regions_by_calling_code(self::normalize_number((string)$code));
        $main = reset($regions);

        return $main ? ($main[$return] ?? null) : null;
    }

    /**
     * Return alpha2 code from alpha3 code and vice versa.
     * @param  string      $country
     * @return string|null null for unknown country.
     */
    public static function swap_alpha(string $country): ?string {
        $country = strtoupper($country);
        [$key, $return] = \strlen($country) === 2 ? ['alpha2', 'alpha3'] : ['alpha3', 'alpha2'];

        foreach (self::data() as $data) {
            if ($data[$key] === $country) {
                return $data[$return];
            }
        }

        return null;
    }

    /**
     * Validate a phone number and return the detailed data of the phone.
     *
     * The returned data are the country data along with number (the national number without trunk prefix) and
     * formatted. The country is the one owning the number, which may differ from the given one if both share
     * the same calling code.
     *
     * @param  string     $code       country code either alphabetic or numeric calling code
     * @param  string     $number
     * @param  bool       $ismobile   if the number must be a mobile, otherwise only its length is checked
     * @param  bool       $returndata returning the phone data after verified
     * @param  bool       $usecountry not used any more, the type of the code is recognised
     * @param  array      $reasons    array of reasons of invalidation
     * @return array|bool
     */
    public static function validate_number(
        string $code,
        string $number,
        bool $ismobile = true,
        bool $returndata = false,
        bool $usecountry = false,
        array &$reasons = []
    ): array|bool {
        $code = trim($code);
        $level = $ismobile ? numbering::MOBILE : numbering::POSSIBLE;

        if (preg_match('/^[a-z]{2,3}$/iD', $code)) {
            $alpha2 = \strlen($code) === 3 ? self::swap_alpha($code) : strtoupper($code);
        } else if ($callingcode = self::normalize_number($code)) {
            $alpha2 = self::get_country_alpha_from_code($callingcode);
        } else {
            $data = self::validate_whole_number($number, $ismobile);
            if ($data === false) {
                $reasons[] = self::REASON_NO_MATCH;
            }

            return $returndata ? $data : $data !== false;
        }

        $region = $alpha2 === null ? null : metadata::get_region($alpha2);
        if ($region === null) {
            $reasons[] = self::REASON_NO_MATCH;
            return false;
        }

        $data = numbering::resolve_national($number, $alpha2, $level);
        if ($data === null) {
            // A possible number of another type has the right length, but it does not start as a mobile.
            $possible = $ismobile && numbering::resolve_national($number, $alpha2, numbering::POSSIBLE);
            $reasons[] = $possible ? self::REASON_MOBILE_START : self::REASON_NUMBER_LENGTH;
            return false;
        }

        return $returndata ? self::add_country_data($data) : true;
    }

    /**
     * Add the names and codes of the country to a resolved number.
     * @param  array $data
     * @return array
     */
    protected static function add_country_data(array $data): array {
        return $data + (self::get_country_rules($data['alpha2']) ?? []);
    }


    /**
     * Normalize a phone number by removing any thing other than numbers.
     *
     * Leading zeros are lost, which are part of the number in some countries.
     *
     * @param  string $phone
     * @return int
     */
    public static function normalize_number(string $phone): int {
        return (int)preg_replace('/[^0-9]/', '', numbering::western_digits($phone));
    }

    /**
     * Remove any thing other than numbers and keep the leading zeros.
     * @param  string $phone
     * @return string
     */
    public static function normalize_digits(string $phone): string {
        return preg_replace('/[^0-9]/', '', numbering::western_digits($phone));
    }

    /**
     * Validate the phone number by phone number utils class if existed.
     * @param  string           $number
     * @param  ?string          $defaultcountry
     * @param  bool             $ismobile
     * @return false|array|null array of phone data if valid, false for not valid or null for error or non-existance of the class.
     */
    public static function validate_number_by_util(
        string $number,
        ?string $defaultcountry,
        bool $ismobile = true
    ): array|false|null {
        $number = numbering::clean($number);
        if ($number === null) {
            return null;
        }

        if (empty($defaultcountry) && $number[0] !== '+') {
            $defaultcountry = self::get_default_country();
        }

        $level = $ismobile ? numbering::MOBILE : numbering::POSSIBLE;
        return numbering::resolve_by_library($number, $defaultcountry ?: null, $level);
    }

    /**
     * Validate a phone number starting with the country code.
     *
     * A number without + or 00 is accepted also if it is a local number in the default country.
     *
     * @param  string      $phone
     * @param  bool        $ismobile
     * @return array|false
     */
    public static function validate_whole_number(string $phone, bool $ismobile = true): array|false {
        $level = $ismobile ? numbering::MOBILE : numbering::POSSIBLE;
        $data = numbering::resolve_whole($phone, $level, self::get_default_country());

        return $data === null ? false : self::add_country_data($data);
    }

    /**
     * Get an example of the national numbers in a country, without the trunk prefix.
     * @param  string $country  alphabetic code
     * @param  bool   $ismobile
     * @return string empty if there is no example.
     */
    public static function get_example_number(string $country, bool $ismobile = true): string {
        $country = \strlen($country) === 3 ? (string)self::swap_alpha($country) : $country;
        $region = metadata::get_region($country);
        if ($region === null) {
            return '';
        }

        return $ismobile ? $region['example_mobile'] : ($region['example_mobile'] ?: $region['example_fixed']);
    }

    /**
     * Get the default country code.
     * @param  int     $userid The user id to extract the default country from.
     * @return ?string
     */
    public static function get_default_country(int $userid = -1): ?string {
        global $CFG, $USER, $DB;

        if (isloggedin() && ($userid == $USER->id) && !empty($USER->country)) {
            return $USER->country;
        }

        if (!empty($userid) && $userid > 0) {
            $usercounrty = $DB->get_field('user', 'country', ['id' => $userid]);

            if (!empty($usercounrty)) {
                return $usercounrty;
            }
        }

        if (!empty($CFG->country)) {
            return $CFG->country;
        }

        return null;
    }

    /**
     * Return an array with country data rules from the
     * country code.
     * @param  string|int $code
     * @return array|null
     */
    public static function get_country_rules(string|int $code): ?array {
        $counrtycode = self::normalize_number((string)$code);

        if (!empty($counrtycode)) {
            $code = $counrtycode;
            $key = 'country_code';
        } else if (core_text::strlen($code) === 2) {
            $key = 'alpha2';
        } else if (core_text::strlen($code) === 3) {
            $key = 'alpha3';
        } else {
            return null;
        }

        if ($key === 'country_code') {
            // The main region if the calling code is shared.
            $code = self::get_country_alpha_from_code($code);
            $key = 'alpha2';
        }

        $code = core_text::strtoupper((string)$code);

        if ($key === 'alpha2' && isset(self::data()[$code])) {
            return self::data()[$code];
        }

        foreach (self::data() as $data) {
            if (isset($data[$key]) && $data[$key] === $code) {
                return $data;
            }
        }

        return null;
    }

    /**
     * Array with all possible data.
     * @return array<array{
     * alpha2: string,
     * alpha3: string,
     * country_code: int,
     * country_name: string,
     * mobile_begin_with: int[],
     * phone_number_lengths: int[]
     * }>
     */
    protected static function data(): array {
        return metadata::get_regions();
    }
}
