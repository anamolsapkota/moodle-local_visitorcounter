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

/**
 * Visitor analytics: visits per day, and course views from Moodle's logs.
 *
 * @package    local_visitorcounter
 * @copyright  2026 Anamol Sapkota
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_visitorcounter\counter;
use local_visitorcounter\course_views;

$periods = [7, 30, 90, 365];
$topcourses = 25;
$perpage = 50;

$days = optional_param('days', 30, PARAM_INT);
$days = in_array($days, $periods) ? $days : 30;
$courseid = optional_param('courseid', 0, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
$download = optional_param('download', false, PARAM_BOOL);

$params = ['days' => $days] + ($courseid ? ['courseid' => $courseid] : []);
$url = new moodle_url('/local/visitorcounter/report.php', $params);
admin_externalpage_setup('local_visitorcounter_report', '', null, $url, ['pagelayout' => 'report']);

$courseviews = course_views::since(counter::midnight($days - 1)->getTimestamp());
$dateformat = get_string('strftimedatetimeshort', 'langconfig');

$data = [
    'periods' => array_map(fn($period) => [
        'label' => get_string('lastdays', 'local_visitorcounter', $period),
        'url' => (new moodle_url($url, ['days' => $period]))->out(false),
        'active' => $period === $days,
    ], $periods),
    'haslogs' => (bool) $courseviews,
];

// Old log entries may have been deleted, so say when the course figures cannot cover the whole period.
$lifetime = (int) get_config('logstore_standard', 'loglifetime');
if ($courseviews && $lifetime && $lifetime < $days) {
    $data['lognote'] = get_string('loglifetimenote', 'local_visitorcounter', $lifetime);
}

if ($courseid) {
    $course = get_course($courseid);
    $context = context_course::instance($course->id);
    if (!course_views::can_view_people($course)) {
        throw new required_capability_exception($context, 'report/log:view', 'nopermissions', '');
    }

    $coursename = format_string($course->fullname, true, ['context' => $context]);
    $PAGE->navbar->add($coursename);
    $data['backurl'] = (new moodle_url('/local/visitorcounter/report.php', ['days' => $days]))->out(false);
    $data['logurl'] = (new moodle_url('/report/log/index.php', ['id' => $course->id]))->out(false);
    $data['people'] = [];
    $total = 0;
    if ($courseviews) {
        $total = $courseviews->count_people($course->id);
        foreach ($courseviews->get_people($course->id, $page * $perpage, $perpage) as $person) {
            $data['people'][] = [
                'name' => fullname($person),
                'url' => (new moodle_url('/user/view.php', ['id' => $person->id, 'course' => $course->id]))->out(false),
                'views' => counter::format_number($person->views),
                'lastview' => userdate($person->lastview, $dateformat),
            ];
        }
    }
    $data['haspeople'] = (bool) $data['people'];

    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('peoplewhoopened', 'local_visitorcounter', $coursename));
    echo $OUTPUT->render_from_template('local_visitorcounter/report_course', $data);
    echo $OUTPUT->paging_bar($total, $page, $perpage, $url);
    echo $OUTPUT->footer();
    die();
}

$includehidden = has_capability('moodle/course:viewhiddencourses', context_system::instance());
$courses = $courseviews ? $courseviews->get_courses($includehidden, $download ? 0 : $topcourses) : [];

if ($download) {
    $columns = [
        get_string('course'),
        get_string('views', 'local_visitorcounter'),
        get_string('people', 'local_visitorcounter'),
        get_string('lastview', 'local_visitorcounter'),
    ];
    \core\dataformat::download_data("course_views_{$days}_days", 'csv', $columns, $courses, fn($course) => [
        format_string($course->fullname, true, ['context' => context_course::instance($course->courseid), 'escape' => false]),
        $course->views,
        $course->people,
        userdate($course->lastview, '%Y-%m-%d %H:%M'),
    ]);
    die();
}

// Load the previous period as well, for the comparison.
$daily = counter::get_daily($days * 2);
$previous = array_slice($daily, 0, $days, true);
$current = array_slice($daily, $days, null, true);
$visits = array_sum($current);

// Compare only if counting had started by the beginning of the previous period.
$firstday = (int) $DB->get_field_sql('SELECT MIN(day) FROM {local_visitorcounter}');
$trend = null;
if ($firstday && $firstday <= array_key_first($previous) && array_sum($previous)) {
    $change = (int) round(($visits / array_sum($previous) - 1) * 100);
    $trend = get_string('trend', 'local_visitorcounter', ($change > 0 ? '+' : '') . $change);
}

$formatday = fn(int $day, string $format) => userdate(
    DateTimeImmutable::createFromFormat('!Ymd', (string) $day, core_date::get_server_timezone_object())->getTimestamp(),
    get_string($format, 'langconfig'),
    core_date::get_server_timezone()
);
$counts = counter::get_counts();
$best = max($current);

$data['cards'] = [
    ['label' => get_string('today', 'local_visitorcounter'), 'value' => counter::format_number($counts['today'])],
    [
        'label' => get_string('lastdays', 'local_visitorcounter', $days),
        'value' => counter::format_number($visits),
        'note' => $trend,
    ],
    [
        'label' => get_string('busiestday', 'local_visitorcounter'),
        'value' => counter::format_number($best),
        'note' => $best ? $formatday(array_search($best, $current), 'strftimedateshort') : null,
    ],
    ['label' => get_string('alltime', 'local_visitorcounter'), 'value' => counter::format_number($counts['total'])],
];

// Bars always start at zero. Moodle ignores the minimum set for a line chart.
$chart = new \core\chart_bar();
$chart->add_series(new \core\chart_series(get_string('visits', 'local_visitorcounter'), array_values($current)));
$chart->set_labels(array_map(fn($day) => $formatday($day, 'strftimedateshort'), array_keys($current)));
$chart->set_legend_options(['display' => false]);
$chart->get_yaxis(0, true)->set_stepsize(max(1, (int) ceil($best / 5)));
$data['chart'] = $OUTPUT->render($chart);

$mostviews = $courses ? max(1, reset($courses)->views) : 1;
$data['courses'] = array_values(array_map(fn($course) => [
    'name' => format_string($course->fullname, true, ['context' => context_course::instance($course->courseid)]),
    'url' => course_views::can_view_people(get_course($course->courseid))
        ? (new moodle_url($url, ['courseid' => $course->courseid]))->out(false) : null,
    'views' => counter::format_number($course->views),
    'share' => round($course->views / $mostviews * 100),
    'people' => counter::format_number($course->people),
    'lastview' => userdate($course->lastview, $dateformat),
], $courses));
$data['hascourses'] = (bool) $courses;
$data['downloadurl'] = (new moodle_url($url, ['download' => 1]))->out(false);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('analytics', 'local_visitorcounter'));
echo $OUTPUT->render_from_template('local_visitorcounter/report', $data);
echo $OUTPUT->footer();
