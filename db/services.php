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
 * Web service used by GOVERN² to publish a training straight into Moodle.
 *
 * GOVERN² uploads the package to /webservice/upload.php (gets a draft item id), then calls
 * local_governtraining_import_package with that id.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_governtraining_import_package' => [
        'classname' => \local_governtraining\external\import_package::class,
        'description' => 'Create (or replace) a compliance course from a GOVERN² course package.',
        'type' => 'write',
        'capabilities' => 'local/governtraining:import',
    ],
];

$services = [
    'GOVERN² training publishing' => [
        'shortname' => 'govern_training',
        'functions' => ['local_governtraining_import_package'],
        'restrictedusers' => 1,      // Only users authorised on this service may use it.
        'enabled' => 0,              // Off until an admin turns it on (see README).
        'uploadfiles' => 1,
        'downloadfiles' => 0,
    ],
];
