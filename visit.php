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
 * Counts a visit and returns a transparent 1x1 image.
 *
 * Browsers load this image from the page footer. Clients that do not load images,
 * such as uptime monitors and simple scripts, are therefore not counted.
 *
 * @package    local_visitorcounter
 * @copyright  2026 Anamol Sapkota
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// The counter needs no login and must not touch or lock the Moodle session.
define('NO_MOODLE_COOKIES', true);

require(__DIR__ . '/../../config.php');

use local_visitorcounter\counter;

if (counter::is_new_visit()) {
    setcookie(counter::COOKIE, '1', [
        'expires' => time() + counter::get_window(),
        'path' => (new moodle_url('/'))->get_path(),
        'secure' => is_moodle_cookie_secure(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    counter::record();
}

header('Content-Type: image/gif');
header('Cache-Control: no-store');
echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
