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
 * Display formatting of a leaderboard value through its ML-Arena metric descriptor.
 *
 * A descriptor is one entry of the leaderboard envelope's `challenge.metrics`
 * (ML-Arena's `MetricSpec`): `key`, `label`, `format`, `unit`, `precision`,
 * `is_ranking`, `visible`, ... Its `format`, `unit` and `precision` are the only
 * presentation inputs, as on the ML-Arena console:
 *
 * - `number`: the value at `precision` decimals;
 * - `integer`: the value rounded, no decimals;
 * - `percent`: a fraction shown x100 with a `%` sign;
 * - `seconds`: the value with an `s` suffix;
 * - `bytes`: the value scaled to B / KB / MB / GB / TB (base 1024);
 * - `currency`: the value with its `unit`; a whole amount drops its decimals;
 * - `energy`: a value in Wh, scaled to mWh / Wh / kWh;
 * - `mass`: a value in g, scaled to mg / g / kg.
 *
 * A non-currency `unit` belongs to the column header, not to the value.
 * A format this plugin does not know (one a newer ML-Arena added), and a
 * currency without a unit, read as a plain number at `precision`, so a new
 * format never takes a board down.
 *
 * @package    mod_mlarena
 * @copyright  2026 ML-Arena <contact@ml-arena.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class metric_format {
    /** @var string Narrow no-break space between a value and its unit. */
    protected const NARROW_NBSP = "\u{202F}";

    /** @var string[] Byte scale units. */
    protected const BYTE_UNITS = ['B', 'KB', 'MB', 'GB', 'TB'];

    /**
     * @var array[] The scaled formats' units, smallest first, each [name, factor to the base unit]:
     * `energy` values are in Wh, `mass` values in g (ML-Arena's `metrics_schema`).
     */
    protected const SCALED_UNITS = [
        'energy' => [['mWh', 1e-3], ['Wh', 1.0], ['kWh', 1e3]],
        'mass' => [['mg', 1e-3], ['g', 1.0], ['kg', 1e3]],
    ];

    /**
     * Format a value as its descriptor declares it.
     *
     * @param mixed $value The row value (a number, or null when there is no value yet).
     * @param array $spec The metric descriptor.
     * @return string The display text ('-' when there is no value).
     */
    public static function format($value, array $spec): string {
        if (!is_int($value) && !is_float($value)) {
            return '-';
        }
        $value = (float)$value;
        $precision = (int)$spec['precision'];

        switch ($spec['format']) {
            case 'integer':
                return format_float(round($value), 0);
            case 'percent':
                return format_float($value * 100, $precision) . '%';
            case 'seconds':
                return format_float($value, $precision) . self::NARROW_NBSP . 's';
            case 'bytes':
                return self::format_bytes($value, $precision);
            case 'currency':
                if (empty($spec['unit'])) {
                    return format_float($value, $precision);
                }
                $digits = floor($value) == $value ? format_float($value, 0) : format_float($value, $precision);
                return $digits . self::NARROW_NBSP . $spec['unit'];
            case 'energy':
            case 'mass':
                return self::format_scaled($value, $precision, self::SCALED_UNITS[$spec['format']]);
            default:
                // The `number` format, and any format this plugin does not know.
                return format_float($value, $precision);
        }
    }

    /**
     * The descriptor shown beside a platform `energy` value: the platform `co2e` one, when the
     * declaration hides it (the ML-Arena console prints "… CO₂e" in the energy cell).
     *
     * @param array[] $specs Every descriptor of the board.
     * @param array $spec The descriptor of the cell.
     * @return array|null The `co2e` descriptor, or null.
     */
    public static function footprint_companion(array $specs, array $spec): ?array {
        if (($spec['source'] ?? null) !== 'platform' || $spec['key'] !== 'energy') {
            return null;
        }
        foreach ($specs as $other) {
            if (($other['source'] ?? null) === 'platform' && $other['key'] === 'co2e') {
                return empty($other['visible']) ? $other : null;
            }
        }
        return null;
    }

    /**
     * The column header of a descriptor: its label, plus the unit when the value does not carry it.
     *
     * @param array $spec The metric descriptor.
     * @return string Plain text (escape before output).
     */
    public static function header(array $spec): string {
        if (!empty($spec['unit']) && $spec['format'] !== 'currency') {
            return $spec['label'] . ' (' . $spec['unit'] . ')';
        }
        return $spec['label'];
    }

    /**
     * A byte count scaled to B / KB / MB / GB / TB (base 1024).
     *
     * @param float $bytes The byte count.
     * @param int $precision Decimals above the byte unit.
     * @return string
     */
    protected static function format_bytes(float $bytes, int $precision): string {
        if ($bytes == 0) {
            return '0' . self::NARROW_NBSP . 'B';
        }
        $i = (int)min(count(self::BYTE_UNITS) - 1, max(0, floor(log(abs($bytes)) / log(1024))));
        $scaled = $bytes / (1024 ** $i);
        // A whole size drops its decimals ("100 MB", not "100.00 MB"), as on the ML-Arena console.
        return format_float($scaled, floor($scaled) == $scaled ? 0 : $precision) . self::NARROW_NBSP . self::BYTE_UNITS[$i];
    }

    /**
     * A value scaled to the largest unit it reaches (mWh / Wh / kWh, mg / g / kg), the base unit for 0.
     *
     * One unit up when rounding to `precision` reaches 1000 (0.99999 Wh at 2
     * decimals reads 1.00 Wh, not 1000.00 mWh), as on the ML-Arena console.
     *
     * @param float $value The value in the base unit (Wh or g).
     * @param int $precision Decimals.
     * @param array[] $units The units, smallest first, each [name, factor].
     * @return string
     */
    protected static function format_scaled(float $value, int $precision, array $units): string {
        $i = 1;
        if ($value != 0) {
            $i = 0;
            foreach ($units as $j => $unit) {
                if (abs($value) >= $unit[1]) {
                    $i = $j;
                }
            }
            if ($i < count($units) - 1 && round(abs($value) / $units[$i][1], $precision) >= 1000) {
                $i++;
            }
        }
        return format_float($value / $units[$i][1], $precision) . self::NARROW_NBSP . $units[$i][0];
    }
}
