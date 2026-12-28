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
use local_visitorcounter\grouping;

$periods = [7, 30, 90, 365];
$toprows = 25;
$perpage = 50;

$days = optional_param('days', 30, PARAM_INT);
$days = in_array($days, $periods) ? $days : 30;
$groupby = optional_param('groupby', '', PARAM_ALPHANUMEXT);
$group = optional_param('group', null, PARAM_RAW);
$courseid = optional_param('courseid', 0, PARAM_INT);
$notopened = optional_param('notopened', false, PARAM_BOOL);
$search = trim(optional_param('search', '', PARAM_NOTAGS));
$page = optional_param('page', 0, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);

$params = ['days' => $days];
if ($groupby !== '') {
    $params['groupby'] = $groupby;
}
if ($group !== null) {
    $params['group'] = $group;
}
if ($courseid) {
    $params['courseid'] = $courseid;
}
if ($notopened) {
    $params['notopened'] = 1;
}
$baseurl = new moodle_url('/local/visitorcounter/report.php', ['days' => $days]);
$url = new moodle_url($baseurl, $params);
// Address of this page with some parameters changed, or removed if they are null.
$link = fn(array $changes) => (new moodle_url(
    '/local/visitorcounter/report.php',
    array_filter(array_merge($params, $changes), fn($value) => $value !== null)
))->out(false);
admin_externalpage_setup('local_visitorcounter_report', '', null, $url, ['pagelayout' => 'report']);

// Reading a large log can take a while, so do not make other pages of this person wait for it.
\core\session\manager::write_close();
core_php_time_limit::raise();

$from = counter::midnight($days - 1);
$courseviews = course_views::since($from->getTimestamp());
$includehidden = has_capability('moodle/course:viewhiddencourses', context_system::instance());
$dateformat = get_string('strftimedatetimeshort', 'langconfig');
$formatday = fn(int $day, string $format) => userdate(
    DateTimeImmutable::createFromFormat('!Ymd', (string) $day, core_date::get_server_timezone_object())->getTimestamp(),
    get_string($format, 'langconfig'),
    core_date::get_server_timezone()
);
$formatlastview = fn($time) => $time ? userdate($time, $dateformat) : get_string('never');

// Without a choice, use the default grouping, or else the first one that this person may see.
$groupings = grouping::get_available();
if ($groupby === '' && $groupings) {
    $default = (string) get_config('local_visitorcounter', 'defaultgrouping');
    $groupby = isset($groupings[$default]) ? $default : array_key_first($groupings);
}
$grouping = grouping::get($groupby);
$needgroups = $grouping && $courseviews && ($group !== null || !$courseid);
$groups = $needgroups ? $courseviews->get_groups($grouping, $includehidden) : [];

// The group comes from the address, so accept only one that this person can choose on the page.
$groupname = null;
if ($group !== null && $courseviews) {
    if (!isset($groups[$group])) {
        throw new moodle_exception('invalidgroup', 'local_visitorcounter', $baseurl);
    }
    $groupname = $groups[$group]->name;
    $courseviews = $courseviews->for_group($grouping, $group);
}

$logourl = $OUTPUT->get_compact_logo_url();
$data = [
    'periods' => array_map(fn($period) => [
        'label' => get_string('lastdays', 'local_visitorcounter', $period),
        'url' => $link(['days' => $period]),
        'active' => $period === $days,
    ], $periods),
    'dates' => $formatday((int) $from->format('Ymd'), 'strftimedate') . ' - '
        . $formatday((int) counter::midnight()->format('Ymd'), 'strftimedate'),
    'logourl' => $logourl ? $logourl->out(false) : null,
    'sitename' => format_string($SITE->fullname, true, ['context' => context_system::instance(), 'escape' => false]),
    'haslogs' => (bool) $courseviews,
    'groupname' => $groupname,
    'groupingname' => $groupings[$groupby] ?? null,
];

// Old log entries may have been deleted, so say when the course figures cannot cover the whole period.
$lifetime = (int) get_config('logstore_standard', 'loglifetime');
if ($courseviews && $lifetime && $lifetime < $days) {
    $data['lognote'] = get_string('loglifetimenote', 'local_visitorcounter', $lifetime);
}

if ($courseid) {
    $course = get_course($courseid);
    $context = context_course::instance($course->id);
    course_views::require_view_people($course, $notopened);
    $canviewnotopened = course_views::can_view_not_opened($course);

    $identityfields = course_views::get_user_fields($course->id)
        ->get_required_fields([\core_user\fields::PURPOSE_IDENTITY]);
    $getpeople = function (int $offset, int $limit) use ($courseviews, $course, $notopened): array {
        if (!$courseviews) {
            return [];
        }
        return $notopened ? $courseviews->get_not_opened($course->id, $offset, $limit)
            : $courseviews->get_people($course->id, $offset, $limit);
    };
    $columns = array_merge(
        [get_string('name')],
        array_values(array_map(fn($field) => \core_user\fields::get_display_name($field), $identityfields)),
        $notopened ? [] : [get_string('views', 'local_visitorcounter'), get_string('lastview', 'local_visitorcounter')]
    );

    if ($download === 'people') {
        \core\dataformat::download_data(
            ($notopened ? 'not_opened_' : 'opened_') . "{$days}_days",
            'csv',
            $columns,
            $getpeople(0, 0),
            fn($person) => array_merge(
                [fullname($person)],
                array_values(array_map(fn($field) => $person->$field, $identityfields)),
                $notopened ? [] : [$person->views, userdate($person->lastview, '%Y-%m-%d %H:%M')]
            )
        );
        die();
    }

    $counts = [
        'opened' => $courseviews ? $courseviews->count_people($course->id) : 0,
        'notopened' => $courseviews && $canviewnotopened ? $courseviews->count_not_opened($course->id) : 0,
    ];
    $data['people'] = [];
    foreach ($getpeople($page * $perpage, $perpage) as $person) {
        $data['people'][] = [
            'name' => fullname($person),
            'url' => (new moodle_url('/user/view.php', ['id' => $person->id, 'course' => $course->id]))->out(false),
            'identity' => array_values(array_map(fn($field) => $person->$field, $identityfields)),
            'views' => $notopened ? null : counter::format_number($person->views),
            'lastview' => $notopened ? null : userdate($person->lastview, $dateformat),
        ];
    }
    $data['haspeople'] = (bool) $data['people'];
    $data['columns'] = $columns;
    $data['notopened'] = $notopened;
    $data['backurl'] = $link(['courseid' => null, 'notopened' => null]);
    $data['logurl'] = (new moodle_url('/report/log/index.php', ['id' => $course->id]))->out(false);
    $data['downloadurl'] = $link(['download' => 'people']);
    $data['tabs'] = [[
        'label' => get_string('openedcount', 'local_visitorcounter', counter::format_number($counts['opened'])),
        'url' => $link(['notopened' => null]),
        'active' => !$notopened,
    ]];
    if ($canviewnotopened) {
        $data['tabs'][] = [
            'label' => get_string('notopenedcount', 'local_visitorcounter', counter::format_number($counts['notopened'])),
            'url' => $link(['notopened' => 1]),
            'active' => $notopened,
        ];
    }

    $coursename = format_string($course->fullname, true, ['context' => $context]);
    $PAGE->navbar->add($coursename);
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('peoplewhoopened', 'local_visitorcounter', $coursename));
    echo $OUTPUT->render_from_template('local_visitorcounter/report_course', $data);
    echo $OUTPUT->paging_bar($counts[$notopened ? 'notopened' : 'opened'], $page, $perpage, $url);
    echo $OUTPUT->footer();
    die();
}

$hascourses = $grouping && $grouping->has_courses();
if ($download === 'groups') {
    $columns = $hascourses ? ['courses', 'views', 'people'] : ['members', 'active', 'percent', 'views'];
    \core\dataformat::download_data(
        "groups_{$days}_days",
        'csv',
        array_merge(
            [$groupings[$groupby] ?? ''],
            array_map(fn($column) => get_string($column, 'local_visitorcounter'), $columns),
            [get_string('lastview', 'local_visitorcounter')]
        ),
        $groups,
        fn($row) => array_merge(
            [$row->name],
            array_map(fn($column) => $row->$column, $columns),
            [$row->lastview ? userdate($row->lastview, '%Y-%m-%d %H:%M') : '']
        )
    );
    die();
}

$courses = $courseviews ? $courseviews->get_courses($includehidden, $download ? 0 : $toprows) : [];
if ($download === 'courses') {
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

$card = fn(string $label, string $value, ?string $note = null) => [
    'label' => get_string($label, 'local_visitorcounter'),
    'value' => $value,
    'note' => $note,
];
if ($groupname !== null) {
    $row = $groups[$group];
    $data['backurl'] = $link(['group' => null]);
    $data['cards'] = $hascourses ? [
        $card('courses', counter::format_number($row->courses)),
        $card('people', counter::format_number($row->people)),
    ] : [
        $card('members', counter::format_number($row->members)),
        $card(
            'active',
            counter::format_number($row->active),
            get_string('percentofmembers', 'local_visitorcounter', $row->percent)
        ),
    ];
    $data['cards'][] = $card('courseviews', counter::format_number($row->views));
    $data['cards'][] = $card('lastview', $formatlastview($row->lastview));
} else {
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

    $counts = counter::get_counts();
    $best = max($current);

    $data['cards'] = [
        $card('today', counter::format_number($counts['today'])),
        [
            'label' => get_string('lastdays', 'local_visitorcounter', $days),
            'value' => counter::format_number($visits),
            'note' => $trend,
        ],
        $card(
            'busiestday',
            counter::format_number($best),
            $best ? $formatday(array_search($best, $current), 'strftimedateshort') : null
        ),
        $card('alltime', counter::format_number($counts['total'])),
    ];

    // Bars always start at zero. Moodle ignores the minimum set for a line chart.
    $chart = new \core\chart_bar();
    $chart->add_series(new \core\chart_series(get_string('visits', 'local_visitorcounter'), array_values($current)));
    $chart->set_labels(array_map(fn($day) => $formatday($day, 'strftimedateshort'), array_keys($current)));
    $chart->set_legend_options(['display' => false]);
    $chart->get_yaxis(0, true)->set_stepsize(max(1, (int) ceil($best / 5)));
    $data['chart'] = $OUTPUT->render($chart);

    // Compare the groups.
    $matches = $groups;
    if ($search !== '') {
        $matches = array_filter($groups, fn($row) => core_text::strpos(
            core_text::strtolower($row->name),
            core_text::strtolower($search)
        ) !== false);
    }
    $data['hasgroupings'] = $groupings && $courseviews;
    if ($data['hasgroupings']) {
        $select = new single_select($baseurl, 'groupby', $groupings, $groupby, null);
        $select->set_label(get_string('groupby', 'local_visitorcounter'));
        $data['groupingselect'] = $OUTPUT->render($select);
    }
    $data['groupby'] = $groupby;
    $data['days'] = $days;
    $data['search'] = $search;
    $data['cansearch'] = count($groups) > $toprows;
    $data['groupsofcourses'] = $hascourses;
    $data['groups'] = array_map(fn($key, $row) => [
        'name' => $row->name,
        'url' => $link(['groupby' => $groupby, 'group' => $key]),
        'courses' => $hascourses ? counter::format_number($row->courses) : null,
        'people' => $hascourses ? counter::format_number($row->people) : null,
        'members' => $hascourses ? null : counter::format_number($row->members),
        'active' => $hascourses ? null : counter::format_number($row->active),
        'percent' => $hascourses ? null : $row->percent,
        'views' => counter::format_number($row->views),
        'lastview' => $formatlastview($row->lastview),
    ], array_keys(array_slice($matches, 0, $toprows, true)), array_slice($matches, 0, $toprows));
    $data['hasgroups'] = (bool) $data['groups'];
    if (count($matches) > $toprows) {
        $data['groupsnote'] = get_string('showinggroups', 'local_visitorcounter', (object) [
            'shown' => $toprows,
            'total' => counter::format_number(count($matches)),
        ]);
    }
    $data['groupsdownloadurl'] = $link(['groupby' => $groupby, 'download' => 'groups']);
}

$mostviews = $courses ? max(1, reset($courses)->views) : 1;
$data['courses'] = array_values(array_map(fn($course) => [
    'name' => format_string($course->fullname, true, ['context' => context_course::instance($course->courseid)]),
    'url' => course_views::can_view_people(get_course($course->courseid))
        ? $link(['courseid' => $course->courseid]) : null,
    'views' => counter::format_number($course->views),
    'share' => round($course->views / $mostviews * 100),
    'people' => counter::format_number($course->people),
    'lastview' => userdate($course->lastview, $dateformat),
], $courses));
$data['hascourses'] = (bool) $courses;
$data['downloadurl'] = $link(['download' => 'courses']);

echo $OUTPUT->header();
echo $OUTPUT->heading($groupname === null ? get_string('analytics', 'local_visitorcounter') : s($groupname));
echo $OUTPUT->render_from_template('local_visitorcounter/report', $data);
echo $OUTPUT->footer();
