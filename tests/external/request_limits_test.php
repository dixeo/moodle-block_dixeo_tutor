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

namespace block_dixeo_tutor\external;

use block_dixeo_tutor\tests\deploys_tutor;
use core_external\external_api;
use local_dixeo\api\client;
use local_dixeo\external\service_factory;
use local_dixeo\repository\job_repository;
use local_dixeo\service\file_sync_service;
use local_dixeo\service\job_service;
use local_dixeo\service\module_generation_service;
use local_dixeo\service\practice_quiz_service;
use local_dixeo\service\tutor_limits;
use local_dixeo\service\tutor_service;

/**
 * A learner over the tutor request limits gets the tutor's own refusal, and nothing is sent.
 *
 * @package    block_dixeo_tutor
 * @category   test
 * @copyright  2026 Edunao SAS (contact@edunao.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_dixeo_tutor\external\send_message
 * @covers     \block_dixeo_tutor\external\submit_practice_quiz
 * @covers     \block_dixeo_tutor\client_response
 */
final class request_limits_test extends \advanced_testcase {
    use deploys_tutor;

    /** @var \stdClass Course with the tutor deployed. */
    private \stdClass $course;

    /** @var \stdClass Learner. */
    private \stdClass $student;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->getDataGenerator()->get_plugin_generator('local_dixeo')->enable_dixeo();
        $this->getDataGenerator()->get_plugin_generator('local_dixeo')->set_consent_enabled(false);
        set_config('api_key', 'phpunit-api-key', 'local_dixeo');
        $this->course = $this->getDataGenerator()->create_course();
        $this->deploy_tutor($this->course);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $sync = $this->createMock(file_sync_service::class);
        service_factory::set_test_file_sync_service($sync);
    }

    protected function tearDown(): void {
        service_factory::reset();
        parent::tearDown();
    }

    /**
     * A message after the learner's tutor turns are used up returns the quota refusal and posts nothing.
     */
    public function test_send_message_over_the_turn_limit_is_refused_without_post(): void {
        global $DB;

        $this->register_jobs('tutor_message', tutor_limits::TURNS_PER_HOUR);
        $client = $this->client_that_never_posts();
        service_factory::set_test_tutor_service(new tutor_service($this->job_service($client), $client));
        $jobs = $DB->count_records('local_dixeo_jobs');

        $this->setUser($this->student);
        $result = send_message::execute((int) $this->course->id, 'Hello');

        $this->assertSame('quota_exceeded', $result['errorcode']);
        $this->assertSame(get_string('error_toomanyrequests', 'block_dixeo_tutor'), $result['errormessage']);
        $this->assertSame('', $result['jobid']);
        $this->assertFalse($result['completed']);
        $this->assertSame($jobs, $DB->count_records('local_dixeo_jobs'));
        external_api::clean_returnvalue(send_message::execute_returns(), $result);
    }

    /**
     * A practice quiz after the learner's generations are used up returns the quota refusal and posts nothing.
     */
    public function test_submit_practice_quiz_over_the_generation_limit_is_refused_without_post(): void {
        global $DB;

        $this->register_jobs('module_generate', tutor_limits::GENERATIONS_PER_HOUR);
        $client = $this->client_that_never_posts();
        $jobservice = $this->job_service($client);
        service_factory::set_test_practice_quiz_service(new practice_quiz_service(
            new module_generation_service($jobservice, null, 'block_dixeo_tutor'),
            $jobservice
        ));
        $jobs = $DB->count_records('local_dixeo_jobs');

        $this->setUser($this->student);
        $result = submit_practice_quiz::execute((int) $this->course->id, 'course', 0, 0, 5, 'medium', 'Topic');

        $this->assertSame('quota_exceeded', $result['errorcode']);
        $this->assertSame(get_string('error_toomanyrequests', 'block_dixeo_tutor'), $result['errormessage']);
        $this->assertSame('', $result['jobid']);
        $this->assertSame($jobs, $DB->count_records('local_dixeo_jobs'));
        external_api::clean_returnvalue(submit_practice_quiz::execute_returns(), $result);
    }

    /**
     * Register tutor jobs the learner started in the course just now.
     *
     * @param string $operation API operation label.
     * @param int $count Number of jobs.
     */
    private function register_jobs(string $operation, int $count): void {
        $repo = new job_repository();
        for ($i = 0; $i < $count; $i++) {
            $repo->register(
                'job-' . $operation . '-' . $i,
                (int) $this->course->id,
                (int) $this->student->id,
                'default',
                $operation,
                'block_dixeo_tutor'
            );
        }
    }

    /**
     * API client mock that fails the test on any job POST.
     *
     * @return client
     */
    private function client_that_never_posts(): client {
        $client = $this->createMock(client::class);
        $client->method('is_configured')->willReturn(true);
        $client->expects($this->never())->method('post');
        $client->expects($this->never())->method('post_multipart');
        return $client;
    }

    /**
     * Job service over the given client.
     *
     * @param client $client API client.
     * @return job_service
     */
    private function job_service(client $client): job_service {
        return new job_service($client, null, new job_repository());
    }
}
