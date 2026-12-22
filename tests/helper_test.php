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
use profilefield_phone\local\metadata;
use stdClass;

/**
 * Tests for the helper functions.
 *
 * @package    profilefield_phone
 * @covers     \profilefield_phone\helper
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class helper_test extends advanced_testcase {
    /**
     * Id of the phone profile field.
     * @var int
     */
    private int $fieldid;

    /**
     * An Egyptian site with a phone field.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        metadata::reset();
        set_config('country', 'EG');
        $this->fieldid = (int)$this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'phone',
            'name' => 'Phone',
            'shortname' => 'phone',
        ])->id;
    }

    /**
     * Forget any loaded numbering rules.
     */
    public function tearDown(): void {
        metadata::reset();
        parent::tearDown();
    }

    /**
     * Create a user having a number in the profile field.
     *
     * @param  string   $data   stored value of the profile field.
     * @param  array    $record user fields.
     * @return stdClass
     */
    private function create_user(string $data = '', array $record = []): stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user($record);
        if ($data !== '') {
            $DB->insert_record('user_info_data', [
                'userid'     => $user->id,
                'fieldid'    => $this->fieldid,
                'data'       => $data,
                'dataformat' => 0,
            ]);
        }

        return $user;
    }

    /**
     * The ways to search for the same number.
     *
     * @return array[]
     */
    public static function search_provider(): array {
        return [
            'National'        => ['1001234567', ''],
            'Trunk zero'      => ['01001234567', ''],
            'Full'            => ['201001234567', ''],
            'Plus'            => ['+201001234567', ''],
            'Double zero'     => ['00201001234567', ''],
            'Spaces'          => ['+20 100 123 4567', ''],
            'With alpha code' => ['01001234567', 'EG'],
            'With number code' => ['1001234567', '20'],
        ];
    }

    /**
     * The user is found by any form of the number.
     *
     * @dataProvider search_provider
     * @param string $search
     * @param string $code
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('search_provider')]
    public function test_get_user_by_phone(string $search, string $code): void {
        $user = $this->create_user('(EG)-20-1001234567');
        $this->create_user('(GB)-44-7400123456');

        $found = helper::get_user_by_phone($search, $code);

        $this->assertEquals($user->id, $found->id);
        $this->assertSame('(EG)-20-1001234567', $found->phone);
    }

    /**
     * A part of a number finds nobody.
     */
    public function test_get_user_by_phone_needs_the_whole_number(): void {
        $this->create_user('(EG)-20-1001234567');

        $this->assertNull(helper::get_user_by_phone('1234567'));
        $this->assertNull(helper::get_user_by_phone('34567'));
        $this->assertNull(helper::get_user_by_phone('1234567', 'EG'));
        $this->assertNull(helper::get_user_by_phone(''));
        $this->assertNull(helper::get_user_by_phone('rubbish'));
    }

    /**
     * The standard user fields are searched too.
     */
    public function test_get_user_by_phone1(): void {
        $user = $this->create_user('', ['phone1' => '01112345678']);

        $found = helper::get_user_by_phone('+201112345678');

        $this->assertEquals($user->id, $found->id);
        $this->assertSame('(EG)-20-1112345678', $found->phone);
    }

    /**
     * Deleted users are not returned.
     */
    public function test_get_user_by_phone_ignores_deleted_users(): void {
        global $DB;
        $user = $this->create_user('(EG)-20-1001234567');
        $DB->set_field('user', 'deleted', 1, ['id' => $user->id]);

        $this->assertNull(helper::get_user_by_phone('+201001234567'));
    }

    /**
     * MUST_EXIST needs a user.
     */
    public function test_get_user_by_phone_must_exist(): void {
        $this->expectException(\dml_missing_record_exception::class);
        helper::get_user_by_phone('+201001234567', '', MUST_EXIST);
    }

    /**
     * MUST_EXIST needs only one user.
     */
    public function test_get_user_by_phone_must_be_one(): void {
        $this->create_user('(EG)-20-1001234567');
        $this->create_user('(EG)-20-1001234567');

        $this->expectException(\dml_multiple_records_exception::class);
        helper::get_user_by_phone('+201001234567', '', MUST_EXIST);
    }

    /**
     * The first user is returned if there are many.
     */
    public function test_get_user_by_phone_duplicates(): void {
        $first = $this->create_user('(EG)-20-1001234567');
        $this->create_user('(EG)-20-1001234567');

        $this->assertEquals($first->id, helper::get_user_by_phone('+201001234567', '', IGNORE_MULTIPLE)->id);
        $this->assertDebuggingNotCalled();

        $this->assertEquals($first->id, helper::get_user_by_phone('+201001234567')->id);
        $this->assertDebuggingCalled();
    }

    /**
     * A user with valid and invalid numbers.
     *
     * @return stdClass
     */
    private function create_user_with_phones(): stdClass {
        global $DB;
        $user = $this->create_user('(EG)-20-1112345678', ['phone1' => '+20 100 123 4567', 'phone2' => 'abc']);

        return $DB->get_record('user', ['id' => $user->id], '*', MUST_EXIST);
    }

    /**
     * Only the valid numbers are returned.
     */
    public function test_get_all_user_phones(): void {
        $phones = helper::get_all_user_phones($this->create_user_with_phones());

        $this->assertSame([
            'phone1' => '201001234567',
            'profilefield_phone' => '+201112345678',
        ], $phones);
    }

    /**
     * The user may be given by id.
     */
    public function test_get_all_user_phones_by_id(): void {
        $user = $this->create_user_with_phones();

        $this->assertSame(helper::get_all_user_phones($user), helper::get_all_user_phones((int)$user->id));
    }

    /**
     * Strings and what they mean.
     *
     * @return array[]
     */
    public static function string_provider(): array {
        return [
            'Internal'       => ['(EG)-20-1001234567', null, 'EG', '20', '1001234567'],
            'Alpha2 prefix'  => ['EG-1001234567', null, 'EG', '20', '1001234567'],
            'Alpha3 old'     => ['egy-20-01001234567', null, 'EG', '20', '1001234567'],
            'International'  => ['+447400123456', null, 'GB', '44', '7400123456'],
            'Local alpha2'   => ['01001234567', 'EG', 'EG', '20', '1001234567'],
            'Local code'     => ['01001234567', '20', 'EG', '20', '1001234567'],
            'Not understood' => ['abc', null, 'EG', '20', 'abc'],
        ];
    }

    /**
     * The country, code and number of a string.
     *
     * @dataProvider string_provider
     * @param string  $string
     * @param ?string $default
     * @param string  $alpha2
     * @param string  $code
     * @param string  $number
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('string_provider')]
    public function test_get_data_from_string(
        string $string,
        ?string $default,
        string $alpha2,
        string $code,
        string $number
    ): void {
        $data = helper::get_data_from_string($string, $default);

        $this->assertSame($alpha2, $data['alpha2']);
        $this->assertSame($code, (string)$data['code']);
        $this->assertSame($number, $data['number']);
    }

    /**
     * The internal format.
     */
    public function test_build_internal_format(): void {
        $this->assertSame('(EG)-20-1001234567', helper::build_internal_format('EG', 20, '1001234567'));
    }

    /**
     * Numbers shorter than usual and numbers with separators in the standard fields are found.
     */
    public function test_get_user_by_phone_short_and_separated_numbers(): void {
        $this->resetAfterTest();
        set_config('country', 'EG');

        $short = $this->getDataGenerator()->create_user(['phone1' => '+24740123']);
        $spaced = $this->getDataGenerator()->create_user(['phone1' => '0100 123 4567']);

        $this->assertEquals($short->id, helper::get_user_by_phone('+24740123')->id);
        $this->assertEquals($spaced->id, helper::get_user_by_phone('+201001234567')->id);
    }
}
