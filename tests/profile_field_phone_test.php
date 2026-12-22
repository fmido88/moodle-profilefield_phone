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

use advanced_testcase;
use MoodleQuickForm;
use profilefield_phone\local\metadata;
use profile_field_phone;
use stdClass;

/**
 * Tests for the phone profile field save and validation paths.
 *
 * @package     profilefield_phone
 * @covers      \profile_field_phone
 * @copyright   2026 Saeed Ya
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class profile_field_phone_test extends advanced_testcase {
    /**
     * Load the profile field APIs and legacy field class.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once("{$CFG->dirroot}/user/profile/lib.php");
        require_once("{$CFG->dirroot}/user/profile/field/phone/field.class.php");
        require_once("{$CFG->libdir}/formslib.php");
        parent::setUpBeforeClass();
    }

    /**
     * Forget any loaded numbering rules.
     */
    public function setUp(): void {
        parent::setUp();
        metadata::reset();
    }

    /**
     * Forget any loaded numbering rules.
     */
    public function tearDown(): void {
        metadata::reset();
        parent::tearDown();
    }

    /**
     * Create a phone profile field instance for testing.
     *
     * @param array $overrides Field configuration overrides.
     * @param int $userid User id for the field instance.
     * @return profile_field_phone
     */
    private function create_field(array $overrides = [], int $userid = 0): profile_field_phone {
        $field = $this->getDataGenerator()->create_custom_profile_field(array_merge([
            'datatype' => 'phone',
            'name' => 'Phone',
            'shortname' => 'phone',
            'required' => 0,
            'forceunique' => 0,
            'param3' => 0,
        ], $overrides));

        return new profile_field_phone($field->id, $userid);
    }

    /**
     * Valid submitted values are formatted for storage.
     */
    public function test_preprocess_valid_country_and_number(): void {
        $this->resetAfterTest();
        $field = $this->create_field();

        $actual = $field->edit_save_data_preprocess([
            'code' => 'AU',
            'number' => '412345678',
        ], new stdClass());

        $this->assertSame('(AU)-61-412345678', $actual);
    }

    /**
     * An unknown region must fail validation without causing a TypeError.
     */
    public function test_unresolvable_country_code_fails_safely(): void {
        $this->resetAfterTest();
        $field = $this->create_field(['param3' => 1]);

        $this->assertFalse(phone::validate_number('ZZ', '7781123456', true, false, true));
        $this->assertNull(phone::get_phone_code_from_country('ZZ'));

        $data = [
            'code' => 'ZZ',
            'number' => '7781123456',
        ];

        $this->assertSame('', $field->edit_save_data_preprocess($data, new stdClass()));

        $usernew = (object)[
            'id' => 123,
            $field->inputname => $data,
        ];
        $errors = $field->edit_validate_field($usernew);
        $this->assertArrayHasKey($field->inputname, $errors);
    }

    /**
     * Unknown and missing country identifiers fail validation without throwing.
     */
    public function test_malformed_country_identifiers_fail_safely(): void {
        $this->resetAfterTest();
        $field = $this->create_field();

        $cases = [
            ['code' => 'ZZ', 'number' => '412345678'],
            ['number' => '412345678'],
        ];

        foreach ($cases as $data) {
            $this->assertSame('', $field->edit_save_data_preprocess($data, new stdClass()));

            $usernew = (object)[
                'id' => 123,
                $field->inputname => $data,
            ];
            $errors = $field->edit_validate_field($usernew);
            $this->assertArrayHasKey($field->inputname, $errors);
        }
    }

    /**
     * Blank optional phone values remain valid.
     */
    public function test_blank_optional_phone_is_valid(): void {
        $this->resetAfterTest();
        $field = $this->create_field();
        $data = ['code' => '', 'number' => ''];

        $this->assertSame('', $field->edit_save_data_preprocess($data, new stdClass()));

        $usernew = (object)[
            'id' => 123,
            $field->inputname => $data,
        ];
        $this->assertSame([], $field->edit_validate_field($usernew));
    }

    /**
     * Existing valid stored values round-trip through load and preprocess.
     */
    public function test_existing_value_round_trip(): void {
        $this->resetAfterTest();
        $field = $this->create_field();
        $field->set_user_data('(AU)-61-412345678');
        $user = new stdClass();

        $field->edit_load_user_data($user);

        $this->assertSame([
            'number' => '412345678',
            'code' => 'AU',
        ], $user->{$field->inputname});
        $this->assertSame(
            '(AU)-61-412345678',
            $field->edit_save_data_preprocess($user->{$field->inputname}, new stdClass())
        );
    }

    /**
     * Helper to update user object in a way compatible with Moodle < 5.3 and 5.3+.
     *
     * @param stdClass $user
     */
    private function update_user_record(stdClass $user): void {
        if (class_exists('\core\user') && method_exists('\core\user', 'update_user')) {
            \core\user::update_user($user, false, false);
        } else {
            user_update_user($user, false, false);
        }
    }

    /**
     * A malformed phone field must not throw from profile_save_data after an unrelated core update.
     */
    public function test_profile_save_with_malformed_phone_does_not_throw_after_core_update(): void {
        global $DB;

        $this->resetAfterTest();
        $field = $this->create_field(['param3' => 1]);
        $user = $this->getDataGenerator()->create_user(['timezone' => 'Australia/Sydney']);

        $user->timezone = 'Europe/London';
        $this->update_user_record($user);

        $user->{$field->inputname} = [
            'code' => 'ZZ',
            'number' => '7781123456',
        ];
        profile_save_data($user);

        $this->assertSame('Europe/London', $DB->get_field('user', 'timezone', ['id' => $user->id]));
    }

    /**
     * A required phone field rejects a blank submission without throwing.
     */
    public function test_required_blank_phone_is_invalid(): void {
        $this->resetAfterTest();
        $field = $this->create_field(['required' => 1]);
        $data = ['code' => '', 'number' => ''];

        $this->assertSame('', $field->edit_save_data_preprocess($data, new stdClass()));

        $usernew = (object)[
            'id' => 123,
            $field->inputname => $data,
        ];
        $errors = $field->edit_validate_field($usernew);
        $this->assertArrayHasKey($field->inputname, $errors);
        $this->assertSame(get_string('required'), $errors[$field->inputname]);
    }

    /**
     * Mobile-only validation (param3) still applies for a country present in the plugin table.
     *
     * A genuine AU mobile national number has 9 digits, the same digits with the last one dropped are not
     * a mobile number.
     */
    public function test_mobile_only_semantics(): void {
        $this->resetAfterTest();
        $field = $this->create_field(['param3' => 1]);

        $validmobile = ['code' => 'AU', 'number' => '412345678'];
        $this->assertSame('(AU)-61-412345678', $field->edit_save_data_preprocess($validmobile, new stdClass()));

        $usernewvalid = (object)[
            'id' => 123,
            $field->inputname => $validmobile,
        ];
        $this->assertSame([], $field->edit_validate_field($usernewvalid));

        $invalidformobile = ['code' => 'AU', 'number' => '41234567'];
        $this->assertSame('', $field->edit_save_data_preprocess($invalidformobile, new stdClass()));

        $usernewinvalid = (object)[
            'id' => 123,
            $field->inputname => $invalidformobile,
        ];
        $errors = $field->edit_validate_field($usernewinvalid);
        $this->assertArrayHasKey($field->inputname, $errors);
    }

    /**
     * Force-unique validation allows the owning user to keep their value and rejects a duplicate
     * submitted by a different user, exercised through the real profile-save lifecycle.
     */
    public function test_forceunique_semantics(): void {
        global $DB;

        $this->resetAfterTest();

        $fielddef = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'phone',
            'name' => 'Phone',
            'shortname' => 'phone',
            'required' => 0,
            'forceunique' => 1,
            'param3' => 0,
        ]);

        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();

        $inputname = 'profile_field_' . $fielddef->shortname;
        $phonedata = ['code' => 'AU', 'number' => '412345678'];

        // Persist a valid phone value for user1 through the real profile-save lifecycle.
        $user1->$inputname = $phonedata;
        profile_save_data($user1);

        $this->assertSame(
            '(AU)-61-412345678',
            $DB->get_field('user_info_data', 'data', ['fieldid' => $fielddef->id, 'userid' => $user1->id])
        );

        // The owning user resubmitting their existing value must not trigger a uniqueness error.
        $field1 = new profile_field_phone($fielddef->id, $user1->id);
        $usernew1 = (object)[
            'id' => $user1->id,
            $field1->inputname => $phonedata,
        ];
        $errors1 = $field1->edit_validate_field($usernew1);
        $this->assertArrayNotHasKey($field1->inputname, $errors1);

        // A different user submitting the same value must be rejected as a duplicate.
        $field2 = new profile_field_phone($fielddef->id, $user2->id);
        $usernew2 = (object)[
            'id' => $user2->id,
            $field2->inputname => $phonedata,
        ];
        $errors2 = $field2->edit_validate_field($usernew2);
        $this->assertArrayHasKey($field2->inputname, $errors2);
        $this->assertStringContainsString(get_string('valuealreadyused'), $errors2[$field2->inputname]);
    }

    /**
     * A locked field must supply the alpha-2 country identifier - the representation expected by the
     * autocomplete options and by edit_validate_field() - not the numeric calling code, to the frozen
     * form constant.
     *
     * This exercises the real MoodleQuickForm lifecycle: edit_field_add() builds the actual autocomplete
     * element (keyed by alpha-2, e.g. "IN"), edit_field_set_locked() hard-freezes it and sets the form
     * constant, and MoodleQuickForm::exportValues() (the same merge Moodle uses for both frozen rendering
     * and submitted-data resolution) is inspected to prove the constant now carries the alpha-2 value.
     */
    public function test_locked_field_uses_alpha2_country_representation(): void {
        $this->resetAfterTest();
        $field = $this->create_field(['locked' => 1]);
        $field->set_user_data('(IN)-91-9123236806');

        // The alpha-2 identifier and the numeric calling code are distinct representations.
        $this->assertSame('IN', $field->alpha2);
        $this->assertSame('91', (string)$field->code);
        $this->assertNotSame($field->alpha2, (string)$field->code);

        $mform = new MoodleQuickForm('phonelockedtestform', 'post', '');
        $field->edit_field_add($mform);
        $field->edit_field_set_locked($mform);

        $exported = $mform->exportValues();
        $this->assertSame('IN', $exported[$field->inputname]['code']);
        $this->assertSame('9123236806', (string)$exported[$field->inputname]['number']);
    }

    /**
     * A valid locked stored phone must not fail validation because of the country representation.
     */
    public function test_locked_valid_phone_does_not_fail_validation(): void {
        $this->resetAfterTest();
        $field = $this->create_field(['locked' => 1]);
        $field->set_user_data('(IN)-91-9123236806');

        // Mirror what edit_load_user_data()/the locked constant now supply: the alpha-2 code.
        $usernew = (object)[
            'id' => 123,
            $field->inputname => [
                'number' => $field->number,
                'code'   => $field->alpha2,
            ],
        ];

        $this->assertSame([], $field->edit_validate_field($usernew));
    }

    /**
     * Saving an unrelated profile field must leave a stored locked phone value unchanged and must not
     * introduce a phone validation error.
     */
    public function test_unrelated_profile_save_preserves_locked_phone(): void {
        global $DB;

        $this->resetAfterTest();

        $fielddef = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'phone',
            'name' => 'Phone',
            'shortname' => 'phone',
            'required' => 0,
            'forceunique' => 0,
            'param3' => 0,
            'locked' => 1,
        ]);

        $user = $this->getDataGenerator()->create_user(['timezone' => 'Australia/Sydney']);

        $inputname = 'profile_field_' . $fielddef->shortname;
        $user->$inputname = ['code' => 'IN', 'number' => '9123236806'];
        profile_save_data($user);

        // Simulate saving an unrelated profile value (a core user field), the same way the profile
        // edit form does, without resubmitting the locked phone field's own data.
        $user->timezone = 'Europe/London';
        unset($user->$inputname);
        $this->update_user_record($user);
        profile_save_data($user);

        $this->assertSame('Europe/London', $DB->get_field('user', 'timezone', ['id' => $user->id]));
        $this->assertSame(
            '(IN)-91-9123236806',
            $DB->get_field('user_info_data', 'data', ['fieldid' => $fielddef->id, 'userid' => $user->id])
        );

        $field = new profile_field_phone($fielddef->id, $user->id);
        $usernew = (object)[
            'id' => $user->id,
            $field->inputname => [
                'number' => $field->number,
                'code'   => $field->alpha2,
            ],
        ];
        $this->assertSame([], $field->edit_validate_field($usernew));
    }

    /**
     * Unlocked/editable alpha-2 + number submission remains valid, unaffected by the locked-field fix.
     */
    public function test_unlocked_field_behaviour_unchanged(): void {
        $this->resetAfterTest();
        $field = $this->create_field();

        $data = ['code' => 'IN', 'number' => '9123236806'];
        $this->assertSame('(IN)-91-9123236806', $field->edit_save_data_preprocess($data, new stdClass()));

        $usernew = (object)[
            'id' => 123,
            $field->inputname => $data,
        ];
        $this->assertSame([], $field->edit_validate_field($usernew));
    }

    /**
     * A normal, unambiguous supported calling code resolves to its alpha-2 region. This also proves
     * the previous strict int/string type-mismatch (normalize_number() returns int, but
     * classes/data.php stores country_code as string) no longer makes every lookup return null.
     */
    public function test_reverse_lookup_resolves_supported_calling_code(): void {
        $this->assertSame('IR', phone::get_country_alpha_from_code('98'));
        $this->assertSame('IR', phone::get_country_alpha_from_code('+98'));
        $this->assertSame('IR', phone::get_country_alpha_from_code(98));
    }

    /**
     * $return = 'alpha3' resolves via the same canonical-region record.
     */
    public function test_reverse_lookup_alpha3_return(): void {
        $this->assertSame('IRN', phone::get_country_alpha_from_code('98', 'alpha3'));
    }

    /**
     * Shared calling codes must resolve to libphonenumber's own canonical "main region" for that
     * code, not to whichever region happens to appear first in classes/data.php's declared order.
     *
     * +358 and +262 are the critical cases: the order of the data table would otherwise resolve +358 to AX
     * (Aland Islands) instead of FI (Finland), and +262 to YT (Mayotte) instead of RE (Reunion). +44 and +61
     * are additional coverage (GB/GG/IM/JE and AU/CC/CX respectively).
     */
    public function test_reverse_lookup_shared_code_uses_canonical_region(): void {
        $this->assertSame('FI', phone::get_country_alpha_from_code('358'));
        $this->assertSame('RE', phone::get_country_alpha_from_code('262'));
        $this->assertSame('GB', phone::get_country_alpha_from_code('44'));
        $this->assertSame('AU', phone::get_country_alpha_from_code('61'));
    }

    /**
     * The calling code of Ascension Island resolves to it.
     */
    public function test_reverse_lookup_ascension_island(): void {
        $this->assertSame('AC', phone::get_country_alpha_from_code('247'));
        $this->assertSame(247, phone::get_phone_code_from_country('AC'));
        $this->assertSame(44, phone::get_phone_code_from_country('GG'));
    }

    /**
     * Invalid, unrecognised, zero, or empty calling codes resolve to null rather than throwing or
     * matching an unrelated region.
     */
    public function test_reverse_lookup_invalid_calling_code_is_null(): void {
        $this->assertNull(phone::get_country_alpha_from_code('9999'));
        $this->assertNull(phone::get_country_alpha_from_code('0'));
        $this->assertNull(phone::get_country_alpha_from_code(''));
    }

    /**
     * add_phone_to_form() resolves a numeric default-country hint to the canonical alpha-2 region via
     * the real MoodleQuickForm lifecycle, the same mechanism exercised for the locked field.
     */
    public function test_add_phone_to_form_numeric_default_country(): void {
        $this->resetAfterTest();

        $mform = new MoodleQuickForm('phonenumericdefaulttestform', 'post', '');
        phone::add_phone_to_form($mform, 'testphone', 'Test phone', false, '98');

        $exported = $mform->exportValues();
        $this->assertSame('IR', $exported['testphone']['code']);
    }

    /**
     * helper::get_data_from_string() resolves a numeric $defcountry hint to the canonical alpha-2
     * region and the matching numeric calling code.
     */
    public function test_get_data_from_string_numeric_default_country(): void {
        $result = helper::get_data_from_string('9123236806', '98');

        $this->assertSame('IR', $result['alpha2']);
        $this->assertSame(98, $result['code']);
        $this->assertSame('9123236806', $result['number']);
    }

    /**
     * Strings as they may come from a CSV file or a web service.
     *
     * @return array[]
     */
    public static function import_string_provider(): array {
        return [
            'US with plus'   => ['+12015550123', '(US)-1-2015550123'],
            'GB with plus'   => ['+447400123456', '(GB)-44-7400123456'],
            'GB with zeros'  => ['00447400123456', '(GB)-44-7400123456'],
            'Local number'   => ['01001234567', '(EG)-20-1001234567'],
            'Arabic digits'  => ['٠١٠٠١٢٣٤٥٦٧', '(EG)-20-1001234567'],
            'Alpha2 prefix'  => ['DE-1734567890', '(DE)-49-1734567890'],
            'Not a number'   => ['rubbish', ''],
        ];
    }

    /**
     * Imported strings are converted to the internal format on an Egyptian site.
     *
     * @dataProvider import_string_provider
     * @param string $input
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('import_string_provider')]
    public function test_import_string(string $input, string $expected): void {
        $this->resetAfterTest();
        set_config('country', 'EG');
        $field = $this->create_field();

        $this->assertSame($expected, $field->edit_save_data_preprocess($input, new stdClass()));
    }

    /**
     * Different ways of writing the same number in the form.
     *
     * @return array[]
     */
    public static function form_number_provider(): array {
        return [
            'Plain'        => ['1001234567'],
            'Spaces'       => ['100 123 4567'],
            'Trunk zero'   => ['01001234567'],
            'Plus code'    => ['+201001234567'],
            'Zeros code'   => ['0020 100 123 4567'],
        ];
    }

    /**
     * The submitted array is normalised.
     *
     * @dataProvider form_number_provider
     * @param string $number
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('form_number_provider')]
    public function test_form_array_is_normalised(string $number): void {
        $this->resetAfterTest();
        $field = $this->create_field(['param3' => 1]);

        $actual = $field->edit_save_data_preprocess(['code' => 'EG', 'number' => $number], new stdClass());

        $this->assertSame('(EG)-20-1001234567', $actual);
    }

    /**
     * A number with the calling code of another country is rejected.
     */
    public function test_mismatched_country_is_rejected(): void {
        $this->resetAfterTest();
        $field = $this->create_field();
        $data = ['code' => 'EG', 'number' => '+447400123456'];

        $this->assertSame('', $field->edit_save_data_preprocess($data, new stdClass()));
        $errors = $field->edit_validate_field((object)['id' => 123, $field->inputname => $data]);
        $this->assertArrayHasKey($field->inputname, $errors);
    }

    /**
     * Numbers which are not mobiles.
     *
     * @return array[]
     */
    public static function not_mobile_provider(): array {
        return [
            'GB landline'  => ['GB', '2079460000', '7400123456'],
            'EG not valid' => ['EG', '1999999999', '1001234567'],
        ];
    }

    /**
     * A mobile only field rejects other numbers and shows an example.
     *
     * @dataProvider not_mobile_provider
     * @param string $alpha2
     * @param string $number
     * @param string $example
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('not_mobile_provider')]
    public function test_mobile_only_rejects_other_numbers(string $alpha2, string $number, string $example): void {
        $this->resetAfterTest();
        $field = $this->create_field(['param3' => 1]);
        $data = ['code' => $alpha2, 'number' => $number];

        $this->assertSame('', $field->edit_save_data_preprocess($data, new stdClass()));
        $errors = $field->edit_validate_field((object)['id' => 123, $field->inputname => $data]);
        $this->assertSame(
            get_string('invalidmobileexample', 'profilefield_phone', $example),
            $errors[$field->inputname]
        );
    }

    /**
     * The leading zero of the Italian numbers is a part of them.
     */
    public function test_italian_leading_zero_is_kept(): void {
        $this->resetAfterTest();
        $field = $this->create_field();

        $stored = $field->edit_save_data_preprocess(['code' => 'IT', 'number' => '0612345678'], new stdClass());
        $this->assertSame('(IT)-39-0612345678', $stored);

        $field->set_user_data($stored);
        $this->assertSame('+390612345678', $field->display_data());
    }

    /**
     * Stored data are never output as HTML.
     */
    public function test_display_data_escapes_html(): void {
        $this->resetAfterTest();
        $field = $this->create_field();
        $html = '<script>alert(1)</script>';

        $field->set_user_data($html);
        $this->assertSame(s($html), $field->display_data());

        // The data changed from outside.
        $field->data = '"><img src=x>';
        $this->assertStringNotContainsString('<img', $field->display_data());
    }

    /**
     * The same instance could be used for several users.
     */
    public function test_instance_reused_for_several_users(): void {
        $this->resetAfterTest();
        $field = $this->create_field();

        $field->set_user_data('(EG)-20-1001234567');
        $this->assertSame('+201001234567', $field->display_data());

        $field->set_user_data('(GB)-44-7400123456');
        $this->assertSame('+447400123456', $field->display_data());
        $this->assertSame('GB', $field->alpha2);

        $field->set_user_data('');
        $this->assertSame('', $field->display_data());
        $this->assertSame('', (string)$field->number);
    }

    /**
     * Save a number of a user through the profile API.
     *
     * @param  int    $userid
     * @param  string $inputname
     * @param  string $number Egyptian number, empty to remove it.
     */
    private function save_number(int $userid, string $inputname, string $number): void {
        $usernew = (object)['id' => $userid, $inputname => ['code' => 'EG', 'number' => $number]];
        profile_save_data($usernew);
    }

    /**
     * The associated user field follows the profile field.
     */
    public function test_linked_phone1_follows_the_field(): void {
        global $DB;
        $this->resetAfterTest();
        $inputname = $this->create_field(['param4' => 'phone1'])->inputname;
        $user = $this->getDataGenerator()->create_user();
        $phone1 = fn(): string => (string)$DB->get_field('user', 'phone1', ['id' => $user->id]);

        $this->save_number($user->id, $inputname, '1001234567');
        $this->assertSame('+201001234567', $phone1());

        // The new number, not the old one.
        $this->save_number($user->id, $inputname, '1112345678');
        $this->assertSame('+201112345678', $phone1());

        // Removed along with the field.
        $this->save_number($user->id, $inputname, '');
        $this->assertSame('', $phone1());

        // A number changed by something else is not cleared.
        $this->save_number($user->id, $inputname, '1001234567');
        $DB->set_field('user', 'phone1', '12345', ['id' => $user->id]);
        $this->save_number($user->id, $inputname, '');
        $this->assertSame('12345', $phone1());
    }

    /**
     * Insert the data of a user as it is.
     *
     * @param int    $userid
     * @param int    $fieldid
     * @param string $data
     */
    private function insert_data(int $userid, int $fieldid, string $data): void {
        global $DB;
        $DB->insert_record('user_info_data', [
            'userid'     => $userid,
            'fieldid'    => $fieldid,
            'data'       => $data,
            'dataformat' => 0,
        ]);
    }

    /**
     * A stored number which is not valid any more is kept as long as it is not changed.
     */
    public function test_unchanged_invalid_number_is_kept(): void {
        $this->resetAfterTest();
        $fieldid = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'phone',
            'name' => 'Phone',
            'shortname' => 'phone',
        ])->id;
        $user = $this->getDataGenerator()->create_user();
        $this->insert_data($user->id, $fieldid, '(EG)-20-123');
        $field = new profile_field_phone($fieldid, $user->id);

        $same = ['code' => 'EG', 'number' => '123'];
        $this->assertSame([], $field->edit_validate_field((object)['id' => $user->id, $field->inputname => $same]));
        $this->assertSame('(EG)-20-123', $field->edit_save_data_preprocess($same, new stdClass()));

        $changed = ['code' => 'EG', 'number' => '1234'];
        $errors = $field->edit_validate_field((object)['id' => $user->id, $field->inputname => $changed]);
        $this->assertArrayHasKey($field->inputname, $errors);
        $this->assertSame('', $field->edit_save_data_preprocess($changed, new stdClass()));
    }

    /**
     * Older versions stored the number with the trunk prefix, which is still the same number.
     */
    public function test_unique_finds_the_old_stored_form(): void {
        $this->resetAfterTest();
        $fieldid = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'phone',
            'name' => 'Phone',
            'shortname' => 'phone',
            'forceunique' => 1,
        ])->id;
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $this->insert_data($user1->id, $fieldid, '(EG)-20-01001234567');

        $field = new profile_field_phone($fieldid, $user2->id);
        $data = ['code' => 'EG', 'number' => '1001234567'];
        $errors = $field->edit_validate_field((object)['id' => $user2->id, $field->inputname => $data]);

        $this->assertSame(get_string('valuealreadyused'), $errors[$field->inputname]);
    }

    /**
     * A local number in an imported file belongs to the country of the user, not of the site.
     */
    public function test_import_uses_the_country_of_the_user(): void {
        $this->resetAfterTest();
        set_config('country', 'EG');

        $user = $this->getDataGenerator()->create_user(['country' => 'GB']);
        $field = $this->create_field(['param3' => 1], $user->id);

        $this->assertSame('(GB)-44-7400123456', $field->edit_save_data_preprocess('07400123456', new stdClass()));
    }
}
