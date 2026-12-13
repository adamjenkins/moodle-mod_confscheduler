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
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for \mod_confscheduler\api.
 *
 * get_schedule_for_submission() is the one method in this scaffold that must
 * work correctly as soon as any slot data exists (it is the contract
 * \mod_confprogram\local\schedule_info calls into), so it is tested here
 * directly against the database rather than left as an untested stub.
 *
 * @package    mod_confscheduler
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(api::class)]
final class api_test extends advanced_testcase {
    /**
     * Creates a confscheduler instance (with the mod_confsubmissions +
     * mod_confprogram instances it depends on) and returns its id.
     *
     * @return int The confscheduler instance id
     */
    protected function create_confscheduler(): int {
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

        $confscheduler = $this->getDataGenerator()->create_module('confscheduler', [
            'course'          => $course->id,
            'confprogramcmid' => $confprogramcm->id,
        ]);

        return (int) $confscheduler->id;
    }

    /**
     * Creates a confscheduler instance and returns every fixture piece the
     * room/slot CRUD and chain-of-custody tests below need: the confscheduler
     * and confprogram instance records, and the confsubmissions instance record.
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: \stdClass} [$confscheduler, $confprogram, $confsubmissions]
     */
    protected function create_full_fixture(): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course();

        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);

        $confprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);
        $confprogramcm = get_coursemodule_from_instance('confprogram', $confprogram->id);

        $confschedulerrecord = $this->getDataGenerator()->create_module('confscheduler', [
            'course'          => $course->id,
            'confprogramcmid' => $confprogramcm->id,
        ]);
        $confscheduler = $DB->get_record('confscheduler', ['id' => $confschedulerrecord->id], '*', MUST_EXIST);

        return [$confscheduler, $confprogram, $confsubmissions];
    }

    /**
     * Creates a submission belonging to a confsubmissions instance and records an
     * 'accept' decision for it within a confprogram instance.
     *
     * @param \stdClass $confsubmissions The confsubmissions instance record
     * @param \stdClass $confprogram The confprogram instance record
     * @param string $title Submission title
     * @return int The confsubmissions_submission id
     */
    protected function create_accepted_submission(
        \stdClass $confsubmissions,
        \stdClass $confprogram,
        string $title = 'Test Talk'
    ): int {
        global $DB;

        $submitter = $this->getDataGenerator()->create_user();
        $submissionid = (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => $submitter->id,
            'title'           => $title,
            'abstract'        => 'An abstract.',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);

        $decider = $this->getDataGenerator()->create_user();
        \mod_confprogram\api::record_decision((int) $confprogram->id, $submissionid, 'accept', 1, (int) $decider->id);

        return $submissionid;
    }

    /**
     * add_room() appends a new room at (max existing sortorder + 1) when no
     * explicit sortorder is given.
     */
    public function test_add_room_appends_sortorder_when_null(): void {
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();

        $first = api::add_room((int) $confscheduler->id, 'Main Hall');
        $second = api::add_room((int) $confscheduler->id, 'Room B');

        global $DB;
        $this->assertSame(0, (int) $DB->get_field('confscheduler_room', 'sortorder', ['id' => $first]));
        $this->assertSame(1, (int) $DB->get_field('confscheduler_room', 'sortorder', ['id' => $second]));
    }

    /**
     * add_room() rejects a colour that is not null and not a valid 6-digit hex colour.
     */
    public function test_add_room_rejects_invalid_colour(): void {
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();

        $this->expectException(\invalid_parameter_exception::class);
        api::add_room((int) $confscheduler->id, 'Main Hall', null, 'not-a-colour');
    }

    /**
     * add_room() accepts a null colour and a valid 6-digit hex colour.
     */
    public function test_add_room_accepts_null_or_valid_colour(): void {
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();

        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall', null, '#3366CC');

        global $DB;
        $this->assertSame('#3366CC', $DB->get_field('confscheduler_room', 'colour', ['id' => $roomid]));
    }

    /**
     * update_room() updates the name/colour and rejects an invalid colour.
     */
    public function test_update_room_updates_and_validates_colour(): void {
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        api::update_room($roomid, 'Renamed Hall', '#00ff00', null);

        global $DB;
        $room = $DB->get_record('confscheduler_room', ['id' => $roomid]);
        $this->assertSame('Renamed Hall', $room->name);
        $this->assertSame('#00ff00', $room->colour);

        $this->expectException(\invalid_parameter_exception::class);
        api::update_room($roomid, 'Renamed Hall', 'nope', null);
    }

    /**
     * add_room()/update_room() accept and persist a capacity, and reject a negative
     * one (null means unlimited and is always valid).
     */
    public function test_room_capacity_persisted_and_validated(): void {
        $this->resetAfterTest();
        global $DB;

        [$confscheduler] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall', null, null, 50);

        $room = $DB->get_record('confscheduler_room', ['id' => $roomid]);
        $this->assertSame(50, (int) $room->capacity);

        api::update_room($roomid, 'Main Hall', null, 75);
        $room = $DB->get_record('confscheduler_room', ['id' => $roomid]);
        $this->assertSame(75, (int) $room->capacity);

        // Null is always valid (unlimited).
        api::update_room($roomid, 'Main Hall', null, null);
        $room = $DB->get_record('confscheduler_room', ['id' => $roomid]);
        $this->assertNull($room->capacity);

        $this->expectException(\invalid_parameter_exception::class);
        api::add_room((int) $confscheduler->id, 'Bad Room', null, null, -1);
    }

    /**
     * delete_room() refuses to delete a room that still has a scheduled slot
     * referencing it, and succeeds once the room is empty.
     */
    public function test_delete_room_refuses_when_slots_exist(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );

        $this->expectException(\moodle_exception::class);
        api::delete_room($roomid);
    }

    /**
     * delete_room() succeeds for a room with no scheduled slots.
     */
    public function test_delete_room_succeeds_when_empty(): void {
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        api::delete_room($roomid);

        global $DB;
        $this->assertFalse($DB->record_exists('confscheduler_room', ['id' => $roomid]));
    }

    /**
     * reorder_rooms() rewrites sortorder to match the given order, and rejects
     * outright (writing nothing) if any given id does not belong to the instance.
     */
    public function test_reorder_rooms_rewrites_sortorder_and_validates_ownership(): void {
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $room1 = api::add_room((int) $confscheduler->id, 'A');
        $room2 = api::add_room((int) $confscheduler->id, 'B');

        api::reorder_rooms((int) $confscheduler->id, [$room2, $room1]);

        global $DB;
        $this->assertSame(0, (int) $DB->get_field('confscheduler_room', 'sortorder', ['id' => $room2]));
        $this->assertSame(1, (int) $DB->get_field('confscheduler_room', 'sortorder', ['id' => $room1]));

        [$otherconfscheduler] = $this->create_full_fixture();
        $foreignroom = api::add_room((int) $otherconfscheduler->id, 'Foreign');

        $this->expectException(\invalid_parameter_exception::class);
        api::reorder_rooms((int) $confscheduler->id, [$room1, $foreignroom]);
    }

    /**
     * add_slot() rejects a submissionid belonging to a confsubmissions instance
     * other than the one this confscheduler's linked confprogram vets (chain
     * of custody check (b)/(c) from the security requirement).
     */
    public function test_add_slot_rejects_submission_from_wrong_confsubmissions_instance(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        // A submission accepted by THIS confprogram instance, but belonging to a
        // DIFFERENT confsubmissions instance than the one this confprogram vets.
        $othercourse = $this->getDataGenerator()->create_course();
        $otherconfsubmissions = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $othercourse->id]);
        global $DB;
        $submitter = $this->getDataGenerator()->create_user();
        $submissionid = (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $otherconfsubmissions->id,
            'userid'          => $submitter->id,
            'title'           => 'Foreign Talk',
            'abstract'        => 'Should never be schedulable here.',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);
        $decider = $this->getDataGenerator()->create_user();
        \mod_confprogram\api::record_decision((int) $confprogram->id, $submissionid, 'accept', 1, (int) $decider->id);

        $this->expectException(\moodle_exception::class);
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );
    }

    /**
     * add_slot() rejects a submission that has never been decided at all.
     */
    public function test_add_slot_rejects_submission_without_decision(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        global $DB;
        $submitter = $this->getDataGenerator()->create_user();
        $submissionid = (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => $submitter->id,
            'title'           => 'Undecided Talk',
            'abstract'        => 'Not decided yet.',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);

        $this->expectException(\moodle_exception::class);
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );
    }

    /**
     * add_slot() rejects a submission whose most recent (global) decision is
     * 'accept' but belongs to a DIFFERENT confprogram instance than the one this
     * confscheduler is linked to, even though the submission itself belongs to
     * the right confsubmissions instance.
     */
    public function test_add_slot_rejects_submission_accepted_by_different_confprogram_instance(): void {
        $this->resetAfterTest();
        global $DB;

        [$confscheduler, , $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        // A second confprogram instance vetting the SAME confsubmissions instance.
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $othercourse = $DB->get_field('confsubmissions', 'course', ['id' => $confsubmissions->id]);
        $otherconfprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $othercourse,
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);

        $submitter = $this->getDataGenerator()->create_user();
        $submissionid = (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => $submitter->id,
            'title'           => 'Talk Accepted Elsewhere',
            'abstract'        => 'Accepted by the wrong confprogram instance.',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);
        $decider = $this->getDataGenerator()->create_user();
        \mod_confprogram\api::record_decision((int) $otherconfprogram->id, $submissionid, 'accept', 1, (int) $decider->id);

        $this->expectException(\moodle_exception::class);
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );
    }

    /**
     * add_slot() succeeds for a submission that genuinely belongs to (and was
     * accepted by) the linked confprogram/confsubmissions instance chain.
     */
    public function test_add_slot_accepts_valid_chain_of_custody(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );

        $this->assertGreaterThan(0, $slotid);
    }

    /**
     * add_slot() rejects a true time overlap in the same room, regardless of
     * SnapGap (gapminutes = 0 here).
     */
    public function test_add_slot_rejects_time_overlap_same_room(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $first = $this->create_accepted_submission($confsubmissions, $confprogram, 'First Talk');
        $second = $this->create_accepted_submission($confsubmissions, $confprogram, 'Second Talk');

        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $first
        );

        $this->expectException(\moodle_exception::class);
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:15:00'),
            strtotime('2026-09-01 10:45:00'),
            $second
        );
    }

    /**
     * add_slot() rejects a placement starting before the instance's configured
     * conference start date (user feedback, 2026-07-05), when both conference dates
     * are set.
     */
    public function test_add_slot_rejects_placement_before_conference_start(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $DB->set_field('confscheduler', 'conferencestart', strtotime('2026-09-01 09:00:00'), ['id' => $confscheduler->id]);
        $DB->set_field('confscheduler', 'conferenceend', strtotime('2026-09-03 17:00:00'), ['id' => $confscheduler->id]);
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $this->expectException(\moodle_exception::class);
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 08:00:00'),
            strtotime('2026-09-01 08:30:00'),
            $submissionid
        );
    }

    /**
     * add_slot() rejects a placement ending after the instance's configured
     * conference end date.
     */
    public function test_add_slot_rejects_placement_after_conference_end(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $DB->set_field('confscheduler', 'conferencestart', strtotime('2026-09-01 09:00:00'), ['id' => $confscheduler->id]);
        $DB->set_field('confscheduler', 'conferenceend', strtotime('2026-09-03 17:00:00'), ['id' => $confscheduler->id]);
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $this->expectException(\moodle_exception::class);
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-03 17:30:00'),
            strtotime('2026-09-03 18:00:00'),
            $submissionid
        );
    }

    /**
     * add_slot() allows a placement entirely within the configured conference date
     * range, including exactly touching both boundaries.
     */
    public function test_add_slot_allows_placement_within_conference_range(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $DB->set_field('confscheduler', 'conferencestart', strtotime('2026-09-01 09:00:00'), ['id' => $confscheduler->id]);
        $DB->set_field('confscheduler', 'conferenceend', strtotime('2026-09-01 17:00:00'), ['id' => $confscheduler->id]);
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 09:30:00'),
            $submissionid
        );

        $this->assertGreaterThan(0, $slotid);
    }

    /**
     * add_slot()'s conference-bounds check is a no-op when either conference date is
     * unset (an existing instance saved before conference dates were made a required
     * field may still have neither) -- backward compatible, unchanged behaviour.
     */
    public function test_add_slot_ignores_conference_bounds_when_unset(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 03:00:00'),
            strtotime('2026-09-01 03:30:00'),
            $submissionid
        );

        $this->assertGreaterThan(0, $slotid);
    }

    /**
     * update_slot() applies the same conference-bounds check as add_slot() when
     * rescheduling an existing slot.
     */
    public function test_update_slot_rejects_reschedule_outside_conference_range(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $DB->set_field('confscheduler', 'conferencestart', strtotime('2026-09-01 09:00:00'), ['id' => $confscheduler->id]);
        $DB->set_field('confscheduler', 'conferenceend', strtotime('2026-09-01 17:00:00'), ['id' => $confscheduler->id]);
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 09:30:00'),
            $submissionid
        );

        $this->expectException(\moodle_exception::class);
        api::update_slot(
            $slotid,
            [$roomid],
            strtotime('2026-09-01 17:30:00'),
            strtotime('2026-09-01 18:00:00')
        );
    }

    /**
     * With gapminutes = 0, a slot starting exactly when another ends in the same
     * room (flush adjacency, zero gap) is allowed.
     */
    public function test_add_slot_allows_flush_adjacency_when_gapminutes_zero(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $DB->set_field('confscheduler', 'gapminutes', 0, ['id' => $confscheduler->id]);
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $first = $this->create_accepted_submission($confsubmissions, $confprogram, 'First Talk');
        $second = $this->create_accepted_submission($confsubmissions, $confprogram, 'Second Talk');

        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $first
        );

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:30:00'),
            strtotime('2026-09-01 11:00:00'),
            $second
        );

        $this->assertGreaterThan(0, $slotid);
    }

    /**
     * SnapGap boundary: with gapminutes = 10, a gap of EXACTLY 10 minutes between
     * two presentations in the same room is allowed (inclusive boundary), but a
     * gap of 9 minutes is rejected.
     */
    public function test_add_slot_snapgap_boundary_exact_gap_allowed_one_minute_short_rejected(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $DB->set_field('confscheduler', 'gapminutes', 10, ['id' => $confscheduler->id]);
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $first = $this->create_accepted_submission($confsubmissions, $confprogram, 'First Talk');
        $second = $this->create_accepted_submission($confsubmissions, $confprogram, 'Second Talk');
        $third = $this->create_accepted_submission($confsubmissions, $confprogram, 'Third Talk');

        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $first
        );

        // Exactly a 10-minute gap (10:30 -> 10:40): allowed.
        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:40:00'),
            strtotime('2026-09-01 11:10:00'),
            $second
        );
        $this->assertGreaterThan(0, $slotid);

        // A 9-minute gap before the FIRST slot (09:51 -> 10:00, i.e. one minute short
        // of the required 10): rejected. Placed before the first slot (rather than
        // between the first and second) so it cannot also collide with the second slot.
        $this->expectException(\moodle_exception::class);
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:21:00'),
            strtotime('2026-09-01 09:51:00'),
            $third
        );
    }

    /**
     * Two column-spanning blocks (both submissionid null) may be flush against
     * each other even when gapminutes > 0.
     */
    public function test_add_slot_allows_two_spanblocks_flush_with_gapminutes(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $DB->set_field('confscheduler', 'gapminutes', 15, ['id' => $confscheduler->id]);
        $room1 = api::add_room((int) $confscheduler->id, 'A');
        $room2 = api::add_room((int) $confscheduler->id, 'B');

        api::add_slot(
            (int) $confscheduler->id,
            [$room1, $room2],
            strtotime('2026-09-01 12:00:00'),
            strtotime('2026-09-01 13:00:00'),
            null,
            'Lunch'
        );

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$room1, $room2],
            strtotime('2026-09-01 13:00:00'),
            strtotime('2026-09-01 14:00:00'),
            null,
            'Plenary'
        );

        $this->assertGreaterThan(0, $slotid);
    }

    /**
     * add_slot() accepts a valid hex colour for a span block (submissionid null) and
     * persists it.
     */
    public function test_add_slot_accepts_colour_for_span_block(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 12:00:00'),
            strtotime('2026-09-01 13:00:00'),
            null,
            'Lunch',
            '#3366cc'
        );

        $this->assertSame('#3366cc', $DB->get_field('confscheduler_slot', 'colour', ['id' => $slotid]));
    }

    /**
     * add_slot() rejects an invalid (non-null, non-hex) colour, the same way
     * add_room()/update_room() already validate room colour.
     */
    public function test_add_slot_rejects_invalid_colour(): void {
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        $this->expectException(\invalid_parameter_exception::class);
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 12:00:00'),
            strtotime('2026-09-01 13:00:00'),
            null,
            'Lunch',
            'not-a-colour'
        );
    }

    /**
     * add_slot() refuses a non-null colour together with a non-null submissionid:
     * colour theming applies only to span blocks (Revision round 1).
     */
    public function test_add_slot_rejects_colour_with_presentation_submission(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $this->expectException(\invalid_parameter_exception::class);
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid,
            null,
            '#3366cc'
        );
    }

    /**
     * add_slot() persists iscontainer/roomnameoverride on a span block.
     */
    public function test_add_slot_persists_container_fields(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true,
            'Exhibit Hall'
        );

        $slot = $DB->get_record('confscheduler_slot', ['id' => $slotid], '*', MUST_EXIST);
        $this->assertSame(1, (int) $slot->iscontainer);
        $this->assertSame('Exhibit Hall', $slot->roomnameoverride);
    }

    /**
     * add_slot() persists childtextalign/childtextvalign, defaulting to
     * 'left'/'top' when not passed.
     */
    public function test_add_slot_persists_alignment_defaults(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true
        );

        $slot = $DB->get_record('confscheduler_slot', ['id' => $slotid], '*', MUST_EXIST);
        $this->assertSame('left', $slot->childtextalign);
        $this->assertSame('top', $slot->childtextvalign);
    }

    /**
     * add_slot() persists explicit non-default alignment values.
     */
    public function test_add_slot_persists_explicit_alignment(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true,
            null,
            'center',
            'middle'
        );

        $slot = $DB->get_record('confscheduler_slot', ['id' => $slotid], '*', MUST_EXIST);
        $this->assertSame('center', $slot->childtextalign);
        $this->assertSame('middle', $slot->childtextvalign);
    }

    /**
     * add_slot() rejects an invalid childtextalign/childtextvalign value.
     */
    public function test_add_slot_rejects_invalid_alignment(): void {
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        $this->expectException(\invalid_parameter_exception::class);
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true,
            null,
            'diagonal'
        );
    }

    /**
     * add_slot() rejects a non-null childtextalign/childtextvalign together
     * with a non-null submissionid -- alignment only ever applies to a span
     * block.
     */
    public function test_add_slot_rejects_alignment_with_presentation_submission(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $this->expectException(\invalid_parameter_exception::class);
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 10:00:00'),
            $submissionid,
            null,
            null,
            false,
            null,
            'center'
        );
    }

    /**
     * update_span_block() persists childtextalign/childtextvalign.
     */
    public function test_update_span_block_persists_alignment(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true
        );

        api::update_span_block(
            $slotid,
            'Poster Session',
            null,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            true,
            null,
            'right',
            'bottom'
        );

        $slot = $DB->get_record('confscheduler_slot', ['id' => $slotid], '*', MUST_EXIST);
        $this->assertSame('right', $slot->childtextalign);
        $this->assertSame('bottom', $slot->childtextvalign);
    }

    /**
     * update_span_block() rejects an invalid childtextvalign value.
     */
    public function test_update_span_block_rejects_invalid_valign(): void {
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session'
        );

        $this->expectException(\invalid_parameter_exception::class);
        api::update_span_block(
            $slotid,
            'Poster Session',
            null,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            false,
            null,
            'left',
            'sideways'
        );
    }

    /**
     * add_slot() rejects iscontainer=true together with a non-null submissionid --
     * the same mutual-exclusivity rule as colour theming.
     */
    public function test_add_slot_rejects_iscontainer_with_presentation_submission(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $this->expectException(\invalid_parameter_exception::class);
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 10:00:00'),
            $submissionid,
            null,
            null,
            true
        );
    }

    /**
     * add_slot() rejects a non-null roomnameoverride together with a non-null
     * submissionid -- roomnameoverride only ever applies to a span block.
     */
    public function test_add_slot_rejects_roomnameoverride_with_presentation_submission(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $this->expectException(\invalid_parameter_exception::class);
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 10:00:00'),
            $submissionid,
            null,
            null,
            false,
            'Exhibit Hall'
        );
    }

    /**
     * update_span_block() edits a span block's label/colour/time/room-range in place.
     */
    public function test_update_span_block_edits_in_place(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $room1 = api::add_room((int) $confscheduler->id, 'A');
        $room2 = api::add_room((int) $confscheduler->id, 'B');

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$room1],
            strtotime('2026-09-01 12:00:00'),
            strtotime('2026-09-01 13:00:00'),
            null,
            'Lunch',
            '#3366cc'
        );

        api::update_span_block(
            $slotid,
            'Plenary',
            '#ff0000',
            [$room1, $room2],
            strtotime('2026-09-01 14:00:00'),
            strtotime('2026-09-01 15:00:00')
        );

        $slot = $DB->get_record('confscheduler_slot', ['id' => $slotid]);
        $this->assertSame('Plenary', $slot->label);
        $this->assertSame('#ff0000', $slot->colour);
        $this->assertEquals(strtotime('2026-09-01 14:00:00'), (int) $slot->starttime);
        $this->assertEquals(strtotime('2026-09-01 15:00:00'), (int) $slot->endtime);
        $this->assertSame(2, $DB->count_records('confscheduler_slotroom', ['slotid' => $slotid]));
    }

    /**
     * update_span_block() applies the same conference-bounds check as add_slot()/
     * update_slot() (moodle-reviewer caught this endpoint bypassing it entirely --
     * the "edit span block" pencil modal lets an organiser type an arbitrary new
     * time range, which must still be rejected if it falls outside the conference
     * dates, exactly like a dragged reschedule already is).
     */
    public function test_update_span_block_rejects_reschedule_outside_conference_range(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $DB->set_field('confscheduler', 'conferencestart', strtotime('2026-09-01 09:00:00'), ['id' => $confscheduler->id]);
        $DB->set_field('confscheduler', 'conferenceend', strtotime('2026-09-01 17:00:00'), ['id' => $confscheduler->id]);
        $room1 = api::add_room((int) $confscheduler->id, 'A');

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$room1],
            strtotime('2026-09-01 12:00:00'),
            strtotime('2026-09-01 13:00:00'),
            null,
            'Lunch',
            '#3366cc'
        );

        $this->expectException(\moodle_exception::class);
        api::update_span_block(
            $slotid,
            'Lunch',
            '#3366cc',
            [$room1],
            strtotime('2026-09-01 17:30:00'),
            strtotime('2026-09-01 18:00:00')
        );
    }

    /**
     * update_span_block() rejects an invalid hex colour.
     */
    public function test_update_span_block_rejects_invalid_colour(): void {
        $this->resetAfterTest();

        [$confscheduler] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 12:00:00'),
            strtotime('2026-09-01 13:00:00'),
            null,
            'Lunch'
        );

        $this->expectException(\invalid_parameter_exception::class);
        api::update_span_block(
            $slotid,
            'Lunch',
            'nope',
            [$roomid],
            strtotime('2026-09-01 12:00:00'),
            strtotime('2026-09-01 13:00:00')
        );
    }

    /**
     * update_span_block() refuses to operate on a presentation slot (submissionid
     * non-null): colour/label editing is scoped to span blocks only.
     */
    public function test_update_span_block_rejects_presentation_slot(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);
        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );

        $this->expectException(\moodle_exception::class);
        api::update_span_block(
            $slotid,
            'Not allowed',
            null,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00')
        );
    }

    /**
     * Directly inserts a presentation slot nested inside a container, as a
     * stand-in for Task 4's api::add_presentation_to_container() (which does
     * not exist yet at the time this task was implemented). A child row has
     * no confscheduler_slotroom rows of its own and shares its container's
     * starttime/endtime, matching the schema doc on confscheduler_slot.parentslotid.
     *
     * @param int $containerid The container confscheduler_slot id
     * @param int $submissionid The confsubmissions_submission id
     * @param int $starttime Unix timestamp, matching the container's
     * @param int $endtime Unix timestamp, matching the container's
     * @return int The new child confscheduler_slot id
     */
    protected function insert_child_slot_directly(
        int $containerid,
        int $submissionid,
        int $starttime,
        int $endtime
    ): int {
        global $DB;

        $container = $DB->get_record('confscheduler_slot', ['id' => $containerid], '*', MUST_EXIST);
        $now = time();

        return (int) $DB->insert_record('confscheduler_slot', (object) [
            'confscheduler' => $container->confscheduler,
            'submissionid'  => $submissionid,
            'parentslotid'  => $containerid,
            'starttime'     => $starttime,
            'endtime'       => $endtime,
            'timecreated'   => $now,
            'timemodified'  => $now,
        ]);
    }

    /**
     * update_span_block() persists iscontainer/roomnameoverride and cascades its
     * new start/end time to every existing child.
     */
    public function test_update_span_block_cascades_time_to_children(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $containerid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true
        );
        $childid = $this->insert_child_slot_directly(
            $containerid,
            $submissionid,
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00')
        );

        api::update_span_block(
            $containerid,
            'Poster Session',
            null,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 12:00:00'),
            true,
            'Exhibit Hall'
        );

        $container = $DB->get_record('confscheduler_slot', ['id' => $containerid], '*', MUST_EXIST);
        $this->assertSame('Exhibit Hall', $container->roomnameoverride);

        $child = $DB->get_record('confscheduler_slot', ['id' => $childid], '*', MUST_EXIST);
        $this->assertEquals(strtotime('2026-09-01 10:00:00'), (int) $child->starttime);
        $this->assertEquals(strtotime('2026-09-01 12:00:00'), (int) $child->endtime);
    }

    /**
     * update_span_block() refuses to turn iscontainer off while children still
     * exist, rather than silently orphaning them.
     */
    public function test_update_span_block_rejects_disabling_container_with_children(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $containerid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true
        );
        $this->insert_child_slot_directly(
            $containerid,
            $submissionid,
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00')
        );

        $this->expectException(\moodle_exception::class);
        api::update_span_block(
            $containerid,
            'Poster Session',
            null,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            false
        );
    }

    /**
     * update_slot() (the plain drag/resize path every slot type goes through)
     * also cascades a container's new time to its children.
     */
    public function test_update_slot_cascades_time_to_children_when_container(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $containerid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true
        );
        $childid = $this->insert_child_slot_directly(
            $containerid,
            $submissionid,
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00')
        );

        api::update_slot(
            $containerid,
            [$roomid],
            strtotime('2026-09-01 13:00:00'),
            strtotime('2026-09-01 15:00:00')
        );

        $child = $DB->get_record('confscheduler_slot', ['id' => $childid], '*', MUST_EXIST);
        $this->assertEquals(strtotime('2026-09-01 13:00:00'), (int) $child->starttime);
        $this->assertEquals(strtotime('2026-09-01 15:00:00'), (int) $child->endtime);
    }

    /**
     * update_slot() reschedules a slot and excludes the slot's own current
     * confscheduler_slotroom rows from the overlap/SnapGap check against itself.
     */
    public function test_update_slot_reschedules_and_excludes_self(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );

        // Moving the slot by 15 minutes would overlap ITSELF if the exclusion were
        // broken; it must succeed cleanly instead.
        api::update_slot(
            $slotid,
            [$roomid],
            strtotime('2026-09-01 10:15:00'),
            strtotime('2026-09-01 10:45:00')
        );

        global $DB;
        $slot = $DB->get_record('confscheduler_slot', ['id' => $slotid]);
        $this->assertEquals(strtotime('2026-09-01 10:15:00'), (int) $slot->starttime);
        $this->assertEquals(strtotime('2026-09-01 10:45:00'), (int) $slot->endtime);
    }

    /**
     * update_slot() still rejects a genuine overlap against a DIFFERENT slot.
     */
    public function test_update_slot_rejects_overlap_with_other_slot(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $first = $this->create_accepted_submission($confsubmissions, $confprogram, 'First Talk');
        $second = $this->create_accepted_submission($confsubmissions, $confprogram, 'Second Talk');

        $firstslotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $first
        );
        $secondslotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 11:00:00'),
            strtotime('2026-09-01 11:30:00'),
            $second
        );

        $this->expectException(\moodle_exception::class);
        api::update_slot($secondslotid, [$roomid], strtotime('2026-09-01 10:15:00'), strtotime('2026-09-01 10:45:00'));
        // Avoid an unused-variable warning; $firstslotid establishes the conflicting fixture.
        $this->assertGreaterThan(0, $firstslotid);
    }

    /**
     * delete_slot() removes both the slot and its confscheduler_slotroom rows.
     */
    public function test_delete_slot_removes_slot_and_slotroom_rows(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );

        api::delete_slot($slotid);

        $this->assertFalse($DB->record_exists('confscheduler_slot', ['id' => $slotid]));
        $this->assertFalse($DB->record_exists('confscheduler_slotroom', ['slotid' => $slotid]));
    }

    /**
     * delete_slot() cascades to every child nested inside a container, removing
     * their slotroom rows too (they have none, but the call must still be safe).
     */
    public function test_delete_slot_cascades_to_container_children(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $first = $this->create_accepted_submission($confsubmissions, $confprogram, 'First Poster');
        $second = $this->create_accepted_submission($confsubmissions, $confprogram, 'Second Poster');

        $containerid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true
        );
        $firstchild = api::add_presentation_to_container((int) $confscheduler->id, $containerid, $first);
        $secondchild = api::add_presentation_to_container((int) $confscheduler->id, $containerid, $second);

        api::delete_slot($containerid);

        $this->assertFalse($DB->record_exists('confscheduler_slot', ['id' => $containerid]));
        $this->assertFalse($DB->record_exists('confscheduler_slot', ['id' => $firstchild]));
        $this->assertFalse($DB->record_exists('confscheduler_slot', ['id' => $secondchild]));
    }

    /**
     * add_presentation_to_container() nests a presentation inside a container,
     * copying the container's own time, with no confscheduler_slotroom rows of
     * its own (the data-shape exemption from the overlap check).
     */
    public function test_add_presentation_to_container_creates_child(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $containerid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true
        );

        $childid = api::add_presentation_to_container((int) $confscheduler->id, $containerid, $submissionid);

        $child = $DB->get_record('confscheduler_slot', ['id' => $childid], '*', MUST_EXIST);
        $this->assertSame($submissionid, (int) $child->submissionid);
        $this->assertSame($containerid, (int) $child->parentslotid);
        $this->assertEquals(strtotime('2026-09-01 09:00:00'), (int) $child->starttime);
        $this->assertEquals(strtotime('2026-09-01 11:00:00'), (int) $child->endtime);
        $this->assertFalse($DB->record_exists('confscheduler_slotroom', ['slotid' => $childid]));
    }

    /**
     * Two children of the same container never conflict with each other, and a
     * child never conflicts with another normally-scheduled slot in one of the
     * container's own rooms -- both because a child has no confscheduler_slotroom
     * rows at all, so validate_placement() (never called for a child anyway) is
     * moot.
     */
    public function test_add_presentation_to_container_no_overlap_check_between_children(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $first = $this->create_accepted_submission($confsubmissions, $confprogram, 'First Poster');
        $second = $this->create_accepted_submission($confsubmissions, $confprogram, 'Second Poster');

        $containerid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true
        );

        $firstchild = api::add_presentation_to_container((int) $confscheduler->id, $containerid, $first);
        $secondchild = api::add_presentation_to_container((int) $confscheduler->id, $containerid, $second);

        $this->assertGreaterThan(0, $firstchild);
        $this->assertGreaterThan(0, $secondchild);
    }

    /**
     * add_presentation_to_container() refuses a target slot that is not a
     * container (a plain span block, or a normal presentation slot).
     */
    public function test_add_presentation_to_container_rejects_non_container_target(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $plainspanid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Lunch'
        );

        $this->expectException(\moodle_exception::class);
        api::add_presentation_to_container((int) $confscheduler->id, $plainspanid, $submissionid);
    }

    /**
     * add_presentation_to_container() refuses a submission already scheduled
     * elsewhere in this instance (a normal slot, or another container).
     */
    public function test_add_presentation_to_container_rejects_already_scheduled_submission(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 09:30:00'),
            $submissionid
        );

        $containerid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 12:00:00'),
            strtotime('2026-09-01 13:00:00'),
            null,
            'Poster Session',
            null,
            true
        );

        $this->expectException(\moodle_exception::class);
        api::add_presentation_to_container((int) $confscheduler->id, $containerid, $submissionid);
    }

    /**
     * add_presentation_to_container() still enforces the same chain-of-custody
     * check as add_slot() -- a submission that hasn't been accepted cannot be
     * nested into a container either.
     */
    public function test_add_presentation_to_container_rejects_unaccepted_submission(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);
        $DB->delete_records('confprogram_decision', ['submissionid' => $submissionid]);

        $containerid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true
        );

        $this->expectException(\moodle_exception::class);
        api::add_presentation_to_container((int) $confscheduler->id, $containerid, $submissionid);
    }

    /**
     * assert_submission_belongs_to_instance() is a public pass-through to the
     * same chain-of-custody check add_slot() performs, for callers (the
     * favourite-toggle external function) that need to assert it without
     * scheduling anything.
     */
    public function test_assert_submission_belongs_to_instance(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        // Does not throw.
        api::assert_submission_belongs_to_instance((int) $confscheduler->id, $submissionid);

        $unaccepted = $this->create_accepted_submission($confsubmissions, $confprogram);
        global $DB;
        $DB->delete_records('confprogram_decision', ['submissionid' => $unaccepted]);

        $this->expectException(\moodle_exception::class);
        api::assert_submission_belongs_to_instance((int) $confscheduler->id, $unaccepted);
    }

    /**
     * get_schedule_for_submission() returns null when the submission has no
     * confscheduler_slot row at all.
     */
    public function test_get_schedule_for_submission_returns_null_when_unscheduled(): void {
        $this->resetAfterTest();

        $this->create_confscheduler();

        $this->assertNull(api::get_schedule_for_submission(999999));
    }

    /**
     * get_schedule_for_submission() returns the correct
     * array{starttime, endtime, room} shape for a submission scheduled into a
     * single room, built from a room + slot + slotroom row inserted directly
     * via $DB (i.e. without going through api::add_slot()), matching the
     * exact contract \mod_confprogram\local\schedule_info relies on.
     */
    public function test_get_schedule_for_submission_single_room(): void {
        global $DB;

        $this->resetAfterTest();

        $confschedulerid = $this->create_confscheduler();
        $submissionid = 42;

        $roomid = $DB->insert_record('confscheduler_room', (object) [
            'confscheduler' => $confschedulerid,
            'name'          => 'Main Hall',
            'sortorder'     => 0,
            'colour'        => '#3366cc',
        ]);

        $starttime = strtotime('2026-09-01 10:00:00');
        $endtime = strtotime('2026-09-01 10:30:00');
        $slotid = $DB->insert_record('confscheduler_slot', (object) [
            'confscheduler' => $confschedulerid,
            'submissionid'  => $submissionid,
            'label'         => null,
            'starttime'     => $starttime,
            'endtime'       => $endtime,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ]);

        $DB->insert_record('confscheduler_slotroom', (object) [
            'slotid' => $slotid,
            'roomid' => $roomid,
        ]);

        $schedule = api::get_schedule_for_submission($submissionid);

        $this->assertIsArray($schedule);
        $this->assertArrayHasKey('starttime', $schedule);
        $this->assertArrayHasKey('endtime', $schedule);
        $this->assertArrayHasKey('room', $schedule);
        $this->assertSame($starttime, $schedule['starttime']);
        $this->assertSame($endtime, $schedule['endtime']);
        $this->assertSame('Main Hall', $schedule['room']);
    }

    /**
     * get_schedule_for_submission() returns a comma-joined room name string,
     * in sortorder, when a slot spans multiple rooms (a column-spanning block
     * such as a plenary or lunch).
     */
    public function test_get_schedule_for_submission_multi_room_spanning_block(): void {
        global $DB;

        $this->resetAfterTest();

        $confschedulerid = $this->create_confscheduler();
        $submissionid = 43;

        $room1 = $DB->insert_record('confscheduler_room', (object) [
            'confscheduler' => $confschedulerid,
            'name'          => 'Main Hall',
            'sortorder'     => 0,
            'colour'        => null,
        ]);
        $room2 = $DB->insert_record('confscheduler_room', (object) [
            'confscheduler' => $confschedulerid,
            'name'          => 'Room B',
            'sortorder'     => 1,
            'colour'        => null,
        ]);

        $starttime = strtotime('2026-09-01 12:00:00');
        $endtime = strtotime('2026-09-01 13:00:00');
        $slotid = $DB->insert_record('confscheduler_slot', (object) [
            'confscheduler' => $confschedulerid,
            'submissionid'  => $submissionid,
            'label'         => null,
            'starttime'     => $starttime,
            'endtime'       => $endtime,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ]);

        // Inserted out of sortorder to prove get_schedule_for_submission() orders by
        // r.sortorder, not by insertion/id order.
        $DB->insert_record('confscheduler_slotroom', (object) ['slotid' => $slotid, 'roomid' => $room2]);
        $DB->insert_record('confscheduler_slotroom', (object) ['slotid' => $slotid, 'roomid' => $room1]);

        $schedule = api::get_schedule_for_submission($submissionid);

        $this->assertIsArray($schedule);
        $this->assertSame($starttime, $schedule['starttime']);
        $this->assertSame($endtime, $schedule['endtime']);
        $this->assertSame('Main Hall, Room B', $schedule['room']);
    }

    /**
     * get_schedule_for_submission() resolves a container CHILD's effective
     * room(s) and time by following parentslotid to the container -- this is
     * the cross-plugin contract mod_confprogram/mod_confcheckin rely on.
     */
    public function test_get_schedule_for_submission_resolves_container_child(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $room1 = api::add_room((int) $confscheduler->id, 'Main Hall');
        $room2 = api::add_room((int) $confscheduler->id, 'Room B');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $containerid = api::add_slot(
            (int) $confscheduler->id,
            [$room1, $room2],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true
        );
        api::add_presentation_to_container((int) $confscheduler->id, $containerid, $submissionid);

        $schedule = api::get_schedule_for_submission($submissionid);

        $this->assertIsArray($schedule);
        $this->assertEquals(strtotime('2026-09-01 09:00:00'), $schedule['starttime']);
        $this->assertEquals(strtotime('2026-09-01 11:00:00'), $schedule['endtime']);
        $this->assertSame('Main Hall, Room B', $schedule['room']);
    }

    /**
     * get_schedule_for_submission() prefers the container's roomnameoverride,
     * when set, over the joined real room names -- for the container itself
     * AND for every child nested inside it.
     */
    public function test_get_schedule_for_submission_prefers_container_roomnameoverride(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $containerid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 11:00:00'),
            null,
            'Poster Session',
            null,
            true,
            'Exhibit Hall'
        );
        api::add_presentation_to_container((int) $confscheduler->id, $containerid, $submissionid);

        $schedule = api::get_schedule_for_submission($submissionid);

        $this->assertSame('Exhibit Hall', $schedule['room']);
    }

    /**
     * The full \mod_confprogram\local\schedule_info integration contract works
     * end-to-end once mod_confscheduler (this plugin) is installed: it no longer
     * degrades to null, and correctly delegates to
     * \mod_confscheduler\api::get_schedule_for_submission().
     */
    public function test_confprogram_schedule_info_integration(): void {
        global $DB;

        $this->resetAfterTest();

        $confschedulerid = $this->create_confscheduler();
        $submissionid = 44;

        $roomid = $DB->insert_record('confscheduler_room', (object) [
            'confscheduler' => $confschedulerid,
            'name'          => 'Main Hall',
            'sortorder'     => 0,
            'colour'        => null,
        ]);
        $starttime = strtotime('2026-09-01 14:00:00');
        $endtime = strtotime('2026-09-01 14:45:00');
        $slotid = $DB->insert_record('confscheduler_slot', (object) [
            'confscheduler' => $confschedulerid,
            'submissionid'  => $submissionid,
            'label'         => null,
            'starttime'     => $starttime,
            'endtime'       => $endtime,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ]);
        $DB->insert_record('confscheduler_slotroom', (object) ['slotid' => $slotid, 'roomid' => $roomid]);

        $this->assertNotNull(\core_component::get_component_directory('mod_confscheduler'));
        $this->assertTrue(class_exists('\mod_confscheduler\api'));

        $schedule = \mod_confprogram\local\schedule_info::get_for_submission($submissionid);

        $this->assertIsArray($schedule);
        $this->assertSame($starttime, $schedule['starttime']);
        $this->assertSame('Main Hall', $schedule['room']);
    }

    /**
     * set_gap_minutes() updates confscheduler.gapminutes and rejects a negative value.
     * Revision round 1 follow-up (2026-07-04): this is the write path behind the quick
     * SnapGap control at the top of the schedule grid, which replaced a mod_form.php
     * field.
     */
    public function test_set_gap_minutes(): void {
        $this->resetAfterTest();
        global $DB;

        [$confscheduler] = $this->create_full_fixture();

        api::set_gap_minutes((int) $confscheduler->id, 15);
        $this->assertEquals(15, $DB->get_field('confscheduler', 'gapminutes', ['id' => $confscheduler->id]));

        api::set_gap_minutes((int) $confscheduler->id, 0);
        $this->assertEquals(0, $DB->get_field('confscheduler', 'gapminutes', ['id' => $confscheduler->id]));

        $this->expectException(\invalid_parameter_exception::class);
        api::set_gap_minutes((int) $confscheduler->id, -1);
    }

    /**
     * set_pxperhour() updates confscheduler.pxperhour and rejects an out-of-range value.
     * User feedback (2026-07-05): this is the write path behind the quick row-height
     * control at the top of the schedule grid.
     */
    public function test_set_pxperhour(): void {
        $this->resetAfterTest();
        global $DB;

        [$confscheduler] = $this->create_full_fixture();

        api::set_pxperhour((int) $confscheduler->id, 200);
        $this->assertEquals(200, $DB->get_field('confscheduler', 'pxperhour', ['id' => $confscheduler->id]));

        api::set_pxperhour((int) $confscheduler->id, api::MIN_PX_PER_HOUR);
        $this->assertEquals(api::MIN_PX_PER_HOUR, $DB->get_field('confscheduler', 'pxperhour', ['id' => $confscheduler->id]));

        api::set_pxperhour((int) $confscheduler->id, api::MAX_PX_PER_HOUR);
        $this->assertEquals(api::MAX_PX_PER_HOUR, $DB->get_field('confscheduler', 'pxperhour', ['id' => $confscheduler->id]));

        $this->expectException(\invalid_parameter_exception::class);
        api::set_pxperhour((int) $confscheduler->id, api::MIN_PX_PER_HOUR - 1);
    }

    /**
     * get_last_viewed_day()/set_last_viewed_day() round-trip a per-user, per-instance
     * day preference (user request, 2026-07-07), returning null when never set, and
     * are scoped per confscheduler instance -- two different instances (or two
     * different users on the same instance) never see each other's value.
     */
    public function test_get_and_set_last_viewed_day(): void {
        $this->resetAfterTest();

        $confschedulerid1 = $this->create_confscheduler();
        $confschedulerid2 = $this->create_confscheduler();
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();

        $this->assertNull(api::get_last_viewed_day($confschedulerid1, (int) $user1->id));

        api::set_last_viewed_day($confschedulerid1, (int) $user1->id, '2026-08-15');
        $this->assertSame('2026-08-15', api::get_last_viewed_day($confschedulerid1, (int) $user1->id));

        // A different user on the same instance is unaffected.
        $this->assertNull(api::get_last_viewed_day($confschedulerid1, (int) $user2->id));

        // The same user on a DIFFERENT instance is also unaffected.
        $this->assertNull(api::get_last_viewed_day($confschedulerid2, (int) $user1->id));

        // The string 'all' is a valid value too (the All days view).
        api::set_last_viewed_day($confschedulerid1, (int) $user1->id, 'all');
        $this->assertSame('all', api::get_last_viewed_day($confschedulerid1, (int) $user1->id));

        $this->expectException(\invalid_parameter_exception::class);
        api::set_last_viewed_day($confschedulerid1, (int) $user1->id, 'not-a-day');
    }

    /**
     * add_slot() rejects a submission that is already scheduled anywhere in the
     * same instance -- the same guard add_presentation_to_container() has always
     * had, closing the drag-scheduling double-schedule hole (FABLE.md review,
     * 2026-07-09: two organisers, or one stale second tab, could otherwise
     * schedule the same talk twice, after which get_schedule_for_submission()
     * silently returned only the earlier slot).
     */
    public function test_add_slot_rejects_already_scheduled_submission(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $roomid2 = api::add_room((int) $confscheduler->id, 'Room B');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 09:00:00'),
            strtotime('2026-09-01 09:30:00'),
            $submissionid
        );

        // A different time AND room -- validate_placement() alone would accept it.
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:alreadyscheduled', 'mod_confscheduler'));
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid2],
            strtotime('2026-09-01 14:00:00'),
            strtotime('2026-09-01 14:30:00'),
            $submissionid
        );
    }

    /**
     * update_slot() refuses to operate on a presentation nested inside a
     * container: a child has no slotroom rows and its times mirror its
     * container, so rescheduling it directly would corrupt that invariant
     * (phantom slotroom rows, orphaned on the container's next edit) --
     * children move only with their container (FABLE.md review, 2026-07-09:
     * the edit UI never offers this, but the AJAX endpoint accepts any slot
     * id in the instance).
     */
    public function test_update_slot_rejects_container_child(): void {
        global $DB;
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_full_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $submissionid = $this->create_accepted_submission($confsubmissions, $confprogram);

        $containerid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 12:00:00'),
            strtotime('2026-09-01 13:00:00'),
            null,
            'Poster Session',
            null,
            true
        );
        $childid = api::add_presentation_to_container((int) $confscheduler->id, $containerid, $submissionid);

        try {
            api::update_slot($childid, [$roomid], strtotime('2026-09-01 15:00:00'), strtotime('2026-09-01 15:30:00'));
            $this->fail('update_slot() must reject a container child');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString(
                get_string('error:cannotreschedulechild', 'mod_confscheduler'),
                $e->getMessage()
            );
        }

        // The invariant held: no slotroom rows appeared, times still mirror the container.
        $this->assertFalse($DB->record_exists('confscheduler_slotroom', ['slotid' => $childid]));
        $child = $DB->get_record('confscheduler_slot', ['id' => $childid]);
        $this->assertSame(strtotime('2026-09-01 12:00:00'), (int) $child->starttime);
        $this->assertSame(strtotime('2026-09-01 13:00:00'), (int) $child->endtime);
    }

    /**
     * clean_restored_room() drops values the api would reject (audit F3) and keeps
     * valid ones.
     */
    public function test_clean_restored_room(): void {
        $bad = api::clean_restored_room((object) [
            'name'      => 'Hall <script>x</script>',
            'sortorder' => '3',
            'colour'    => 'red;x',
            'capacity'  => '-5',
        ]);
        $this->assertStringNotContainsString('<script>', $bad->name);
        $this->assertSame(3, $bad->sortorder);
        $this->assertNull($bad->colour);
        $this->assertNull($bad->capacity);

        $good = api::clean_restored_room((object) [
            'name'      => 'Main Hall',
            'sortorder' => 0,
            'colour'    => '#3366cc',
            'capacity'  => '120',
        ]);
        $this->assertSame('Main Hall', $good->name);
        $this->assertSame('#3366cc', $good->colour);
        $this->assertSame(120, $good->capacity);

        $unlimited = api::clean_restored_room((object) ['name' => 'Room B', 'sortorder' => 1, 'colour' => null,
            'capacity' => null]);
        $this->assertNull($unlimited->colour);
        $this->assertNull($unlimited->capacity);
    }

    /**
     * clean_restored_slot() drops values the api would reject (audit F3) and keeps
     * valid ones.
     */
    public function test_clean_restored_slot(): void {
        $bad = api::clean_restored_slot((object) [
            'label'            => 'Lunch <b>now</b>',
            'roomnameoverride' => '<i>Foyer</i>',
            'colour'           => '#zzzzzz',
            'iscontainer'      => '7',
            'childtextalign'   => 'x-y',
            'childtextvalign'  => 'sideways',
        ]);
        $this->assertSame('Lunch now', $bad->label);
        $this->assertSame('Foyer', $bad->roomnameoverride);
        $this->assertNull($bad->colour);
        $this->assertSame(1, $bad->iscontainer);
        $this->assertSame('left', $bad->childtextalign);
        $this->assertSame('top', $bad->childtextvalign);

        $good = api::clean_restored_slot((object) [
            'label'            => null,
            'roomnameoverride' => null,
            'colour'           => '#AABBCC',
            'iscontainer'      => 0,
            'childtextalign'   => 'center',
            'childtextvalign'  => 'bottom',
        ]);
        $this->assertNull($good->label);
        $this->assertNull($good->roomnameoverride);
        $this->assertSame('#AABBCC', $good->colour);
        $this->assertSame(0, $good->iscontainer);
        $this->assertSame('center', $good->childtextalign);
        $this->assertSame('bottom', $good->childtextvalign);
    }

    /**
     * clean_restored_notiftemplate() keeps every known body format and turns only an
     * unknown one into FORMAT_HTML (2026-12-13: the FORMAT_* constants are strings, so the
     * strict in_array() against an int never matched and every restored template became
     * HTML, which would send a plain-text template's text unescaped).
     */
    public function test_clean_restored_notiftemplate_keeps_known_formats(): void {
        foreach ([FORMAT_MOODLE, FORMAT_HTML, FORMAT_PLAIN, FORMAT_MARKDOWN] as $format) {
            $data = api::clean_restored_notiftemplate((object) [
                'notiftype'  => 'scheduled',
                'subject'    => 'Subject',
                'bodyformat' => $format,
            ]);
            $this->assertSame((int) $format, $data->bodyformat);
        }
        $unknown = api::clean_restored_notiftemplate((object) ['notiftype' => 'scheduled', 'bodyformat' => '99']);
        $this->assertSame((int) FORMAT_HTML, $unknown->bodyformat);
    }

    /**
     * Room names, span-block labels and room-name overrides over the columns' 255
     * characters are refused by the api with invalid_parameter_exception, the same as
     * any other bad value, instead of failing in the database write; 255 characters,
     * multi-byte ones included, still fit (2026-12-05 preflight, 1d: the limit was
     * enforced only by the browser's maxlength).
     */
    public function test_text_fields_over_255_characters_are_rejected(): void {
        $this->resetAfterTest();

        $confschedulerid = $this->create_confscheduler();
        $fits = str_repeat('あ', 255);
        $toolong = str_repeat('a', 256);
        $start = make_timestamp(2026, 7, 10, 9, 0);

        $roomid = api::add_room($confschedulerid, $fits);
        $slotid = api::add_slot($confschedulerid, [$roomid], $start, $start + HOURSECS, null, $fits, null, false, $fits);
        $this->assertGreaterThan(0, $slotid);

        $calls = [
            'add_room'           => fn() => api::add_room($confschedulerid, $toolong),
            'update_room'        => fn() => api::update_room($roomid, $toolong, null, null),
            'add_slot label'     => fn() => api::add_slot(
                $confschedulerid,
                [$roomid],
                $start + 2 * HOURSECS,
                $start + 3 * HOURSECS,
                null,
                $toolong
            ),
            'add_slot override'  => fn() => api::add_slot(
                $confschedulerid,
                [$roomid],
                $start + 4 * HOURSECS,
                $start + 5 * HOURSECS,
                null,
                'Lunch',
                null,
                false,
                $toolong
            ),
            'update_span_block'  => fn() => api::update_span_block(
                $slotid,
                $toolong,
                null,
                [$roomid],
                $start,
                $start + HOURSECS
            ),
            'update_span_block override' => fn() => api::update_span_block(
                $slotid,
                'Lunch',
                null,
                [$roomid],
                $start,
                $start + HOURSECS,
                false,
                $toolong
            ),
        ];
        foreach ($calls as $name => $call) {
            try {
                $call();
                $this->fail("$name accepted a 256-character value");
            } catch (\invalid_parameter_exception $e) {
                $this->assertStringContainsString('255', $e->getMessage(), $name);
            }
        }
    }
}
