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
 * Tests for the visit counter.
 *
 * @package    local_visitorcounter
 * @copyright  2026 Anamol Sapkota
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_visitorcounter\counter
 */
final class counter_test extends \advanced_testcase {
    /**
     * Visits accumulate in one row per day and the starting count is added to the total.
     */
    public function test_record_and_get_counts(): void {
        global $DB;
        $this->resetAfterTest();

        $this->assertSame(['total' => 0, 'today' => 0], counter::get_counts());

        $DB->insert_record('local_visitorcounter', ['day' => 20200101, 'visits' => 10]);
        set_config('startcount', 500, 'local_visitorcounter');
        counter::record();
        counter::record();

        $this->assertSame(['total' => 512, 'today' => 2], counter::get_counts());
        $this->assertSame(2, $DB->count_records('local_visitorcounter'));
    }

    /**
     * Browsers with the cookie and known crawlers are not new visits.
     */
    public function test_is_new_visit(): void {
        $this->resetAfterTest();

        \core_useragent::instance(true, 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0');
        $this->assertTrue(counter::is_new_visit());

        $_COOKIE[counter::COOKIE] = '1';
        $this->assertFalse(counter::is_new_visit());
        unset($_COOKIE[counter::COOKIE]);

        \core_useragent::instance(true, 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');
        $this->assertFalse(counter::is_new_visit());
    }

    /**
     * Daily visits run up to today, with 0 for days without visits.
     */
    public function test_get_daily(): void {
        global $DB;
        $this->resetAfterTest();

        $daysago = fn(int $days) => (int) counter::midnight($days)->format('Ymd');
        $DB->insert_record('local_visitorcounter', ['day' => $daysago(3), 'visits' => 9]);
        $DB->insert_record('local_visitorcounter', ['day' => $daysago(2), 'visits' => 5]);
        counter::record();

        $this->assertSame([$daysago(2) => 5, $daysago(1) => 0, $daysago(0) => 1], counter::get_daily(3));
    }
}
