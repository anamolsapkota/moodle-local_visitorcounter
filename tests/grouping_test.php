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

namespace local_visitorcounter;

/**
 * Tests for the groups in the report.
 *
 * @package    local_visitorcounter
 * @copyright  2026 Anamol Sapkota
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_visitorcounter\grouping
 * @covers     \local_visitorcounter\course_views
 */
final class grouping_test extends \advanced_testcase {
    /**
     * Read the log straight away.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->preventResetByRollback();
        $this->resetAfterTest();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);
        $this->setAdminUser();
    }

    /**
     * Create a custom profile field and turn on every grouping.
     *
     * @param string $datatype
     * @param array $settings
     */
    private function create_field(string $datatype, array $settings = []): void {
        $this->getDataGenerator()->create_custom_profile_field(
            $settings + ['datatype' => $datatype, 'shortname' => $datatype, 'name' => ucfirst($datatype), 'visible' => 2]
        );
        $this->enable_all();
    }

    /**
     * Turn on every grouping.
     */
    private function enable_all(): void {
        set_config('groupings', implode(',', array_keys(grouping::get_options())), 'local_visitorcounter');
    }

    /**
     * View a course as someone, then go back to the administrator.
     *
     * @param \stdClass $user
     * @param \stdClass $course
     */
    private function view(\stdClass $user, \stdClass $course): void {
        $this->setUser($user);
        \core\event\course_viewed::create(['context' => \context_course::instance($course->id)])->trigger();
        $this->setAdminUser();
    }

    /**
     * Get the groups as an array of name => values.
     *
     * @param string $key
     * @param string[] $values
     * @return array[]
     */
    private function get_groups(string $key, array $values = ['members', 'active', 'views']): array {
        \cache::make('local_visitorcounter', 'totals')->purge();
        $groups = [];
        foreach (course_views::since(time() - DAYSECS)->get_groups(grouping::get($key), true) as $group) {
            $groups[$group->name] = array_map(fn($value) => (int) $group->$value, $values);
        }
        return $groups;
    }

    /**
     * Cohorts: a person can be in several, accounts that cannot log in are not members, and a group filters everything.
     */
    public function test_cohorts(): void {
        global $DB;
        $this->enable_all();
        $generator = $this->getDataGenerator();
        [$grade8, $grade9] = [$generator->create_cohort(['name' => 'Grade 8 & 9']), $generator->create_cohort(['name' => 'Staff'])];
        [$science, $maths] = [$generator->create_course(), $generator->create_course()];
        [$sam, $alex, $kim] = [$generator->create_user(), $generator->create_user(), $generator->create_user()];
        $suspended = $generator->create_user(['suspended' => 1]);
        $unconfirmed = $generator->create_user(['confirmed' => 0]);
        foreach ([$sam, $alex, $suspended, $unconfirmed] as $user) {
            cohort_add_member($grade8->id, $user->id);
        }
        cohort_add_member($grade9->id, $sam->id);
        $this->view($sam, $science);
        $this->view($sam, $science);
        $this->view($kim, $science);
        $this->view($kim, $maths);

        // The administrator and Kim are in no cohort.
        $this->assertEquals([
            'Grade 8 & 9' => [2, 1, 2, 50],
            'Not set' => [2, 1, 2, 50],
            'Staff' => [1, 1, 2, 100],
        ], $this->get_groups('cohort', ['members', 'active', 'views', 'percent']));

        $views = course_views::since(time() - DAYSECS);
        $staff = $views->for_group(grouping::get('cohort'), (string) $grade9->id);
        $this->assertEquals([$science->id], array_keys($staff->get_courses(true)));
        $this->assertEquals([$sam->id], array_keys($staff->get_people($science->id)));
        $this->assertSame(1, $staff->count_people($science->id));
        $none = $views->for_group(grouping::get('cohort'), '0');
        $this->assertCount(2, $none->get_courses(true));
        $this->assertEquals([$kim->id], array_keys($none->get_people($science->id)));

        // Deleted accounts leave the group.
        delete_user($DB->get_record('user', ['id' => $alex->id]));
        $this->assertEquals([1, 1, 2], $this->get_groups('cohort')['Grade 8 & 9']);
    }

    /**
     * Text values that differ only in capitals or in spaces around them are one group.
     */
    public function test_text(): void {
        $this->create_field('text');
        $generator = $this->getDataGenerator();
        foreach (['Kathmandu', 'kathmandu ', 'KTM', ''] as $value) {
            $users[] = $generator->create_user(['profile_field_text' => $value]);
        }
        $course = $generator->create_course();
        $this->view($users[1], $course);

        // Which spelling is shown depends on the database. The administrator has no value either.
        $groups = array_change_key_case($this->get_groups('profile_text'));
        $this->assertEqualsCanonicalizing(['kathmandu', 'ktm', 'not set'], array_keys($groups));
        $this->assertEquals([2, 1, 1], $groups['kathmandu']);
        $this->assertEquals([2, 0, 0], $groups['not set']);
        $views = course_views::since(time() - DAYSECS)->for_group(grouping::get('profile_text'), 'kathmandu');
        $this->assertSame(1, $views->count_people($course->id));
    }

    /**
     * Different words stay apart, even if the database would call them equal.
     */
    public function test_text_keeps_different_words_apart(): void {
        $this->create_field('text');
        $course = $this->getDataGenerator()->create_course();
        $words = ["\u{0915}\u{0915}", "\u{0915}\u{0902}\u{0915}", "\u{0915}\u{0901}\u{0915}", 'Jose', "Jos\u{00E9}"];
        foreach ($words as $word) {
            $this->view($this->getDataGenerator()->create_user(['profile_field_text' => $word]), $course);
        }

        $groups = $this->get_groups('profile_text');
        foreach ($words as $word) {
            $this->assertEquals([1, 1, 1], $groups[$word]);
            $group = course_views::since(time() - DAYSECS)
                ->for_group(grouping::get('profile_text'), \core_text::strtolower($word));
            $this->assertSame(1, $group->count_people($course->id));
        }
    }

    /**
     * Someone who may not see a hidden cohort does not get it from the totals kept for someone who may.
     */
    public function test_hidden_cohort(): void {
        $this->enable_all();
        $generator = $this->getDataGenerator();
        $category = $generator->create_category();
        $context = \context_coursecat::instance($category->id);
        $cohort = $generator->create_cohort(['name' => 'Secret', 'contextid' => $context->id, 'visible' => 0]);
        cohort_add_member($cohort->id, $generator->create_user()->id);
        $viewer = $generator->create_user();
        $roleid = $generator->create_role();
        role_assign($roleid, $viewer->id, \context_system::instance());
        assign_capability('moodle/cohort:view', CAP_ALLOW, $roleid, \context_system::instance());
        assign_capability('moodle/cohort:view', CAP_PROHIBIT, $roleid, $context);

        $views = course_views::since(time() - DAYSECS);
        $names = fn() => array_column($views->get_groups(grouping::get('cohort'), true), 'name');
        $this->assertContains('Secret', $names());
        $this->setUser($viewer);
        $this->assertNotContains('Secret', $names());
    }

    /**
     * The active share is exact, and rounded down.
     */
    public function test_percent(): void {
        global $DB;
        $this->enable_all();
        $DB->set_field('user', 'country', 'IN', []);
        $course = $this->getDataGenerator()->create_course();
        for ($i = 0; $i < 100; $i++) {
            $user = $this->getDataGenerator()->create_user(['country' => 'NP']);
            if ($i < 29) {
                $this->view($user, $course);
            }
        }
        $this->assertEquals([29], $this->get_groups('field_country', ['percent'])['Nepal']);
        delete_user($user);
        $this->assertEquals([29], $this->get_groups('field_country', ['percent'])['Nepal']);
    }

    /**
     * People who never saved the field have its default value.
     */
    public function test_menu_and_checkbox(): void {
        $this->create_field('menu', ['param1' => "Day\nBoarding", 'defaultdata' => 'Day']);
        $this->create_field('checkbox', ['defaultdata' => '']);
        $this->getDataGenerator()->create_user(['profile_field_menu' => 'Boarding', 'profile_field_checkbox' => 1]);
        $this->getDataGenerator()->create_user();

        $this->assertEquals(['Day' => [2, 0, 0], 'Boarding' => [1, 0, 0]], $this->get_groups('profile_menu'));
        $this->assertEquals(['No' => [2, 0, 0], 'Yes' => [1, 0, 0]], $this->get_groups('profile_checkbox'));
    }

    /**
     * Countries are shown by name.
     */
    public function test_country(): void {
        $this->enable_all();
        $this->getDataGenerator()->create_user(['country' => 'NP']);
        $this->assertEquals([1, 0, 0], $this->get_groups('field_country')['Nepal']);
    }

    /**
     * Categories hold courses. Hidden courses and hidden categories are left out for people who may not see them.
     */
    public function test_categories(): void {
        $this->enable_all();
        $generator = $this->getDataGenerator();
        $category = $generator->create_category(['name' => 'Languages & arts']);
        $hidden = $generator->create_category(['name' => 'Drafts', 'visible' => 0]);
        $english = $generator->create_course(['category' => $category->id]);
        $nepali = $generator->create_course(['category' => $category->id, 'visible' => 0]);
        $draft = $generator->create_course(['category' => $hidden->id]);
        $sam = $generator->create_user();
        foreach ([$english, $english, $nepali, $draft] as $course) {
            $this->view($sam, $course);
        }

        $this->assertEquals(
            ['Languages & arts' => [2, 3, 1], 'Drafts' => [1, 1, 1]],
            $this->get_groups('category', ['courses', 'views', 'people'])
        );
        $views = course_views::since(time() - DAYSECS);
        $group = $views->for_group(grouping::get('category'), (string) $category->id);
        $this->assertEquals([$english->id, $nepali->id], array_keys($group->get_courses(true)));
        $this->assertSame(1, $group->count_people($english->id));
        $this->assertSame(0, $group->count_people($draft->id));

        $this->setUser($sam);
        $this->assertArrayNotHasKey($hidden->id, $views->get_groups(grouping::get('category'), true));
        $groups = $views->get_groups(grouping::get('category'), false);
        $this->assertEquals([$category->id], array_keys($groups));
        $this->assertEquals(2, reset($groups)->views);
    }

    /**
     * People who have not opened a course are those with an active enrolment and no view, in the chosen group.
     */
    public function test_not_opened(): void {
        $this->enable_all();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $cohort = $generator->create_cohort();
        [$sam, $alex, $kim] = [
            $generator->create_and_enrol($course, 'student'),
            $generator->create_and_enrol($course, 'student'),
            $generator->create_and_enrol($course, 'student'),
        ];
        $suspended = $generator->create_and_enrol($course, 'student', null, 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $locked = $generator->create_user(['suspended' => 1]);
        $generator->enrol_user($locked->id, $course->id, 'student');
        foreach ([$sam, $alex, $suspended, $locked, $generator->create_user()] as $user) {
            cohort_add_member($cohort->id, $user->id);
        }
        $this->view($sam, $course);

        $views = course_views::since(time() - DAYSECS);
        $this->assertEqualsCanonicalizing([$alex->id, $kim->id], array_keys($views->get_not_opened($course->id)));
        $this->assertSame(2, $views->count_not_opened($course->id));
        $this->assertCount(1, $views->get_not_opened($course->id, 1, 1));
        $group = $views->for_group(grouping::get('cohort'), (string) $cohort->id);
        $this->assertEquals([$alex->id], array_keys($group->get_not_opened($course->id)));
        $category = $views->for_group(grouping::get('category'), (string) $course->category);
        $this->assertSame(2, $category->count_not_opened($course->id));
        $this->assertSame(0, $views->for_group(grouping::get('category'), '0')->count_not_opened($course->id));
    }

    /**
     * Groupings are offered only when they are turned on.
     */
    public function test_only_enabled_groupings(): void {
        set_config('groupings', 'category,field_nothing', 'local_visitorcounter');
        $this->assertEquals(['category'], array_keys(grouping::get_available()));
        $this->assertNull(grouping::get('cohort'));
        $this->assertNull(grouping::get('field_nothing'));
        set_config('groupings', '', 'local_visitorcounter');
        $this->assertSame([], grouping::get_available());
    }

    /**
     * Each grouping needs the permission that shows the same value elsewhere in Moodle.
     *
     * @dataProvider permission_provider
     * @param string $key
     * @param string|null $capability the one needed, null if none is
     */
    public function test_permissions(string $key, ?string $capability): void {
        global $CFG;
        $CFG->hiddenuserfields = 'country';
        $this->create_field('text');
        $this->create_field('menu', ['param1' => 'A']);
        $this->create_field('checkbox', ['visible' => 0]);
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        role_assign($roleid, $user->id, \context_system::instance());
        $this->setUser($user);

        $this->assertSame($capability === null, grouping::get($key) !== null);
        if ($capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, \context_system::instance());
            $this->assertNotNull(grouping::get($key));
        }
    }

    /**
     * Data for test_permissions.
     *
     * @return array[]
     */
    public static function permission_provider(): array {
        return [
            'cohort' => ['cohort', 'moodle/cohort:view'],
            'cohort manager' => ['cohort', 'moodle/cohort:manage'],
            'category' => ['category', null],
            'institution' => ['field_institution', 'moodle/site:viewuseridentity'],
            'department' => ['field_department', 'moodle/site:viewuseridentity'],
            'city' => ['field_city', 'moodle/user:viewalldetails'],
            'hidden country' => ['field_country', 'moodle/user:viewhiddendetails'],
            'typed field' => ['profile_text', 'moodle/user:viewalldetails'],
            'menu field' => ['profile_menu', null],
            'hidden field' => ['profile_checkbox', 'moodle/user:viewalldetails'],
        ];
    }

    /**
     * Opening the people of a course directly is refused without permission.
     */
    public function test_require_view_people(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $roleid = $generator->create_role();
        $context = \context_system::instance();
        role_assign($roleid, $user->id, $context);
        $this->setUser($user);

        $refused = function (bool $notopened) use ($course): bool {
            try {
                course_views::require_view_people($course, $notopened);
                return false;
            } catch (\required_capability_exception $e) {
                return true;
            }
        };
        assign_capability('local/visitorcounter:viewreport', CAP_ALLOW, $roleid, $context);
        $this->assertTrue($refused(false));
        assign_capability('report/log:view', CAP_ALLOW, $roleid, $context);
        assign_capability('moodle/course:view', CAP_ALLOW, $roleid, $context);
        $this->assertFalse($refused(false));
        $this->assertTrue($refused(true));
        assign_capability('moodle/course:viewparticipants', CAP_ALLOW, $roleid, $context);
        $this->assertFalse($refused(true));
    }
}
