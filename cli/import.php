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

/**
 * Imports a GOVERN² course package from the command line.
 *
 *   php local/governtraining/cli/import.php --file=/path/x.moodle-course.zip [--replace]
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognised] = cli_get_params(['file' => '', 'replace' => false, 'help' => false], ['h' => 'help']);
if ($options['help'] || !$options['file']) {
    echo "Imports a GOVERN² course package (govern-moodle-course.v1).\n"
        . "  --file=PATH   the .moodle-course.zip\n"
        . "  --replace     rebuild the course if imported before (resets everyone's completion of it)\n";
    exit($options['help'] ? 0 : 1);
}
\core\session\manager::set_user(get_admin());
try {
    $r = (new \local_governtraining\importer())->import(
        \local_governtraining\package::from_file($options['file']), (bool) $options['replace']);
} catch (moodle_exception $e) {
    cli_error($e->getMessage());
}
echo ($r->created ? 'Created' : 'Replaced') . " course {$r->courseid}: {$r->url}\n";
echo "Pass mark {$r->passmark}%, {$r->activities} activities required for completion.\n";
foreach ($r->warnings as $w) {
    echo "Warning: {$w}\n";
}
