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

namespace mod_confscheduler\local;

use advanced_testcase;
use mod_confscheduler\api;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for \mod_confscheduler\local\notifier and its manually-triggered,
 * change-tracked hook points in \mod_confscheduler\api
 * (get_pending_notification_slots(), count_pending_notifications(),
 * send_pending_notifications()).
 *
 * @package    mod_confscheduler
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(notifier::class)]
#[CoversClass(api::class)]
final class notifier_test extends advanced_testcase {
    /**
     * Creates a confscheduler instance (with its confprogram/confsubmissions
     * dependencies) and returns the pieces every test below needs.
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: \stdClass} [$confscheduler, $confprogram, $confsubmissions]
     */
    private function create_fixture(): array {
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
        // The notificationsenabled setting defaults to 0 (2026-07-09) -- explicitly enable it here
        // since most tests below exercise actual sending; the tests that specifically
        // cover the disabled case toggle it back off themselves.
        $DB->set_field('confscheduler', 'notificationsenabled', 1, ['id' => $confschedulerrecord->id]);
        $confscheduler = $DB->get_record('confscheduler', ['id' => $confschedulerrecord->id], '*', MUST_EXIST);

        return [$confscheduler, $confprogram, $confsubmissions];
    }

    /**
     * Creates an accepted submission with a real (userid-backed) speaker.
     *
     * @param \stdClass $confsubmissions The confsubmissions instance record
     * @param \stdClass $confprogram The confprogram instance record
     * @param \stdClass $speaker The speaker's user record
     * @return int The confsubmissions_submission id
     */
    private function create_accepted_submission_with_speaker(
        \stdClass $confsubmissions,
        \stdClass $confprogram,
        \stdClass $speaker
    ): int {
        global $DB;

        $submissionid = (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => $speaker->id,
            'title'           => 'A Test Talk',
            'abstract'        => 'Abstract text',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);
        \mod_confsubmissions\api::sync_speakers($submissionid, [['userid' => $speaker->id]]);

        $decider = $this->getDataGenerator()->create_user();
        \mod_confprogram\api::record_decision((int) $confprogram->id, $submissionid, 'accept', 1, (int) $decider->id);

        return $submissionid;
    }

    /**
     * render() substitutes every recognised placeholder and drops (replaces with '')
     * any placeholder not present in the context.
     */
    public function test_render_substitutes_known_and_drops_unknown_placeholders(): void {
        $this->assertSame(
            'Room: Main Hall, note: .',
            notifier::render('Room: [[roomnames]], note: [[doesnotexist]].', ['roomnames' => 'Main Hall'])
        );
    }

    /**
     * get_template() falls back to default_template() when no
     * confscheduler_notiftemplate row exists, and uses the configured row once one
     * does.
     */
    public function test_get_template_falls_back_to_default(): void {
        $this->resetAfterTest();
        global $DB;

        [$confscheduler] = $this->create_fixture();

        $default = notifier::default_template();
        $template = notifier::get_template((int) $confscheduler->id);
        $this->assertSame($default['subject'], $template['subject']);

        $DB->insert_record('confscheduler_notiftemplate', (object) [
            'confscheduler' => $confscheduler->id,
            'notiftype'     => 'scheduled',
            'subject'       => 'Custom subject [[roomnames]]',
            'body'          => 'Custom body',
            'bodyformat'    => FORMAT_HTML,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ]);

        $template = notifier::get_template((int) $confscheduler->id);
        $this->assertSame('Custom subject [[roomnames]]', $template['subject']);
    }

    /**
     * A newly-scheduled presentation slot has a pending (never notified) change,
     * and send_pending_notifications() notifies its speaker and marks it notified.
     */
    public function test_send_pending_notifications_sends_and_marks_notified(): void {
        $this->resetAfterTest();
        global $DB;

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_fixture();
        $speaker = $this->getDataGenerator()->create_user();
        $submissionid = $this->create_accepted_submission_with_speaker($confsubmissions, $confprogram, $speaker);
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );

        $this->assertSame(1, api::count_pending_notifications((int) $confscheduler->id));

        $sink = $this->redirectMessages();
        $sent = api::send_pending_notifications((int) $confscheduler->id);
        $messages = $sink->get_messages_by_component_and_type('mod_confscheduler', 'scheduleupdated');

        $this->assertSame(1, $sent);
        $this->assertCount(1, $messages);
        $message = reset($messages);
        $this->assertSame((int) $speaker->id, (int) $message->useridto);

        $this->assertGreaterThan(0, (int) $DB->get_field('confscheduler_slot', 'notifiedtime', ['id' => $slotid]));
        $this->assertSame(0, api::count_pending_notifications((int) $confscheduler->id));
    }

    /**
     * The [[starttime]] and [[endtime]] placeholders are written in the RECIPIENT's
     * timezone, not the timezone of the organiser who pressed "Send notifications"
     * (2026-12-05 preflight, 6g: notifier.php formatted them with a bare userdate(),
     * which uses $USER's zone).
     */
    public function test_notification_times_use_the_recipients_timezone(): void {
        $this->resetAfterTest();
        global $CFG, $DB;
        $CFG->forcetimezone = '99';

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_fixture();
        $speaker = $this->getDataGenerator()->create_user(['timezone' => 'Europe/London']);
        $organiser = $this->getDataGenerator()->create_user(['timezone' => 'Asia/Tokyo']);
        $submissionid = $this->create_accepted_submission_with_speaker($confsubmissions, $confprogram, $speaker);
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        $start = 1783674000; // 2026-07-10 09:00 UTC: 10:00 in London, 18:00 in Tokyo.
        api::add_slot((int) $confscheduler->id, [$roomid], $start, $start + 30 * MINSECS, $submissionid);
        $DB->insert_record('confscheduler_notiftemplate', (object) [
            'confscheduler' => $confscheduler->id,
            'notiftype'     => 'scheduled',
            'subject'       => 'Starts [[starttime]], ends [[endtime]]',
            'body'          => 'Starts [[starttime]]',
            'bodyformat'    => FORMAT_PLAIN,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ]);

        $this->setUser($organiser);
        $sink = $this->redirectMessages();
        api::send_pending_notifications((int) $confscheduler->id);
        $messages = $sink->get_messages_by_component_and_type('mod_confscheduler', 'scheduleupdated');

        $this->assertCount(1, $messages);
        $expected = 'Starts ' . userdate($start, '', 'Europe/London') . ', ends '
            . userdate($start + 30 * MINSECS, '', 'Europe/London');
        $this->assertNotSame($expected, 'Starts ' . userdate($start, '', 'Asia/Tokyo') . ', ends '
            . userdate($start + 30 * MINSECS, '', 'Asia/Tokyo'));
        $this->assertSame($expected, reset($messages)->subject);
    }

    /**
     * A slot already notified with no scheduling change since is never re-sent,
     * per the explicit user request ("Do not send notifications to presentations
     * if the scheduling information has not changed").
     */
    public function test_send_pending_notifications_skips_unchanged_slot(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_fixture();
        $speaker = $this->getDataGenerator()->create_user();
        $submissionid = $this->create_accepted_submission_with_speaker($confsubmissions, $confprogram, $speaker);
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );

        $sink = $this->redirectMessages();
        api::send_pending_notifications((int) $confscheduler->id);
        $sink->clear();

        $sentagain = api::send_pending_notifications((int) $confscheduler->id);
        $this->assertSame(0, $sentagain);
        $this->assertCount(0, $sink->get_messages_by_component_and_type('mod_confscheduler', 'scheduleupdated'));
    }

    /**
     * Rescheduling an already-notified slot makes it pending again (timemodified
     * moves past notifiedtime), and it is re-sent on the next
     * send_pending_notifications() call.
     */
    public function test_reschedule_after_notify_makes_slot_pending_again(): void {
        $this->resetAfterTest();

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_fixture();
        $speaker = $this->getDataGenerator()->create_user();
        $submissionid = $this->create_accepted_submission_with_speaker($confsubmissions, $confprogram, $speaker);
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );

        $sink = $this->redirectMessages();
        api::send_pending_notifications((int) $confscheduler->id);
        $sink->clear();

        // Backdate notifiedtime: this and the reschedule below can otherwise land
        // within the same second, and notifiedtime < timemodified would then
        // (correctly, but unhelpfully for this test) be false.
        global $DB;
        $DB->set_field('confscheduler_slot', 'notifiedtime', time() - 60, ['id' => $slotid]);

        api::update_slot($slotid, [$roomid], strtotime('2026-09-01 11:00:00'), strtotime('2026-09-01 11:30:00'));

        $this->assertSame(1, api::count_pending_notifications((int) $confscheduler->id));

        $sent = api::send_pending_notifications((int) $confscheduler->id);
        $this->assertSame(1, $sent);
        $this->assertCount(1, $sink->get_messages_by_component_and_type('mod_confscheduler', 'scheduleupdated'));
    }

    /**
     * When an instance's notificationsenabled master switch (user request,
     * 2026-07-06) is off, send_pending_notifications() sends nothing and leaves
     * every slot pending (notifiedtime untouched) -- re-enabling and calling it
     * again then delivers them, since nothing was silently marked "notified"
     * while disabled.
     */
    public function test_master_switch_disables_sending_and_leaves_slots_pending(): void {
        $this->resetAfterTest();
        global $DB;

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_fixture();
        $DB->set_field('confscheduler', 'notificationsenabled', 0, ['id' => $confscheduler->id]);

        $speaker = $this->getDataGenerator()->create_user();
        $submissionid = $this->create_accepted_submission_with_speaker($confsubmissions, $confprogram, $speaker);
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );

        $sink = $this->redirectMessages();
        $sent = api::send_pending_notifications((int) $confscheduler->id);

        $this->assertSame(0, $sent);
        $this->assertCount(0, $sink->get_messages_by_component_and_type('mod_confscheduler', 'scheduleupdated'));
        $this->assertSame(0, (int) $DB->get_field('confscheduler_slot', 'notifiedtime', ['id' => $slotid]));
        $this->assertSame(1, api::count_pending_notifications((int) $confscheduler->id));

        $DB->set_field('confscheduler', 'notificationsenabled', 1, ['id' => $confscheduler->id]);
        $sent = api::send_pending_notifications((int) $confscheduler->id);

        $this->assertSame(1, $sent);
        $this->assertCount(1, $sink->get_messages_by_component_and_type('mod_confscheduler', 'scheduleupdated'));
    }

    /**
     * A column-spanning block (no submissionid) is never notifiable and never
     * counted as pending, regardless of how many times it changes.
     */
    public function test_span_block_never_counted_as_pending(): void {
        $this->resetAfterTest();

        [$confscheduler] = $this->create_fixture();
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 12:00:00'),
            strtotime('2026-09-01 13:00:00'),
            null,
            'Lunch'
        );

        $this->assertSame(0, api::count_pending_notifications((int) $confscheduler->id));
    }

    /**
     * dismiss_pending_notification() marks a slot notified WITHOUT sending
     * anything, dropping it out of get_pending_notification_slots()/
     * count_pending_notifications(), without touching the slot's own room/time/
     * submissionid fields (user request, 2026-07-09 -- pending_notifications.php).
     */
    public function test_dismiss_pending_notification(): void {
        $this->resetAfterTest();
        global $DB;

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_fixture();
        $speaker = $this->getDataGenerator()->create_user();
        $submissionid = $this->create_accepted_submission_with_speaker($confsubmissions, $confprogram, $speaker);
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');

        $slotid = api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );

        $this->assertSame(1, api::count_pending_notifications((int) $confscheduler->id));

        $before = $DB->get_record('confscheduler_slot', ['id' => $slotid]);
        $sink = $this->redirectMessages();
        api::dismiss_pending_notification((int) $confscheduler->id, $slotid);
        $after = $DB->get_record('confscheduler_slot', ['id' => $slotid]);

        $this->assertCount(0, $sink->get_messages_by_component_and_type('mod_confscheduler', 'scheduleupdated'));
        $this->assertGreaterThan(0, (int) $after->notifiedtime);
        $this->assertSame($before->starttime, $after->starttime);
        $this->assertSame($before->endtime, $after->endtime);
        $this->assertSame($before->submissionid, $after->submissionid);

        $this->assertSame(0, api::count_pending_notifications((int) $confscheduler->id));

        $sent = api::send_pending_notifications((int) $confscheduler->id);
        $this->assertSame(0, $sent);
    }

    /**
     * Schedules one talk by a speaker whose name holds HTML-special characters, stores the
     * given template (or none, for the default), sends, and returns the one message sent.
     *
     * @param string|null $body The template body, or null to use the default template
     * @param int $format The template's body format
     * @param string|null $title The talk title, or null to keep the helper's
     * @return \stdClass The message from the sink
     */
    private function send_with_template(?string $body, int $format, ?string $title = null): \stdClass {
        global $DB;

        [$confscheduler, $confprogram, $confsubmissions] = $this->create_fixture();
        $speaker = $this->getDataGenerator()->create_user(['firstname' => 'Pat', 'lastname' => "D'Arcy & Sons"]);
        $submissionid = $this->create_accepted_submission_with_speaker($confsubmissions, $confprogram, $speaker);
        if ($title !== null) {
            $DB->set_field('confsubmissions_submission', 'title', $title, ['id' => $submissionid]);
        }
        $roomid = api::add_room((int) $confscheduler->id, 'Main Hall');
        api::add_slot(
            (int) $confscheduler->id,
            [$roomid],
            strtotime('2026-09-01 10:00:00'),
            strtotime('2026-09-01 10:30:00'),
            $submissionid
        );
        if ($body !== null) {
            $DB->insert_record('confscheduler_notiftemplate', (object) [
                'confscheduler' => $confscheduler->id,
                'notiftype'     => 'scheduled',
                'subject'       => 'Update for [[fullname]]',
                'body'          => $body,
                'bodyformat'    => $format,
                'timecreated'   => time(),
                'timemodified'  => time(),
            ]);
        }

        $sink = $this->redirectMessages();
        api::send_pending_notifications((int) $confscheduler->id);
        $messages = $sink->get_messages_by_component_and_type('mod_confscheduler', 'scheduleupdated');
        $this->assertCount(1, $messages);
        return reset($messages);
    }

    /**
     * An HTML template is sent as HTML: its tags reach the email as tags, not as escaped
     * text, and a placeholder value is escaped exactly once in the body and left raw in
     * the plain-text subject (2026-12-13: the owner received an email showing literal
     * <p> and <div> tags, because FORMAT_HTML is the string '1' and the int format never
     * matched it with ===). The same test covers a second escaping bug: format_string()
     * hands back "&" as "&amp;" even with 'escape' => false, so the body showed "&amp;".
     */
    public function test_html_template_is_sent_as_html(): void {
        $this->resetAfterTest();

        $message = $this->send_with_template('<p>Hello [[fullname]]</p><div>[[roomnames]]</div>', (int) FORMAT_HTML);

        $this->assertStringContainsString('<p>Hello Pat D&#039;Arcy &amp; Sons</p>', $message->fullmessagehtml);
        $this->assertStringContainsString('<div>Main Hall</div>', $message->fullmessagehtml);
        $this->assertStringNotContainsString('&lt;p&gt;', $message->fullmessagehtml);
        $this->assertStringNotContainsString('&amp;amp;', $message->fullmessagehtml);
        $this->assertSame("Update for Pat D'Arcy & Sons", $message->subject);
        $this->assertStringNotContainsString('<p>', $message->fullmessage);
    }

    /**
     * The built-in default template, which is HTML, is sent as HTML too.
     */
    public function test_default_template_is_sent_as_html(): void {
        $this->resetAfterTest();

        $message = $this->send_with_template(null, (int) FORMAT_HTML);

        $this->assertStringContainsString('<p>Hello Pat D&#039;Arcy &amp; Sons,</p>', $message->fullmessagehtml);
        $this->assertStringNotContainsString('&lt;p&gt;', $message->fullmessagehtml);
    }

    /**
     * A template saved from the plain text-area editor is in FORMAT_MOODLE, which is HTML
     * too: its tags render and the placeholder values are escaped once. The body is cleaned,
     * and HTMLPurifier writes the escaped apostrophe back as a plain one.
     */
    public function test_moodle_format_template_is_sent_as_html(): void {
        $this->resetAfterTest();

        $message = $this->send_with_template('<p>Hello [[fullname]]</p>', (int) FORMAT_MOODLE);

        $this->assertStringContainsString("<p>Hello Pat D'Arcy &amp; Sons</p>", $message->fullmessagehtml);
        $this->assertStringNotContainsString('&amp;amp;', $message->fullmessagehtml);
        $this->assertStringNotContainsString('&lt;p&gt;', $message->fullmessagehtml);
    }

    /**
     * A plain-text template is still escaped: what looks like a tag stays visible text,
     * and an ampersand in a value is escaped once, not twice.
     */
    public function test_plain_template_is_escaped(): void {
        $this->resetAfterTest();

        $message = $this->send_with_template('<p>Hello</p> [[fullname]]', (int) FORMAT_PLAIN);

        $this->assertStringContainsString('&lt;p&gt;Hello&lt;/p&gt; Pat D&#039;Arcy &amp; Sons', $message->fullmessagehtml);
        $this->assertStringNotContainsString('<p>Hello</p>', $message->fullmessagehtml);
        $this->assertSame("Update for Pat D'Arcy & Sons", $message->subject);
    }

    /**
     * A Markdown template is converted to HTML and then cleaned. The talk title is written
     * by the speaker, and s() leaves Markdown link syntax alone, so without cleaning a
     * title like "[x](javascript:...)" became a live javascript: link in the message
     * sent to every speaker on the talk (2026-12-16 preflight, 2a).
     */
    public function test_markdown_template_is_cleaned(): void {
        $this->resetAfterTest();

        $message = $this->send_with_template(
            "Your talk: [[submissiontitle]]\n\n**[[fullname]]**",
            (int) FORMAT_MARKDOWN,
            '[Open the slides](javascript:alert(1))'
        );

        $this->assertStringContainsString('<strong>', $message->fullmessagehtml);
        $this->assertStringNotContainsString('javascript:', $message->fullmessagehtml);
    }
}
