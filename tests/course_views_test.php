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
 * Tests for reading course views from the log.
 *
 * @package    local_visitorcounter
 * @copyright  2026 Anamol Sapkota
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_visitorcounter\course_views
 */
final class course_views_test extends \advanced_testcase {
    /**
     * Views are totalled per course and per person. The site home and "log in as" sessions are left out.
     */
    public function test_course_views(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->resetAfterTest();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);

        $generator = $this->getDataGenerator();
        [$science, $maths] = [$generator->create_course(), $generator->create_course()];
        [$sam, $alex] = [$generator->create_user(), $generator->create_user()];

        $view = function (\stdClass $user, int $courseid): void {
            $this->setUser($user);
            \core\event\course_viewed::create(['context' => \context_course::instance($courseid)])->trigger();
        };
        $view($sam, $science->id);
        $view($sam, $science->id);
        $view($alex, $science->id);
        $view($alex, $maths->id);
        $view($alex, SITEID);

        // An administrator logged in as Alex, and a view from before the period.
        $row = $DB->get_record('logstore_standard_log', ['courseid' => $maths->id, 'eventname' => '\core\event\course_viewed']);
        unset($row->id);
        $DB->insert_record('logstore_standard_log', ['realuserid' => 2] + (array) $row);
        $DB->insert_record('logstore_standard_log', ['timecreated' => time() - WEEKSECS] + (array) $row);

        $views = course_views::since(time() - DAYSECS);
        $courses = $views->get_courses(true);
        $this->assertEquals([$science->id, $maths->id], array_keys($courses));
        $this->assertEquals([3, 2], [$courses[$science->id]->views, $courses[$science->id]->people]);
        $this->assertEquals([1, 1], [$courses[$maths->id]->views, $courses[$maths->id]->people]);
        $this->assertCount(1, $views->get_courses(true, 1));

        // Hidden courses are listed only when asked for.
        course_change_visibility($maths->id, false);
        $this->assertEquals([$science->id], array_keys($views->get_courses(false)));
        $this->assertCount(2, $views->get_courses(true));

        // Courses that were hidden or deleted while the totals are kept are left out straight away.
        course_change_visibility($maths->id, true);
        \cache::make('local_visitorcounter', 'totals')->purge();
        $this->assertCount(2, $views->get_courses(false));
        course_change_visibility($maths->id, false);
        $this->assertCount(1, $views->get_courses(false));
        $this->assertCount(2, $views->get_courses(true));
        delete_course($maths->id, false);
        $this->assertEquals([$science->id], array_keys($views->get_courses(true)));

        $people = $views->get_people($science->id, 0, 50);
        $this->assertEqualsCanonicalizing([$sam->id, $alex->id], array_keys($people));
        $this->assertEquals(2, $people[$sam->id]->views);
        $this->assertSame(2, $views->count_people($science->id));
    }

    /**
     * Without a log store there is nothing to read.
     */
    public function test_no_log_store(): void {
        $this->resetAfterTest();
        set_config('enabled_stores', '', 'tool_log');
        get_log_manager(true);

        $this->assertNull(course_views::since(0));
    }

    /**
     * Seeing who opened a course needs the log permission, access to the course and access to its groups.
     *
     * @dataProvider people_access_provider
     * @param array $course course settings
     * @param string[] $capabilities given to the user in the whole site
     * @param bool $allowed whether the user may see the people
     */
    public function test_can_view_people(array $course, array $capabilities, bool $allowed): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course($course);
        $user = $generator->create_user();
        $roleid = $generator->create_role();
        foreach ($capabilities as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, \context_system::instance());
        }
        role_assign($roleid, $user->id, \context_system::instance());
        $this->setUser($user);

        $this->assertSame($allowed, course_views::can_view_people($course));
    }

    /**
     * A suspended enrolment does not give access to the people.
     */
    public function test_can_view_people_needs_active_enrolment(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $active = $generator->create_and_enrol($course, 'editingteacher');
        $suspended = $generator->create_and_enrol($course, 'editingteacher', null, 'manual', 0, 0, ENROL_USER_SUSPENDED);

        $this->setUser($active);
        $this->assertTrue(course_views::can_view_people($course));
        $this->setUser($suspended);
        $this->assertFalse(course_views::can_view_people($course));
    }

    /**
     * Data for test_can_view_people.
     *
     * @return array[]
     */
    public static function people_access_provider(): array {
        $separate = ['groupmode' => SEPARATEGROUPS];
        return [
            'log and course access' => [[], ['report/log:view', 'moodle/course:view'], true],
            'no log permission' => [[], ['moodle/course:view'], false],
            'no course access' => [[], ['report/log:view'], false],
            'hidden course' => [['visible' => 0], ['report/log:view', 'moodle/course:view'], false],
            'separate groups' => [$separate, ['report/log:view', 'moodle/course:view'], false],
            'separate groups, all groups' => [
                $separate,
                ['report/log:view', 'moodle/course:view', 'moodle/site:accessallgroups'],
                true,
            ],
        ];
    }
}
