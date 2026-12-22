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

namespace profilefield_phone\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;

/**
 * Tests for the privacy provider.
 *
 * @package    profilefield_phone
 * @covers     \profilefield_phone\privacy\provider
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends provider_testcase {
    /**
     * Component name.
     * @var string
     */
    private const COMPONENT = 'profilefield_phone';

    /**
     * Id of the phone field.
     * @var int
     */
    private int $phonefield;

    /**
     * Id of a field of another type, which must not be touched.
     * @var int
     */
    private int $textfield;

    /**
     * Create the fields.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->phonefield = $this->add_field('phone', 'tstphone');
        $this->textfield = $this->add_field('text', 'tsttext');
    }

    /**
     * Create a profile field.
     *
     * @param  string $datatype
     * @param  string $shortname
     * @return int
     */
    private function add_field(string $datatype, string $shortname): int {
        return (int)$this->getDataGenerator()->create_custom_profile_field([
            'datatype' => $datatype,
            'shortname' => $shortname,
            'name' => $datatype === 'phone' ? 'Test field' : 'Other field',
            'description' => 'This is a test.',
        ])->id;
    }

    /**
     * Create a user with data in both fields.
     *
     * @return \stdClass
     */
    private function create_user(): \stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        foreach ([$this->phonefield => '(EG)-20-1001234567', $this->textfield => 'other'] as $fieldid => $data) {
            $DB->insert_record('user_info_data', [
                'userid' => $user->id,
                'fieldid' => $fieldid,
                'data' => $data,
                'dataformat' => 0,
            ]);
        }

        return $user;
    }

    /**
     * Assert the data of a user which are left.
     *
     * @param int  $userid
     * @param bool $phone  if the phone should still be there.
     */
    private function assert_data_left(int $userid, bool $phone): void {
        global $DB;
        $this->assertSame($phone, $DB->record_exists('user_info_data', ['userid' => $userid, 'fieldid' => $this->phonefield]));
        $this->assertTrue($DB->record_exists('user_info_data', ['userid' => $userid, 'fieldid' => $this->textfield]));
    }

    /**
     * The context of the user is found only if there are phone data.
     */
    public function test_get_contexts_for_userid(): void {
        $user = $this->create_user();
        $other = $this->getDataGenerator()->create_user();

        $contextlist = provider::get_contexts_for_userid($user->id);
        $this->assertCount(1, $contextlist);
        $this->assertEquals(\context_user::instance($user->id)->id, $contextlist->get_contextids()[0]);
        $this->assertCount(0, provider::get_contexts_for_userid($other->id));
    }

    /**
     * The data are exported.
     */
    public function test_export_user_data(): void {
        $user = $this->create_user();
        $context = \context_user::instance($user->id);
        $writer = writer::with_context($context);
        $this->assertFalse($writer->has_any_data());

        $this->export_context_data_for_user($user->id, $context, self::COMPONENT);

        $data = $writer->get_data([get_string('pluginname', self::COMPONENT), 'Test field']);
        $this->assertSame('Test field', $data->name);
        $this->assertSame('This is a test.', $data->description);
        $this->assertSame('(EG)-20-1001234567', $data->data);
    }

    /**
     * Delete by context.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        $user = $this->create_user();
        $other = $this->create_user();

        provider::delete_data_for_all_users_in_context(\context_system::instance());
        $this->assert_data_left($user->id, true);

        provider::delete_data_for_all_users_in_context(\context_user::instance($user->id));
        $this->assert_data_left($user->id, false);
        $this->assert_data_left($other->id, true);
    }

    /**
     * Delete the data of one user.
     */
    public function test_delete_data_for_user(): void {
        $user = $this->create_user();
        $other = $this->create_user();
        $context = \context_user::instance($user->id);

        provider::delete_data_for_user(new approved_contextlist($user, self::COMPONENT, [$context->id]));

        $this->assert_data_left($user->id, false);
        $this->assert_data_left($other->id, true);
    }

    /**
     * Only the user of a user context is listed.
     */
    public function test_get_users_in_context(): void {
        $user = $this->create_user();

        $userlist = new userlist(\context_user::instance($user->id), self::COMPONENT);
        provider::get_users_in_context($userlist);
        $this->assertEquals([$user->id], $userlist->get_userids());

        $userlist = new userlist(\context_system::instance(), self::COMPONENT);
        provider::get_users_in_context($userlist);
        $this->assertCount(0, $userlist);
    }

    /**
     * Delete the approved users.
     */
    public function test_delete_data_for_users(): void {
        $user = $this->create_user();
        $other = $this->create_user();

        $system = new approved_userlist(\context_system::instance(), self::COMPONENT, [$user->id]);
        provider::delete_data_for_users($system);
        $this->assert_data_left($user->id, true);

        $approved = new approved_userlist(\context_user::instance($user->id), self::COMPONENT, [$user->id]);
        provider::delete_data_for_users($approved);
        $this->assert_data_left($user->id, false);
        $this->assert_data_left($other->id, true);
    }
}
