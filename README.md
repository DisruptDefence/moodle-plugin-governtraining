# local_governtraining — GOVERN² training importer

Version 0.8.1. Moodle 5.2 or later (tested on 5.3.2).

Turns a GOVERN² **course package** (`govern-moodle-course.v1`, `.v2` or `.v3`, built by GOVERN²'s
`training/moodle_course.py`) into a Moodle course whose compliance is tracked natively.

## GOVERN² integration (0.8.0)

**Notification redirection:** When the setting **GOVERN² notifications URL** is set (Site Administration → Courses → 
GOVERN² training → Settings), clicking the notification icon in Moodle's top bar redirects to GOVERN² notifications 
instead of opening Moodle's notification popover. This keeps all notifications in one place across the suite. Leave 
the setting empty to use Moodle's built-in notifications.

**Directory profile display (0.8.1):** For LDAP-authenticated users, additional directory attributes are displayed 
in a "Directory Information" section on user profile pages. This shows rank, unit, position, phone numbers and 
employee number fetched directly from the directory, matching GOVERN's profile display. All Moodle-specific profile 
sections (grades, course reports, forum posts, preferences) remain unchanged and fully functional.

## The baseline it applies

| Rule | How |
|---|---|
| One course per training **audience** (user / admin / developer) and language | course id number `govern:<slug>:<audience>:<lang>` |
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

## Who is enrolled (0.5.0: access groups)

`course.json` may carry `access_groups`, a list of directory group names (up to 20, 64 characters each).

| Rule | How |
|---|---|
| One cohort per group | id number `govern:ldap:<group>`, owned by this plugin, hidden; made on first use |
| The course enrols the cohorts | "Cohort sync" enrolment, role student (the method must be enabled on the site) |
| Republish with other groups | only this plugin's cohort enrolments for groups no longer listed are removed; other cohorts and manual enrolments are never touched |
| Empty list | nobody is enrolled by this plugin (its earlier enrolments are removed) |
| No `access_groups` at all (older packages) | the cohort enrolments are left as they are |
| Self and guest enrolment | disabled on every govern course at each import |
| Membership | read from the directory of LDAP authentication (`auth_ldap`), READ ONLY: by an ad hoc task queued by the import (so publishing never waits for large groups), by the scheduled task (every 15 minutes) and at each sign-in |
| Who a member is | only an entry that Moodle's sign-in would find for its user attribute (the same DN); same name elsewhere, nested groups and computers count for nothing |
| Group not found | the publication says so. Its cohort is emptied only after two scheduled runs in a row miss it; sign-in and the read after an import leave it alone |
| Groups | `groupOfNames` or AD `group` under the setting **Directory group base DN**, matched by `cn`; `member` DNs of people; no nested groups |
| A read that fails | changes nothing, group by group. A successful read of an empty group empties the cohort |

**Needed on the site:** LDAP authentication configured (host, bind account, user contexts, user attribute), the
setting *Directory group base DN*, "Cohort sync" enrolment enabled with its *external unenrol action* set to **Disable course enrolment and remove roles** (a group the directory account stops seeing must not erase grades; the publication warns otherwise), and cron. People are enrolled once they have a
Moodle account (their first sign-in, or the LDAP user sync task). Hiding the course's **name** from other people
(category visibility, site front page, course search) is not done by this plugin.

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
files/assets/<slug>/[<audience>/]<name>.(png|jpg|jpeg|webp)
```

| Rule | How |
|---|---|
| One Moodle section per manifest section, in order | named with the section title (the first is "About this course": one page, no quiz) |
| Pages, then the chapter's quiz | pages complete when viewed; a section with `quiz: null` has no quiz |
| One quiz per chapter that has questions | out of 100, pass mark = the quiz's `pass_mark_percent` **never below the site minimum**; attempts, time limit and shuffles from the quiz object; completes when passed; its questions go in that quiz's own question bank |
| Course complete = **all** pages viewed **and every** quiz passed | same course completion as v1 |
| Course id number | `govern:` + the manifest's `course_key` (`training:<identity>:<lang>`; the identity is the app's key and 32 hex digits of the training's id; packages from before kit 0.243.0 used the title's slug); a package without `course_key` gets `govern:<slug>:<audience>:<lang>`, or `govern:<slug>:<lang>` when `track` is null |
| Course short name | `<slug>-<lang>-<last 8 of the identity>` (older keys: `<slug>-<lang>`); numbered if another course has it |

At least one section must have a quiz. Re-importing is refused unless *Replace* is ticked, as for v1 (the
activities are rebuilt, completion is reset, surplus sections are removed). The import result's pass mark is the
highest of the quizzes. A `course_key` must match `training:<identity>:<two-letter language>`, else the package is refused; with `access_groups` the identity must end in 32 hex digits. A v1 and a v2 package with the same slug and language therefore give two different courses. v1 packages are read exactly as before.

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
`files/assets/<slug>/<audience>/<name>.(png|jpg|jpeg|webp)`.
v2: only `course.json`, `pages/CC-NN-name.html`, `questions/CC.xml` and
`files/assets/<slug>/[<audience>/]<name>.(png|jpg|jpeg|webp)`. Every page and quiz file the manifest names must be in the zip; images are checked by
content; ≤ 60 MB zipped, ≤ 100 MB unpacked, ≤ 300 files. Page HTML is shown through Moodle's
normal HTML cleaning.
