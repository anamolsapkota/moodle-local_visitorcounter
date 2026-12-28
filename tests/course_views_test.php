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
        $courses = $views->get_courses();
        $this->assertEquals([$science->id, $maths->id], array_keys($courses));
        $this->assertEquals([3, 2], [$courses[$science->id]->views, $courses[$science->id]->people]);
        $this->assertEquals([1, 1], [$courses[$maths->id]->views, $courses[$maths->id]->people]);
        $this->assertCount(1, $views->get_courses(1));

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
}
