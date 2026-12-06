# local_governtraining — GOVERN² training importer

Version 0.9.0. Moodle 5.2 or later (tested on 5.3.2).

Turns a GOVERN² **course package** (`govern-moodle-course.v1`, `.v2` or `.v3`, built by GOVERN²'s
`training/moodle_course.py`) into a Moodle course whose compliance is tracked natively.

## GOVERN² integration

**Notification redirection:** When the setting **GOVERN² notifications URL** is set (Site Administration → Courses → 
GOVERN² training → Settings), clicking the notification icon in Moodle's top bar redirects to GOVERN² notifications 
instead of opening Moodle's notification popover. This keeps all notifications in one place across the suite. Leave 
the setting empty to use Moodle's built-in notifications.

## The baseline it applies

| Rule | How |
|---|---|
| One course per training **track** (user / admin / developer) and language | course id number `govern:<slug>:<track>:<lang>` |
| Lessons, then the assessment | section 1 "Lessons" (overview + one page per lesson), section 2 "Assessment" (the quiz) |
| Every page must be viewed | page completion: view |
| The quiz must be **passed** | quiz out of 100, pass mark = the package's, **never below 80%** (setting *Minimum pass mark*) |
| Course complete = **all** activities complete | course completion: all activity criteria |
| No certificate | none created |

Importing a training again is refused unless *Replace* is ticked: the activities are rebuilt and
**everyone's completion of that course is reset** (the training changed).

## Auto-links off in our courses (0.7.1)

A course this plugin builds turns off the "Activity names auto-linking" filter in its own course context: the lesson text comes from the Training Builder, and the filter turned ordinary words (for example "Overview") into links to the course's own activities. Other courses and the site setting are unchanged.

## The training player (0.7.0)

The plugin delivers the kit's **training player** (`player/gtplayer.js`, `player/gtplayer.css`, `player/VERSION`; copied from
`app-skeleton-kit` by `moodle-sandbox/scripts/sync_player.py`, which stamps them and refuses edited or stale copies with `--check`).
It makes quick checks and the interactive scenes (zoom map, flow, comparison: beats, camera, "cut the link" toggle) work, and styles
slide content the same as the GOVERN² builder preview.

| Where | Rule |
|---|---|
| Which pages | the view page of a **page** activity whose course module id number starts with `govern:` (the importer sets `govern:<key>` on every activity it makes). No other page, no other course, loads anything |
| How | a hook on `\core\hook\output\before_http_headers` (`db/hooks.php`, `classes/hook_callbacks.php`) adds the CSS and the script (`?v=` first 12 hex of `player/VERSION`) |
| Import answer | `local_governtraining_import_package` returns a new key `player`: the VERSION sha, `''` when the player folder is missing |
| Without the RAPTOR theme patch | cuts are right, scenes use their own beat buttons, arrow keys move slides only |
| Without this plugin version | pages read as static text and pictures |

## Course thumbnail (0.6.0)

A v2 or v3 package may carry `thumbnail.png`, `thumbnail.jpg`, `thumbnail.webp` or `thumbnail.svg` (at most 1 MB) named by
`"thumbnail": {"file": "thumbnail.png"}` in `course.json`. It becomes the course overview file (the picture on the dashboard
cards and course lists), replacing the one there; a package without it leaves the course's picture as it is. An SVG may hold
no script, event handler, external link or entity.

## Enrolment

The plugin turns off self and guest enrolment on every course it imports. Who is enrolled is left to Moodle
(its own cohort, manual or other enrolment, configured on the site); the plugin does not read any directory.

## Format v3 (0.3.0: a training with media and resources)

A v2 manifest plus: `media/<id>/<name>` entries (an image, audio, video or document, each listed in `media` with
its size and sha256; checked by size, hash and magic bytes, never by name; at most 5 MB an image, 25 MB audio or
document, 100 MB video; the package 200 MB zipped, 400 MB unpacked, 1000 entries), a `requires` list of Moodle
components (the package is refused before anything is made when one is missing), and in each section an ordered
`activities` list: `page` (its HTML names a file as `media/<id>/<name>`; it becomes the page's own file), `quiz`,
`file` (a File), `url` (http or https only), `folder`. Each gets the id number `govern:<key>`, a description that
opens with the classification marking, and completes when viewed (the quiz when passed). Any other `type` is
refused. v1 and v2 are read exactly as before.

## Release B (0.4.0: the quiz)

A quiz in a v3 package may carry `draw` (1 to `question_count`) and `needs_marking`. With `draw = n` every
question stays in the quiz's own bank category and the quiz gets n random slots: each attempt draws n of them. The
quiz stays out of 100. `needs_marking` adds the warnings "a person must mark" and, when nobody enrolled in the
course holds `mod/quiz:grade`, "nobody can mark it yet". `requires` may name `qtype_numerical`, `qtype_ordering`,
`qtype_ddwtos`, `qtype_gapselect`, `qtype_essay` (checked before anything is made) and the plugin itself
(`local_governtraining`, so that 0.3.x refuses the package instead of ignoring the draw). An essay is marked by
a person, so the quiz is not complete until it is.

## Format v2 (a training made of chapters)

`course.json` has `"format": "govern-moodle-course.v2"`, an optional `track` (null or user / admin / developer)
and a `sections` list; each section has a `title`, its `pages` and a `quiz` (or `null`):

```
course.json
pages/CC-NN-name.html       chapter CC, page NN (CC 00 = the "About this course" page)
questions/CC.xml            Moodle XML of chapter CC, only for a chapter that has questions
files/assets/<slug>/[<track>/]<name>.(png|jpg|jpeg|webp)
```

| Rule | How |
|---|---|
| One Moodle section per manifest section, in order | named with the section title (the first is "About this course": one page, no quiz) |
| Pages, then the chapter's quiz | pages complete when viewed; a section with `quiz: null` has no quiz |
| One quiz per chapter that has questions | out of 100, pass mark = the quiz's `pass_mark_percent` **never below the site minimum**; attempts, time limit and shuffles from the quiz object; completes when passed; its questions go in that quiz's own question bank |
| Course complete = **all** pages viewed **and every** quiz passed | same course completion as v1 |
| Course id number | `govern:` + the manifest's `course_key` (`training:<identity>:<lang>`; the identity is the app's key and 32 hex digits of the training's id; packages from before kit 0.243.0 used the title's slug); a package without `course_key` gets `govern:<slug>:<track>:<lang>`, or `govern:<slug>:<lang>` when `track` is null |
| Course short name | `<slug>-<lang>-<last 8 of the identity>` (older keys: `<slug>-<lang>`); numbered if another course has it |

At least one section must have a quiz. Re-importing is refused unless *Replace* is ticked, as for v1 (the
activities are rebuilt, completion is reset, surplus sections are removed). The import result's pass mark is the
highest of the quizzes. A `course_key` must match `training:<identity>:<two-letter language>`, else the package is refused. A v1 and a v2 package with the same slug and language therefore give two different courses. v1 packages are read exactly as before.

## Three ways in

- **From GOVERN²** (web service): GOVERN² uploads the package to `/webservice/upload.php`, then
  calls `local_governtraining_import_package(draftitemid, replace)`. Needs the
  *GOVERN² training publishing* service enabled, a service account with
  `local/governtraining:import`, and a token (see the sandbox/moodle README).
- **Upload page:** Site administration → Courses → GOVERN² training → Import a training package.
- **Command line:** `php public/local/governtraining/cli/import.php --file=<zip> [--replace]`

## Package checks

`course.json` is read first and its `format` decides which entry names are accepted.
v1: only `course.json`, `questions.xml`, `pages/NN-name.html` and
`files/assets/<slug>/<track>/<name>.(png|jpg|jpeg|webp)`.
v2: only `course.json`, `pages/CC-NN-name.html`, `questions/CC.xml` and
`files/assets/<slug>/[<track>/]<name>.(png|jpg|jpeg|webp)`. Every page and quiz file the manifest names must be in the zip; images are checked by
content; ≤ 60 MB zipped, ≤ 100 MB unpacked, ≤ 300 files. Page HTML is shown through Moodle's
normal HTML cleaning.
