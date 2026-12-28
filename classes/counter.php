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
 * Records and totals visits.
 *
 * @package    local_visitorcounter
 * @copyright  2026 Anamol Sapkota
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class counter {
    /** @var string Name of the cookie that marks a browser as already counted. */
    public const COOKIE = 'local_visitorcounter';

    /**
     * Whether the current request comes from a browser that has not been counted recently.
     *
     * @return bool
     */
    public static function is_new_visit(): bool {
        return !isset($_COOKIE[self::COOKIE]) && !\core_useragent::is_web_crawler();
    }

    /**
     * Seconds before the same browser is counted again.
     *
     * @return int
     */
    public static function get_window(): int {
        return max(MINSECS, (int) (get_config('local_visitorcounter', 'window') ?: 2 * HOURSECS));
    }

    /**
     * Add one visit to today's row.
     */
    public static function record(): void {
        global $DB;

        $day = self::today();
        if (!$DB->record_exists('local_visitorcounter', ['day' => $day])) {
            try {
                $DB->insert_record('local_visitorcounter', ['day' => $day, 'visits' => 0]);
            } catch (\dml_write_exception $e) {
                // Another request created today's row first. Any other failure is a real error.
                if (!$DB->record_exists('local_visitorcounter', ['day' => $day])) {
                    throw $e;
                }
            }
        }
        // Increment in the database so that simultaneous visits are not lost.
        $DB->execute('UPDATE {local_visitorcounter} SET visits = visits + 1 WHERE day = ?', [$day]);
    }

    /**
     * Get the visit counts to display.
     *
     * @return array with integer keys 'total' (including the configured starting count) and 'today'
     */
    public static function get_counts(): array {
        global $DB;

        $sum = (int) $DB->get_field_sql('SELECT SUM(visits) FROM {local_visitorcounter}');
        $today = (int) $DB->get_field('local_visitorcounter', 'visits', ['day' => self::today()]);

        return [
            'total' => $sum + (int) get_config('local_visitorcounter', 'startcount'),
            'today' => $today,
        ];
    }

    /**
     * Get visits for each of the last days, oldest first, with today last. Days without visits are 0.
     *
     * @param int $days number of days, including today
     * @return int[] visits indexed by day (YYYYMMDD)
     */
    public static function get_daily(int $days): array {
        global $DB;

        $daily = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $daily[(int) self::midnight($i)->format('Ymd')] = 0;
        }
        $rows = $DB->get_records_select_menu(
            'local_visitorcounter',
            'day >= ? AND day <= ?',
            [array_key_first($daily), array_key_last($daily)],
            '',
            'day, visits'
        );
        foreach ($rows as $day => $visits) {
            $daily[$day] = (int) $visits;
        }
        return $daily;
    }

    /**
     * Midnight in the site timezone, a number of days ago.
     *
     * @param int $daysago
     * @return \DateTimeImmutable
     */
    public static function midnight(int $daysago = 0): \DateTimeImmutable {
        return new \DateTimeImmutable("today -$daysago days", \core_date::get_server_timezone_object());
    }

    /**
     * Format a whole number with the thousands separator of the current language.
     *
     * @param int $number
     * @return string
     */
    public static function format_number(int $number): string {
        return number_format($number, 0, '', get_string('thousandssep', 'langconfig'));
    }

    /**
     * Today's date in the site timezone, as YYYYMMDD.
     *
     * @return int
     */
    private static function today(): int {
        return (int) self::midnight()->format('Ymd');
    }
}
