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

declare(strict_types=1);

namespace mod_confscheduler;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Smoke tests for mod_confscheduler: confirms the plugin installs cleanly and
 * that a course-module instance can be created via the standard data
 * generator, pointed at a mod_confprogram instance.
 *
 * @package    mod_confscheduler
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class confscheduler_test extends advanced_testcase {
    /**
     * Creates a course containing a mod_confsubmissions instance and a
     * mod_confprogram instance pointed at it, and returns the course plus the
     * confprogram course-module.
     *
     * @return array{0: \stdClass, 1: \stdClass} [$course, $confprogramcm]
     */
    protected function create_course_with_confprogram(): array {
        $course = $this->getDataGenerator()->create_course();

        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', [
            'course' => $course->id,
        ]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);

        $confprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);
        $confprogramcm = get_coursemodule_from_instance('confprogram', $confprogram->id);

        return [$course, $confprogramcm];
    }

    /**
     * An activity instance can be added to a course via the data generator,
     * pointed at an existing mod_confprogram instance, and the resulting row
     * exists in the confscheduler table with its schema defaults applied.
     */
    public function test_instance_can_be_added_via_generator(): void {
        $this->resetAfterTest();

        [$course, $confprogramcm] = $this->create_course_with_confprogram();

        $confscheduler = $this->getDataGenerator()->create_module('confscheduler', [
            'course'          => $course->id,
            'name'            => 'Test schedule',
            'confprogramcmid' => $confprogramcm->id,
        ]);

        $this->assertNotEmpty($confscheduler->id);

        global $DB;
        $record = $DB->get_record('confscheduler', ['id' => $confscheduler->id]);
        $this->assertNotFalse($record);
        $this->assertSame('Test schedule', $record->name);
        $this->assertEquals($confprogramcm->id, $record->confprogramcmid);
        $this->assertEquals(0, $record->gapminutes);
        $this->assertEquals(144, $record->pxperhour);
    }

    /**
     * The privacy provider declares and exports the one piece of per-user data
     * this plugin stores: the mod_confscheduler_lastday_<id> user preference
     * (FABLE.md review, 2026-07-09 -- the provider was previously a
     * null_provider written before the preference existed).
     */
    public function test_privacy_provider_declares_and_exports_lastday_preference(): void {
        $this->resetAfterTest();

        $provider = new \mod_confscheduler\privacy\provider();
        $this->assertInstanceOf(\core_privacy\local\metadata\provider::class, $provider);
        $this->assertInstanceOf(\core_privacy\local\request\user_preference_provider::class, $provider);

        $course = $this->getDataGenerator()->create_course();
        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $confprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);
        $confprogramcm = get_coursemodule_from_instance('confprogram', $confprogram->id);
        $confscheduler = $this->getDataGenerator()->create_module('confscheduler', [
            'course'          => $course->id,
            'confprogramcmid' => $confprogramcm->id,
        ]);

        $user = $this->getDataGenerator()->create_user();
        \mod_confscheduler\api::set_last_viewed_day((int) $confscheduler->id, (int) $user->id, 'all');

        \mod_confscheduler\privacy\provider::export_user_preferences((int) $user->id);
        $writer = \core_privacy\local\request\writer::with_context(\context_system::instance());
        $prefs = $writer->get_user_context_preferences('mod_confscheduler');
        $prefname = \mod_confscheduler\api::last_viewed_day_preference_name((int) $confscheduler->id);
        $this->assertObjectHasProperty($prefname, $prefs);
        $this->assertSame('all', $prefs->{$prefname}->value);
    }

    /**
     * confscheduler_delete_instance() removes every user's remembered
     * last-viewed-day preference for the deleted instance (it previously leaked
     * one user_preferences row per user -- FABLE.md review, 2026-07-09).
     */
    public function test_delete_instance_removes_lastday_preferences(): void {
        $this->resetAfterTest();
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/confscheduler/lib.php');

        $course = $this->getDataGenerator()->create_course();
        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $confprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);
        $confprogramcm = get_coursemodule_from_instance('confprogram', $confprogram->id);
        $confscheduler = $this->getDataGenerator()->create_module('confscheduler', [
            'course'          => $course->id,
            'confprogramcmid' => $confprogramcm->id,
        ]);

        $user = $this->getDataGenerator()->create_user();
        \mod_confscheduler\api::set_last_viewed_day((int) $confscheduler->id, (int) $user->id, 'all');
        $prefname = \mod_confscheduler\api::last_viewed_day_preference_name((int) $confscheduler->id);
        $this->assertTrue($DB->record_exists('user_preferences', ['name' => $prefname]));

        confscheduler_delete_instance((int) $confscheduler->id);

        $this->assertFalse($DB->record_exists('user_preferences', ['name' => $prefname]));
    }

    /**
     * Uninstalling the plugin removes every remembered last-viewed-day preference, and
     * nothing else (2026-12-05 preflight, 4c). Core's mod uninstall deletes the course
     * modules without calling confscheduler_delete_instance()
     * (public/lib/classes/plugininfo/mod.php, uninstall_cleanup()), so before
     * db/uninstall.php existed these rows were left behind. The test calls the uninstall
     * hook the way core's uninstall_plugin() does (public/lib/adminlib.php): include
     * db/uninstall.php if it exists, then call xmldb_confscheduler_uninstall() if defined.
     */
    public function test_uninstall_removes_lastday_preferences(): void {
        $this->resetAfterTest();
        global $CFG, $DB;

        $user = $this->getDataGenerator()->create_user();
        set_user_preference('mod_confscheduler_lastday_11', '2026-07-10', $user);
        set_user_preference('mod_confscheduler_lastday_12', 'all', $user);
        // Must survive: '_' is a LIKE wildcard, so an unescaped pattern would match this one.
        set_user_preference('mod_confschedulerXlastdayX13', 'keep', $user);

        $uninstalllib = $CFG->dirroot . '/mod/confscheduler/db/uninstall.php';
        if (file_exists($uninstalllib)) {
            require_once($uninstalllib);
        }
        if (function_exists('xmldb_confscheduler_uninstall')) {
            xmldb_confscheduler_uninstall();
        }

        $this->assertFalse($DB->record_exists_select(
            'user_preferences',
            $DB->sql_like('name', ':name'),
            ['name' => 'mod\_confscheduler\_lastday\_%']
        ));
        $this->assertSame('keep', $DB->get_field('user_preferences', 'value', ['name' => 'mod_confschedulerXlastdayX13']));
    }

    /**
     * A course reset clears a logged-in user's remembered day for real, including the
     * copy cached in their session: the bulk delete must flag the user's preferences as
     * changed, or check_user_preferences_loaded() keeps serving the cached value
     * (public/lib/moodlelib.php) and the user reopens the old conference's day
     * (2026-12-05 preflight, 7j).
     */
    public function test_reset_clears_cached_lastday_preference(): void {
        global $USER;
        [, $confscheduler, $prefname] = $this->create_user_with_cached_lastday();

        confscheduler_reset_userdata((object) [
            'courseid'                     => $confscheduler->course,
            'reset_confscheduler_schedule' => 1,
        ]);

        $this->assertNull(get_user_preferences($prefname, null, $USER));
    }

    /**
     * The same as test_reset_clears_cached_lastday_preference(), for deleting the
     * instance (2026-12-05 preflight, 7j).
     */
    public function test_delete_instance_clears_cached_lastday_preference(): void {
        global $USER;
        [, $confscheduler, $prefname] = $this->create_user_with_cached_lastday();

        confscheduler_delete_instance((int) $confscheduler->id);

        $this->assertNull(get_user_preferences($prefname, null, $USER));
    }

    /**
     * Sets up a logged-in user whose session holds a loaded copy of their remembered
     * day, last loaded more than the 120-second cache lifetime ago, so the next read
     * reloads only if the preferences were flagged as changed.
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: string} [$user, $confscheduler, $prefname]
     */
    private function create_user_with_cached_lastday(): array {
        $this->resetAfterTest();
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/mod/confscheduler/lib.php');

        [$course, $confprogramcm] = $this->create_course_with_confprogram();
        $confscheduler = $this->getDataGenerator()->create_module('confscheduler', [
            'course'          => $course->id,
            'confprogramcmid' => $confprogramcm->id,
            'rememberlastday' => 1,
        ]);
        $prefname = \mod_confscheduler\api::last_viewed_day_preference_name((int) $confscheduler->id);

        $user = $this->getDataGenerator()->create_user();
        // Written directly, so no "preferences changed" flag exists yet.
        $DB->insert_record('user_preferences', (object) ['userid' => $user->id, 'name' => $prefname, 'value' => '2026-07-10']);
        $this->setUser($user);
        $this->assertSame('2026-07-10', get_user_preferences($prefname, null, $USER));
        $USER->preference['_lastloaded'] = time() - 200;

        return [$user, $confscheduler, $prefname];
    }

    /**
     * confscheduler_supports() answers sensibly for the core feature constants used.
     */
    public function test_supports_returns_expected_values(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/confscheduler/lib.php');

        $this->assertTrue(confscheduler_supports(FEATURE_MOD_INTRO));
        $this->assertTrue(confscheduler_supports(FEATURE_BACKUP_MOODLE2));
        $this->assertSame(MOD_PURPOSE_COLLABORATION, confscheduler_supports(FEATURE_MOD_PURPOSE));
        $this->assertNull(confscheduler_supports('some_unknown_feature'));
    }

    /**
     * confscheduler_delete_instance() cascades confscheduler_slotroom ->
     * confscheduler_slot -> confscheduler_room, deletes any
     * confscheduler_notiftemplate row (moodle-reviewer finding, 2026-07-06:
     * this table was added alongside the manual "Send notifications" feature
     * but the delete cascade was never updated for it, leaving an orphaned row
     * behind forever), and removes the instance itself.
     */
    public function test_delete_instance_cascades(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/confscheduler/lib.php');

        $this->resetAfterTest();

        [$course, $confprogramcm] = $this->create_course_with_confprogram();

        $confscheduler = $this->getDataGenerator()->create_module('confscheduler', [
            'course'          => $course->id,
            'confprogramcmid' => $confprogramcm->id,
        ]);

        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        // Inserted directly via $DB rather than through api::add_slot(): this test is only
        // about confscheduler_delete_instance()'s cascade, not about the submissionid=42
        // chain-of-custody validation add_slot() now enforces (see api_test.php for that).
        $now = time();
        $slotid = $DB->insert_record('confscheduler_slot', (object) [
            'confscheduler' => $confscheduler->id,
            'submissionid'  => 42,
            'label'         => null,
            'starttime'     => strtotime('2026-09-01 10:00:00'),
            'endtime'       => strtotime('2026-09-01 10:30:00'),
            'timecreated'   => $now,
            'timemodified'  => $now,
        ]);
        $DB->insert_record('confscheduler_slotroom', (object) ['slotid' => $slotid, 'roomid' => $roomid]);

        $DB->insert_record('confscheduler_notiftemplate', (object) [
            'confscheduler' => $confscheduler->id,
            'notiftype'     => 'scheduled',
            'subject'       => 'Custom subject',
            'body'          => 'Custom body',
            'bodyformat'    => FORMAT_HTML,
            'timecreated'   => $now,
            'timemodified'  => $now,
        ]);

        $this->assertTrue($DB->record_exists('confscheduler_slotroom', ['slotid' => $slotid]));
        $this->assertTrue($DB->record_exists('confscheduler_notiftemplate', ['confscheduler' => $confscheduler->id]));

        confscheduler_delete_instance($confscheduler->id);

        $this->assertFalse($DB->record_exists('confscheduler', ['id' => $confscheduler->id]));
        $this->assertFalse($DB->record_exists('confscheduler_room', ['confscheduler' => $confscheduler->id]));
        $this->assertFalse($DB->record_exists('confscheduler_slot', ['confscheduler' => $confscheduler->id]));
        $this->assertFalse($DB->record_exists('confscheduler_slotroom', ['slotid' => $slotid]));
        $this->assertFalse($DB->record_exists('confscheduler_notiftemplate', ['confscheduler' => $confscheduler->id]));
    }

    /**
     * confscheduler_reset_userdata() deletes every slot (and its room assignments) for
     * instances in the given course, when reset_confscheduler_schedule is set, but
     * leaves rooms untouched.
     */
    public function test_reset_userdata_removes_schedule_but_keeps_rooms(): void {
        $this->resetAfterTest();
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/confscheduler/lib.php');

        [$course, $confprogramcm] = $this->create_course_with_confprogram();
        $confscheduler = $this->getDataGenerator()->create_module('confscheduler', [
            'course'          => $course->id,
            'confprogramcmid' => $confprogramcm->id,
        ]);

        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            null,
            'Lunch'
        );

        $status = confscheduler_reset_userdata((object) [
            'courseid' => $course->id,
            'reset_confscheduler_schedule' => 1,
            'timeshift' => 0,
        ]);

        $this->assertNotEmpty($status);
        $this->assertFalse($DB->record_exists('confscheduler_slot', ['id' => $slotid]));
        $this->assertFalse($DB->record_exists('confscheduler_slotroom', ['slotid' => $slotid]));
        $this->assertTrue($DB->record_exists('confscheduler_room', ['id' => $roomid]));
    }

    /**
     * Clearing the schedule by course reset also removes every user's remembered
     * last-viewed-day preference for that course's instances, but not for an
     * instance in another course (2026-10-28 security checklist audit, F5).
     */
    public function test_reset_userdata_removes_lastday_preferences(): void {
        $this->resetAfterTest();
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/confscheduler/lib.php');

        [$course, $confprogramcm] = $this->create_course_with_confprogram();
        $confscheduler = $this->getDataGenerator()->create_module('confscheduler', [
            'course'          => $course->id,
            'confprogramcmid' => $confprogramcm->id,
        ]);
        [$othercourse, $otherconfprogramcm] = $this->create_course_with_confprogram();
        $otherconfscheduler = $this->getDataGenerator()->create_module('confscheduler', [
            'course'          => $othercourse->id,
            'confprogramcmid' => $otherconfprogramcm->id,
        ]);

        $user = $this->getDataGenerator()->create_user();
        api::set_last_viewed_day((int) $confscheduler->id, (int) $user->id, 'all');
        api::set_last_viewed_day((int) $otherconfscheduler->id, (int) $user->id, 'all');
        $prefname = api::last_viewed_day_preference_name((int) $confscheduler->id);
        $otherprefname = api::last_viewed_day_preference_name((int) $otherconfscheduler->id);
        $this->assertTrue($DB->record_exists('user_preferences', ['name' => $prefname]));

        confscheduler_reset_userdata((object) [
            'courseid' => $course->id,
            'reset_confscheduler_schedule' => 1,
            'timeshift' => 0,
        ]);

        $this->assertFalse($DB->record_exists('user_preferences', ['name' => $prefname]));
        $this->assertTrue($DB->record_exists('user_preferences', ['name' => $otherprefname]));
    }
}
