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
 * A way to split people or courses into groups: cohorts, profile fields or course categories.
 *
 * @package    local_visitorcounter
 * @copyright  2026 Anamol Sapkota
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grouping {
    /** @var string[] Standard profile fields that can be used. */
    private const FIELDS = ['institution', 'department', 'city', 'country'];

    /** @var string[] Types of custom profile field that can be used. */
    private const FIELDTYPES = ['menu', 'checkbox', 'text'];

    /** @var string Key used in the settings and in the address of the report. */
    public string $key;

    /** @var \stdClass|null The custom profile field, if this is one. */
    private ?\stdClass $field;

    /**
     * Constructor.
     *
     * @param string $key
     * @param \stdClass|null $field custom profile field
     */
    private function __construct(string $key, ?\stdClass $field = null) {
        $this->key = $key;
        $this->field = $field;
    }

    /**
     * Every grouping this site could use, for the settings page. Permissions are not checked.
     *
     * @return string[] names by key
     */
    public static function get_options(): array {
        $options = ['cohort' => get_string('cohort', 'cohort'), 'category' => get_string('coursecategory')];
        foreach (self::FIELDS as $field) {
            $options["field_$field"] = \core_user\fields::get_display_name($field);
        }
        foreach (self::get_custom_fields() as $key => $field) {
            $options[$key] = format_string($field->name, true, ['context' => \context_system::instance(), 'escape' => false]);
        }
        return $options;
    }

    /**
     * The groupings that are turned on and that the current user may see.
     *
     * @return string[] names by key
     */
    public static function get_available(): array {
        $enabled = explode(',', (string) get_config('local_visitorcounter', 'groupings'));
        return array_filter(
            array_intersect_key(self::get_options(), array_flip($enabled)),
            fn($key) => self::can_view($key),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Get a grouping, or null if it is not turned on or the current user may not see it.
     *
     * @param string $key
     * @return self|null
     */
    public static function get(string $key): ?self {
        if (!array_key_exists($key, self::get_available())) {
            return null;
        }
        return new self($key, self::get_custom_fields()[$key] ?? null);
    }

    /**
     * Custom profile fields that can be used.
     *
     * @return \stdClass[] by key
     */
    private static function get_custom_fields(): array {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');

        $fields = [];
        foreach (profile_get_custom_fields() as $field) {
            if (in_array($field->datatype, self::FIELDTYPES)) {
                $fields["profile_{$field->shortname}"] = $field;
            }
        }
        return $fields;
    }

    /**
     * Whether the current user may see everyone's value for a grouping.
     *
     * @param string $key
     * @return bool
     */
    private static function can_view(string $key): bool {
        global $CFG;

        $context = \context_system::instance();
        if ($key === 'category') {
            return true;
        }
        if ($key === 'cohort') {
            return has_any_capability(['moodle/cohort:view', 'moodle/cohort:manage'], $context);
        }
        if (in_array($key, ['field_institution', 'field_department'])) {
            return has_capability('moodle/site:viewuseridentity', $context);
        }
        // A value that people type may be theirs alone, so a group could be one person.
        if ($key === 'field_city' && !has_capability('moodle/user:viewalldetails', $context)) {
            return false;
        }
        if (in_array($key, ['field_city', 'field_country'])) {
            return !in_array(substr($key, 6), explode(',', $CFG->hiddenuserfields ?? ''))
                || has_capability('moodle/user:viewhiddendetails', $context);
        }
        $field = self::get_custom_fields()[$key] ?? null;
        if ($field && $field->visible == PROFILE_VISIBLE_ALL && $field->datatype !== 'text') {
            return true;
        }
        return $field && has_capability('moodle/user:viewalldetails', $context);
    }

    /**
     * Whether the groups hold courses. If not, they hold people.
     *
     * @return bool
     */
    public function has_courses(): bool {
        return $this->key === 'category';
    }

    /**
     * SQL for the group or groups of each person with an active account. People without a group have an empty one.
     *
     * @return array SQL that selects userid, groupkey and label, and its parameters
     */
    public function get_members_sql(): array {
        global $CFG, $DB;

        $people = 'u.deleted = 0 AND u.suspended = 0 AND u.confirmed = 1 AND u.id <> :guestid';
        $params = ['guestid' => $CFG->siteguest];

        if ($this->key === 'cohort') {
            require_once($CFG->dirroot . '/cohort/lib.php');
            [$visible, $hidden] = $DB->get_in_or_equal(cohort_get_invisible_contexts(), SQL_PARAMS_NAMED, 'ctx', false, 0);
            return [
                "SELECT u.id AS userid, COALESCE(c.id, 0) AS groupkey, c.name AS label
                   FROM {user} u
              LEFT JOIN {cohort_members} cm ON cm.userid = u.id
              LEFT JOIN {cohort} c ON c.id = cm.cohortid
                  WHERE $people AND (c.id IS NULL OR c.contextid $visible)",
                $params + $hidden,
            ];
        }

        if ($this->field) {
            // People who have not saved their profile since the field was added have its default value.
            $value = 'COALESCE(d.data, :defaultdata)';
            if ($this->field->datatype === 'checkbox') {
                $value = "CASE WHEN " . $DB->sql_compare_text($value) . " = '1' THEN '1' ELSE '0' END";
            }
            $join = 'LEFT JOIN {user_info_data} d ON d.userid = u.id AND d.fieldid = :fieldid';
            $params += ['defaultdata' => (string) $this->field->defaultdata, 'fieldid' => $this->field->id];
        } else {
            $value = 'u.' . substr($this->key, 6);
            $join = '';
        }
        $text = $DB->sql_compare_text('p.value', 255);
        $groupkey = "LOWER(TRIM($text))";
        if ($DB->get_dbfamily() === 'mysql') {
            // Compare the exact characters. Otherwise MySQL treats some different words as equal, for example in Nepali.
            $groupkey = "CAST($groupkey AS BINARY)";
        }
        return [
            "SELECT p.userid, $groupkey AS groupkey, TRIM($text) AS label
               FROM (SELECT u.id AS userid, $value AS value FROM {user} u $join WHERE $people) p",
            $params,
        ];
    }

    /**
     * SQL condition that keeps only one group.
     *
     * @param string $groupkey
     * @param string $userid column that holds the user ID
     * @param string $courseid column that holds the course ID
     * @return array SQL and its parameters
     */
    public function get_filter_sql(string $groupkey, string $userid, string $courseid): array {
        if ($this->has_courses()) {
            return ["$courseid IN (SELECT id FROM {course} WHERE category = :groupkey)", ['groupkey' => $groupkey]];
        }
        [$sql, $params] = $this->get_members_sql();
        return ["$userid IN (SELECT m.userid FROM ($sql) m WHERE m.groupkey = :groupkey)", $params + ['groupkey' => $groupkey]];
    }

    /**
     * Names to show for groups, as plain text. Groups that the current user may not see are left out.
     *
     * @param string[] $labels stored values by group key
     * @return string[] names by group key
     */
    public function get_names(array $labels): array {
        if ($this->has_courses()) {
            $names = array_intersect_key(\core_course_category::make_categories_list(), $labels);
            return array_map(fn($name) => html_entity_decode($name, ENT_QUOTES, 'UTF-8'), $names);
        }
        $countries = $this->key === 'field_country' ? get_string_manager()->get_list_of_countries(true) : [];
        $names = [];
        foreach ($labels as $key => $label) {
            $label = (string) $label;
            if ($this->field && $this->field->datatype === 'checkbox') {
                $names[$key] = get_string($label ? 'yes' : 'no');
            } else if ($label === '') {
                $names[$key] = get_string('notset', 'local_visitorcounter');
            } else {
                $label = $countries[\core_text::strtoupper($label)] ?? $label;
                $names[$key] = format_string($label, true, ['context' => \context_system::instance(), 'escape' => false]);
            }
        }
        return $names;
    }
}
