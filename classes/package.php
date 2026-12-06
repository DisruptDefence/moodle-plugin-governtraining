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

use moodle_exception;
use ZipArchive;

/**
 * A GOVERN² course package (govern-moodle-course.v1, .v2 or .v3), read and checked.
 *
 * v1 (one audience): course.json, pages/NN-*.html (HTML fragments), questions.xml (Moodle XML),
 * files/assets/<slug>/<audience>/<name>.(png|jpg|jpeg|webp).
 *
 * v2 (a training of chapters): course.json, pages/CC-NN-*.html, questions/CC.xml (one Moodle XML per
 * chapter that has questions), files/assets/<slug>/[<audience>/]<name>.(png|jpg|jpeg|webp).
 *
 * v3 (a training with media and resources): v2, plus media/<id>/<name> (an uploaded image, audio, video or
 * document, each listed in the manifest with its size and sha256), a "requires" list of Moodle components,
 * and an ordered "activities" list in each section (page, quiz, file, url, folder).
 *
 * The format is read from course.json first; the other entry names are then checked against that
 * format's list. Nothing else is accepted.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class package {

    /** The formats this version reads. */
    const FORMAT_V1 = 'govern-moodle-course.v1';
    const FORMAT_V2 = 'govern-moodle-course.v2';
    const FORMAT_V3 = 'govern-moodle-course.v3';
    const FORMATS = [self::FORMAT_V1, self::FORMAT_V2, self::FORMAT_V3];
    /** The audiences a track can name. */
    const TRACKS = ['user', 'admin', 'developer'];
    /** Upload and unpacked size limits (bytes), and entry count. */
    const MAX_ZIP = 60 * 1024 * 1024;
    const MAX_UNPACKED = 100 * 1024 * 1024;
    const MAX_ENTRIES = 300;
    /** The same limits for a v3 package (it carries media). */
    const MAX_ZIP_V3 = 200 * 1024 * 1024;
    const MAX_UNPACKED_V3 = 400 * 1024 * 1024;
    const MAX_ENTRIES_V3 = 1000;
    /** Per kind: the largest file (bytes) and the extensions a file of that kind may have (release A). */
    const MEDIA_KINDS = [
        'image' => [5 * 1024 * 1024, ['png', 'jpg', 'jpeg', 'webp']],
        'audio' => [25 * 1024 * 1024, ['mp3', 'm4a', 'ogg', 'wav']],
        'video' => [100 * 1024 * 1024, ['mp4', 'webm']],
        'file' => [25 * 1024 * 1024, ['pdf', 'docx', 'xlsx', 'pptx', 'odt', 'txt', 'csv']],
    ];
    /** The activity types a v3 package may hold in this version. */
    const ACTIVITY_TYPES = ['page', 'quiz', 'file', 'url', 'folder'];
    const MAX_MANIFEST = 2 * 1024 * 1024;
    /** The shape of a v2 manifest's course_key. */
    const COURSE_KEY = '/^training:[a-z0-9][a-z0-9-]{1,79}:[a-z]{2}$/';
    /** A course_key that names ONE training (an app key and 32 hex digits of the training's id), not its title. */
    const IDENTIFIED_KEY = '/^training:(?:[a-z0-9][a-z0-9-]*-)?([0-9a-f]{32}):[a-z]{2}$/';

    /** @var array The decoded course.json. */
    public array $manifest;
    /** @var array<string, string> v1: page file name => HTML fragment. */
    public array $pages = [];
    /** @var string v1: Moodle XML of the questions. */
    public string $questionsxml = '';
    /**
     * @var array[] v2: the sections in order, each {title, pages: [{title, file, html}], quiz}, where quiz is
     * null or the manifest's quiz object plus 'xml' (the Moodle XML of that section's questions).
     */
    public array $sections = [];
    /** @var array<string, string> Asset path (assets/...) => image bytes. */
    public array $files = [];
    /**
     * @var array<string, array> v3: media id => the manifest entry plus 'tmp' (the unpacked file on disk,
     * its size and sha256 already checked) and 'name' (the file name).
     */
    public array $media = [];
    /** @var array|null v2 and v3: the course thumbnail {name, data}; null when the package has none. */
    public ?array $thumbnail = null;
    /** Largest thumbnail, in bytes. */
    private const MAX_THUMBNAIL = 1048576;

    /**
     * Reads and checks a package file.
     *
     * @param string $path Path of the zip on disk.
     * @return self
     * @throws moodle_exception with a plain message saying what is wrong.
     */
    public static function from_file(string $path): self {
        if (!is_readable($path) || filesize($path) === 0) {
            self::fail('The package file is empty or unreadable.');
        }
        if (filesize($path) > self::MAX_ZIP_V3) {
            self::fail('The package is larger than 200 MB.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            self::fail('The package is not a zip file.');
        }
        try {
            $p = self::read($zip, filesize($path));
            $p->check_requires();
            return $p;
        } finally {
            $zip->close();
        }
    }

    /**
     * @param ZipArchive $zip
     * @return self
     */
    private static function read(ZipArchive $zip, int $zipsize = 0): self {
        if ($zip->numFiles > self::MAX_ENTRIES_V3) {
            self::fail('The package has too many files.');
        }
        $entries = [];
        $stats = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            if (str_ends_with($st['name'], '/')) {
                continue; // A folder entry.
            }
            $entries[$st['name']] = $i;
            $stats[$st['name']] = $st;
        }

        // The format comes first: it decides which entry names are allowed.
        if (!isset($entries['course.json'])) {
            self::fail('The package has no course.json.');
        }
        if (!empty($stats['course.json']['encryption_method'])) {
            self::fail('Encrypted file in the package: course.json');
        }
        if ($stats['course.json']['size'] > self::MAX_MANIFEST) {
            self::fail('course.json is too large.');
        }
        $manifest = json_decode($zip->getFromIndex($entries['course.json']), true);
        if (!is_array($manifest)) {
            self::fail('course.json is not valid JSON.');
        }
        $format = $manifest['format'] ?? null;
        if (!in_array($format, self::FORMATS, true)) {
            self::fail('This is not a ' . implode(' or ', self::FORMATS) . ' package (course.json "format").');
        }
        self::check_audience($manifest);
        $v2 = $format !== self::FORMAT_V1;
        $v3 = $format === self::FORMAT_V3;
        $maxentries = $v3 ? self::MAX_ENTRIES_V3 : self::MAX_ENTRIES;
        $maxunpacked = $v3 ? self::MAX_UNPACKED_V3 : self::MAX_UNPACKED;
        if ($zip->numFiles > $maxentries) {
            self::fail('The package has too many files.');
        }
        if (!$v3 && $zipsize > self::MAX_ZIP) {
            self::fail('The package is larger than 60 MB.');
        }

        $total = 0;
        foreach ($stats as $name => $st) {
            if (!preg_match(self::name_pattern($format), $name) || str_contains($name, '..')) {
                self::fail("Unexpected file in the package: {$name}");
            }
            if (!empty($st['encryption_method'])) {
                self::fail("Encrypted file in the package: {$name}");
            }
            $total += $st['size'];
            if ($total > $maxunpacked) {
                self::fail('The package unpacks to more than ' . ($v3 ? '400' : '100') . ' MB.');
            }
        }
        if (!$v2 && !isset($entries['questions.xml'])) {
            self::fail('The package has no questions.xml.');
        }

        $p = new self();
        if ($v2) {
            self::check_manifest_v2($manifest, $entries);
            if ($v3) {
                self::check_manifest_v3($manifest, $entries);
            }
            $p->manifest = $manifest;
            foreach ($manifest['sections'] as $section) {
                $pages = [];
                foreach ($section['pages'] as $page) {
                    $pages[] = $page + ['html' => $zip->getFromIndex($entries[$page['file']])];
                }
                $quiz = $section['quiz'];
                if ($quiz !== null) {
                    $quiz['xml'] = $zip->getFromIndex($entries[$quiz['file']]);
                }
                $p->sections[] = ['title' => $section['title'], 'pages' => $pages, 'quiz' => $quiz,
                    'activities' => $section['activities'] ?? null];
            }
            if ($v3) {
                $p->read_media($zip, $entries, $stats);
            }
        } else {
            self::check_manifest($manifest);
            $p->manifest = $manifest;
            foreach ($manifest['pages'] as $i => $page) {
                if (!isset($entries[$page['file']])) {
                    self::fail("pages[{$i}].file {$page['file']} is not in the package.");
                }
                $p->pages[$page['file']] = $zip->getFromIndex($entries[$page['file']]);
            }
            $p->questionsxml = $zip->getFromIndex($entries['questions.xml']);
        }

        if ($v2) {
            $p->thumbnail = self::read_thumbnail($zip, $manifest, $entries, $stats);
        }
        foreach ($entries as $name => $index) {
            if (!str_starts_with($name, 'files/')) {
                continue;
            }
            $data = $zip->getFromIndex($index);
            if (!self::is_image($data, pathinfo($name, PATHINFO_EXTENSION))) {
                self::fail("{$name} is not the image its name says.");
            }
            $p->files[substr($name, strlen('files/'))] = $data;
        }
        return $p;
    }

    /**
     * The pattern the entry names must match, for the format.
     *
     * @param string $format
     * @return string
     */
    private static function name_pattern(string $format): string {
        $image = '[A-Za-z0-9._-]+\.(png|jpe?g|webp)';
        $v2 = $format !== self::FORMAT_V1;
        if ($format === self::FORMAT_V3) {
            $exts = implode('|', array_unique(array_merge(...array_column(self::MEDIA_KINDS, 1))));
            return '~^(course\.json|thumbnail\.(png|jpe?g|webp|svg)|pages/\d{2}-\d{2}-[a-z0-9-]+\.html|questions/\d{2}\.xml|'
                . 'files/assets/[a-z0-9][a-z0-9-]*/((user|admin|developer)/)?' . $image . '|'
                . 'media/a[0-9a-f]{12}/[A-Za-z0-9][A-Za-z0-9._-]{0,100}\.(' . $exts . '))$~';
        }
        if ($v2) {
            return '~^(course\.json|thumbnail\.(png|jpe?g|webp|svg)|pages/\d{2}-\d{2}-[a-z0-9-]+\.html|questions/\d{2}\.xml|'
                . 'files/assets/[a-z0-9][a-z0-9-]*/((user|admin|developer)/)?' . $image . ')$~';
        }
        return '~^(course\.json|questions\.xml|pages/\d{2}-[a-z0-9-]+\.html|'
            . 'files/assets/[a-z0-9][a-z0-9-]*/(user|admin|developer)/' . $image . ')$~';
    }

    /**
     * Checks the manifest fields the importer relies on (v1).
     *
     * @param array $m
     */
    private static function check_manifest(array $m): void {
        foreach (['slug', 'track', 'lang', 'title', 'classification'] as $key) {
            if (!isset($m[$key]) || !is_string($m[$key]) || trim($m[$key]) === '') {
                self::fail("course.json is missing \"{$key}\".");
            }
        }
        self::check_slug_lang($m);
        if (!in_array($m['track'], self::TRACKS, true)) {
            self::fail('course.json "track" must be user, admin or developer.');
        }
        if (empty($m['pages']) || !is_array($m['pages'])) {
            self::fail('course.json has no pages.');
        }
        foreach ($m['pages'] as $i => $page) {
            if (!is_array($page) || !is_string($page['title'] ?? null) || !is_string($page['file'] ?? null)) {
                self::fail("course.json pages[{$i}] needs a title and a file.");
            }
        }
        $quiz = $m['quiz'] ?? null;
        if (!is_array($quiz) || !is_string($quiz['title'] ?? null)) {
            self::fail('course.json has no quiz.');
        }
        self::check_pass_mark($quiz, 'quiz');
        self::check_completion($m);
    }

    /**
     * Checks the manifest fields the importer relies on (v2): the common ones, an optional track,
     * and the sections with their pages and quizzes, all present in the zip.
     *
     * @param array $m
     * @param array<string, int> $entries Entry names in the zip.
     */
    private static function check_manifest_v2(array $m, array $entries): void {
        foreach (['slug', 'lang', 'title', 'classification'] as $key) {
            if (!isset($m[$key]) || !is_string($m[$key]) || trim($m[$key]) === '') {
                self::fail("course.json is missing \"{$key}\".");
            }
        }
        self::check_slug_lang($m);
        if (isset($m['course_key']) && (!is_string($m['course_key']) || !preg_match(self::COURSE_KEY, $m['course_key']))) {
            self::fail('course.json "course_key" must look like training:<slug>:<language>, for example training:safe-handling:en.');
        }
        $track = $m['track'] ?? null;
        if ($track !== null && !in_array($track, self::TRACKS, true)) {
            self::fail('course.json "track" must be null, user, admin or developer.');
        }
        if (empty($m['sections']) || !is_array($m['sections']) || !array_is_list($m['sections'])) {
            self::fail('course.json has no sections.');
        }
        $quizzes = 0;
        foreach ($m['sections'] as $i => $section) {
            if (!is_array($section) || !is_string($section['title'] ?? null) || trim($section['title']) === '') {
                self::fail("course.json sections[{$i}] needs a title.");
            }
            if (!is_array($section['pages'] ?? null) || !array_is_list($section['pages'])) {
                self::fail("course.json sections[{$i}] needs a pages list.");
            }
            foreach ($section['pages'] as $j => $page) {
                if (!is_array($page) || !is_string($page['title'] ?? null) || !is_string($page['file'] ?? null)) {
                    self::fail("course.json sections[{$i}].pages[{$j}] needs a title and a file.");
                }
                if (!str_starts_with($page['file'], 'pages/') || !isset($entries[$page['file']])) {
                    self::fail("sections[{$i}].pages[{$j}].file {$page['file']} is not in the package.");
                }
            }
            $quiz = $section['quiz'] ?? null;
            if ($quiz === null) {
                continue;
            }
            if (!is_array($quiz) || !is_string($quiz['title'] ?? null) || !is_string($quiz['file'] ?? null)) {
                self::fail("course.json sections[{$i}].quiz needs a title and a file.");
            }
            if (!str_starts_with($quiz['file'], 'questions/') || !isset($entries[$quiz['file']])) {
                self::fail("sections[{$i}].quiz.file {$quiz['file']} is not in the package.");
            }
            self::check_pass_mark($quiz, "sections[{$i}].quiz");
            self::check_quiz_keys($quiz, "sections[{$i}].quiz");
            $quizzes++;
        }
        if ($quizzes === 0) {
            self::fail('course.json has no quiz in any section.');
        }
        self::check_completion($m);
    }

    /**
     * @param array $m
     */
    private static function check_slug_lang(array $m): void {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,79}$/', $m['slug'])) {
            self::fail('course.json "slug" is not a valid slug.');
        }
        if (!preg_match('/^[a-z]{2}$/', $m['lang'])) {
            self::fail('course.json "lang" must be a two-letter language code.');
        }
    }

    /**
     * @param array $quiz
     * @param string $where The manifest path of the quiz, for the message.
     */
    private static function check_pass_mark(array $quiz, string $where): void {
        $pass = $quiz['pass_mark_percent'] ?? null;
        if (!is_int($pass) && !is_float($pass) || $pass < 0 || $pass > 100) {
            self::fail("course.json {$where}.pass_mark_percent must be a number from 0 to 100.");
        }
    }

    /**
     * @param array $m
     */
    private static function check_completion(array $m): void {
        if (($m['completion'] ?? null) !== 'all_activities') {
            self::fail('course.json "completion" must be "all_activities".');
        }
    }

    /**
     * The optional course thumbnail: manifest "thumbnail": {"file": "thumbnail.<ext>"}. A picture of at most 1 MB
     * (png, jpg, webp), or an SVG that holds no script, no event handler and no link out.
     *
     * @param ZipArchive $zip
     * @param array $manifest
     * @param array<string, int> $entries
     * @param array<string, array> $stats
     * @return array|null {name, data}
     */
    private static function read_thumbnail(ZipArchive $zip, array $manifest, array $entries, array $stats): ?array {
        $t = $manifest['thumbnail'] ?? null;
        $present = array_values(array_filter(array_keys($entries), fn($n) => str_starts_with($n, 'thumbnail.')));
        if ($t === null) {
            if ($present) {
                self::fail('The package holds a thumbnail that course.json does not name.');
            }
            return null;
        }
        $name = is_array($t) ? ($t['file'] ?? null) : null;
        if (!is_string($name) || !isset($entries[$name]) || !preg_match('~^thumbnail\.(png|jpe?g|webp|svg)$~', $name)) {
            self::fail('course.json "thumbnail" must name a file thumbnail.png, .jpg, .webp or .svg of the package.');
        }
        if ($stats[$name]['size'] > self::MAX_THUMBNAIL) {
            self::fail('The thumbnail is larger than 1 MB.');
        }
        $data = $zip->getFromIndex($entries[$name]);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $ok = $ext === 'svg' ? self::is_safe_svg($data) : self::is_image($data, $ext);
        if (!$ok) {
            self::fail("{$name} is not an acceptable image.");
        }
        return ['name' => $name, 'data' => $data];
    }

    /**
     * A plain SVG: an svg root, no script, no foreign object, no event handler, no link or entity that reaches out.
     *
     * @param string $data
     * @return bool
     */
    private static function is_safe_svg(string $data): bool {
        if (!preg_match('~^\s*(<\?xml[^>]*\?>\s*)?<svg[\s>]~i', $data)) {
            return false;
        }
        return !preg_match('~<script|<foreignObject|<iframe|<embed|<object|<!ENTITY|<!DOCTYPE|\son[a-z]+\s*=|javascript:|(?:href|src)\s*=\s*["\']?\s*(?!#)~i', $data);
    }

    /**
     * Whether the bytes are an image of the type the extension claims (magic bytes).
     *
     * @param string $data
     * @param string $ext
     * @return bool
     */
    private static function is_image(string $data, string $ext): bool {
        $ext = strtolower($ext);
        return match ($ext) {
            'png' => str_starts_with($data, "\x89PNG\r\n\x1a\n"),
            'jpg', 'jpeg' => str_starts_with($data, "\xFF\xD8\xFF"),
            'webp' => substr($data, 0, 4) === 'RIFF' && substr($data, 8, 4) === 'WEBP',
            default => false,
        };
    }

    /**
     * @param string $message
     * @throws moodle_exception
     */
    private static function fail(string $message): void {
        throw new moodle_exception('invalidpackage', 'local_governtraining', '', $message);
    }

    /**
     * "access_groups", when a package has it: up to 20 directory group names of 1 to 64 printable characters.
     *
     * @param array $m
     */
    private static function check_audience(array $m): void {
        if (!array_key_exists('access_groups', $m)) {
            return;
        }
        $groups = $m['access_groups'];
        $ok = is_array($groups) && array_is_list($groups) && count($groups) <= 20;
        foreach ($ok ? $groups : [] as $g) {
            $ok = $ok && is_string($g) && trim($g) !== '' && \core_text::strlen($g) <= 64
                && !preg_match('/[\x00-\x1f\x7f]/', $g);
        }
        if (!$ok) {
            self::fail('course.json "access_groups" must be a list of up to 20 group names of 1 to 64 characters.');
        }
        // An audience goes only on a course that cannot be shared with another training of the same title.
        if (($m['format'] ?? null) === self::FORMAT_V1 || !is_string($m['course_key'] ?? null)
                || !preg_match(self::IDENTIFIED_KEY, $m['course_key'])) {
            self::fail('course.json with "access_groups" needs a "course_key" that names the training '
                . '(training:<app>-<32 hex digits>:<language>). Export it again from an up to date app.');
        }
    }

    /**
     * Whether this package is in sections (v2 or v3: chapters), not the v1 single track.
     *
     * @return bool
     */
    public function is_v2(): bool {
        return $this->manifest['format'] !== self::FORMAT_V1;
    }

    /**
     * Whether this is a v3 package (media and resources).
     *
     * @return bool
     */
    public function is_v3(): bool {
        return $this->manifest['format'] === self::FORMAT_V3;
    }

    /**
     * The keys release B adds to a quiz: "draw" (null, or 1 to question_count) and "needs_marking" (a boolean).
     *
     * @param array $quiz
     * @param string $where The manifest path of the quiz, for the message.
     */
    private static function check_quiz_keys(array $quiz, string $where): void {
        $draw = $quiz['draw'] ?? null;
        if ($draw !== null) {
            $count = $quiz['question_count'] ?? null;
            if (!is_int($draw) || !is_int($count) || $draw < 1 || $draw > $count) {
                $max = is_int($count) ? $count : 0;
                self::fail("course.json {$where}: draw must be from 1 to {$max}.");
            }
        }
        if (isset($quiz['needs_marking']) && !is_bool($quiz['needs_marking'])) {
            self::fail("course.json {$where}: needs_marking must be true or false.");
        }
    }

    /**
     * Refuses the package when this Moodle lacks a component it needs ("requires"), before anything is made.
     *
     * @throws moodle_exception
     */
    public function check_requires(): void {
        $lacking = [];
        foreach ($this->manifest['requires'] ?? [] as $component) {
            [$type, $name] = explode('_', $component, 2);
            if (\core_component::get_component_directory($component) === null) {
                $lacking[] = $component;
            } else if ($type === 'mod') {
                global $DB;
                if (!$DB->record_exists('modules', ['name' => $name, 'visible' => 1])) {
                    $lacking[] = $component;
                }
            }
        }
        if ($lacking) {
            self::fail('This Moodle lacks: ' . implode(', ', $lacking));
        }
    }

    /**
     * Checks the v3 additions to the manifest: requires, media, and each section's activities.
     *
     * @param array $m
     * @param array<string, int> $entries Entry names in the zip.
     */
    private static function check_manifest_v3(array $m, array $entries): void {
        $requires = $m['requires'] ?? [];
        if (!is_array($requires) || !array_is_list($requires)) {
            self::fail('course.json "requires" must be a list.');
        }
        foreach ($requires as $component) {
            if (!is_string($component) || !preg_match('/^(mod|qtype|local)_[a-z0-9]+$/', $component)) {
                self::fail('course.json "requires" holds something that is not a Moodle component.');
            }
        }
        $media = $m['media'] ?? [];
        if (!is_array($media) || !array_is_list($media)) {
            self::fail('course.json "media" must be a list.');
        }
        $ids = [];
        $paths = [];
        foreach ($media as $i => $x) {
            if (!is_array($x)) {
                self::fail("course.json media[{$i}] must be an object.");
            }
            $id = $x['id'] ?? null;
            $kind = $x['kind'] ?? null;
            if (!is_string($id) || !preg_match('/^a[0-9a-f]{12}$/', $id) || isset($ids[$id])) {
                self::fail("course.json media[{$i}].id is not a valid, unique id.");
            }
            if (!is_string($kind) || !isset(self::MEDIA_KINDS[$kind])) {
                self::fail("course.json media[{$i}].kind is not available in this version of the plugin.");
            }
            $path = $x['path'] ?? null;
            if (!is_string($path) || !preg_match('~^media/' . $id . '/([A-Za-z0-9][A-Za-z0-9._-]{0,100}\.([a-z0-9]+))$~', $path, $mm)
                    || !isset($entries[$path])) {
                self::fail("course.json media[{$i}].path is not a file of the package.");
            }
            if (!in_array($mm[2], self::MEDIA_KINDS[$kind][1], true)) {
                self::fail("course.json media[{$i}]: a .{$mm[2]} file is not a {$kind}.");
            }
            if (!is_int($x['size'] ?? null) || $x['size'] < 1 || $x['size'] > self::MEDIA_KINDS[$kind][0]) {
                self::fail("course.json media[{$i}].size is zero or over the limit for a {$kind}.");
            }
            if (!is_string($x['sha256'] ?? null) || !preg_match('/^[0-9a-f]{64}$/', $x['sha256'])) {
                self::fail("course.json media[{$i}].sha256 is not a sha256.");
            }
            if (!is_string($x['classification'] ?? null) || trim($x['classification']) === '') {
                self::fail("course.json media[{$i}] has no classification.");
            }
            $ids[$id] = $kind;
            $paths[$path] = true;
        }
        foreach ($entries as $name => $index) {
            if (str_starts_with($name, 'media/') && !isset($paths[$name])) {
                self::fail("Unexpected file in the package: {$name}");
            }
        }
        foreach ($m['sections'] as $i => $section) {
            if (!array_key_exists('activities', $section)) {
                continue;
            }
            $acts = $section['activities'];
            if (!is_array($acts) || !array_is_list($acts)) {
                self::fail("course.json sections[{$i}].activities must be a list.");
            }
            foreach ($acts as $j => $a) {
                self::check_activity($a, "sections[{$i}].activities[{$j}]", $section, $ids);
            }
        }
    }

    /**
     * @param mixed $a One activity of a section.
     * @param string $where Its manifest path, for the message.
     * @param array $section The section it belongs to.
     * @param array<string, string> $ids Media id => kind.
     */
    private static function check_activity($a, string $where, array $section, array $ids): void {
        if (!is_array($a)) {
            self::fail("course.json {$where} must be an object.");
        }
        $type = $a['type'] ?? null;
        if (!is_string($type) || !in_array($type, self::ACTIVITY_TYPES, true)) {
            self::fail("course.json {$where}: unknown activity type " . (is_string($type) ? "\"{$type}\"" : '') . '.');
        }
        if (!is_string($a['key'] ?? null) || !preg_match('/^[A-Za-z0-9:_-]{1,80}$/', $a['key'])) {
            self::fail("course.json {$where}.key is not a valid key.");
        }
        if (!is_string($a['title'] ?? null) || trim($a['title']) === '') {
            self::fail("course.json {$where} needs a title.");
        }
        if (!is_string($a['classification'] ?? null) || trim($a['classification']) === '') {
            self::fail("course.json {$where} has no classification.");
        }
        $need = function ($id, ?string $kind = null) use ($where, $ids) {
            if (!is_string($id) || !isset($ids[$id])) {
                self::fail("course.json {$where} names a media id that is not in \"media\".");
            }
            if ($kind !== null && $ids[$id] !== $kind) {
                self::fail("course.json {$where} names a media file that is not a {$kind}.");
            }
        };
        switch ($type) {
            case 'page':
                if (!is_int($a['page'] ?? null) || $a['page'] < 0 || $a['page'] >= count($section['pages'])) {
                    self::fail("course.json {$where}.page is not a page of the section.");
                }
                foreach ($a['media'] ?? [] as $id) {
                    $need($id);
                }
                break;
            case 'quiz':
                if (($section['quiz'] ?? null) === null) {
                    self::fail("course.json {$where} is a quiz, but the section has none.");
                }
                break;
            case 'file':
                $need($a['media'] ?? null);
                break;
            case 'folder':
                if (!is_array($a['media'] ?? null) || !array_is_list($a['media']) || !$a['media']) {
                    self::fail("course.json {$where}.media must list the files of the folder.");
                }
                foreach ($a['media'] as $id) {
                    $need($id);
                }
                break;
            case 'url':
                if (!is_string($a['url'] ?? null) || self::link_refusal($a['url']) !== null) {
                    self::fail("course.json {$where}.url must be an http or https address.");
                }
                break;
        }
    }

    /**
     * Why a link may not be used, or null: http(s), a host, no user or password, no control character.
     *
     * @param string $url
     * @return string|null
     */
    public static function link_refusal(string $url): ?string {
        if ($url === '' || strlen($url) > 2000 || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return 'not a plain address';
        }
        $parts = parse_url($url);
        if ($parts === false || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return 'not an http or https address';
        }
        return null;
    }

    /**
     * Unpacks each media file to a temporary file (never into memory), checking the size and sha256 against
     * the manifest and the bytes against the type the name says.
     *
     * @param ZipArchive $zip
     * @param array<string, int> $entries
     * @param array<string, array> $stats
     */
    private function read_media(ZipArchive $zip, array $entries, array $stats): void {
        $dir = make_request_directory();
        foreach ($this->manifest['media'] ?? [] as $x) {
            $name = substr($x['path'], strlen('media/' . $x['id'] . '/'));
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $tmp = $dir . '/' . $x['id'];
            $in = $zip->getStream($x['path']);
            if ($in === false) {
                self::fail("{$x['path']} cannot be read.");
            }
            $out = fopen($tmp, 'wb');
            $size = 0;
            while (!feof($in)) {
                $chunk = fread($in, 1048576);
                if ($chunk === false) {
                    break;
                }
                $size += strlen($chunk);
                if ($size > $x['size']) {
                    break;
                }
                fwrite($out, $chunk);
            }
            fclose($in);
            fclose($out);
            if ($size !== $x['size'] || filesize($tmp) !== $x['size']) {
                self::fail("{$name} does not match its size in course.json.");
            }
            if (!hash_equals($x['sha256'], hash_file('sha256', $tmp))) {
                self::fail("{$name} does not match its sha256 in course.json.");
            }
            $family = self::sniff($tmp);
            $expected = ['jpeg' => 'jpg', 'csv' => 'txt'][$ext] ?? $ext;
            if ($family !== $expected) {
                self::fail("{$name} is not the {$ext} its name says.");
            }
            $this->media[$x['id']] = $x + ['tmp' => $tmp, 'name' => $name];
        }
    }

    /**
     * The family a file is by its BYTES: png jpg webp mp3 ogg wav mp4 m4a webm pdf docx xlsx pptx odt txt, or null.
     * The same table as the kit's skeleton.training.uploads.sniff.
     *
     * @param string $path
     * @return string|null
     */
    public static function sniff(string $path): ?string {
        $fh = fopen($path, 'rb');
        $head = fread($fh, 4096);
        fclose($fh);
        $n = strlen($head);
        if (str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
            return 'png';
        }
        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return 'jpg';
        }
        if ($n >= 12 && substr($head, 0, 4) === 'RIFF') {
            return match (substr($head, 8, 4)) {
                'WEBP' => 'webp',
                'WAVE' => 'wav',
                default => null,
            };
        }
        if (str_starts_with($head, 'ID3') || ($n >= 2 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0)) {
            return 'mp3';
        }
        if (str_starts_with($head, 'OggS')) {
            return 'ogg';
        }
        if ($n >= 12 && substr($head, 4, 4) === 'ftyp') {
            return in_array(substr($head, 8, 4), ['M4A ', 'M4B '], true) ? 'm4a' : 'mp4';
        }
        if (str_starts_with($head, "\x1A\x45\xDF\xA3")) {
            return 'webm';
        }
        if (str_starts_with($head, '%PDF-')) {
            return 'pdf';
        }
        if (str_starts_with($head, "PK\x03\x04")) {
            return self::zip_family($path);
        }
        if (str_starts_with($head, 'PK') || $head === '' || str_contains($head, "\0")) {
            return null;
        }
        // Text: valid UTF-8 (a cut at the 4096th byte may split a character) and no markup.
        $text = $head;
        for ($cut = 0; $cut < 4 && !mb_check_encoding($text, 'UTF-8'); $cut++) {
            $text = substr($head, 0, $n - $cut - 1);
        }
        if (!mb_check_encoding($text, 'UTF-8') || preg_match('~<[A-Za-z!?/]~', $head)) {
            return null;
        }
        return 'txt';
    }

    /**
     * @param string $path A zip on disk.
     * @return string|null docx, xlsx, pptx or odt.
     */
    private static function zip_family(string $path): ?string {
        $z = new ZipArchive();
        if ($z->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }
        try {
            if ($z->numFiles > 20000) {
                return null;
            }
            $names = [];
            for ($i = 0; $i < $z->numFiles; $i++) {
                $names[] = $z->getNameIndex($i);
            }
            if (in_array('[Content_Types].xml', $names, true)) {
                foreach (['word/' => 'docx', 'xl/' => 'xlsx', 'ppt/' => 'pptx'] as $prefix => $family) {
                    foreach ($names as $name) {
                        if (str_starts_with($name, $prefix)) {
                            return $family;
                        }
                    }
                }
            }
            if (($names[0] ?? '') === 'mimetype') {
                $st = $z->statIndex(0);
                if ($st['size'] <= 100 && trim($z->getFromIndex(0)) === 'application/vnd.oasis.opendocument.text') {
                    return 'odt';
                }
            }
            return null;
        } finally {
            $z->close();
        }
    }

    /**
     * The course id number that identifies this training in Moodle. v1: one per slug, audience and
     * language; v2: "govern:" plus the manifest's course_key (training:<slug>:<lang>) when it has one,
     * else slug, audience (when the training has one) and language.
     *
     * @return string
     */
    public function idnumber(): string {
        $m = $this->manifest;
        if (!$this->is_v2()) {
            return "govern:{$m['slug']}:{$m['track']}:{$m['lang']}";
        }
        if (!empty($m['course_key'])) {
            return 'govern:' . $m['course_key'];
        }
        $track = $m['track'] ?? null;
        return $track !== null ? "govern:{$m['slug']}:{$track}:{$m['lang']}" : "govern:{$m['slug']}:{$m['lang']}";
    }

    /**
     * The Moodle course short name: v2 with a course_key = "<slug>-<lang>", followed by the last 8 digits of the
     * identity when the key names one training; otherwise slug, audience (when there is one) and language
     * joined with "-".
     *
     * @return string
     */
    public function shortname(): string {
        $m = $this->manifest;
        if ($this->is_v2() && !empty($m['course_key'])) {
            $short = preg_match(self::IDENTIFIED_KEY, $m['course_key'], $found) ? '-' . substr($found[1], -8) : '';
            return \core_text::substr("{$m['slug']}-{$m['lang']}", 0, 90) . $short;
        }
        return \core_text::substr(implode('-', array_filter([$m['slug'], $m['track'] ?? null, $m['lang']])), 0, 100);
    }
}
