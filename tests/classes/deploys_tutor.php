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

namespace block_dixeo_tutor\tests;

/**
 * Deploys the tutor in a test course by adding its block, as a teacher does.
 *
 * @package    block_dixeo_tutor
 * @category   test
 * @copyright  2026 Edunao SAS (contact@edunao.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait deploys_tutor {
    /**
     * Add a tutor block instance to the course, shown on its activity pages too.
     *
     * @param \stdClass $course Course to deploy the tutor in.
     */
    protected function deploy_tutor(\stdClass $course): void {
        $this->getDataGenerator()->create_block('dixeo_tutor', [
            'parentcontextid' => \context_course::instance($course->id)->id,
            'showinsubcontexts' => 1,
            'pagetypepattern' => '*',
        ]);
    }
}
