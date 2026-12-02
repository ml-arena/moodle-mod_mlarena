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
 * Restore steps for the mod_mlarena plugin.
 *
 * @package    mod_mlarena
 * @copyright  2026 ML-Arena <contact@ml-arena.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Structure step to restore one mlarena activity.
 */
class restore_mlarena_activity_structure_step extends restore_activity_structure_step {
    /**
     * Define the restore structure.
     *
     * @return array
     */
    protected function define_structure() {
        $paths = [];
        $paths[] = new restore_path_element('mlarena', '/activity/mlarena');

        return $this->prepare_activity_structure($paths);
    }

    /**
     * Process a restored mlarena element.
     *
     * @param array $data The data in need of processing.
     */
    protected function process_mlarena($data) {
        global $DB;

        $data = (object)$data;
        $data->course = $this->get_courseid();
        // A backup made before v1.0.0-rc1 still carries the dropped leaderboardcourseid field.
        unset($data->leaderboardcourseid);

        $newitemid = $DB->insert_record('mlarena', $data);
        $this->apply_activity_instance($newitemid);
    }

    /**
     * Restore related files after execution.
     */
    protected function after_execute() {
        $this->add_related_files('mod_mlarena', 'intro', null);
    }
}
