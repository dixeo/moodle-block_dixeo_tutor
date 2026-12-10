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

namespace block_dixeo_tutor;

use block_dixeo_tutor\service\tutor_mode_policy;
use local_dixeo\dto\tutor_message;

/**
 * Course overrides for the tutor settings, including the retained on/off switch.
 *
 * @package    block_dixeo_tutor
 * @copyright  2026 Edunao SAS (contact@edunao.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_dixeo_tutor
 * @covers     \block_dixeo_tutor\service\tutor_mode_policy
 */
final class tutor_course_settings_test extends \advanced_testcase {
    /**
     * New courses copy the Dixeo default. A later change to that default leaves them alone.
     */
    public function test_new_course_keeps_its_own_tutor_switch(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $config = \local_dixeo\external\service_factory::get_settings_config();

        $first = $this->getDataGenerator()->create_course();
        $firstcontext = \context_course::instance($first->id);
        $this->assertSame('1', $config->get('block_dixeo_tutor', 'tutor_enabled', $firstcontext)->get_value());

        $config->set('block_dixeo_tutor', 'tutor_enabled_default', \context_system::instance(), '0');
        $second = $this->getDataGenerator()->create_course();
        $secondcontext = \context_course::instance($second->id);
        $this->assertSame('0', $config->get('block_dixeo_tutor', 'tutor_enabled', $secondcontext)->get_value());
        $this->assertSame('1', $config->get('block_dixeo_tutor', 'tutor_enabled', $firstcontext)->get_value());

        $config->set('block_dixeo_tutor', 'tutor_enabled', $secondcontext, '0');
        $config->set('block_dixeo_tutor', 'tutor_enabled_default', \context_system::instance(), '1');
        $this->assertSame('0', $config->get('block_dixeo_tutor', 'tutor_enabled', $secondcontext)->get_value());
    }

    /**
     * Enabled modes can be set for one course. Excluded modules stay site-wide.
     */
    public function test_course_overrides_enabled_modes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $config = \local_dixeo\external\service_factory::get_settings_config();

        $config->set('block_dixeo_tutor', 'enabledmodes', $context, 'teach,guide');
        $this->assertSame(
            [tutor_message::MODE_GUIDE, tutor_message::MODE_TEACH],
            tutor_mode_policy::get_configured_optional_modes((int) $course->id)
        );
        $this->assertSame(
            [tutor_message::MODE_GUIDE, tutor_message::MODE_QUIZ, tutor_message::MODE_TEACH],
            tutor_mode_policy::get_configured_optional_modes()
        );

        $this->assertSame(['quiz', 'simplequiz2'], \block_dixeo_tutor::get_excluded_modules());
    }

    /**
     * Upgrade stores tutor on for a course that has the Tutor block and no row yet.
     */
    public function test_upgrade_stores_tutor_on_for_existing_courses(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $this->getDataGenerator()->create_block('dixeo_tutor', ['parentcontextid' => $context->id]);
        $this->delete_tutor_row($context);

        $this->run_upgrade_from(2026100700);

        $config = \local_dixeo\external\service_factory::get_settings_config();
        $this->assertSame('1', $config->get('block_dixeo_tutor', 'tutor_enabled', $context)->get_value());
        $this->assertSame('1', $this->stored_tutor_value($context));
    }

    /**
     * Upgrade turns the tutor off in a course without the Tutor block, even when On was stored.
     */
    public function test_upgrade_stores_tutor_off_for_courses_without_the_block(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $noblock = $this->getDataGenerator()->create_course();
        $noblockkcontext = \context_course::instance($noblock->id);
        $this->delete_tutor_row($noblockkcontext);
        $storedon = $this->getDataGenerator()->create_course();
        $storedoncontext = \context_course::instance($storedon->id);
        \local_dixeo\external\service_factory::get_settings_config()
            ->set('block_dixeo_tutor', 'tutor_enabled', $storedoncontext, '1', false);

        $this->run_upgrade_from(2026120900);

        $this->assertSame('0', $this->stored_tutor_value($noblockkcontext));
        $this->assertSame('0', $this->stored_tutor_value($storedoncontext));
    }

    /**
     * Upgrade keeps a stored Off in a course that has the Tutor block.
     */
    public function test_upgrade_keeps_a_stored_off_with_the_block(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $this->getDataGenerator()->create_block('dixeo_tutor', ['parentcontextid' => $context->id]);
        \local_dixeo\external\service_factory::get_settings_config()
            ->set('block_dixeo_tutor', 'tutor_enabled', $context, '0', false);

        $this->run_upgrade_from(2026120900);

        $this->assertSame('0', $this->stored_tutor_value($context));
    }

    /**
     * Remove the stored tutor switch of a course.
     *
     * @param \context_course $context Course context.
     */
    private function delete_tutor_row(\context_course $context): void {
        global $DB;
        $DB->delete_records('local_dixeo_setting', [
            'component' => 'block_dixeo_tutor',
            'name' => 'tutor_enabled',
            'contextid' => $context->id,
        ]);
    }

    /**
     * Stored tutor switch of a course.
     *
     * @param \context_course $context Course context.
     * @return string|false The stored value, or false without a row.
     */
    private function stored_tutor_value(\context_course $context) {
        global $DB;
        return $DB->get_field('local_dixeo_setting', 'value', [
            'component' => 'block_dixeo_tutor',
            'name' => 'tutor_enabled',
            'contextid' => $context->id,
        ]);
    }

    /**
     * Run the block upgrade steps after a version.
     *
     * @param int $oldversion Version the upgrade starts from.
     */
    private function run_upgrade_from(int $oldversion): void {
        global $CFG;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once(__DIR__ . '/../db/upgrade.php');
        set_config('version', $oldversion, 'block_dixeo_tutor');
        xmldb_block_dixeo_tutor_upgrade($oldversion);
        unset($CFG->upgraderunning);
    }
}
