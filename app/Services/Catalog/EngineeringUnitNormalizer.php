<?php

namespace App\Services\Catalog;

use InvalidArgumentException;

/**
 * Shared SI / engineering unit normalizer for Catalog parametric filtering and Backoffice attribute persistence.
 * Normalizes unit-bearing strings (e.g. `72MHz` -> `72000000`, `100nF` -> `0.000000100000`, `10uF` -> `0.000010000000`)
 * into the attribute's canonical `base_unit` using exact BCMath arithmetic (safe for `decimal(30, 12)` storage).
 */
class EngineeringUnitNormalizer
{
    /** Maximum absolute normalized magnitude allowed before rejecting overflow (< 10^15, safely below decimal(30,12) 10^18 cap). */
    public const MAX_ABS_VALUE = '1000000000000000';

    /**
     * Exact case-sensitive SI multipliers per canonical base_unit family.
     *
     * @var array<string, array<string, string>>
     */
    private const UNIT_TABLES = [
        'Hz' => [
            'Hz' => '1',
            'hz' => '1',
            'mHz' => '0.001',
            'kHz' => '1000',
            'KHz' => '1000',
            'khz' => '1000',
            'MHz' => '1000000',
            'Mhz' => '1000000',
            'GHz' => '1000000000',
            'Ghz' => '1000000000',
            'THz' => '1000000000000',
        ],
        'F' => [
            'pF' => '0.000000000001',
            'pf' => '0.000000000001',
            'nF' => '0.000000001',
            'nf' => '0.000000001',
            'uF' => '0.000001',
            'uf' => '0.000001',
            'µF' => '0.000001',
            'μF' => '0.000001',
            'mF' => '0.001',
            'F' => '1',
        ],
        'ohm' => [
            'mΩ' => '0.001',
            'mω' => '0.001',
            'mohm' => '0.001',
            'Ω' => '1',
            'ω' => '1',
            'ohm' => '1',
            'Ohm' => '1',
            'OHM' => '1',
            'R' => '1',
            'kΩ' => '1000',
            'KΩ' => '1000',
            'kohm' => '1000',
            'kOhm' => '1000',
            'kR' => '1000',
            'k' => '1000',
            'K' => '1000',
            'MΩ' => '1000000',
            'Mohm' => '1000000',
            'MOhm' => '1000000',
            'MR' => '1000000',
            'GΩ' => '1000000000',
            'Gohm' => '1000000000',
        ],
        'V' => [
            'nV' => '0.000000001',
            'uV' => '0.000001',
            'µV' => '0.000001',
            'μV' => '0.000001',
            'mV' => '0.001',
            'V' => '1',
            'v' => '1',
            'kV' => '1000',
            'KV' => '1000',
        ],
        'A' => [
            'nA' => '0.000000001',
            'uA' => '0.000001',
            'µA' => '0.000001',
            'μA' => '0.000001',
            'mA' => '0.001',
            'A' => '1',
            'a' => '1',
            'kA' => '1000',
        ],
        'W' => [
            'uW' => '0.000001',
            'µW' => '0.000001',
            'μW' => '0.000001',
            'mW' => '0.001',
            'W' => '1',
            'w' => '1',
            'kW' => '1000',
            'MW' => '1000000',
        ],
        'H' => [
            'pH' => '0.000000000001',
            'nH' => '0.000000001',
            'uH' => '0.000001',
            'µH' => '0.000001',
            'μH' => '0.000001',
            'mH' => '0.001',
            'H' => '1',
        ],
        'C' => [
            '°C' => '1',
            'C' => '1',
            'c' => '1',
        ],
        '%' => [
            '%' => '1',
        ],
        'dBi' => [
            'dBi' => '1',
            'dbi' => '1',
            'dB' => '1',
            'db' => '1',
        ],
        'dB' => [
            'dB' => '1',
            'db' => '1',
            'dBi' => '1',
        ],
        's' => [
            'ns' => '0.000000001',
            'us' => '0.000001',
            'µs' => '0.000001',
            'μs' => '0.000001',
            'ms' => '0.001',
            's' => '1',
        ],
    ];

    /**
     * Normalize a raw numeric/engineering value string into the attribute's canonical `base_unit`.
     * Rejects unknown units, malformed values, and numeric overflow with `InvalidArgumentException`.
     */
    public function normalize(string $rawInput, ?string $baseUnit, ?string $displayUnit = null): string
    {
        $trimmed = trim($rawInput);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Giá trị thông số số học không được để trống.');
        }

        // Allow leading ± (e.g. "±1%", "±5%")
        $clean = preg_replace('/^±\s*/u', '', $trimmed) ?? $trimmed;

        // Pure scientific notation without unit suffix (e.g. "1e-7" in base_unit F)
        if (preg_match('/^([+-]?\d+(?:\.\d+)?)[eE]([+-]?\d+)$/', $clean, $sciMatch)) {
            $decimal = $this->scientificToDecimal($sciMatch[1], (int) $sciMatch[2]);
            $this->assertWithinBounds($decimal, $rawInput);

            return $this->formatNormalized($decimal);
        }

        if (! preg_match('/^([+-]?\d+(?:\.\d+)?)\s*(.*)$/u', $clean, $matches)) {
            throw new InvalidArgumentException("Giá trị thông số '{$rawInput}' không phải dạng số hợp lệ.");
        }

        $number = $matches[1];
        $unitSuffix = trim($matches[2]);

        // Guard absurdly long digit strings before BCMath
        if (strlen(ltrim($number, '+-0')) > 30) {
            throw new InvalidArgumentException("Giá trị thông số '{$rawInput}' vượt quá giới hạn chữ số cho phép.");
        }

        $canonicalBase = $this->canonicalizeBaseUnit($baseUnit ?: $displayUnit);

        if ($unitSuffix === '') {
            $multiplier = '1';
        } elseif ($canonicalBase !== null && isset(self::UNIT_TABLES[$canonicalBase])) {
            $table = self::UNIT_TABLES[$canonicalBase];
            if (! isset($table[$unitSuffix])) {
                throw new InvalidArgumentException("Đơn vị '{$unitSuffix}' không hợp lệ hoặc không tương thích với đơn vị chuẩn '{$canonicalBase}' (giá trị: '{$rawInput}').");
            }
            $multiplier = $table[$unitSuffix];
        } else {
            // Attribute has an unrecognized/custom base_unit: allow exact match with base_unit or displayUnit only
            $allowedCustom = array_values(array_filter([$baseUnit, $displayUnit], static fn (?string $u): bool => $u !== null && trim($u) !== ''));
            if ($allowedCustom !== [] && in_array($unitSuffix, $allowedCustom, true)) {
                $multiplier = '1';
            } else {
                throw new InvalidArgumentException("Đơn vị '{$unitSuffix}' không được hỗ trợ cho thông số này (giá trị: '{$rawInput}').");
            }
        }

        $normalized = bcmul($number, $multiplier, 14);
        $this->assertWithinBounds($normalized, $rawInput);

        return $this->formatNormalized($normalized);
    }

    /**
     * Try normalizing a filter bound; returns null instead of throwing for untrusted query string inputs.
     */
    public function tryNormalize(string $rawInput, ?string $baseUnit, ?string $displayUnit = null): ?string
    {
        try {
            return $this->normalize($rawInput, $baseUnit, $displayUnit);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function canonicalizeBaseUnit(?string $unit): ?string
    {
        if ($unit === null || trim($unit) === '') {
            return null;
        }

        $u = trim($unit);
        $lower = strtolower($u);

        return match (true) {
            $lower === 'hz' => 'Hz',
            $u === 'F' || $lower === 'f' => 'F',
            in_array($lower, ['ohm', 'ω'], true) || $u === 'Ω' => 'ohm',
            $lower === 'v' => 'V',
            $lower === 'a' => 'A',
            $lower === 'w' => 'W',
            $lower === 'h' => 'H',
            $u === '°C' || $lower === 'c' => 'C',
            $u === '%' => '%',
            $lower === 'dbi' => 'dBi',
            $lower === 'db' => 'dB',
            $lower === 's' => 's',
            default => $u,
        };
    }

    private function scientificToDecimal(string $mantissa, int $exponent): string
    {
        if ($exponent > 15 || $exponent < -12) {
            throw new InvalidArgumentException("Giá trị khoa học '{$mantissa}e{$exponent}' vượt quá phạm vi chuẩn hóa cho phép.");
        }

        if ($exponent >= 0) {
            return bcmul($mantissa, '1'.str_repeat('0', $exponent), 14);
        }

        return bcdiv($mantissa, '1'.str_repeat('0', abs($exponent)), 14);
    }

    private function assertWithinBounds(string $decimal, string $rawInput): void
    {
        $abs = ltrim($decimal, '+-');
        if (bccomp($abs, self::MAX_ABS_VALUE, 12) >= 0) {
            throw new InvalidArgumentException("Giá trị thông số '{$rawInput}' sau chuẩn hóa bị tràn số (vượt giới hạn lưu trữ).");
        }
    }

    private function formatNormalized(string $decimal): string
    {
        // Round half-up to 12 decimal places (matches DB decimal(30, 12)) and trim redundant trailing zeros
        $negative = str_starts_with($decimal, '-');
        $abs = ltrim($decimal, '+-');
        $rounded = bcadd($abs, '0.0000000000005', 12);
        $trimmed = rtrim(rtrim($rounded, '0'), '.');
        if ($trimmed === '' || $trimmed === '0') {
            return '0';
        }

        return ($negative ? '-' : '').$trimmed;
    }
}
