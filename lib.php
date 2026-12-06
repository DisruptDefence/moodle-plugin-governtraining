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
 * Library functions for GOVERN² training plugin.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Inject LDAP attributes into user profile page.
 *
 * @param \core_user\output\myprofile\tree $tree The myprofile tree to add nodes to
 * @param stdClass $user The user object
 * @param bool $iscurrentuser Whether viewing own profile
 * @param stdClass $course The course object (may be null)
 */
function local_governtraining_myprofile_navigation(\core_user\output\myprofile\tree $tree, $user, $iscurrentuser, $course) {
    global $CFG;

    // Only show if LDAP auth is enabled and user is LDAP-authenticated
    if ($user->auth !== 'ldap') {
        return;
    }

    // Get LDAP configuration
    $ldapauth = get_auth_plugin('ldap');
    if (!$ldapauth) {
        return;
    }

    // Fetch additional LDAP attributes
    $ldapattributes = local_governtraining_get_ldap_attributes($user->username, $ldapauth);

    if (empty($ldapattributes)) {
        return;
    }

    // Create a new category for directory information
    $category = new core_user\output\myprofile\category(
        'governdirectory',
        get_string('directoryinfo', 'local_governtraining'),
        'contact'  // Insert after contact category
    );
    $tree->add_category($category);

    // Add LDAP attributes as nodes
    $displayattrs = [
        'rank' => get_string('rank', 'local_governtraining'),
        'unit' => get_string('unit', 'local_governtraining'),
        'title' => get_string('jobtitle', 'local_governtraining'),
        'telephonenumber' => get_string('phone', 'local_governtraining'),
        'mobile' => get_string('mobile', 'local_governtraining'),
        'employeenumber' => get_string('employeenumber', 'local_governtraining'),
    ];

    foreach ($displayattrs as $attr => $label) {
        if (!empty($ldapattributes[$attr])) {
            $value = is_array($ldapattributes[$attr]) ? $ldapattributes[$attr][0] : $ldapattributes[$attr];

            $node = new core_user\output\myprofile\node(
                'governdirectory',
                'govern_' . $attr,
                $label,
                null,
                null,
                format_string($value)
            );
            $tree->add_node($node);
        }
    }
}

/**
 * Fetch additional LDAP attributes for a user.
 *
 * @param string $username The username to look up
 * @param auth_plugin_ldap $ldapauth The LDAP auth plugin instance
 * @return array Array of LDAP attributes
 */
function local_governtraining_get_ldap_attributes($username, $ldapauth) {
    $ldapconnection = $ldapauth->ldap_connect();
    if (!$ldapconnection) {
        return [];
    }

    $contexts = explode(';', $ldapauth->config->contexts);
    $attributes = ['rank', 'unit', 'title', 'telephonenumber', 'mobile', 'employeenumber', 'ou', 'department'];

    $filter = '(&(' . $ldapauth->config->user_attribute . '=' . ldap_filter_addslashes($username) . ')' .
              $ldapauth->config->objectclass . ')';

    $result = [];
    foreach ($contexts as $context) {
        $context = trim($context);
        if (empty($context)) {
            continue;
        }

        $ldapresult = @ldap_search($ldapconnection, $context, $filter, $attributes);
        if (!$ldapresult) {
            continue;
        }

        $entry = ldap_first_entry($ldapconnection, $ldapresult);
        if ($entry) {
            foreach ($attributes as $attr) {
                $values = @ldap_get_values($ldapconnection, $entry, $attr);
                if ($values && $values['count'] > 0) {
                    $result[$attr] = $values['count'] === 1 ? $values[0] : array_slice($values, 1);
                }
            }
            break;  // Found the user, no need to search other contexts
        }
    }

    $ldapauth->ldap_close();
    return $result;
}
