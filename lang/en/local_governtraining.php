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
 * English strings.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['alreadyimported'] = 'This training is already in Moodle ({$a}). Tick "Replace" to rebuild it; everyone\'s completion of it is reset.';
$string['categoryname'] = 'Course category';
$string['categoryname_desc'] = 'Name of the category imported trainings go in (created on first import).';
$string['governtraining:import'] = 'Import GOVERN² trainings';
$string['governurl'] = 'GOVERN² notifications URL';
$string['governurl_desc'] = 'The URL of your GOVERN² instance (e.g., https://govern.example.com). When set, clicking the notification icon in Moodle will open GOVERN² notifications instead. Leave empty to use Moodle\'s built-in notifications.';
$string['groupbasedn'] = 'Directory group base DN';
$string['groupbasedn_desc'] = 'Where the groups a training names are looked up (subtree), for example ou=Groups,dc=example,dc=org. Read over the connection of LDAP authentication. Empty: access groups are not filled.';
$string['imported'] = 'Training imported: {$a}';
$string['importpage'] = 'Import a training package';
$string['importpage_help'] = 'Upload a course package built in GOVERN² (Training → Build → Moodle course). Each page must be viewed and the quiz passed; the course is complete when all of them are.';
$string['invalidpackage'] = 'Invalid training package: {$a}';
$string['minpassmark'] = 'Minimum pass mark (%)';
$string['minpassmark_desc'] = 'A package asking for a lower pass mark gets this one instead.';
$string['needsmarking'] = 'This quiz has a question a person must mark (mod/quiz:grade).';
$string['nomarker'] = 'Nobody in this course can mark it yet.';
$string['package'] = 'Course package (.moodle-course.zip)';
$string['pluginname'] = 'GOVERN² training';
$string['privacy:metadata'] = 'The GOVERN² training importer stores no personal data; courses it creates use Moodle\'s own completion tracking.';
$string['replace'] = 'Replace if already imported (resets completion)';
$string['settings'] = 'Settings';
$string['tasksync'] = 'Copy govern course audiences from the directory';

// Profile page - LDAP attributes
$string['directoryinfo'] = 'Directory Information';
$string['rank'] = 'Rank';
$string['unit'] = 'Unit';
$string['jobtitle'] = 'Position';
$string['phone'] = 'Phone';
$string['mobile'] = 'Mobile';
$string['employeenumber'] = 'Employee Number';
