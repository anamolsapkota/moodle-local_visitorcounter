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
 * Reads course views from Moodle's own logs. Nothing is copied or stored.
 *
 * @package    local_visitorcounter
 * @copyright  2026 Anamol Sapkota
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_views {
    /** @var string Which log entries count as a course view. "Log in as" sessions are left out. */
    private const WHERE = 'eventname = :eventname AND timecreated >= :since AND realuserid IS NULL';

    /** @var string Name of the log table, without prefix. */
    private string $table;

    /** @var array Parameters for the WHERE clause. */
    private array $params;

    /** @var grouping|null Used to keep only one group. */
    private ?grouping $grouping = null;

    /** @var string Key of the group to keep. */
    private string $groupkey = '';

    /**
     * Constructor.
     *
     * @param string $table log table name
     * @param int $since timestamp of the start of the period
     */
    private function __construct(string $table, int $since) {
        $this->table = $table;
        $this->params = ['eventname' => '\\core\\event\\course_viewed', 'since' => $since];
    }

    /**
     * Get course views since a time, or null if no log store in this site's database is enabled.
     *
     * @param int $since timestamp
     * @return self|null
     */
    public static function since(int $since): ?self {
        $readers = get_log_manager()->get_readers('\\core\\log\\sql_internal_table_reader');
        return $readers ? new self(reset($readers)->get_internal_log_table_name(), $since) : null;
    }

    /**
     * Whether the current user may see who opened a course. The rules match those of the course log.
     *
     * @param \stdClass $course
     * @return bool
     */
    public static function can_view_people(\stdClass $course): bool {
        $context = \context_course::instance($course->id);
        return has_capability('report/log:view', $context)
            && can_access_course($course, null, '', true)
            && (groups_get_course_groupmode($course) != SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $context));
    }

    /**
     * Whether the current user may see who is enrolled in a course but has not opened it.
     *
     * @param \stdClass $course
     * @return bool
     */
    public static function can_view_not_opened(\stdClass $course): bool {
        return self::can_view_people($course)
            && has_capability('moodle/course:viewparticipants', \context_course::instance($course->id));
    }

    /**
     * Stop unless the current user may see the people of a course.
     *
     * @param \stdClass $course
     * @param bool $notopened whether to show the people who have not opened the course
     */
    public static function require_view_people(\stdClass $course, bool $notopened): void {
        $context = \context_course::instance($course->id);
        if (!self::can_view_people($course)) {
            throw new \required_capability_exception($context, 'report/log:view', 'nopermissions', '');
        }
        if ($notopened && !self::can_view_not_opened($course)) {
            throw new \required_capability_exception($context, 'moodle/course:viewparticipants', 'nopermissions', '');
        }
    }

    /**
     * Get the same course views, for one group only.
     *
     * @param grouping $grouping
     * @param string $groupkey
     * @return self
     */
    public function for_group(grouping $grouping, string $groupkey): self {
        $views = clone $this;
        $views->grouping = $grouping;
        $views->groupkey = $groupkey;
        return $views;
    }

    /**
     * SQL condition that keeps only the chosen group.
     *
     * @param string $userid column that holds the user ID
     * @param string $courseid column that holds the course ID
     * @return array SQL and its parameters
     */
    private function get_group_filter(string $userid, string $courseid): array {
        return $this->grouping ? $this->grouping->get_filter_sql($this->groupkey, $userid, $courseid) : ['1 = 1', []];
    }

    /**
     * Get records with totals, from the cache if possible. The query and its parameters are the cache key, so people
     * with different permissions never share a result.
     *
     * @param string $sql
     * @param array $params
     * @param int $limit
     * @return \stdClass[]
     */
    private function get_totals(string $sql, array $params, int $limit = 0): array {
        global $DB;

        $cache = \cache::make('local_visitorcounter', 'totals');
        $key = sha1(json_encode([$sql, $params, $limit]));
        $records = $cache->get($key);
        if ($records === false) {
            $records = $DB->get_records_sql($sql, $params, 0, $limit);
            $cache->set($key, $records);
        }
        return $records;
    }

    /**
     * Totals for each group, largest first.
     *
     * Groups of people have name, members, active, percent, views and lastview.
     * Groups of courses have name, courses, people, views and lastview.
     *
     * @param grouping $grouping
     * @param bool $includehidden whether to include hidden courses in groups of courses
     * @return \stdClass[] by group key
     */
    public function get_groups(grouping $grouping, bool $includehidden): array {
        $where = self::WHERE . ' AND courseid <> :siteid';
        $params = $this->params + ['siteid' => SITEID];
        if ($grouping->has_courses()) {
            $groups = $this->get_totals(
                "SELECT c.category AS groupkey, MIN(c.category) AS label, COUNT(DISTINCT v.courseid) AS courses,
                        COUNT(DISTINCT v.userid) AS people, COUNT(v.id) AS views, MAX(v.timecreated) AS lastview
                   FROM (SELECT id, courseid, userid, timecreated FROM {{$this->table}} WHERE $where) v
                   JOIN {course} c ON c.id = v.courseid" . ($includehidden ? '' : ' AND c.visible = 1') . "
               GROUP BY c.category
               ORDER BY views DESC, c.category",
                $params
            );
        } else {
            [$members, $memberparams] = $grouping->get_members_sql();
            $groups = $this->get_totals(
                "SELECT m.groupkey, MIN(m.label) AS label, COUNT(m.userid) AS members, COUNT(v.userid) AS active,
                        COALESCE(SUM(v.views), 0) AS views, MAX(v.lastview) AS lastview
                   FROM ($members) m
              LEFT JOIN (SELECT userid, COUNT(id) AS views, MAX(timecreated) AS lastview
                           FROM {{$this->table}}
                          WHERE $where
                       GROUP BY userid) v ON v.userid = m.userid
               GROUP BY m.groupkey
               ORDER BY members DESC, m.groupkey",
                $params + $memberparams
            );
        }

        $names = $grouping->get_names(array_map(fn($group) => $group->label, $groups));
        $groups = array_intersect_key($groups, $names);
        foreach ($groups as $key => $group) {
            $group->name = $names[$key];
            if (!$grouping->has_courses()) {
                // Rounded down, so that 100% always means everyone.
                $group->percent = intdiv($group->active * 100, $group->members);
            }
        }
        return $groups;
    }

    /**
     * Views, people and last view for each course, most viewed first.
     *
     * @param bool $includehidden whether to include hidden courses
     * @param int $limit maximum number of courses, 0 for all
     * @return \stdClass[] with courseid, fullname, views, people and lastview
     */
    public function get_courses(bool $includehidden, int $limit = 0): array {
        global $DB;

        [$filter, $params] = $this->get_group_filter('userid', 'courseid');
        $sql = "SELECT v.courseid, c.fullname, v.views, v.people, v.lastview
                  FROM (SELECT courseid, COUNT(id) AS views, COUNT(DISTINCT userid) AS people, MAX(timecreated) AS lastview
                          FROM {{$this->table}}
                         WHERE " . self::WHERE . " AND courseid <> :siteid AND $filter
                      GROUP BY courseid) v
                  JOIN {course} c ON c.id = v.courseid" . ($includehidden ? '' : ' AND c.visible = 1') . "
              ORDER BY v.views DESC, v.courseid";
        $rows = $this->get_totals($sql, $this->params + ['siteid' => SITEID] + $params, $limit);

        // The totals may be a few minutes old. Leave out courses that were deleted or hidden since then.
        $courses = $DB->get_records_list('course', 'id', array_keys($rows), '', 'id, visible');
        return array_filter(
            $rows,
            fn($row) => isset($courses[$row->courseid]) && ($includehidden || $courses[$row->courseid]->visible)
        );
    }

    /**
     * The columns to read for a list of people in a course: names, and the identity fields the current user may see.
     *
     * @param int $courseid
     * @return \core_user\fields
     */
    public static function get_user_fields(int $courseid): \core_user\fields {
        return \core_user\fields::for_identity(\context_course::instance($courseid), false)->with_name();
    }

    /**
     * People who viewed one course, most recent first.
     *
     * @param int $courseid
     * @param int $offset
     * @param int $limit maximum number of people, 0 for all
     * @return \stdClass[] with id, name and identity fields, views and lastview
     */
    public function get_people(int $courseid, int $offset = 0, int $limit = 0): array {
        global $DB;

        [$filter, $params] = $this->get_group_filter('userid', 'courseid');
        $fields = self::get_user_fields($courseid)->get_sql('u')->selects;
        $sql = "SELECT u.id, v.views, v.lastview $fields
                  FROM (SELECT userid, COUNT(id) AS views, MAX(timecreated) AS lastview
                          FROM {{$this->table}}
                         WHERE " . self::WHERE . " AND courseid = :courseid AND $filter
                      GROUP BY userid) v
                  JOIN {user} u ON u.id = v.userid
              ORDER BY v.lastview DESC, u.id";
        return $DB->get_records_sql($sql, $this->params + ['courseid' => $courseid] + $params, $offset, $limit);
    }

    /**
     * Number of people who viewed one course.
     *
     * @param int $courseid
     * @return int
     */
    public function count_people(int $courseid): int {
        global $DB;

        [$filter, $params] = $this->get_group_filter('userid', 'courseid');
        return $DB->count_records_sql(
            "SELECT COUNT(DISTINCT userid)
               FROM {{$this->table}}
              WHERE " . self::WHERE . " AND courseid = :courseid AND $filter AND userid IN (SELECT id FROM {user})",
            $this->params + ['courseid' => $courseid] + $params
        );
    }

    /**
     * SQL for people with an active enrolment in a course who did not open it.
     *
     * @param int $courseid
     * @return array SQL that starts at FROM, and its parameters
     */
    private function get_not_opened_sql(int $courseid): array {
        [$enrolled, $enrolledparams] = get_enrolled_sql(\context_course::instance($courseid), '', 0, true);
        [$filter, $params] = $this->get_group_filter('u.id', ':filtercourseid');
        if ($this->grouping && $this->grouping->has_courses()) {
            $params['filtercourseid'] = $courseid;
        }
        return [
            "FROM {user} u
             JOIN ($enrolled) e ON e.id = u.id
            WHERE $filter
                  AND u.suspended = 0
                  AND NOT EXISTS (SELECT 1
                                    FROM {{$this->table}} l
                                   WHERE " . self::WHERE . " AND l.courseid = :courseid AND l.userid = u.id)",
            $enrolledparams + $params + $this->params + ['courseid' => $courseid],
        ];
    }

    /**
     * People with an active enrolment in a course who did not open it, by name.
     *
     * @param int $courseid
     * @param int $offset
     * @param int $limit maximum number of people, 0 for all
     * @return \stdClass[] with id, name and identity fields
     */
    public function get_not_opened(int $courseid, int $offset = 0, int $limit = 0): array {
        global $DB;

        [$sql, $params] = $this->get_not_opened_sql($courseid);
        $fields = self::get_user_fields($courseid)->get_sql('u')->selects;
        return $DB->get_records_sql("SELECT u.id $fields $sql ORDER BY u.lastname, u.firstname, u.id", $params, $offset, $limit);
    }

    /**
     * Number of people with an active enrolment in a course who did not open it.
     *
     * @param int $courseid
     * @return int
     */
    public function count_not_opened(int $courseid): int {
        global $DB;

        [$sql, $params] = $this->get_not_opened_sql($courseid);
        return $DB->count_records_sql("SELECT COUNT(u.id) $sql", $params);
    }
}
