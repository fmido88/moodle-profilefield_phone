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
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumber;
use libphonenumber\PhoneNumberUtil;
use profilefield_phone\local\numbering;
use stdClass;

/**
 * Class helper.
 *
 * @package    profilefield_phone
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helper {
    /**
     * Return an instance of phone number util.
     * @return PhoneNumberUtil|null null before Moodle 4.5
     */
    public static function get_helper(): ?PhoneNumberUtil {
        if (!class_exists(PhoneNumberUtil::class)) {
            return null;
        }

        try {
            return PhoneNumberUtil::getInstance();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Parse.
     * @param  string           $number
     * @param  ?string          $countrycode
     * @return PhoneNumber|null
     */
    public static function parse(string $number, ?string $countrycode = null): ?PhoneNumber {
        if ($h = self::get_helper()) {
            try {
                $phone = $h->parse($number, $countrycode, null, true);
            } catch (NumberParseException $e) {
                return null;
            }
        }

        return $phone ?? null;
    }

    /**
     * Get all user's valid phone numbers.
     * @param  int|stdClass $user
     * @return string[]
     */
    public static function get_all_user_phones(int|stdClass $user = 0): array {
        global $USER, $DB, $CFG;
        require_once("$CFG->dirroot/user/profile/lib.php");

        if (empty($user)) {
            $user = clone $USER;
        } else if (\is_int($user)) {
            $user = \core_user::get_user($user, '*', MUST_EXIST);
        }

        $phones = [
            'phone1' => (string)$user->phone1,
            'phone2' => (string)$user->phone2,
        ];

        $profilefields = \profile_get_user_fields_with_data($user->id);

        foreach ($profilefields as $field) {
            if ($field->field->datatype === 'phone') {
                $phones['profilefield_' . $field->get_shortname()] = $field->display_data();
            }
        }

        $phones = array_filter($phones, fn ($value): bool => !empty(phone::validate_whole_number($value)));

        // The two standard fields accept any text, so return only the digits.
        foreach (array_intersect(['phone1', 'phone2'], array_keys($phones)) as $key) {
            $phones[$key] = (string)phone::normalize_number($phones[$key]);
        }

        return $phones;
    }

    /**
     * Get user by the submitted phone number.
     *
     * The number could be the national number (with or without trunk prefix) or the international one, and it
     * must match the whole stored number.
     *
     * @param string $phone
     * @param string $code       Country code if the number is a national one, either alphabetic or numeric.
     * @param int    $strictness IGNORE_MISSING: the first one with debugging message if there are many,
     *                           IGNORE_MULTIPLE: the first one,
     *                           MUST_EXIST: throws exception if there is not exactly one.
     *
     * @return stdClass|null the user record along with phone property, the phone in the internal format.
     */
    public static function get_user_by_phone(string $phone, string $code = '', int $strictness = IGNORE_MISSING) {
        global $DB;

        $users = [];
        $wanted = self::get_searchable_numbers($phone, $code);

        if ($wanted) {
            // Narrow the search by the last digits, then compare the whole numbers. Only four, as the shortest
            // national numbers have four digits and the longer numbers may be stored with separators.
            $tail = '%' . substr(reset($wanted), -4);
            $userfields = 'u.deleted = 0 AND (' . $DB->sql_like('u.phone1', ':phone1') . ' OR ' .
                $DB->sql_like('u.phone2', ':phone2') . ')';
            $stored = [];
            $records = $DB->get_records_sql(
                "SELECT u.id, u.phone1, u.phone2 FROM {user} u WHERE $userfields ORDER BY u.id",
                ['phone1' => $tail, 'phone2' => $tail]
            );
            foreach ($records as $record) {
                $stored[$record->id] = [$record->phone1, $record->phone2];
            }

            $like = $DB->sql_like($DB->sql_compare_text('ui.data', 255), ':phone');
            $records = $DB->get_records_sql(
                "SELECT ui.id, ui.userid, ui.data
                   FROM {user_info_data} ui
                   JOIN {user_info_field} uf ON uf.id = ui.fieldid
                   JOIN {user} u ON u.id = ui.userid
                  WHERE uf.datatype = :datatype AND u.deleted = 0 AND $like
               ORDER BY ui.id",
                ['datatype' => 'phone', 'phone' => $tail]
            );
            foreach ($records as $record) {
                $stored[$record->userid] ??= [];
                array_unshift($stored[$record->userid], $record->data);
            }

            foreach ($stored as $userid => $numbers) {
                foreach ($numbers as $number) {
                    $data = self::get_data_from_string((string)$number);
                    if (array_intersect(self::get_matching_forms($data), $wanted)) {
                        $users[$userid] = self::build_internal_format(...$data);
                        break;
                    }
                }
            }
            ksort($users);
        }

        if ($strictness === MUST_EXIST && \count($users) !== 1) {
            throw $users ? new \dml_multiple_records_exception('user') : new \dml_missing_record_exception('user');
        }

        if (!$users) {
            return null;
        }

        if ($strictness === IGNORE_MISSING && \count($users) > 1) {
            debugging('multiple users found for the same phone number');
        }

        $user = $DB->get_record('user', ['id' => array_key_first($users)], '*', MUST_EXIST);
        $user->phone = $users[$user->id];

        return $user;
    }

    /**
     * The forms of a number which may match a stored one.
     *
     * @param  string   $phone
     * @param  string   $code
     * @return string[] digits, prefixed by + for the numbers with calling code.
     */
    protected static function get_searchable_numbers(string $phone, string $code): array {
        $clean = numbering::clean($phone);
        if ($clean === null || \strlen($clean) < 5) {
            return [];
        }

        if ($code !== '') {
            $data = phone::validate_number($code, $phone, false, true);
        } else {
            $data = phone::validate_whole_number($phone, false);
        }

        $forms = [];
        if ($data) {
            $forms[] = "+{$data['country_code']}{$data['number']}";
        }

        if ($code === '' && $clean[0] !== '+') {
            // Could be the national number of any country, or the whole number without the plus sign.
            $forms[] = $clean;
            $forms[] = ltrim($clean, '0');
            $forms[] = '+' . $clean;
        }

        return array_values(array_filter(array_unique($forms)));
    }

    /**
     * The forms of a stored number to be compared with the searched one.
     *
     * @param  array    $data from get_data_from_string
     * @return string[]
     */
    protected static function get_matching_forms(array $data): array {
        $number = phone::normalize_digits((string)$data['number']);
        if ($number === '') {
            return [];
        }

        return empty($data['code']) ? [$number] : [$number, "+{$data['code']}{$number}"];
    }

    /**
     * Determine if we should attempt international number parsing as a fallback.
     *
     * This is needed when get_data_from_string() doesn't properly parse the input,
     * which happens when:
     * - The input is an international format like +41791234501
     * - get_data_from_string() stuffed the whole string into 'number' and filled
     *   alpha2/code from the default country, leading to an invalid combination
     * - No country info was extracted at all
     *
     * @param  ?string    $rawdata The original raw input string.
     * @param  string|int $number  The number as parsed by get_data_from_string.
     * @param  string|int $code    The code as parsed by get_data_from_string.
     * @return bool
     */
    public static function should_try_international_parse(?string $rawdata, string|int $number, string|int $code): bool {
        $rawdata = trim((string)$rawdata);

        // No country info found at all.
        if (!empty($number) && empty($code)) {
            return true;
        }

        // Input looks like an international number (starts with + or 00).
        if (strpos($rawdata, '+') === 0 || strpos($rawdata, '00') === 0) {
            return true;
        }

        return false;
    }

    /**
     * Parse a string as an international phone number.
     *
     * Handles formats like:
     * - +41791234501
     * - 0041791234501
     * - 41 79 123 45 01
     * - +41 79 123 45 01
     *
     * @param  string     $input    The raw input string.
     * @param  bool       $ismobile Whether to validate as mobile number.
     * @return array|null Parsed data with alpha2, country_code, number keys, or null on failure.
     */
    public static function parse_international_number(string $input, bool $ismobile = false): ?array {
        return phone::validate_whole_number($input, $ismobile) ?: null;
    }

    /**
     * Build the internal storage format string from parsed components.
     *
     * @param  string     $alpha2 The alpha2 country code.
     * @param  string|int $code   The numeric country phone code.
     * @param  string|int $number The phone number without country code.
     * @return string     The internal format: (alpha2)-code-number
     */
    public static function build_internal_format(string $alpha2, string|int $code, string|int $number): string {
        return "({$alpha2})-{$code}-{$number}";
    }

    /**
     * Explode the stored data as codes and numbers.
     *
     * Accepts the internal format (EG)-20-1001234567, EG-1001234567 or any whole number.
     *
     * @param  string  $string
     * @param  ?string $defcountry The default country code.
     * @return array   of number, alpha2 and code, the number is the given string if it is not understood.
     */
    public static function get_data_from_string(string $string, ?string $defcountry = null) {
        $string = trim($string);

        if (preg_match('/^\(?([a-z]{2,3})\)?-(?:(\d{1,3})-)?(.+)$/isD', $string, $matches)) {
            $alpha2 = strtoupper($matches[1]);
            $alpha2 = \strlen($alpha2) === 3 ? (phone::swap_alpha($alpha2) ?? $alpha2) : $alpha2;
            $data = [
                'number' => $matches[3],
                'alpha2' => $alpha2,
                'code'   => $matches[2] !== '' ? $matches[2] : (phone::get_phone_code_from_country($alpha2) ?? ''),
            ];
        } else {
            if ($defcountry !== null && is_number($defcountry)) {
                $defcountry = phone::get_country_alpha_from_code($defcountry);
            }
            $defcountry = $defcountry ?: phone::get_default_country();

            if ($phone = numbering::resolve_whole($string, numbering::POSSIBLE, $defcountry)) {
                return [
                    'number' => $phone['number'],
                    'alpha2' => $phone['alpha2'],
                    'code'   => $phone['country_code'],
                ];
            }

            $data = [
                'number' => $string,
                'alpha2' => $defcountry ?? '',
                'code'   => empty($defcountry) ? '' : (phone::get_phone_code_from_country($defcountry) ?? ''),
            ];
        }

        // Old records may have the trunk prefix or separators.
        if (!ctype_digit($data['number']) || $data['number'][0] === '0') {
            $phone = numbering::resolve_national($data['number'], $data['alpha2'], numbering::POSSIBLE);
            $data['number'] = $phone['number'] ?? $data['number'];
        }

        return $data;
    }
}
