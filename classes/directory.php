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

namespace local_governtraining;

use core_text;

/**
 * READ ONLY look at directory groups, over the connection of Moodle's LDAP authentication (auth_ldap). Groups are
 * groupOfNames (or Active Directory "group") entries under the setting "groupbasedn", whose "member" values are
 * DNs of people. Nested groups are not followed. Every failure to read is a {@see directory_unreadable}; a search
 * that succeeds and finds nothing is an answer.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class directory {

    /** LDAP result code: the entry does not exist. */
    private const NO_SUCH_OBJECT = 32;
    /** Seconds to wait for the directory to answer. */
    private const TIMEOUT = 10;

    /** @var \auth_plugin_ldap */
    private $auth;
    /** @var mixed The LDAP connection. */
    private $conn;
    /** @var string */
    private string $base;

    /**
     * Connects.
     *
     * @throws directory_unreadable
     */
    public function __construct() {
        global $CFG;
        $this->base = trim((string) get_config('local_governtraining', 'groupbasedn'));
        if ($this->base === '') {
            throw new directory_unreadable('the setting "Directory group base DN" is empty');
        }
        if (!is_enabled_auth('ldap')) {
            throw new directory_unreadable('LDAP authentication is not enabled');
        }
        require_once($CFG->libdir . '/ldaplib.php');
        // A directory that does not answer must not hold a publication or a sign-in for long.
        @ldap_set_option(null, LDAP_OPT_NETWORK_TIMEOUT, self::TIMEOUT);
        try {
            $this->auth = get_auth_plugin('ldap');
            $this->conn = $this->auth->ldap_connect();
        } catch (\Throwable $e) {
            throw new directory_unreadable('the directory could not be reached or refused the sign-in');
        }
    }

    /**
     * @param string $group Group name (cn).
     * @return bool
     * @throws directory_unreadable
     */
    public function has_group(string $group): bool {
        return $this->group_dn($group) !== null;
    }

    /**
     * A member counts only when the sign-in would lead the name made from its entry back to THAT entry: an entry
     * elsewhere with the same user attribute, a nested group or a computer is nobody.
     *
     * @param string $group Group name (cn).
     * @return string[]|null The Moodle user names of its members; null when there is no such group.
     * @throws directory_unreadable
     */
    public function member_usernames(string $group): ?array {
        $dn = $this->group_dn($group);
        if ($dn === null) {
            return null;
        }
        $attribute = core_text::strtolower((string) $this->auth->config->user_attribute);
        if ($attribute === '') {
            $attribute = 'uid'; // The auth plugin's own default for most user types.
        }
        $names = [];
        foreach ($this->members($dn) as $memberdn) {
            $values = $this->read($memberdn, $attribute, true);
            foreach ($values ?? [] as $key => $value) {
                if (core_text::strtolower($key) !== $attribute) {
                    continue;
                }
                foreach ($value as $v) {
                    if ($v !== '' && $this->signs_in_as($v, $memberdn)) {
                        $names[] = core_text::strtolower(
                            core_text::convert($v, $this->auth->config->ldapencoding, 'utf-8'));
                    }
                }
            }
        }
        return array_values(array_unique($names));
    }

    /**
     * @param string $group Group name (cn).
     * @param string $username Moodle user name.
     * @return bool|null Is this person a member (the directory compares the DNs); null when there is no such group.
     * @throws directory_unreadable
     */
    public function is_member(string $group, string $username): ?bool {
        $userdn = $this->find_userdn(core_text::convert($username, 'utf-8', $this->auth->config->ldapencoding));
        if (!$userdn) {
            // Not found and "could not search" look the same here: say we do not know.
            throw new directory_unreadable('the person was not found in the directory');
        }
        if ($this->group_dn($group, '(member=' . ldap_escape($userdn, '', LDAP_ESCAPE_FILTER) . ')') !== null) {
            return true;
        }
        return $this->group_dn($group) === null ? null : false;
    }

    /**
     * @param string $name A user attribute value, as the directory encodes it.
     * @return string|false The DN Moodle's sign-in finds for it.
     */
    private function find_userdn(string $name) {
        $config = $this->auth->config;
        return ldap_find_userdn($this->conn, $name, explode(';', $config->contexts), $config->objectclass,
            $config->user_attribute, $config->search_sub);
    }

    /**
     * @param string $name
     * @param string $dn
     * @return bool Does the sign-in resolve this name to this entry.
     * @throws directory_unreadable
     */
    private function signs_in_as(string $name, string $dn): bool {
        $found = $this->find_userdn($name);
        if ($found && self::normal_dn($found) !== '' && self::normal_dn($found) === self::normal_dn($dn)) {
            return true;
        }
        // "Someone else" or "nobody" is only an answer when the searches work: ldap_find_userdn() hides failures.
        $this->require_searches($name);
        return false;
    }

    /**
     * Runs the sign-in's searches again and refuses to go on when one fails. A user context that does not exist is
     * skipped, as the sign-in does, but not all of them.
     *
     * @param string $name
     * @throws directory_unreadable
     */
    private function require_searches(string $name): void {
        $config = $this->auth->config;
        $filter = '(&' . $config->objectclass . '(' . $config->user_attribute . '=' . ldap_filter_addslashes($name) . '))';
        $searched = 0;
        foreach (array_filter(array_map('trim', explode(';', $config->contexts))) as $context) {
            $result = $config->search_sub
                ? @ldap_search($this->conn, $context, $filter, [$config->user_attribute], 0, -1, self::TIMEOUT)
                : @ldap_list($this->conn, $context, $filter, [$config->user_attribute], 0, -1, self::TIMEOUT);
            if ($result !== false && ldap_errno($this->conn) === 0) {
                $searched++;
            } else if (ldap_errno($this->conn) !== self::NO_SUCH_OBJECT) {
                throw new directory_unreadable('a user search failed: ' . ldap_error($this->conn));
            }
        }
        if ($searched === 0) {
            throw new directory_unreadable('none of the user contexts could be searched');
        }
    }

    /**
     * @param string $dn
     * @return string The DN in one spelling (case and spacing do not matter); '' when it is not one.
     */
    private static function normal_dn(string $dn): string {
        $parts = @ldap_explode_dn($dn, 0);
        if (!$parts) {
            return '';
        }
        unset($parts['count']);
        return core_text::strtolower(implode(',', array_map('trim', $parts)));
    }

    /**
     * @param string $group
     * @param string $and A further filter clause, already escaped.
     * @return string|null The group's DN; null when the search succeeded and found none.
     * @throws directory_unreadable
     */
    private function group_dn(string $group, string $and = ''): ?string {
        $name = core_text::convert($group, 'utf-8', $this->auth->config->ldapencoding);
        $filter = '(&(|(objectClass=groupOfNames)(objectClass=group))(cn=' . ldap_escape($name, '', LDAP_ESCAPE_FILTER)
            . ')' . $and . ')';
        $result = @ldap_search($this->conn, $this->base, $filter, ['cn'], 0, -1, self::TIMEOUT);
        if ($result === false || ldap_errno($this->conn) !== 0) {
            throw new directory_unreadable('the group search failed: ' . ldap_error($this->conn));
        }
        $count = ldap_count_entries($this->conn, $result);
        if ($count === 0) {
            return null;
        }
        if ($count > 1) {
            throw new directory_unreadable('more than one group has that name under the group base');
        }
        return ldap_get_dn($this->conn, ldap_first_entry($this->conn, $result));
    }

    /**
     * All "member" values, including Active Directory's ranged answers for large groups.
     *
     * @param string $dn
     * @return string[]
     * @throws directory_unreadable
     */
    private function members(string $dn): array {
        $members = [];
        $ask = 'member';
        while (true) {
            $attributes = $this->read($dn, $ask, false);
            $next = null;
            $plain = [];
            $ranged = null;
            foreach ($attributes as $key => $values) {
                if (preg_match('/^member;range=\d+-(\d+|\*)$/i', $key, $m)) {
                    $ranged = $values;
                    $next = $m[1] === '*' ? null : 'member;range=' . ($m[1] + 1) . '-*';
                } else if (strcasecmp($key, 'member') === 0) {
                    $plain = $values;
                }
            }
            $members = array_merge($members, $ranged ?? $plain);
            if ($next === null) {
                return $members;
            }
            $ask = $next;
        }
    }

    /**
     * Reads one entry.
     *
     * @param string $dn
     * @param string $attribute
     * @param bool $maybegone A missing entry is an answer (null), not a failure.
     * @return array<string, string[]>|null Attribute name => values.
     * @throws directory_unreadable
     */
    private function read(string $dn, string $attribute, bool $maybegone): ?array {
        $result = @ldap_read($this->conn, $dn, '(objectClass=*)', [$attribute]);
        if ($result === false || ldap_errno($this->conn) !== 0) {
            if ($maybegone && ldap_errno($this->conn) === self::NO_SUCH_OBJECT) {
                return null;
            }
            throw new directory_unreadable('an entry could not be read: ' . ldap_error($this->conn));
        }
        $entry = ldap_first_entry($this->conn, $result);
        if (!$entry) {
            if ($maybegone) {
                return null;
            }
            throw new directory_unreadable('an entry could not be read');
        }
        $out = [];
        foreach (ldap_get_attributes($this->conn, $entry) as $key => $values) {
            if (is_string($key) && is_array($values)) {
                unset($values['count']);
                $out[$key] = array_values($values);
            }
        }
        return $out;
    }
}
