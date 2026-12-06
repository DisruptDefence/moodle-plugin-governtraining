# Installing local_governtraining

Moodle 5.2 or later. The zip unpacks to one folder, `governtraining`; Moodle needs it named after the plugin.

1. Unzip it into `<moodle>/public/local/` (so that `<moodle>/public/local/governtraining/version.php` exists).
2. Run the upgrade: `php admin/cli/upgrade.php --non-interactive` (or open Site administration and follow the page), then
   `php admin/cli/purge_caches.php`.
3. Publishing from GOVERN² (optional): turn on web services and the REST protocol, enable the service
   **GOVERN² training publishing** (it is off after install), give a service account the capability
   `local/governtraining:import` plus what it needs to build a course (see README, "Service account"), authorise that
   account on the service and create its token. Set `MOODLE_URL` and `MOODLE_TOKEN` in GOVERN².
4. Manual import: Site administration, Courses, GOVERN² training, Import a training package. Command line:
   `php public/local/governtraining/cli/import.php --file=<package.zip> [--replace]`.

The plugin has no directory (LDAP) code and no scheduled task. Self and guest enrolment are turned off on every course it
imports; who gets in is Moodle's own enrolment.

Upgrading: unzip over the old folder (delete it first), then run step 2. The tests are not in this zip.
