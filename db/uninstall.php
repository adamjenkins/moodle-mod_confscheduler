<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Uninstall steps for mod_confscheduler.
 *
 * @package    mod_confscheduler
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Removes every user's remembered last-viewed-day preference. Core drops the plugin's
 * tables and course modules on uninstall without calling confscheduler_delete_instance(),
 * and does not delete a plugin's user preferences, so these rows would otherwise stay
 * behind (2026-12-05 preflight, 4c).
 *
 * @return bool
 */
function xmldb_confscheduler_uninstall() {
    \mod_confscheduler\api::delete_last_viewed_day_preferences(null);
    return true;
}
