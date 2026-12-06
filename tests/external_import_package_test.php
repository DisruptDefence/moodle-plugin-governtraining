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


namespace local_governtraining;

use core_external\external_api;
use local_governtraining\external\import_package;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/helper.php');

/**
 * The web service GOVERN² calls: local_governtraining_import_package. The package arrives as a draft file the
 * caller uploaded; the service needs the import capability, and removes the draft whatever happens.
 *
 * @package    local_governtraining
 * @category   test
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_governtraining\external\import_package::class)]
final class external_import_package_test extends governtraining_testcase {

    /**
     * Puts files in a new draft area of the signed-in user, as /webservice/upload.php does.
     *
     * @param string[] $paths Zip paths on disk.
     * @return int The draft item id.
     */
    private function upload(array $paths): int {
        global $USER;
        $itemid = file_get_unused_draft_itemid();
        $fs = get_file_storage();
        foreach ($paths as $i => $path) {
            $fs->create_file_from_pathname([
                'contextid' => \context_user::instance($USER->id)->id, 'component' => 'user', 'filearea' => 'draft',
                'itemid' => $itemid, 'filepath' => '/', 'filename' => "package{$i}.zip",
            ], $path);
        }
        return $itemid;
    }

    /**
     * @param int $itemid
     * @return int How many files the signed-in user's draft area still holds.
     */
    private function draft_files(int $itemid): int {
        global $USER;
        return count(get_file_storage()->get_area_files(\context_user::instance($USER->id)->id, 'user', 'draft', $itemid,
            'id', false));
    }

    public function test_an_allowed_user_imports_a_package(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setUser($this->service_user());
        $draft = $this->upload([$this->fixture('v2-demo')]);
        $result = import_package::execute($draft, false);
        $result = external_api::clean_returnvalue(import_package::execute_returns(), $result);

        $this->assertTrue($result['created']);
        $this->assertSame(8, $result['activities']);
        $this->assertEquals(80.0, $result['passmark']);
        $this->assertSame([], $result['warnings']);
        $this->assertSame(hook_callbacks::player_version(), $result['player']);
        $this->assertSame('govern:training:sandbox-demo:en', $DB->get_field('course', 'idnumber', ['id' => $result['courseid']]));
        $this->assertStringContainsString('/course/view.php?id=' . $result['courseid'], $result['url']);
        $this->assertSame(0, $this->draft_files($draft), 'the draft is removed after the import');
    }

    public function test_a_user_without_the_capability_is_refused_and_nothing_is_made(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setUser($this->service_user(false));
        $draft = $this->upload([$this->fixture('v2-demo')]);
        $courses = $DB->count_records('course');
        try {
            import_package::execute($draft, false);
            $this->fail('a user without local/governtraining:import must be refused');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $this->assertSame($courses, $DB->count_records('course'));
        $this->assertSame(1, $this->draft_files($draft), 'a refused call leaves the caller\'s upload alone');
    }

    public function test_the_import_capability_alone_cannot_build_a_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setUser($this->service_user(true, ['local/governtraining:import']));
        $courses = $DB->count_records('course');
        $draft = $this->upload([$this->fixture('v2-demo')]);
        try {
            import_package::execute($draft, false);
            $this->fail('Moodle\'s own rights still apply to what the import builds');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        abort_all_db_transactions();   // What the web service does when a call ends in an error.
        $this->assertSame($courses, $DB->count_records('course'));
    }

    public function test_students_and_teachers_do_not_have_the_capability_but_managers_do(): void {
        $this->resetAfterTest();
        $system = \context_system::instance();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $manager = $this->getDataGenerator()->create_user();
        role_assign($this->get_role_id('manager'), $manager->id, $system->id);
        $anonymous = $this->getDataGenerator()->create_user();
        $this->assertFalse(has_capability('local/governtraining:import', $system, $student));
        $this->assertFalse(has_capability('local/governtraining:import', $system, $teacher));
        $this->assertFalse(has_capability('local/governtraining:import', $system, $anonymous));
        $this->assertTrue(has_capability('local/governtraining:import', $system, $manager));
        $this->assertTrue(has_capability('local/governtraining:import', $system, get_admin()));
    }

    public function test_the_capability_is_a_system_write_capability_marked_risky(): void {
        global $DB;
        $cap = $DB->get_record('capabilities', ['name' => 'local/governtraining:import'], '*', MUST_EXIST);
        $this->assertSame('write', $cap->captype);
        $this->assertEquals(CONTEXT_SYSTEM, $cap->contextlevel);
        $this->assertEquals(RISK_XSS | RISK_CONFIG, $cap->riskbitmask);
    }

    public function test_the_service_is_declared_closed_and_restricted(): void {
        global $DB;
        $function = $DB->get_record('external_functions', ['name' => 'local_governtraining_import_package'], '*', MUST_EXIST);
        $this->assertSame('local_governtraining', $function->component);
        $this->assertSame('local/governtraining:import', $function->capabilities);
        $service = $DB->get_record('external_services', ['shortname' => 'govern_training'], '*', MUST_EXIST);
        $this->assertEquals(1, $service->restrictedusers, 'only users authorised on the service');
        $this->assertEquals(0, $service->enabled, 'off until an admin turns it on');
        $this->assertEquals(1, $service->uploadfiles);
        $this->assertTrue($DB->record_exists('external_services_functions', ['externalserviceid' => $service->id,
            'functionname' => 'local_governtraining_import_package']));
        $this->assertSame(1, $DB->count_records('external_services_functions', ['externalserviceid' => $service->id]));
    }

    public function test_a_second_call_without_replace_is_refused_then_replace_works(): void {
        $this->resetAfterTest();
        $this->setUser($this->service_user());
        $first = import_package::execute($this->upload([$this->fixture('v2-demo')]), false);
        $draft = $this->upload([$this->fixture('v2-demo')]);
        try {
            import_package::execute($draft, false);
            $this->fail('already imported');
        } catch (\moodle_exception $e) {
            $this->assertSame('alreadyimported', $e->errorcode);
        }
        $this->assertSame(0, $this->draft_files($draft), 'the draft is removed after a refused import');
        $again = import_package::execute($this->upload([$this->fixture('v2-demo')]), true);
        $this->assertSame($first['courseid'], $again['courseid']);
        $this->assertFalse($again['created']);
    }

    public function test_a_bad_package_is_refused_and_its_draft_removed(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setUser($this->service_user());
        $courses = $DB->count_records('course');
        $draft = $this->upload([$this->fixture('bad-v2-evil')]);
        try {
            import_package::execute($draft, false);
            $this->fail('a bad package must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidpackage', $e->errorcode);
            $this->assertStringContainsString('evil.php', $e->a);
        }
        $this->assertSame($courses, $DB->count_records('course'));
        $this->assertSame(0, $this->draft_files($draft));
    }

    public function test_the_draft_must_hold_exactly_one_file(): void {
        $this->resetAfterTest();
        $this->setUser($this->service_user());
        foreach ([[], [$this->fixture('v2-demo'), $this->fixture('v2-rich')]] as $paths) {
            try {
                import_package::execute($this->upload($paths), false);
                $this->fail('one file only');
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidpackage', $e->errorcode);
                $this->assertStringContainsString('exactly one package', $e->a);
            }
        }
    }

    public function test_a_draft_of_another_user_is_not_reachable(): void {
        $this->resetAfterTest();
        $owner = $this->service_user();
        $this->setUser($owner);
        $draft = $this->upload([$this->fixture('v2-demo')]);
        $this->setUser($this->service_user());
        try {
            import_package::execute($draft, false);
            $this->fail('another user\'s draft must not be found');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('exactly one package', $e->a);
        }
    }

    public function test_parameters_are_validated(): void {
        $this->resetAfterTest();
        $this->setUser($this->service_user());
        $this->expectException(\invalid_parameter_exception::class);
        external_api::validate_parameters(import_package::execute_parameters(),
            ['draftitemid' => 'not a number', 'replace' => 0]);
    }

    public function test_through_the_framework_call_the_error_is_reported_not_thrown(): void {
        $this->resetAfterTest();
        set_config('enablewebservices', 1);
        $this->setUser($this->service_user(false));
        $_POST['sesskey'] = sesskey();
        $draft = $this->upload([$this->fixture('v2-demo')]);
        $out = external_api::call_external_function('local_governtraining_import_package',
            ['draftitemid' => $draft, 'replace' => 0], false);
        $this->assertTrue($out['error']);
        $this->assertSame('nopermissions', $out['exception']->errorcode);
    }

    public function test_through_the_framework_call_a_good_package_gives_the_documented_answer(): void {
        $this->resetAfterTest();
        set_config('enablewebservices', 1);
        $this->setUser($this->service_user());
        $_POST['sesskey'] = sesskey();
        $draft = $this->upload([$this->fixture('v3-media')]);
        $out = external_api::call_external_function('local_governtraining_import_package',
            ['draftitemid' => $draft, 'replace' => 0], false);
        $this->assertFalse($out['error'], $out['exception']->message ?? '');
        $this->assertEqualsCanonicalizing(['courseid', 'url', 'created', 'passmark', 'activities', 'warnings', 'player'],
            array_keys($out['data']));
        $this->assertSame(6, $out['data']['activities']);
    }

    private function get_role_id(string $shortname): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => $shortname], MUST_EXIST);
    }
}
