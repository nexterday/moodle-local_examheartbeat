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

namespace local_examheartbeat\local;

/**
 * Screenshots shared by learners, stored with the file API.
 *
 * @package    local_examheartbeat
 * @author     Nexterday (https://github.com/Nexterday)
 * @copyright  2026 Nexterday
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class screenshots {
    /** @var int Largest accepted image in bytes. */
    public const MAXBYTES = 614400;

    /** @var string File area name. */
    public const AREA = 'screenshot';

    /**
     * Checks and stores a screenshot.
     *
     * @param \stdClass $session The learner's session.
     * @param string $base64 Image data, with or without a data URL prefix.
     * @param string $reason Why it was taken: periodic, requested, alert or manual.
     * @param int $width Image width.
     * @param int $height Image height.
     * @param int $now Current time.
     * @return int Screenshot id.
     */
    public static function store(\stdClass $session, string $base64, string $reason, int $width, int $height, int $now): int {
        global $DB;
        $base64 = preg_replace('#^data:image/jpeg;base64,#', '', $base64);
        $binary = base64_decode($base64, true);
        if ($binary === false || strlen($binary) < 100 || strlen($binary) > self::MAXBYTES || substr($binary, 0, 3) !== "\xFF\xD8\xFF") {
            throw new \moodle_exception('badscreenshot', 'local_examheartbeat');
        }
        $cfg = config_manager::get((int) $session->quizid);
        $last = $DB->get_field_sql(
            'SELECT MAX(timecreated) FROM {local_examheartbeat_shot} WHERE sessionid = :sessionid',
            ['sessionid' => $session->id]
        );
        $reason = in_array($reason, ['periodic', 'requested', 'alert', 'manual'], true) ? $reason : 'periodic';
        if ($reason === 'periodic' && $last && $now - (int) $last < max(5, (int) ($cfg['shotinterval'] / 2))) {
            throw new \moodle_exception('screenshottoofast', 'local_examheartbeat');
        }
        if ($reason !== 'requested' && $last && $now - (int) $last < 3) {
            throw new \moodle_exception('screenshottoofast', 'local_examheartbeat');
        }
        $id = $DB->insert_record('local_examheartbeat_shot', (object) [
            'quizid' => $session->quizid,
            'cmid' => $session->cmid,
            'sessionid' => $session->id,
            'userid' => $session->userid,
            'reason' => $reason,
            'filesize' => strlen($binary),
            'width' => logic::clamp($width, 0, 10000),
            'height' => logic::clamp($height, 0, 10000),
            'timecreated' => $now,
        ]);
        $context = \context_module::instance((int) $session->cmid);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'local_examheartbeat',
            'filearea' => self::AREA,
            'itemid' => $id,
            'filepath' => '/',
            'filename' => $id . '.jpg',
            'mimetype' => 'image/jpeg',
            'userid' => $session->userid,
        ], $binary);
        events::log((int) $session->quizid, (int) $session->id, (int) $session->userid, 'snapshot_taken', logic::SEV_INFO, $reason, '', 0, $now);
        return (int) $id;
    }

    /**
     * Recent screenshots of a learner, newest first.
     *
     * @param int $quizid Quiz id.
     * @param int $userid Learner id.
     * @param int $limit Maximum number.
     * @return array[]
     */
    public static function recent(int $quizid, int $userid, int $limit = 12): array {
        global $DB;
        $rows = $DB->get_records(
            'local_examheartbeat_shot',
            ['quizid' => $quizid, 'userid' => $userid],
            'id DESC',
            '*',
            0,
            $limit
        );
        $out = [];
        foreach ($rows as $row) {
            $url = \moodle_url::make_pluginfile_url(
                \context_module::instance((int) $row->cmid)->id,
                'local_examheartbeat',
                self::AREA,
                $row->id,
                '/',
                $row->id . '.jpg'
            );
            $out[] = [
                'id' => (int) $row->id,
                'time' => (int) $row->timecreated,
                'reason' => $row->reason,
                'url' => $url->out(false),
                'width' => (int) $row->width,
                'height' => (int) $row->height,
            ];
        }
        return $out;
    }

    /**
     * Deletes screenshots older than the retention period, or all screenshots of a quiz.
     *
     * @param int $before Delete shots created before this time.
     * @param int $quizid Quiz id, 0 for every quiz.
     * @return int Number deleted.
     */
    public static function purge(int $before, int $quizid = 0): int {
        global $DB;
        $select = 'timecreated < :before';
        $params = ['before' => $before];
        if ($quizid) {
            $select .= ' AND quizid = :quizid';
            $params['quizid'] = $quizid;
        }
        $rows = $DB->get_records_select('local_examheartbeat_shot', $select, $params, '', 'id, cmid');
        $fs = get_file_storage();
        foreach ($rows as $row) {
            $context = \context_module::instance((int) $row->cmid, IGNORE_MISSING);
            if ($context) {
                $fs->delete_area_files($context->id, 'local_examheartbeat', self::AREA, $row->id);
            }
        }
        if ($rows) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_keys($rows), SQL_PARAMS_NAMED);
            $DB->delete_records_select('local_examheartbeat_shot', "id $insql", $inparams);
        }
        return count($rows);
    }
}
