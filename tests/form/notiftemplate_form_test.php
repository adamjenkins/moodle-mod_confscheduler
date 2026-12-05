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

namespace mod_confscheduler\form;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the notification template form.
 *
 * @package    mod_confscheduler
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(notiftemplate_form::class)]
final class notiftemplate_form_test extends advanced_testcase {
    /**
     * Submits the form with the given subject and returns get_data()'s result.
     *
     * @param string $subject The subject to submit
     * @return \stdClass|null
     */
    private function submit_subject(string $subject): ?\stdClass {
        $this->setAdminUser();
        notiftemplate_form::mock_submit([
            'notificationsenabled' => 1,
            'subject'              => $subject,
            'body'                 => ['text' => '<p>Body</p>', 'format' => FORMAT_HTML],
        ]);
        $form = new notiftemplate_form(null, ['context' => \context_system::instance()]);
        return $form->get_data();
    }

    /**
     * A subject over the column's 255 characters is refused by the form, not left to
     * fail in the database write (2026-12-05 preflight, 1d); 255 multi-byte characters
     * are accepted.
     */
    public function test_subject_over_255_characters_is_rejected(): void {
        $this->resetAfterTest();

        $this->assertNotNull($this->submit_subject(str_repeat('あ', 255)));
        $this->assertNull($this->submit_subject(str_repeat('a', 256)));
    }
}
