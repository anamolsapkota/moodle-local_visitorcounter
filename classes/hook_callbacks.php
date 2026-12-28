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

use core\hook\output\before_footer_html_generation;

/**
 * Hook callbacks.
 *
 * @package    local_visitorcounter
 * @copyright  2026 Anamol Sapkota
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /** @var string[] Page layouts that do not show the counter. */
    private const SKIPPED_LAYOUTS = ['embedded', 'maintenance', 'popup', 'print', 'redirect', 'secure'];

    /**
     * Show the counter at the end of the page content.
     *
     * @param before_footer_html_generation $hook
     */
    public static function before_footer_html_generation(before_footer_html_generation $hook): void {
        global $CFG, $PAGE;

        if (
            during_initial_install()
            || !empty($CFG->upgraderunning)
            || !get_config('local_visitorcounter', 'version')
            || in_array($PAGE->pagelayout, self::SKIPPED_LAYOUTS)
        ) {
            return;
        }

        try {
            $counts = counter::get_counts();
            $separator = get_string('thousandssep', 'langconfig');
            $hook->add_html($hook->renderer->render_from_template('local_visitorcounter/counter', [
                'total' => number_format($counts['total'], 0, '', $separator),
                'today' => number_format($counts['today'], 0, '', $separator),
                'hiturl' => counter::is_new_visit() ? (new \moodle_url('/local/visitorcounter/visit.php'))->out(false) : null,
            ]));
        } catch (\moodle_exception $e) {
            // A broken counter must never break the page.
            debugging('Visitor counter: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
