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
 * Tests for {@see \block_dixeo_tutor\service\tutor_mode_service}.
 *
 * @package    block_dixeo_tutor
 * @category   test
 * @copyright  2026 Edunao SAS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_dixeo_tutor;

use block_dixeo_tutor\service\tutor_mode_policy;
use block_dixeo_tutor\service\tutor_mode_service;
use local_dixeo\dto\tutor_message;

/**
 * Tests for tutor mode service.
 *
 * @covers \block_dixeo_tutor\service\tutor_mode_service
 */
final class tutor_mode_service_test extends \advanced_testcase {
    public function test_get_mode_defaults_to_normal(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        $service = new tutor_mode_service();
        $this->assertSame(tutor_message::MODE_NORMAL, $service->get_mode((int) $user->id, (int) $course->id));
    }

    public function test_set_and_get_mode(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        $service = new tutor_mode_service();
        $stored = $service->set_mode((int) $user->id, (int) $course->id, tutor_message::MODE_GUIDE);

        $this->assertSame(tutor_message::MODE_GUIDE, $stored);
        $this->assertSame(tutor_message::MODE_GUIDE, $service->get_mode((int) $user->id, (int) $course->id));
    }

    public function test_get_mode_expires_stale_special_mode(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        $service = new tutor_mode_service();
        $service->set_mode((int) $user->id, (int) $course->id, tutor_message::MODE_GUIDE);
        set_user_preference(
            tutor_mode_service::PREF_LAST_ACTIVITY_PREFIX . $course->id,
            time() - tutor_mode_service::MODE_TTL - 1,
            $user->id
        );

        $this->assertSame(tutor_message::MODE_NORMAL, $service->get_mode((int) $user->id, (int) $course->id));
        $this->assertSame(
            tutor_message::MODE_NORMAL,
            get_user_preferences(tutor_mode_service::PREF_MODE_PREFIX . $course->id, '', $user->id)
        );
    }

    public function test_get_mode_keeps_special_mode_within_ttl(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        $service = new tutor_mode_service();
        $service->set_mode((int) $user->id, (int) $course->id, tutor_message::MODE_TEACH);

        $this->assertSame(tutor_message::MODE_TEACH, $service->get_mode((int) $user->id, (int) $course->id));
    }

    public function test_touch_activity_extends_ttl(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        $service = new tutor_mode_service();
        $service->set_mode((int) $user->id, (int) $course->id, tutor_message::MODE_GUIDE);
        set_user_preference(
            tutor_mode_service::PREF_LAST_ACTIVITY_PREFIX . $course->id,
            time() - tutor_mode_service::MODE_TTL + 30,
            $user->id
        );
        $service->touch_activity((int) $user->id, (int) $course->id);

        $this->assertSame(tutor_message::MODE_GUIDE, $service->get_mode((int) $user->id, (int) $course->id));
    }

    public function test_get_mode_coerces_disabled_mode_to_normal(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        set_user_preference(
            tutor_mode_service::PREF_MODE_PREFIX . $course->id,
            tutor_message::MODE_GUIDE,
            $user->id
        );
        \local_dixeo\external\service_factory::get_settings_config()->set(
            'block_dixeo_tutor',
            tutor_mode_policy::CONFIG_ENABLED_MODES,
            \context_course::instance($course->id),
            'quiz,teach',
            false
        );

        $service = new tutor_mode_service();
        $this->assertSame(tutor_message::MODE_NORMAL, $service->get_mode((int) $user->id, (int) $course->id));
    }

    public function test_set_mode_rejects_disabled_mode(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        \local_dixeo\external\service_factory::get_settings_config()->set(
            'block_dixeo_tutor',
            tutor_mode_policy::CONFIG_ENABLED_MODES,
            \context_course::instance($course->id),
            'quiz,teach',
            false
        );

        $service = new tutor_mode_service();
        $this->expectException(\invalid_parameter_exception::class);
        $service->set_mode((int) $user->id, (int) $course->id, tutor_message::MODE_GUIDE);
    }
}
