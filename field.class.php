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

/*
 * Phone profile field.
 *
 * @package     profilefield_phone
 * @copyright   2024 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use profilefield_phone\helper;
use profilefield_phone\local\numbering;
use profilefield_phone\phone;

/**
 * Class profile_field_phone.
 *
 * @package     profilefield_phone
 * @copyright   2024 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class profile_field_phone extends profile_field_base {
    /**
     * The phone number.
     * @var ?string
     */
    public $number = null;

    /**
     * The numeric country phone code.
     * @var ?int
     */
    public $code = null;

    /**
     * Alpha2 country code.
     * @var ?string
     */
    public $alpha2 = null;

    /**
     * The data as stored in the database.
     * @var ?string
     */
    protected $storeddata = null;

    /**
     * The value of $this->data after parsing the stored data.
     * @var ?string
     */
    protected $parseddata = null;

    /**
     * Sets user id and user data for the field.
     *
     * @param mixed $data
     * @param int   $dataformat
     */
    public function set_user_data($data, $dataformat = 1) {
        $this->dataformat = $dataformat;
        $this->storeddata = $data === null ? null : (string)$data;

        $numbers      = helper::get_data_from_string($data ?? '');
        $this->number = $numbers['number'];
        $this->code   = $numbers['code'];
        $this->alpha2 = $numbers['alpha2'];

        if (ctype_digit((string)$this->number) && ctype_digit((string)$this->code)) {
            $this->data = '+' . $this->code . $this->number;
        } else {
            $this->data = $data ?? '';
        }

        $this->parseddata = $this->data;
    }

    /**
     * Create the code snippet for this field instance
     * Overwrites the base class method.
     * @param \MoodleQuickForm $mform Moodle form instance
     */
    public function edit_field_add($mform) {
        global $USER;
        // Check if the field is required.
        $required = !$this->is_locked() && $this->is_required() && ($this->userid == $USER->id || isguestuser());
        phone::add_phone_to_form(
            $mform,
            $this->inputname,
            format_string($this->field->name),
            $required,
            phone::get_default_country($this->userid),
            true,
            false,
            !empty($this->field->param1)
        );
    }

    /**
     * Check if the field is locked on the edit profile page
     * Overridden because the locked, required and empty field cause error in edit form.
     *
     * @return bool
     */
    public function is_locked() {
        if (!parent::is_locked()) {
            return false;
        }

        if ($this->is_required() && (empty($this->number) || empty($this->code))) {
            return false;
        }

        return true;
    }

    /**
     * Display the data for this field.
     * @param  bool   $reset Parse the data again if it was changed from outside, required for single construction
     *                       of the class for multiple users.
     * @return string
     */
    public function display_data($reset = true) {
        if ($reset && $this->data !== $this->parseddata) {
            $this->set_user_data($this->data);
        }

        // Anything other than a phone number is not trusted.
        return s($this->data ?? '');
    }

    /**
     * Set the default value for this field instance
     * Overwrites the base class method.
     * @param \MoodleQuickForm $mform Moodle form instance
     */
    public function edit_field_set_default($mform) {

        $defcountry = $this->alpha2 ?: phone::get_default_country($this->userid);
        if (!empty($this->data)) {
            $data = [
                'code'   => $defcountry,
                'number' => $this->number,
            ];
        } else if (isset($this->field->defaultdata)) {
            $key     = $this->field->defaultdata;
            $default = helper::get_data_from_string($key, $defcountry);

            if (!empty($default['number'])) {
                $data = [
                    'code'   => $default['alpha2'],
                    'number' => $default['number'],
                ];
            }
        }

        if (!empty($data)) {
            $mform->setDefaults([
                $this->inputname             => $data,
                "{$this->inputname}[code]"   => $data['code'],
                "{$this->inputname}[number]" => $data['number'],
            ]);
        }
    }

    /**
     * The data from the form returns the key.
     *
     * This should be converted to the respective option string to be saved in database
     * Overwrites base class accessor method.
     *
     * @param  mixed    $data       The submitted country and number, or a string from the CSV files and web services
     * @param  stdClass $datarecord The object that will be used to save the record
     * @return mixed    Data or null
     */
    public function edit_save_data_preprocess($data, $datarecord) {
        $value = $this->get_submitted_value($data);
        if ($value === null) {
            return '';
        }

        // The object now holds the new number, but $this->data is updated after saving.
        [$this->number, $this->code, $this->alpha2] = [$value['number'], $value['code'], $value['alpha2']];

        return $value['stored'];
    }

    /**
     * Turn the submitted data to the internal storage format.
     *
     * Accepts the array submitted by the form or a string (e.g. from CSV import) in one of these formats:
     * - Internal format: (DE)-49-1734567890
     * - Display format:  +491734567890 or 00491734567890
     * - With separators: +49 173 456 7890
     * - Alpha2 prefix:   DE-1734567890
     * - Local number in the default country.
     *
     * @param  mixed      $data
     * @return array|null of stored, number, code and alpha2, or null if it is empty or not valid.
     */
    protected function get_submitted_value($data): ?array {
        $ismobile = !empty($this->field->param3);

        if (is_array($data) || is_object($data)) {
            $data   = (array)$data;
            $alpha2 = strtoupper(trim((string)($data['code'] ?? '')));
            $number = trim((string)($data['number'] ?? ''));
        } else {
            $data   = trim((string)$data);
            $parsed = helper::get_data_from_string($data, phone::get_default_country((int)$this->userid));
            $alpha2 = $parsed['alpha2'];
            $number = (string)$parsed['number'];
        }

        if ($number === '') {
            return null;
        }

        // The rules may change over time, so the number which was accepted before is kept as long as it is not changed.
        if ($this->is_stored_number($alpha2, $number)) {
            return [
                'stored' => $this->storeddata,
                'number' => $number,
                'code'   => phone::get_phone_code_from_country($alpha2) ?? '',
                'alpha2' => $alpha2,
            ];
        }

        if (is_string($data) && !preg_match('/^\(?[a-z]/i', $data)) {
            // The country is not given explicitly, so it is the one owning the number.
            $level = $ismobile ? numbering::MOBILE : numbering::POSSIBLE;
            $valid = numbering::resolve_whole($data, $level, phone::get_default_country((int)$this->userid));
            $alpha2 = $valid['alpha2'] ?? '';
        } else {
            $valid = $alpha2 === '' ? false : phone::validate_number($alpha2, $number, $ismobile, true, true);
        }

        if (!$valid) {
            return null;
        }

        return [
            'stored' => helper::build_internal_format($alpha2, $valid['country_code'], $valid['number']),
            'number' => $valid['number'],
            'code'   => $valid['country_code'],
            'alpha2' => $alpha2,
        ];
    }

    /**
     * Check if the number is the one already stored for this user.
     * @param  string $alpha2
     * @param  string $number
     * @return bool
     */
    protected function is_stored_number(string $alpha2, string $number): bool {
        if ((string)$this->storeddata === '' || !preg_match('/^\([A-Z]{2}\)-\d+-/', $this->storeddata)) {
            return false;
        }

        $current = helper::get_data_from_string($this->storeddata);
        return $current['alpha2'] === $alpha2
            && phone::normalize_digits($number) !== ''
            && phone::normalize_digits((string)$current['number']) === phone::normalize_digits($number);
    }


    /**
     * Saves the data coming from form.
     * @param stdClass $usernew data coming from the form
     */
    public function edit_save_data($usernew) {
        global $CFG, $DB;

        $oldphone = (string)$this->data;
        parent::edit_save_data($usernew);

        if (!isset($usernew->{$this->inputname})) {
            return;
        }

        $this->set_user_data($usernew->{$this->inputname});

        // Save associated field.
        $linked = $this->field->param4 ?? '';
        if (!in_array($linked, ['phone1', 'phone2'], true)) {
            return;
        }

        $newphone = (string)$this->data;
        $current = (string)$DB->get_field('user', $linked, ['id' => $usernew->id]);

        // Clear it only if it still has the number removed from here.
        if ($newphone === $current || ($newphone === '' && ($oldphone === '' || $current !== $oldphone))) {
            return;
        }

        $usernew->$linked = $newphone;
        $update = (object)['id' => $usernew->id, $linked => $newphone];
        if (method_exists('\core\user', 'update_user')) {
            \core\user::update_user($update, false, false);
        } else {
            require_once($CFG->dirroot . '/user/lib.php');
            user_update_user($update, false, false);
        }
    }

    /**
     * When passing the user object to the form class for the edit profile page
     * we should load the key for the saved data.
     *
     * Overwrites the base class method.
     *
     * @param stdClass $user User object.
     */
    public function edit_load_user_data($user) {
        if ($this->data !== null && $this->data !== '') {
            $user->{$this->inputname} = [
                'number' => $this->number,
                'code'   => $this->alpha2,
            ];
        }
    }

    /**
     * HardFreeze the field if locked.
     * @param \MoodleQuickForm $mform instance of the moodleform class
     */
    public function edit_field_set_locked($mform) {
        if (!$mform->elementExists($this->inputname)) {
            return;
        }

        if ($this->is_locked() && !has_capability('moodle/user:update', context_system::instance())) {
            $mform->hardFreeze($this->inputname);
            $data = [
                'number' => $this->number,
                'code'   => $this->alpha2,
            ];
            $mform->setConstant($this->inputname, $data);
        }
    }

    /**
     * Sets the required flag for the field in the form object.
     *
     * @param MoodleQuickForm $mform instance of the moodleform class
     */
    public function edit_field_set_required($mform) {
        // Do nothing.
    }

    /**
     * Validate the form field from profile page.
     *
     * @param  stdClass $usernew
     * @return array    error messages for the form validation
     */
    public function edit_validate_field($usernew) {
        $submitted = $usernew->{$this->inputname} ?? '';
        $value = $this->get_submitted_value($submitted);

        if ($value === null) {
            if (is_array($submitted) || is_object($submitted)) {
                $submitted = ((array)$submitted)['number'] ?? '';
            }

            if (trim((string)$submitted) === '' && !$this->is_required()) {
                return [];
            }

            return [$this->inputname => $this->get_error_message($usernew->{$this->inputname} ?? '')];
        }

        if ($this->is_unique() && $this->is_used_by_others($value, (int)($usernew->id ?? 0))) {
            return [$this->inputname => get_string('valuealreadyused')];
        }

        return [];
    }

    /**
     * Error message for a number which is not valid, with an example of what is expected.
     * @param  mixed  $submitted
     * @return string
     */
    protected function get_error_message($submitted): string {
        $submitted = is_object($submitted) ? (array)$submitted : $submitted;
        if (is_array($submitted)) {
            if (trim((string)($submitted['number'] ?? '')) === '') {
                return get_string('required');
            }

            $example = phone::get_example_number((string)($submitted['code'] ?? ''), !empty($this->field->param3));
            if ($example !== '') {
                $string = empty($this->field->param3) ? 'invalidnumberexample' : 'invalidmobileexample';
                return get_string($string, 'profilefield_phone', $example);
            }
        }

        return get_string('profileinvaliddata', 'admin');
    }

    /**
     * Check if another user has the same number.
     * @param  array $value  from get_submitted_value
     * @param  int   $userid
     * @return bool
     */
    protected function is_used_by_others(array $value, int $userid): bool {
        global $DB;

        // Older versions stored whatever the user typed, with the trunk prefix or not.
        $forms = array_unique([
            $value['stored'],
            helper::build_internal_format($value['alpha2'], $value['code'], $value['number']),
            helper::build_internal_format($value['alpha2'], $value['code'], '0' . $value['number']),
            '+' . $value['code'] . $value['number'],
        ]);

        $compare = $DB->sql_compare_text('data', 255);
        [$insql, $params] = $DB->get_in_or_equal(array_values($forms), SQL_PARAMS_NAMED);
        $params += ['fieldid' => $this->field->id, 'userid' => $userid];

        return $DB->record_exists_select('user_info_data', "fieldid = :fieldid AND userid <> :userid AND $compare $insql", $params);
    }

    /**
     * Return the field type and null properties.
     * This will be used for validating the data submitted by a user.
     *
     * @return array the param type and null property
     * @since Moodle 3.2
     */
    public function get_field_properties() {
        return [PARAM_TEXT, NULL_NOT_ALLOWED];
    }

    /**
     * Check if the field should convert the raw data into user-friendly data when exporting.
     *
     * @return bool
     */
    public function is_transform_supported(): bool {
        return true;
    }
}
