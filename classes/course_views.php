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
     * Views, people and last view for each course, most viewed first.
     *
     * @param bool $includehidden whether to include hidden courses
     * @param int $limit maximum number of courses, 0 for all
     * @return \stdClass[] with courseid, fullname, views, people and lastview
     */
    public function get_courses(bool $includehidden, int $limit = 0): array {
        global $DB;

        // This reads the log directly. If it gets slow on a very large site, cache the result.
        $sql = "SELECT v.courseid, c.fullname, v.views, v.people, v.lastview
                  FROM (SELECT courseid, COUNT(id) AS views, COUNT(DISTINCT userid) AS people, MAX(timecreated) AS lastview
                          FROM {{$this->table}}
                         WHERE " . self::WHERE . " AND courseid <> :siteid
                      GROUP BY courseid) v
                  JOIN {course} c ON c.id = v.courseid" . ($includehidden ? '' : ' AND c.visible = 1') . "
              ORDER BY v.views DESC, v.courseid";
        return $DB->get_records_sql($sql, $this->params + ['siteid' => SITEID], 0, $limit);
    }

    /**
     * People who viewed one course, most recent first.
     *
     * @param int $courseid
     * @param int $offset
     * @param int $limit
     * @return \stdClass[] with id, name fields, views and lastview
     */
    public function get_people(int $courseid, int $offset, int $limit): array {
        global $DB;

        $names = \core_user\fields::for_name()->get_sql('u')->selects;
        $sql = "SELECT u.id, v.views, v.lastview $names
                  FROM (SELECT userid, COUNT(id) AS views, MAX(timecreated) AS lastview
                          FROM {{$this->table}}
                         WHERE " . self::WHERE . " AND courseid = :courseid
                      GROUP BY userid) v
                  JOIN {user} u ON u.id = v.userid
              ORDER BY v.lastview DESC, u.id";
        return $DB->get_records_sql($sql, $this->params + ['courseid' => $courseid], $offset, $limit);
    }

    /**
     * Number of people who viewed one course.
     *
     * @param int $courseid
     * @return int
     */
    public function count_people(int $courseid): int {
        global $DB;

        return $DB->count_records_sql(
            "SELECT COUNT(DISTINCT userid)
               FROM {{$this->table}}
              WHERE " . self::WHERE . " AND courseid = :courseid AND userid IN (SELECT id FROM {user})",
            $this->params + ['courseid' => $courseid]
        );
    }
}
