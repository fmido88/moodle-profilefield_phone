<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Builds data/phonedata.json from the metadata of libphonenumber.
 *
 * Runs outside Moodle, see .github/workflows/update-phonedata.yml:
 *     php build-phonedata.php <composer vendor directory> <output file>
 *
 * @package    profilefield_phone
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// phpcs:disable moodle.Files.RequireLogin.Missing

use Composer\InstalledVersions;
use libphonenumber\PhoneNumberDesc;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;

if (PHP_SAPI !== 'cli' || $argc !== 3) {
    exit("Usage: php build-phonedata.php <vendor directory> <output file>\n");
}

require($argv[1] . '/autoload.php');

$util = PhoneNumberUtil::getInstance();

$pattern = static fn (?PhoneNumberDesc $desc): string => $desc === null ? '' : (string)$desc->getNationalNumberPattern();
$lengths = static fn (?PhoneNumberDesc $desc): array => $desc === null || $pattern($desc) === ''
    ? [] : array_values(array_filter($desc->getPossibleLength(), static fn ($length) => $length > 0));

$regions = [];
$supported = $util->getSupportedRegions();
sort($supported);

foreach ($supported as $region) {
    $meta = $util->getMetadataForRegion($region);
    $code = $meta->getCountryCode();
    $general = $lengths($meta->getGeneralDesc());

    // An empty list of lengths means "same as the general description".
    $typelengths = static fn (?PhoneNumberDesc $desc): array => $pattern($desc) === '' ? [] : ($lengths($desc) ?: $general);

    $other = array_filter(array_unique(array_map($pattern, [
        $meta->getTollFree(), $meta->getPremiumRate(), $meta->getSharedCost(), $meta->getVoip(),
        $meta->getPersonalNumber(), $meta->getPager(), $meta->getUan(), $meta->getVoicemail(),
    ])));

    $example = static function ($type) use ($util, $region) {
        $number = $util->getExampleNumberForType($region, $type);
        return $number ? $util->getNationalSignificantNumber($number) : '';
    };

    $regions[$region] = [
        'country_code'     => $code,
        'main'             => $util->getRegionCodeForCountryCode($code) === $region,
        'prefix'           => (string)$meta->getNationalPrefixForParsing(),
        'prefix_transform' => (string)$meta->getNationalPrefixTransformRule(),
        'leading_digits'   => (string)$meta->getLeadingDigits(),
        'general'          => $pattern($meta->getGeneralDesc()),
        'mobile'           => $pattern($meta->getMobile()),
        'fixed'            => $pattern($meta->getFixedLine()),
        'other'            => implode('|', $other),
        'mobile_lengths'   => $typelengths($meta->getMobile()),
        'fixed_lengths'    => $typelengths($meta->getFixedLine()),
        'example_mobile'   => $example(PhoneNumberType::MOBILE),
        'example_fixed'    => $example(PhoneNumberType::FIXED_LINE),
    ];
}

$data = [
    'schema'  => 1,
    'source'  => 'giggsey/libphonenumber-for-php-lite',
    'version' => ltrim(InstalledVersions::getPrettyVersion('giggsey/libphonenumber-for-php-lite'), 'v'),
    'regions' => $regions,
];

// One region per line keeps the weekly differences readable.
$lines = [];
foreach ($regions as $region => $info) {
    $lines[] = json_encode($region) . ': ' . json_encode($info, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}
$head = json_encode(array_diff_key($data, ['regions' => 1]), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$json = substr($head, 0, -1) . ",\"regions\":{\n" . implode(",\n", $lines) . "\n}}\n";

if (json_decode($json, true) !== $data) {
    fwrite(STDERR, "The generated file does not match the source data.\n");
    exit(1);
}

file_put_contents($argv[2], $json);
echo count($regions) . " regions written, libphonenumber {$data['version']}.\n";
