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
 * Manual import page: Site administration > Courses > GOVERN² training > Import a training package.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_governtraining_import');
$form = new \local_governtraining\form\upload_form();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('importpage', 'local_governtraining'));
echo html_writer::tag('p', get_string('importpage_help', 'local_governtraining'));

if ($data = $form->get_data()) {
    $path = make_request_directory() . '/package.zip';
    $form->save_file('package', $path, true);
    try {
        $r = (new \local_governtraining\importer())->import(
            \local_governtraining\package::from_file($path), !empty($data->replace));
        echo $OUTPUT->notification(get_string('imported', 'local_governtraining',
            html_writer::link($r->url, s(get_course($r->courseid)->fullname))), 'success');
        foreach ($r->warnings as $w) {
            echo $OUTPUT->notification(s($w), 'warning');
        }
    } catch (moodle_exception $e) {
        echo $OUTPUT->notification($e->getMessage(), 'error');
    }
}
$form->display();
echo $OUTPUT->footer();
