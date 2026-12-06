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
 * Package reading and validation: the three formats, the identity of a course, and the refusals.
 *
 * @package    local_governtraining
 * @category   test
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_governtraining\package::class)]
final class package_test extends governtraining_testcase {

    /**
     * The good packages: format, language, section count.
     *
     * @return array
     */
    public static function good_provider(): array {
        return [
            'v1 small' => ['v1-small', package::FORMAT_V1, 'en', 0],
            'v2 demo' => ['v2-demo', package::FORMAT_V2, 'en', 3],
            'v2 rich' => ['v2-rich', package::FORMAT_V2, 'en', 4],
            'v2 no key' => ['v2-nokey', package::FORMAT_V2, 'en', 4],
            'v2 same key as v1' => ['v2-samekey', package::FORMAT_V2, 'en', 4],
            'v2 pass mark 60' => ['v2-passmark-60', package::FORMAT_V2, 'en', 3],
            'v2 attempts' => ['v2-attempts', package::FORMAT_V2, 'en', 4],
            'v3 northwind' => ['v3-northwind', package::FORMAT_V3, 'en', 3],
            'v3 media' => ['v3-media', package::FORMAT_V3, 'en', 3],
        ];
    }

    /**
     * @param string $name
     * @param string $format
     * @param string $lang
     * @param int $sections
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('good_provider')]
    public function test_good_packages_are_read(string $name, string $format, string $lang, int $sections): void {
        $this->resetAfterTest();
        $p = $this->package($name);
        $this->assertSame($format, $p->manifest['format']);
        $this->assertSame($lang, $p->manifest['lang']);
        $this->assertCount($sections, $p->sections);
        $this->assertSame($format !== package::FORMAT_V1, $p->is_v2());
        $this->assertSame($format === package::FORMAT_V3, $p->is_v3());
    }

    /**
     * The eight refusals. Six are committed fixtures (including the two key-shape ones); the rest are made here.
     *
     * @return array
     */
    public static function bad_fixture_provider(): array {
        return [
            'v1 with an extra php file' => ['bad-v1-extra-file', 'Unexpected file in the package: evil.php'],
            'v1 with a v2 questions folder' => ['bad-v1-questions-dir', 'Unexpected file in the package: questions/01.xml'],
            'v2 with an extra php file' => ['bad-v2-evil', 'Unexpected file in the package: evil.php'],
            'v2 page named but not in the zip' => ['bad-v2-missing-page', 'is not in the package'],
            'v2 course key of the wrong shape' => ['bad-v2-key-shape', 'course_key'],
            'v2 course key of the wrong type' => ['bad-v2-key-type', 'course_key'],
        ];
    }

    /**
     * @param string $name
     * @param string $reason Text the refusal must contain.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('bad_fixture_provider')]
    public function test_bad_fixtures_are_refused(string $name, string $reason): void {
        $this->resetAfterTest();
        try {
            $this->package($name);
            $this->fail("{$name} must be refused");
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidpackage', $e->errorcode);
            $this->assertSame('local_governtraining', $e->module);
            $this->assertStringContainsString($reason, $e->a);
        }
    }

    /**
     * Refusals built on the fly: name of the case => [zip path maker, reason].
     *
     * @return array
     */
    public static function bad_made_provider(): array {
        return [
            'not a zip' => ['notzip', 'not a zip'],
            'empty file' => ['empty', 'empty or unreadable'],
            'no course.json' => ['nomanifest', 'no course.json'],
            'course.json is not json' => ['badjson', 'not valid JSON'],
            'unknown format' => ['badformat', 'not a govern-moodle-course.v1'],
            'path climbing out of the package' => ['traversal', 'Unexpected file in the package'],
            'image that is not an image' => ['fakeimage', 'is not the image its name says'],
            'v3 asks for a component this Moodle lacks' => ['lacking', 'This Moodle lacks: mod_nosuchthing'],
            'v3 url with a user name in it' => ['badurl', 'must be an http or https address'],
            'v3 media id that is not listed' => ['badmedia', 'media id that is not in'],
            'v3 media file changed after the manifest was written' => ['badsha', 'sha256'],
        ];
    }

    /**
     * @param string $case
     * @param string $reason
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('bad_made_provider')]
    public function test_made_bad_packages_are_refused(string $case, string $reason): void {
        $this->resetAfterTest();
        $path = match ($case) {
            'notzip' => $this->write_raw('this is not a zip file'),
            'empty' => $this->write_raw(''),
            'nomanifest' => $this->write_zip(['pages/00-00-about.html' => '<p>x</p>']),
            'badjson' => $this->write_zip(['course.json' => '{nope']),
            'badformat' => $this->variant('v2-demo', function (&$m) {
                $m['format'] = 'govern-moodle-course.v9';
            }),
            'traversal' => $this->variant('v2-demo', function (&$m, &$files) {
                $files['pages/../../evil.html'] = '<p>x</p>';
            }),
            'fakeimage' => $this->variant('v1-small', function (&$m, &$files) {
                $name = array_values(preg_grep('~^files/assets/.*\.png$~', array_keys($files)))[0];
                $files[$name] = 'GIF89a not a png at all';
            }),
            'lacking' => $this->variant('v3-northwind', function (&$m) {
                $m['requires'][] = 'mod_nosuchthing';
            }),
            'badurl' => $this->variant('v3-media', function (&$m) {
                foreach ($m['sections'] as &$s) {
                    foreach ($s['activities'] as &$a) {
                        if ($a['type'] === 'url') {
                            $a['url'] = 'https://user:secret@example.org/';
                        }
                    }
                }
            }),
            'badmedia' => $this->variant('v3-media', function (&$m) {
                foreach ($m['sections'] as &$s) {
                    foreach ($s['activities'] as &$a) {
                        if ($a['type'] === 'file') {
                            $a['media'] = 'a0000000000ff';
                        }
                    }
                }
            }),
            'badsha' => $this->variant('v3-media', function (&$m, &$files) {
                // Same size, different bytes.
                $files['media/a000000000004/procedure.pdf'] = str_replace('procedure', 'Procedure',
                    $files['media/a000000000004/procedure.pdf']);
            }),
        };
        try {
            package::from_file($path);
            $this->fail("case '{$case}' must be refused");
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidpackage', $e->errorcode);
            $this->assertStringContainsString($reason, $e->a);
        }
    }

    /**
     * The identity rules: a course key gives the Moodle id number; without one it is built from slug, track and
     * language; v1 and v2 of the same slug never share a course.
     */
    public function test_identity_rules(): void {
        $this->resetAfterTest();
        $v1 = $this->package('v1-small');
        $this->assertSame('govern:govern-training-import:user:en', $v1->idnumber());
        $this->assertSame('govern-training-import-user-en', $v1->shortname());

        $demo = $this->package('v2-demo');
        $this->assertSame('govern:training:sandbox-demo:en', $demo->idnumber());
        $this->assertSame('sandbox-demo-en', $demo->shortname());

        $nokey = $this->package('v2-nokey');
        $this->assertSame('govern:nokey-demo:en', $nokey->idnumber());

        $samekey = $this->package('v2-samekey');
        $this->assertSame('govern:training:govern-training-import:en', $samekey->idnumber());
        $this->assertNotSame($v1->idnumber(), $samekey->idnumber());

        $v3 = $this->package('v3-northwind');
        $this->assertSame('govern:training:628b49d96dcde97a430dd4f597705899:en', $v3->idnumber());
        // A key that names one training adds the last 8 digits of the identity to the short name.
        $this->assertSame('northwind-player-check-en-97705899', $v3->shortname());
    }

    /**
     * French and English of one training are two different courses (the key ends with the language).
     */
    public function test_french_and_english_keys_differ(): void {
        $this->resetAfterTest();
        $fr = package::from_file($this->variant('v2-demo', function (&$m) {
            $m['lang'] = 'fr';
            $m['course_key'] = 'training:sandbox-demo:fr';
        }));
        $en = $this->package('v2-demo');
        $this->assertSame('govern:training:sandbox-demo:fr', $fr->idnumber());
        $this->assertSame('sandbox-demo-fr', $fr->shortname());
        $this->assertNotSame($en->idnumber(), $fr->idnumber());
        $this->assertNotSame($en->shortname(), $fr->shortname());
    }

    /**
     * Known gap (reported 2026-12-06, not changed here): a package whose "lang" and the language at the end of its
     * "course_key" disagree is accepted, and the key decides which Moodle course it becomes. The kit always writes
     * them in step, so this only records today's behaviour; if the plugin starts refusing it, change this test.
     */
    public function test_course_key_decides_identity_even_when_lang_disagrees(): void {
        $this->resetAfterTest();
        $p = package::from_file($this->variant('v2-demo', function (&$m) {
            $m['lang'] = 'fr';   // The key still ends in :en.
        }));
        $this->assertSame('govern:training:sandbox-demo:en', $p->idnumber());
    }

    /**
     * v2: the pass mark, the page and quiz texts and the files are available to the importer.
     */
    public function test_v2_content_is_loaded(): void {
        $this->resetAfterTest();
        $p = $this->package('v2-demo');
        $this->assertSame('About this course', $p->sections[0]['title']);
        $this->assertNull($p->sections[0]['quiz']);
        $this->assertStringContainsString('<', $p->sections[1]['pages'][0]['html']);
        $this->assertStringContainsString('<quiz>', $p->sections[1]['quiz']['xml']);
        $this->assertSame(2, $p->sections[1]['quiz']['question_count']);
    }

    /**
     * v3: media are unpacked to disk with a name; the thumbnail is read.
     */
    public function test_v3_media_and_thumbnail(): void {
        $this->resetAfterTest();
        $p = $this->package('v3-media');
        $this->assertCount(6, $p->media);
        $this->assertSame('procedure.pdf', $p->media['a000000000004']['name']);
        $this->assertFileExists($p->media['a000000000004']['tmp']);
        $this->assertNotNull($p->thumbnail);
        $this->assertSame('thumbnail.svg', $p->thumbnail['name']);
    }

    /**
     * v1 images are checked by content and kept under their asset path.
     */
    public function test_v1_images_are_kept(): void {
        $this->resetAfterTest();
        $p = $this->package('v1-small');
        $this->assertCount(3, $p->files);
        foreach ($p->files as $path => $bytes) {
            $this->assertStringStartsWith('assets/govern-training-import/user/', $path);
            $this->assertStringStartsWith("\x89PNG", $bytes);
        }
    }

    /**
     * @return array
     */
    public static function link_provider(): array {
        return [
            'https' => ['https://example.org/a?b=1', null],
            'http' => ['http://example.org/', null],
            'javascript' => ['javascript:alert(1)', 'not an http or https address'],
            'ftp' => ['ftp://example.org/', 'not an http or https address'],
            'no host' => ['https:///path', 'not an http or https address'],
            'user and password' => ['https://u:p@example.org/', 'not an http or https address'],
            'space' => ['https://example.org/a b', 'not a plain address'],
            'newline' => ["https://example.org/\nx", 'not a plain address'],
            'empty' => ['', 'not a plain address'],
            'too long' => ['https://example.org/' . str_repeat('a', 2000), 'not a plain address'],
        ];
    }

    /**
     * @param string $url
     * @param string|null $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('link_provider')]
    public function test_link_refusal(string $url, ?string $expected): void {
        $this->assertSame($expected, package::link_refusal($url));
    }

    /**
     * The file sniffer reads the bytes, not the name.
     */
    public function test_sniff(): void {
        $dir = make_request_directory();
        $write = function (string $bytes) use ($dir): string {
            $path = $dir . '/' . uniqid('f');
            file_put_contents($path, $bytes);
            return $path;
        };
        $this->assertSame('png', package::sniff($write("\x89PNG\r\n\x1a\n" . str_repeat("\0", 20))));
        $this->assertSame('jpg', package::sniff($write("\xFF\xD8\xFF\xE0" . str_repeat("\0", 20))));
        $this->assertSame('pdf', package::sniff($write("%PDF-1.7\nx\n%%EOF\n")));
        $this->assertSame('txt', package::sniff($write('plain text, nothing special')));
        $this->assertNull(package::sniff($write('<?php echo 1;')));        // Markup is never plain text.
        $this->assertNull(package::sniff($write("binary\0data")));
        $this->assertNull(package::sniff($write('')));
    }

    /**
     * @param string $bytes
     * @return string Path of a file with these bytes.
     */
    private function write_raw(string $bytes): string {
        $path = make_request_directory() . '/raw.zip';
        file_put_contents($path, $bytes);
        return $path;
    }
}
