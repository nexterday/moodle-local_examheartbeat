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
 * Message providers for the Exam Heartbeat plugin.
 *
 * @package    local_examheartbeat
 * @author     Nexterday (https://github.com/Nexterday)
 * @copyright  2026 Nexterday
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Upgrades the plugin.
 *
 * @param int $oldversion The version being upgraded from.
 * @return bool
 */
function xmldb_local_examheartbeat_upgrade(int $oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026121002) {
        $table = new xmldb_table('local_examheartbeat_config');
        $field = new xmldb_field('endednotified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'lastpoll');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026121002, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121003) {
        // Message providers use MESSAGE_DEFAULT_ENABLED, and the char columns lost their empty string defaults.
        upgrade_plugin_savepoint(true, 2026121003, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121004) {
        // The dashboard and the learner script now read their settings from data attributes.
        upgrade_plugin_savepoint(true, 2026121004, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121005) {
        // New appearance window: themes and accent colours are stored in the browser, nothing to migrate.
        upgrade_plugin_savepoint(true, 2026121005, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121006) {
        // Wider learner drawer, tabs wrap instead of scrolling.
        upgrade_plugin_savepoint(true, 2026121006, 'local', 'examheartbeat');
    }

    return true;
}
