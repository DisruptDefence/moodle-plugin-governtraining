# Tests

Moodle PHPUnit tests for `local_governtraining` (package validation, importer, activities, the web service,
hooks, the no-LDAP guarantee, language files). They are not part of the installable zip.

Run them in the sandbox (a separate `phpu_` table prefix and `/var/www/phpunitdata`; the real site is never touched):

    moodle-sandbox/scripts/run_phpunit.sh [--setup] [--filter <name>]

`fixtures/` holds small packages (all generic text): `v1-small`, `v2-*`, `v3-*` are good, `bad-*` must be refused.
They are rebuilt by `moodle-sandbox/scripts/build_plugin_fixtures.py` from the sandbox packages and the kit's v3 proof tree.
`helper.php` is the shared base class (not a test: its name does not end in `_test.php`).
