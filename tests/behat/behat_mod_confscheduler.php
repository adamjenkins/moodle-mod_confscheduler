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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat steps for mod_confscheduler.
 *
 * @package    mod_confscheduler
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_confscheduler extends behat_base {
    /**
     * Creates a conference schedule with the activities it depends on: a submissions
     * activity and a programme activity linked to it, then the schedule linked to the
     * programme. The generic "activities exist" step cannot do this, because each link
     * is the course-module id of an activity created in the same step.
     *
     * @Given /^the conference schedule "(?P<name_string>(?:[^"]|\\")*)" exists in course "(?P<shortname_string>(?:[^"]|\\")*)"$/
     * @param string $name The schedule activity's name
     * @param string $shortname The course short name
     */
    public function the_conference_schedule_exists_in_course(string $name, string $shortname): void {
        global $DB;

        $courseid = (int) $DB->get_field('course', 'id', ['shortname' => $shortname], MUST_EXIST);
        $generator = testing_util::get_data_generator();

        $confsubmissions = $generator->create_module('confsubmissions', [
            'course' => $courseid,
            'name'   => $name . ' submissions',
        ]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id, 0, false, MUST_EXIST);

        $confprogram = $generator->create_module('confprogram', [
            'course'              => $courseid,
            'name'                => $name . ' programme',
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);
        $confprogramcm = get_coursemodule_from_instance('confprogram', $confprogram->id, 0, false, MUST_EXIST);

        $generator->create_module('confscheduler', [
            'course'          => $courseid,
            'name'            => $name,
            'confprogramcmid' => $confprogramcm->id,
        ]);
    }

    /**
     * Converts page names to URLs for steps like 'I am on the "C1" "mod_confscheduler > Index" page'.
     *
     * | Page type | Identifier        | Page                                       |
     * | Index     | course short name | The course's list of schedules (index.php) |
     *
     * @param string $type The page type.
     * @param string $identifier The page identifier.
     * @return moodle_url The page's URL.
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;

        switch (strtolower($type)) {
            case 'index':
                $courseid = $DB->get_field('course', 'id', ['shortname' => $identifier], MUST_EXIST);
                return new moodle_url('/mod/confscheduler/index.php', ['id' => $courseid]);
            default:
                throw new Exception('Unrecognised confscheduler page type "' . $type . '".');
        }
    }
}
