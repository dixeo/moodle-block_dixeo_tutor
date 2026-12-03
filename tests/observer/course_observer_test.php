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

namespace block_dixeo_tutor\observer;

use local_dixeo\external\service_factory;

/**
 * A new course stores its own tutor switch; the course edit form does not change it.
 *
 * @package    block_dixeo_tutor
 * @copyright  2026 Edunao SAS (contact@edunao.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_dixeo_tutor\observer\course_observer
 */
final class course_observer_test extends \advanced_testcase {
    public function test_a_new_course_stores_the_dixeo_default_off(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $config = service_factory::get_settings_config();
        $config->set('block_dixeo_tutor', 'tutor_enabled_default', \context_system::instance(), '0');

        $course = $this->getDataGenerator()->create_course();

        $context = \context_course::instance($course->id);
        $this->assertSame('0', $config->get('block_dixeo_tutor', 'tutor_enabled', $context)->get_value());
        $this->assertSame('0', $DB->get_field('local_dixeo_setting', 'value', [
            'contextid' => $context->id,
            'component' => 'block_dixeo_tutor',
            'name' => 'tutor_enabled',
        ]));
    }

    public function test_saving_the_course_with_a_stale_tutor_field_keeps_the_stored_switch(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $config = service_factory::get_settings_config();
        $config->set('block_dixeo_tutor', 'tutor_enabled', $context, '1');

        $record = get_course($course->id);
        $record->local_dixeo_cf_block_dixeo_tutor_tutor_enabled = '0';
        update_course($record);

        $this->assertSame('1', $config->get('block_dixeo_tutor', 'tutor_enabled', $context)->get_value());
    }
}
