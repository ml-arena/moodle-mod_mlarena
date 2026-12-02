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

namespace mod_mlarena\local;

/**
 * Unit tests for the metric descriptor formatter.
 *
 * @package    mod_mlarena
 * @category   test
 * @copyright  2026 ML-Arena <contact@ml-arena.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_mlarena\local\metric_format
 */
final class metric_format_test extends \basic_testcase {
    /**
     * A metric descriptor with the given presentation fields.
     *
     * @param string $format The descriptor format.
     * @param int $precision Decimals.
     * @param string|null $unit Unit.
     * @return array
     */
    private function spec(string $format, int $precision, ?string $unit = null): array {
        return [
            'key' => 'k',
            'label' => 'Label',
            'format' => $format,
            'unit' => $unit,
            'precision' => $precision,
            'is_ranking' => true,
            'visible' => true,
        ];
    }

    /**
     * Each format renders as the ML-Arena console renders it.
     */
    public function test_format(): void {
        $nbsp = "\u{202F}";
        $this->assertSame(format_float(0.91234, 3), metric_format::format(0.91234, $this->spec('number', 3)));
        $this->assertSame(format_float(1235, 0), metric_format::format(1234.6, $this->spec('integer', 2)));
        $this->assertSame(format_float(91.2, 1) . '%', metric_format::format(0.912, $this->spec('percent', 1)));
        $this->assertSame(format_float(1.5, 2) . $nbsp . 's', metric_format::format(1.5, $this->spec('seconds', 2)));
        $this->assertSame(format_float(1.5, 1) . $nbsp . 'MB', metric_format::format(1572864, $this->spec('bytes', 1)));
        $this->assertSame('0' . $nbsp . 'B', metric_format::format(0, $this->spec('bytes', 1)));
        // A whole size drops its decimals, as on the ML-Arena console.
        $this->assertSame('100' . $nbsp . 'MB', metric_format::format(100 * 1048576, $this->spec('bytes', 2)));
        $this->assertSame(format_float(12, 0) . $nbsp . '€', metric_format::format(12.0, $this->spec('currency', 2, '€')));
        $this->assertSame(format_float(12.5, 2) . $nbsp . '€', metric_format::format(12.5, $this->spec('currency', 2, '€')));
    }

    /**
     * Energy (Wh) and mass (g) read in the largest unit the value reaches, as on the ML-Arena console.
     */
    public function test_format_scaled(): void {
        $nbsp = "\u{202F}";
        $energy = $this->spec('energy', 2);
        $this->assertSame(format_float(0, 2) . $nbsp . 'Wh', metric_format::format(0, $energy));
        $this->assertSame(format_float(0.5, 2) . $nbsp . 'mWh', metric_format::format(0.0005, $energy));
        // Rounding to the precision reaches 1000 mWh: one unit up.
        $this->assertSame(format_float(1, 2) . $nbsp . 'Wh', metric_format::format(0.999996, $energy));
        $this->assertSame(format_float(12.5, 2) . $nbsp . 'Wh', metric_format::format(12.5, $energy));
        $this->assertSame(format_float(1.5, 2) . $nbsp . 'kWh', metric_format::format(1500, $energy));
        $this->assertSame(format_float(1, 2) . $nbsp . 'kWh', metric_format::format(999.996, $energy));
        // The largest unit is the ceiling.
        $this->assertSame(format_float(2500, 2) . $nbsp . 'kWh', metric_format::format(2.5e6, $energy));
        $this->assertSame(format_float(-1.5, 2) . $nbsp . 'kWh', metric_format::format(-1500, $energy));
        $this->assertSame(format_float(-0.5, 2) . $nbsp . 'mWh', metric_format::format(-0.0005, $energy));

        $mass = $this->spec('mass', 1);
        $this->assertSame(format_float(210, 1) . $nbsp . 'mg', metric_format::format(0.21, $mass));
        $this->assertSame(format_float(3.2, 1) . $nbsp . 'g', metric_format::format(3.2, $mass));
        $this->assertSame(format_float(1.2, 1) . $nbsp . 'kg', metric_format::format(1234, $mass));
    }

    /**
     * A format this plugin does not know, and a currency without a unit, read as a plain number.
     */
    public function test_format_unknown(): void {
        $this->assertSame(format_float(1.23457, 5), metric_format::format(1.234567, $this->spec('duration', 5)));
        $this->assertSame(format_float(12.5, 2), metric_format::format(12.5, $this->spec('currency', 2)));
        // The unit of an unknown format goes in the header.
        $this->assertSame('Label (L)', metric_format::header($this->spec('volume', 1, 'L')));
    }

    /**
     * A row without a value yet renders as a dash.
     */
    public function test_format_missing_value(): void {
        $this->assertSame('-', metric_format::format(null, $this->spec('number', 3)));
    }

    /**
     * The unit goes in the header, except for currency where the value carries it.
     */
    public function test_header(): void {
        $this->assertSame('Label (mm)', metric_format::header($this->spec('number', 4, 'mm')));
        $this->assertSame('Label', metric_format::header($this->spec('number', 4)));
        $this->assertSame('Label', metric_format::header($this->spec('currency', 2, '€')));
    }
}
