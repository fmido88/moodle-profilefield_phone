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

namespace profilefield_phone;

use advanced_testcase;
use profile_define_phone;

/**
 * Tests for the definition of the phone profile field.
 *
 * @package    profilefield_phone
 * @covers     \profile_define_phone
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class define_test extends advanced_testcase {
    /**
     * Load the legacy classes.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once("{$CFG->dirroot}/user/profile/definelib.php");
        require_once("{$CFG->dirroot}/user/profile/field/phone/define.class.php");
        parent::setUpBeforeClass();
    }

    /**
     * Create a phone field.
     *
     * @param  string $shortname
     * @param  string $linked associated user field.
     * @return int    id of the field.
     */
    private function create_field(string $shortname, string $linked = ''): int {
        return (int)$this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'phone',
            'name' => $shortname,
            'shortname' => $shortname,
            'param4' => $linked,
        ])->id;
    }

    /**
     * Save the field definition.
     *
     * @param int    $id
     * @param string $shortname
     * @param bool   $identity
     */
    private function preprocess(int $id, string $shortname, bool $identity): void {
        $data = ['id' => $id, 'shortname' => $shortname];
        if ($identity) {
            $data['param5'] = 1;
        }
        (new profile_define_phone())->define_save_preprocess($data);
    }

    /**
     * The field is added to the identity fields once and removed when unchecked.
     */
    public function test_identity_list_add_and_remove(): void {
        global $CFG;
        $this->resetAfterTest();
        $id = $this->create_field('phone');
        set_config('showuseridentity', 'email');

        $this->preprocess($id, 'phone', true);
        $this->assertSame('email,profile_field_phone', $CFG->showuseridentity);

        $this->preprocess($id, 'phone', true);
        $this->assertSame('email,profile_field_phone', $CFG->showuseridentity);

        $this->preprocess($id, 'phone', false);
        $this->assertSame('email', $CFG->showuseridentity);
    }

    /**
     * A new field with an empty identity list.
     */
    public function test_identity_list_empty(): void {
        global $CFG;
        $this->resetAfterTest();
        set_config('showuseridentity', '');

        $this->preprocess(0, 'phone', true);

        $this->assertSame('profile_field_phone', $CFG->showuseridentity);
    }

    /**
     * Changing the short name replaces the old entry.
     */
    public function test_identity_list_renamed_shortname(): void {
        global $CFG;
        $this->resetAfterTest();
        $id = $this->create_field('phone');

        set_config('showuseridentity', 'email,profile_field_phone');
        $this->preprocess($id, 'mobile', true);
        $this->assertSame('email,profile_field_mobile', $CFG->showuseridentity);

        set_config('showuseridentity', 'email,profile_field_phone');
        $this->preprocess($id, 'mobile', false);
        $this->assertSame('email', $CFG->showuseridentity);
    }

    /**
     * Unchecked options are saved as zero.
     */
    public function test_checkboxes_default_to_zero(): void {
        $this->resetAfterTest();

        $data = (new profile_define_phone())->define_save_preprocess(['id' => 0, 'shortname' => 'phone']);

        $this->assertSame(0, $data->param1);
        $this->assertSame(0, $data->param3);
        $this->assertSame(0, $data->param5);
    }

    /**
     * A user field cannot be associated with two profile fields.
     */
    public function test_validate_linked_field(): void {
        $this->resetAfterTest();
        $first = $this->create_field('first', 'phone1');
        $second = $this->create_field('second');
        $define = new profile_define_phone();

        // New field.
        $errors = $define->define_validate_specific(['id' => 0, 'param4' => 'phone1'], []);
        $this->assertSame(get_string('fieldalreadyassociated', 'profilefield_phone', 'first'), $errors['param4']);

        // Another existing field.
        $errors = $define->define_validate_specific(['id' => $second, 'param4' => 'phone1'], []);
        $this->assertArrayHasKey('param4', $errors);

        // The field itself.
        $this->assertSame([], $define->define_validate_specific(['id' => $first, 'param4' => 'phone1'], []));

        // Not used yet.
        $this->assertSame([], $define->define_validate_specific(['id' => $second, 'param4' => 'phone2'], []));
        $this->assertSame([], $define->define_validate_specific(['id' => $second, 'param4' => ''], []));
    }
}
