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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/helper.php');

/**
 * Since 0.9.0 the plugin has no directory (LDAP) code and no scheduled or ad-hoc task: Moodle's own LDAP
 * authentication and enrolment handle the directory. These tests keep it that way.
 *
 * @package    local_governtraining
 * @category   test
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class no_ldap_test extends governtraining_testcase {

    /**
     * @return string[] The plugin's own code files (PHP, JavaScript source and built), without tests and the vendored player.
     */
    private function code_files(): array {
        $root = realpath(__DIR__ . '/..');
        $found = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = $file->getPathname();
            $relative = substr($path, strlen($root) + 1);
            if (preg_match('~^(tests|player|\.git)/~', $relative) || !preg_match('~\.(php|js|json|xml|mustache)$~', $relative)) {
                continue;
            }
            $found[] = $relative;
        }
        sort($found);
        return $found;
    }

    public function test_no_code_file_talks_to_a_directory(): void {
        $files = $this->code_files();
        $this->assertContains('classes/importer.php', $files, 'the scan found the plugin');
        $this->assertGreaterThan(15, count($files));
        $hits = [];
        foreach ($files as $relative) {
            // The upgrade step names the two old tasks it deletes; that is the only place the word may appear.
            if ($relative === 'db/upgrade.php') {
                continue;
            }
            $text = file_get_contents(__DIR__ . '/../' . $relative);
            if (preg_match('/ldap|groupbasedn|sync_audience|sync_cohorts|ldap_connect|ldaps?:\/\//i', $text, $m)) {
                $hits[] = "{$relative}: {$m[0]}";
            }
        }
        $this->assertSame([], $hits);
    }

    public function test_the_player_never_opens_a_directory_connection(): void {
        foreach (['gtplayer.js', 'gtplayer.css'] as $name) {
            $this->assertDoesNotMatchRegularExpression('/ldap/i', file_get_contents(__DIR__ . '/../player/' . $name), $name);
        }
    }

    public function test_the_upgrade_step_only_deletes_what_the_old_sync_left(): void {
        $text = file_get_contents(__DIR__ . '/../db/upgrade.php');
        $this->assertStringNotContainsString('ldap_', $text);
        $this->assertStringNotContainsString('new \\core\\task', $text);
        $this->assertSame(2, preg_match_all('/delete_records\(\'task_(scheduled|adhoc)\'/', $text), 'the scheduled and ad-hoc tables only');
    }

    public function test_the_plugin_declares_no_tasks_and_has_no_task_classes(): void {
        $root = __DIR__ . '/..';
        $this->assertFileDoesNotExist($root . '/db/tasks.php');
        $this->assertDirectoryDoesNotExist($root . '/classes/task');
        $this->assertFileDoesNotExist($root . '/db/messages.php');
    }

    public function test_no_task_of_the_plugin_is_scheduled_in_this_site(): void {
        global $DB;
        $this->assertSame(0, $DB->count_records('task_scheduled', ['component' => 'local_governtraining']));
        $like = $DB->sql_like('classname', ':c');
        $this->assertSame(0, $DB->count_records_select('task_scheduled', $like, ['c' => '%governtraining%']));
        $this->assertSame(0, $DB->count_records_select('task_adhoc', $like, ['c' => '%governtraining%']));
        $this->assertSame([], array_filter(\core\task\manager::get_all_scheduled_tasks(),
            fn($t) => str_contains(get_class($t), 'governtraining')));
    }

    public function test_the_upgrade_step_removes_old_sync_leftovers(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        require_once($CFG->libdir . '/upgradelib.php');
        require_once(__DIR__ . '/../db/upgrade.php');
        foreach (['\\local_governtraining\\task\\sync_audience', 'local_governtraining\\task\\sync_cohorts'] as $class) {
            $DB->insert_record('task_scheduled', ['component' => 'local_governtraining', 'classname' => $class,
                'blocking' => 0, 'minute' => '*', 'hour' => '*', 'day' => '*', 'month' => '*', 'dayofweek' => '*',
                'faildelay' => 0, 'customised' => 0, 'disabled' => 0, 'lastruntime' => 0, 'nextruntime' => 0]);
        }
        set_config('groupbasedn', 'ou=groups,dc=example,dc=org', 'local_governtraining');
        $this->assertSame(2, $DB->count_records('task_scheduled', ['component' => 'local_governtraining']));
        set_config('version', 2026120000, 'local_governtraining');   // As a site still on 0.8.x.

        $this->assertTrue(xmldb_local_governtraining_upgrade(2026120000));

        $this->assertSame(0, $DB->count_records('task_scheduled', ['component' => 'local_governtraining']));
        $this->assertFalse(get_config('local_governtraining', 'groupbasedn'));
    }

    public function test_the_settings_are_the_three_that_remain(): void {
        global $CFG, $ADMIN;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->libdir . '/adminlib.php');
        $ADMIN = admin_get_root(true, true);
        $page = $ADMIN->locate('local_governtraining_settings');
        $this->assertNotNull($page);
        $names = array_keys((array) $page->settings);
        sort($names);
        $this->assertSame(['local_governtrainingcategoryname', 'local_governtraininggovernurl', 'local_governtrainingminpassmark'], $names);
        $this->assertNotNull($ADMIN->locate('local_governtraining_import'), 'the manual import page stays');
    }

    public function test_an_import_does_not_touch_the_site_ldap_settings_or_cohorts(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('host_url', 'ldaps://directory.example.org:636', 'auth_ldap');
        $auth = $DB->get_records('config_plugins', ['plugin' => 'auth_ldap'], 'name', 'name, value');
        $cohorts = $DB->count_records('cohort');
        $users = $DB->count_records('user');
        $this->import('v2-demo');
        $this->import('v2-demo', true);
        $this->assertEquals($auth, $DB->get_records('config_plugins', ['plugin' => 'auth_ldap'], 'name', 'name, value'));
        $this->assertSame($cohorts, $DB->count_records('cohort'));
        $this->assertSame($users, $DB->count_records('user'));
        $this->assertSame(0, $DB->count_records('enrol', ['enrol' => 'cohort']), 'no cohort enrolment is added to the course');
    }
}
