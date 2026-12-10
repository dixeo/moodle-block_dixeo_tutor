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
 * Upgrade script for block_dixeo_tutor.
 *
 * @package    block_dixeo_tutor
 * @copyright  2026 Edunao SAS (contact@edunao.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade block_dixeo_tutor.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_block_dixeo_tutor_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026073101) {
        $table = new xmldb_table('block_dixeo_tutor_pending');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('message', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid_fk', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('courseid_fk', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);

        $table->add_index('userid_courseid_uk', XMLDB_INDEX_UNIQUE, ['userid', 'courseid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_block_savepoint(true, 2026073101, 'dixeo_tutor');
    }

    if ($oldversion < 2026101300) {
        // Existing courses keep the tutor on. A later change to the new-course default does not rewrite this row.
        $courseids = $DB->get_fieldset_select('course', 'id', 'id <> :siteid', ['siteid' => SITEID]);
        $config = \local_dixeo\external\service_factory::get_settings_config();
        foreach ($courseids as $courseid) {
            $context = \context_course::instance((int) $courseid, IGNORE_MISSING);
            if (!$context) {
                continue;
            }
            $config->set('block_dixeo_tutor', 'tutor_enabled', $context, '1', false);
        }

        upgrade_block_savepoint(true, 2026101300, 'dixeo_tutor');
    }

    if ($oldversion < 2026101400) {
        // The course-created observer now runs inside course creation. No schema change.
        upgrade_block_savepoint(true, 2026101400, 'dixeo_tutor');
    }

    if ($oldversion < 2026101404) {
        // Greetings are now decided locally on render: drop the welcome events still queued.
        $welcometypes = ['first_visit', 'return_visit_warm', 'return_visit_enthusiastic', 'return_visit_delighted'];
        $records = $DB->get_recordset_select(
            'block_dixeo_tutor_pending',
            $DB->sql_like('message', ':pattern'),
            ['pattern' => '%_visit%']
        );
        foreach ($records as $record) {
            $events = json_decode((string) $record->message, true);
            if (!is_array($events)) {
                continue;
            }
            $kept = array_values(array_filter($events, static function ($event) use ($welcometypes): bool {
                return !is_array($event) || !in_array($event['type'] ?? '', $welcometypes, true);
            }));
            if (count($kept) === count($events)) {
                continue;
            }
            $record->message = $kept === [] ? '' : json_encode($kept, JSON_UNESCAPED_UNICODE);
            $DB->update_record('block_dixeo_tutor_pending', $record);
        }
        $records->close();

        upgrade_block_savepoint(true, 2026101404, 'dixeo_tutor');
    }

    if ($oldversion < 2026101407) {
        // Quiz and completion notices are now stored in the tutor conversation by a task:
        // hand the ones still queued to it, keeping only Guide me requests in the queue.
        $noticetypes = ['quiz_graded', 'course_completed'];
        $records = $DB->get_recordset_select(
            'block_dixeo_tutor_pending',
            $DB->sql_isnotempty('block_dixeo_tutor_pending', 'message', true, true)
        );
        foreach ($records as $record) {
            $events = json_decode((string) $record->message, true);
            if (!is_array($events)) {
                continue;
            }
            $kept = [];
            foreach ($events as $event) {
                if (is_array($event) && in_array($event['type'] ?? '', $noticetypes, true)) {
                    unset($event['notice']);
                    \block_dixeo_tutor\task\post_notice::queue((int) $record->userid, (int) $record->courseid, $event);
                } else {
                    $kept[] = $event;
                }
            }
            if (count($kept) === count($events)) {
                continue;
            }
            $record->message = $kept === [] ? '' : json_encode($kept, JSON_UNESCAPED_UNICODE);
            $DB->update_record('block_dixeo_tutor_pending', $record);
        }
        $records->close();

        upgrade_block_savepoint(true, 2026101407, 'dixeo_tutor');
    }

    if ($oldversion < 2026110300) {
        // Privacy requests treat a missing API key as "nothing remote" only on a site that never
        // sent tutor data. A site with a key, or with tutor usage on record, is assumed to have sent some.
        $hastransferred = !empty(get_config('local_dixeo', 'api_key'));
        if (!$hastransferred && $DB->get_manager()->table_exists('local_dixeo_tutor_usage_event')) {
            $hastransferred = $DB->record_exists('local_dixeo_tutor_usage_event', []);
        }
        if ($hastransferred && !get_config('block_dixeo_tutor', 'hastransferred')) {
            set_config('hastransferred', time(), 'block_dixeo_tutor');
        }

        upgrade_block_savepoint(true, 2026110300, 'dixeo_tutor');
    }

    if ($oldversion < 2026120900) {
        // Tutor modes are now copied into each course at creation. Courses that followed the site
        // value keep it as their own, and the site value becomes the default for new courses.
        $old = get_config('block_dixeo_tutor', 'enabledmodes');
        $site = $old === false ? 'guide,quiz,teach' : (string) $old;
        if ($old !== false && get_config('block_dixeo_tutor', 'enabledmodes_default') === false) {
            set_config('enabledmodes_default', $site, 'block_dixeo_tutor');
        }
        unset_config('enabledmodes', 'block_dixeo_tutor');

        if ($DB->get_manager()->table_exists('local_dixeo_setting')) {
            $sql = "SELECT ctx.id
                      FROM {context} ctx
                      JOIN {course} c ON c.id = ctx.instanceid
                 LEFT JOIN {local_dixeo_setting} s
                        ON s.contextid = ctx.id AND s.component = :component AND s.name = :name
                     WHERE ctx.contextlevel = :level AND c.id <> :siteid AND s.id IS NULL";
            $params = ['component' => 'block_dixeo_tutor', 'name' => 'enabledmodes', 'level' => CONTEXT_COURSE,
                'siteid' => SITEID];
            // Read the ids first: the inserts go to the table the query joins.
            $contextids = $DB->get_fieldset_sql($sql, $params);
            foreach (array_chunk($contextids, 500) as $chunk) {
                $rows = [];
                foreach ($chunk as $contextid) {
                    $rows[] = ['contextid' => (int) $contextid, 'component' => 'block_dixeo_tutor', 'name' => 'enabledmodes',
                        'value' => $site];
                }
                $DB->insert_records('local_dixeo_setting', $rows);
            }
        }

        upgrade_block_savepoint(true, 2026120900, 'dixeo_tutor');
    }

    if ($oldversion < 2026120901) {
        // The course Tutor setting follows the Tutor block: on in a course that has the block,
        // unless the course stores off; off in a course without the block. Safe to rerun.
        if ($DB->get_manager()->table_exists('local_dixeo_setting')) {
            $params = ['component' => 'block_dixeo_tutor', 'name' => 'tutor_enabled', 'level' => CONTEXT_COURSE,
                'siteid' => SITEID, 'blockname' => 'dixeo_tutor'];
            $hasblock = "EXISTS (SELECT 1 FROM {block_instances} bi
                                  WHERE bi.parentcontextid = ctx.id AND bi.blockname = :blockname)";
            $courses = "SELECT ctx.id
                          FROM {context} ctx
                          JOIN {course} c ON c.id = ctx.instanceid
                     LEFT JOIN {local_dixeo_setting} s
                            ON s.contextid = ctx.id AND s.component = :component AND s.name = :name
                         WHERE ctx.contextlevel = :level AND c.id <> :siteid";

            // Stored values of courses without the block become off.
            $DB->execute("UPDATE {local_dixeo_setting}
                             SET value = '0'
                           WHERE component = :component AND name = :name
                                 AND contextid IN (
                                     SELECT ctx.id
                                       FROM {context} ctx
                                       JOIN {course} c ON c.id = ctx.instanceid
                                      WHERE ctx.contextlevel = :level AND c.id <> :siteid AND NOT $hasblock
                                 )", $params);

            // Courses without a stored value get one from the presence of the block. Read the ids
            // first: the inserts go to the table the query joins.
            foreach (['1' => "s.id IS NULL AND $hasblock", '0' => "s.id IS NULL AND NOT $hasblock"] as $value => $where) {
                $contextids = $DB->get_fieldset_sql("$courses AND $where", $params);
                foreach (array_chunk($contextids, 500) as $chunk) {
                    $rows = [];
                    foreach ($chunk as $contextid) {
                        $rows[] = ['contextid' => (int) $contextid, 'component' => 'block_dixeo_tutor',
                            'name' => 'tutor_enabled', 'value' => (string) $value];
                    }
                    $DB->insert_records('local_dixeo_setting', $rows);
                }
            }
        }

        upgrade_block_savepoint(true, 2026120901, 'dixeo_tutor');
    }

    return true;
}
