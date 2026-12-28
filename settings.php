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
 * Admin settings.
 *
 * @package    local_visitorcounter
 * @copyright  2026 Anamol Sapkota
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_visitorcounter', new lang_string('pluginname', 'local_visitorcounter'));
    $ADMIN->add('localplugins', $settings);

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_configtext(
            'local_visitorcounter/startcount',
            new lang_string('startcount', 'local_visitorcounter'),
            new lang_string('startcount_desc', 'local_visitorcounter'),
            '0',
            '/^[0-9]{1,12}$/'
        ));

        $window = new admin_setting_configduration(
            'local_visitorcounter/window',
            new lang_string('window', 'local_visitorcounter'),
            new lang_string('window_desc', 'local_visitorcounter'),
            2 * HOURSECS
        );
        $window->set_min_duration(MINSECS);
        $settings->add($window);

        $groupings = \local_visitorcounter\grouping::get_options();
        $settings->add(new admin_setting_configmulticheckbox(
            'local_visitorcounter/groupings',
            new lang_string('groupings', 'local_visitorcounter'),
            new lang_string('groupings_desc', 'local_visitorcounter'),
            ['cohort' => 1],
            $groupings
        ));
        $settings->add(new admin_setting_configselect(
            'local_visitorcounter/defaultgrouping',
            new lang_string('defaultgrouping', 'local_visitorcounter'),
            new lang_string('defaultgrouping_desc', 'local_visitorcounter'),
            'cohort',
            $groupings
        ));
    }
}

$ADMIN->add('reports', new admin_externalpage(
    'local_visitorcounter_report',
    new lang_string('analytics', 'local_visitorcounter'),
    new moodle_url('/local/visitorcounter/report.php'),
    'local/visitorcounter:viewreport'
));
