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

/**
 * Shared helpers of the local_governtraining tests: the fixture packages (tests/fixtures), packages changed on
 * the fly, and a read-back of a course. Not a test itself (the file name does not end in _test.php).
 *
 * @package    local_governtraining
 * @category   test
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class governtraining_testcase extends \advanced_testcase {

    /**
     * @param string $name Fixture file name without ".zip", for example "v2-demo".
     * @return string Path of the zip.
     */
    protected function fixture(string $name): string {
        $path = __DIR__ . "/fixtures/{$name}.zip";
        $this->assertFileExists($path);
        return $path;
    }

    /**
     * @param string $name Fixture name.
     * @return package The package, read and checked.
     */
    protected function package(string $name): package {
        return package::from_file($this->fixture($name));
    }

    /**
     * Imports a fixture as the admin (the importer needs a signed-in user for drafts).
     *
     * @param string $name Fixture name.
     * @param bool $replace
     * @return \stdClass The importer's result.
     */
    protected function import(string $name, bool $replace = false): \stdClass {
        return (new importer())->import($this->package($name), $replace);
    }

    /**
     * Writes a changed copy of a fixture to a temporary zip and returns its path.
     *
     * @param string $name Fixture name.
     * @param callable $change function (array &$manifest, array &$files): void; $files is entry name => bytes.
     * @return string Path of the new zip.
     */
    protected function variant(string $name, callable $change): string {
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($this->fixture($name)) === true);
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();
        $manifest = json_decode($files['course.json'], true);
        $change($manifest, $files);
        $files['course.json'] = json_encode($manifest, JSON_UNESCAPED_UNICODE);
        return $this->write_zip($files);
    }

    /**
     * @param array<string, string> $files Entry name => bytes.
     * @return string Path of a new zip in a temporary folder.
     */
    protected function write_zip(array $files): string {
        $path = make_request_directory() . '/' . uniqid('pkg') . '.zip';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE) === true);
        foreach ($files as $entry => $bytes) {
            $zip->addFromString($entry, $bytes);
        }
        $zip->close();
        return $path;
    }

    /**
     * @param int $courseid
     * @return array The course read back: sections (number => [name, activities (modname, name, idnumber)]).
     */
    protected function describe(int $courseid): array {
        $modinfo = get_fast_modinfo($courseid);
        $out = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            $cms = [];
            foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
                $cm = $modinfo->cms[$cmid];
                $cms[] = ['mod' => $cm->modname, 'name' => $cm->name, 'idnumber' => $cm->idnumber, 'cmid' => $cm->id];
            }
            $out[$section->section] = ['name' => get_section_name($courseid, $section), 'cms' => $cms];
        }
        return $out;
    }

    /**
     * @param int $courseid
     * @param string $mod Module name.
     * @return \cm_info[] The course's activities of that kind, in course order.
     */
    protected function cms_of(int $courseid, string $mod): array {
        return array_values(get_fast_modinfo($courseid)->get_instances_of($mod));
    }

    /** @var string[] What the sandbox's least-privilege service role holds (scripts/setup-webservice.php). */
    protected const SERVICE_CAPS = [
        'local/governtraining:import', 'webservice/rest:use', 'moodle/category:manage', 'moodle/course:create',
        'moodle/course:update', 'moodle/course:changeidnumber', 'moodle/course:manageactivities',
        'mod/page:addinstance', 'mod/quiz:addinstance', 'moodle/question:add', 'mod/resource:addinstance',
        'mod/url:addinstance', 'mod/folder:addinstance', 'moodle/question:useall',
    ];

    /**
     * Makes a user like the GOVERN² service account: a system role holding exactly the capabilities the sandbox
     * gives it (SERVICE_CAPS), or only an ordinary account.
     *
     * @param bool $withcaps False gives a user with an ordinary account only.
     * @param string[]|null $caps Capabilities to give instead of SERVICE_CAPS.
     * @return \stdClass The user.
     */
    protected function service_user(bool $withcaps = true, ?array $caps = null): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        if ($withcaps) {
            $roleid = $this->getDataGenerator()->create_role();
            $system = \context_system::instance();
            foreach ($caps ?? self::SERVICE_CAPS as $cap) {
                assign_capability($cap, CAP_ALLOW, $roleid, $system->id, true);
            }
            role_assign($roleid, $user->id, $system->id);
        }
        return $user;
    }
}
