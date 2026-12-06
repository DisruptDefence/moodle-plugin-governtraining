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
 * Admin settings and the manual import page (Site administration > Courses > Govern training).
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('courses', new admin_category('local_governtraining',
        new lang_string('pluginname', 'local_governtraining')));

    $ADMIN->add('local_governtraining', new admin_externalpage('local_governtraining_import',
        new lang_string('importpage', 'local_governtraining'),
        new moodle_url('/local/governtraining/import.php'),
        'local/governtraining:import'));

    $settings = new admin_settingpage('local_governtraining_settings',
        new lang_string('settings', 'local_governtraining'));
    $settings->add(new admin_setting_configtext('local_governtraining/categoryname',
        new lang_string('categoryname', 'local_governtraining'),
        new lang_string('categoryname_desc', 'local_governtraining'),
        'Training', PARAM_TEXT));
    $settings->add(new admin_setting_configtext('local_governtraining/minpassmark',
        new lang_string('minpassmark', 'local_governtraining'),
        new lang_string('minpassmark_desc', 'local_governtraining'),
        80, PARAM_INT));
    $settings->add(new admin_setting_configtext('local_governtraining/groupbasedn',
        new lang_string('groupbasedn', 'local_governtraining'),
        new lang_string('groupbasedn_desc', 'local_governtraining'),
        '', PARAM_RAW_TRIMMED));
    $settings->add(new admin_setting_configtext('local_governtraining/governurl',
        new lang_string('governurl', 'local_governtraining'),
        new lang_string('governurl_desc', 'local_governtraining'),
        '', PARAM_URL));
    $ADMIN->add('local_governtraining', $settings);
}
