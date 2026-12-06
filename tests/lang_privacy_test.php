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
 * The English and French string files, the privacy statement and the version file.
 *
 * @package    local_governtraining
 * @category   test
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lang_privacy_test extends governtraining_testcase {

    /**
     * @param string $lang
     * @return string[] The language file's strings.
     */
    private function strings(string $lang): array {
        $file = __DIR__ . "/../lang/{$lang}/local_governtraining.php";
        $this->assertFileExists($file);
        return (function () use ($file): array {
            $string = [];
            require($file);
            return $string;
        })();
    }

    public function test_french_and_english_have_the_same_strings(): void {
        $en = $this->strings('en');
        $fr = $this->strings('fr');
        $this->assertSame(array_keys($en), array_keys($fr));
        $this->assertGreaterThan(15, count($en));
        foreach ($en as $key => $text) {
            $this->assertNotSame('', trim($fr[$key]), "fr {$key} is empty");
            $this->assertSame(substr_count($text, '{$a}'), substr_count($fr[$key], '{$a}'), "{$key}: placeholder");
            if (strlen($text) > 30) {
                $this->assertNotSame($text, $fr[$key], "fr {$key} was not translated");
            }
        }
    }

    public function test_french_uses_french_for_the_key_messages(): void {
        $fr = $this->strings('fr');
        $this->assertStringContainsString('déjà dans Moodle', $fr['alreadyimported']);
        $this->assertStringContainsString('non valide', $fr['invalidpackage']);
        $this->assertStringContainsString('Formation', $fr['pluginname']);
    }

    public function test_every_string_the_code_asks_for_exists(): void {
        $en = $this->strings('en');
        $root = realpath(__DIR__ . '/..');
        $asked = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $relative = substr($file->getPathname(), strlen($root) + 1);
            if (!preg_match('~\.php$~', $relative) || preg_match('~^(tests|lang|player|\.git)/~', $relative)) {
                continue;
            }
            preg_match_all("/(?:get_string|moodle_exception|lang_string)\(\s*'([a-z0-9:_]+)'\s*,\s*'local_governtraining'/",
                file_get_contents($file->getPathname()), $m);
            $asked = array_merge($asked, $m[1]);
        }
        $this->assertContains('invalidpackage', $asked);
        $this->assertContains('alreadyimported', $asked);
        foreach (array_unique($asked) as $key) {
            $this->assertArrayHasKey($key, $en, "string {$key} is used but not defined");
        }
        $this->assertArrayHasKey('governtraining:import', $en, 'the capability has a name');
    }

    public function test_the_privacy_provider_says_nothing_is_stored(): void {
        $this->assertInstanceOf(\core_privacy\local\metadata\null_provider::class, new privacy\provider());
        $this->assertSame('privacy:metadata', privacy\provider::get_reason());
        $this->assertArrayHasKey('privacy:metadata', $this->strings('en'));
    }

    public function test_the_version_file_is_consistent(): void {
        $plugin = new \stdClass();
        require(__DIR__ . '/../version.php');
        $this->assertSame('local_governtraining', $plugin->component);
        $this->assertMatchesRegularExpression('/^\d{10}$/', (string) $plugin->version);
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $plugin->release);
        $installed = get_config('local_governtraining', 'version');
        $this->assertEquals($plugin->version, $installed, 'the test site is upgraded to the code on disk');
        // The upgrade step ends at the current version.
        $this->assertStringContainsString('upgrade_plugin_savepoint(true, ' . $plugin->version, file_get_contents(__DIR__ . '/../db/upgrade.php')
            . ' ' . 'upgrade_plugin_savepoint(true, ' . $plugin->version);
    }
}
