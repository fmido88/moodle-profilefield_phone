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

namespace profilefield_phone\local;

use advanced_testcase;
use profilefield_phone\helper;

/**
 * Tests for resolving the numbers.
 *
 * @package    profilefield_phone
 * @covers     \profilefield_phone\local\numbering
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class numbering_test extends advanced_testcase {
    /**
     * Forget any loaded numbering rules.
     */
    public function setUp(): void {
        parent::setUp();
        metadata::reset();
    }

    /**
     * Forget any loaded numbering rules.
     */
    public function tearDown(): void {
        metadata::reset();
        parent::tearDown();
    }

    /**
     * Every example number of the bundled file.
     *
     * @return array[]
     */
    public static function example_provider(): array {
        $data = json_decode(file_get_contents(metadata::bundled_file()), true);
        $cases = [];
        foreach ($data['regions'] as $alpha2 => $region) {
            foreach (['mobile' => numbering::MOBILE, 'fixed' => numbering::VALID] as $type => $level) {
                if ($region["example_$type"] !== '') {
                    $cases["$alpha2 $type"] = [$alpha2, $region['country_code'], $region["example_$type"], $level];
                }
            }
        }

        return $cases;
    }

    /**
     * Each example is resolved in the national and international forms.
     *
     * The region could be another one sharing the same calling code.
     *
     * @dataProvider example_provider
     * @param string $alpha2
     * @param int    $code
     * @param string $number
     * @param string $level
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('example_provider')]
    public function test_bundled_examples(string $alpha2, int $code, string $number, string $level): void {
        $forms = [
            [$number, $alpha2],
            ["+$code$number", null],
            ["00$code$number", null],
        ];

        foreach ($forms as [$input, $region]) {
            $result = numbering::resolve_by_metadata($input, $region, $level);

            $this->assertNotNull($result, $input);
            $this->assertSame($code, $result['country_code'], $input);
            $this->assertSame($number, $result['number'], $input);
        }
    }

    /**
     * Inputs and what is expected to be left of them.
     *
     * @return array[]
     */
    public static function clean_provider(): array {
        return [
            'Digits'            => ['01001234567', '01001234567'],
            'Separators'        => [' (010) 012-34.567 ', '01001234567'],
            'Plus'              => ['+20 100 123 4567', '+201001234567'],
            'Plus in brackets'  => ['(+20) 1001234567', '+201001234567'],
            'Double zero'       => ['0020 1001234567', '+201001234567'],
            'Arabic digits'     => ['٠١٠٠١٢٣٤٥٦٧', '01001234567'],
            'Persian digits'    => ['۰۱۰۰۱۲۳۴۵۶۷', '01001234567'],
            'Direction mark'    => ["\u{200E}+201001234567\u{200F}", '+201001234567'],
            'Letters'           => ['0100abc', null],
            'Empty'             => ['', null],
            'Plus only'         => ['+', null],
            'Two plus'          => ['++201001234567', null],
            'Too long'          => ['123456789012345678901', null],
            'Markup'            => ['<b>0100</b>', null],
        ];
    }

    /**
     * Only digits and the leading plus are kept.
     *
     * @dataProvider clean_provider
     * @param string  $input
     * @param ?string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('clean_provider')]
    public function test_clean(string $input, ?string $expected): void {
        $this->assertSame($expected, numbering::clean($input));
    }

    /**
     * Numbers and the levels which accept them.
     *
     * @return array[]
     */
    public static function level_provider(): array {
        return [
            'EG mobile'   => ['01001234567', 'EG', true, true, true],
            'GB landline' => ['2079460000', 'GB', false, true, true],
            'EG unknown'  => ['1999999999', 'EG', false, false, true],
            'EG short'    => ['123', 'EG', false, false, false],
        ];
    }

    /**
     * Each level is less strict than the previous one.
     *
     * @dataProvider level_provider
     * @param string $input
     * @param string $alpha2
     * @param bool   $mobile
     * @param bool   $valid
     * @param bool   $possible
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('level_provider')]
    public function test_levels(string $input, string $alpha2, bool $mobile, bool $valid, bool $possible): void {
        $expected = [numbering::MOBILE => $mobile, numbering::VALID => $valid, numbering::POSSIBLE => $possible];

        foreach ($expected as $level => $accepted) {
            $this->assertSame($accepted, numbering::resolve_by_metadata($input, $alpha2, $level) !== null, $level);
            $this->assertSame($accepted, numbering::resolve_national($input, $alpha2, $level) !== null, $level);
        }
    }

    /**
     * A national number cannot be of another country.
     */
    public function test_resolve_national_refuses_other_calling_code(): void {
        $this->assertNull(numbering::resolve_national('+447400123456', 'EG', numbering::VALID));
        $this->assertNull(numbering::resolve_national('01001234567', 'ZZ', numbering::VALID));
    }

    /**
     * A whole number without the plus sign may be local or international.
     */
    public function test_resolve_whole_without_plus(): void {
        $local = numbering::resolve_whole('01001234567', numbering::VALID, 'EG');
        $this->assertSame('EG', $local['alpha2']);
        $this->assertSame('1001234567', $local['number']);

        $international = numbering::resolve_whole('447400123456', numbering::VALID, 'EG');
        $this->assertSame('GB', $international['alpha2']);
        $this->assertSame('7400123456', $international['number']);

        $this->assertNull(numbering::resolve_whole('rubbish', numbering::POSSIBLE, 'EG'));
    }

    /**
     * Numbers for which the library and the fallback must agree.
     *
     * @return array[]
     */
    public static function agreement_provider(): array {
        return [
            ['01001234567', 'EG', numbering::MOBILE],
            ['+447400123456', null, numbering::MOBILE],
            ['+12015550123', null, numbering::VALID],
            ['1734567890', 'DE', numbering::MOBILE],
            ['0612345678', 'IT', numbering::VALID],
            ['2079460000', 'GB', numbering::MOBILE],
            ['1999999999', 'EG', numbering::VALID],
        ];
    }

    /**
     * The fallback gives the same answers as the library.
     *
     * @dataProvider agreement_provider
     * @param string  $input
     * @param ?string $alpha2
     * @param string  $level
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('agreement_provider')]
    public function test_fallback_agrees_with_library(string $input, ?string $alpha2, string $level): void {
        if (helper::get_helper() === null) {
            $this->markTestSkipped('The library libphonenumber does not exist in this version of Moodle.');
        }

        $keys = ['alpha2' => true, 'country_code' => true, 'number' => true];
        $library = numbering::resolve_by_library($input, $alpha2, $level);
        $fallback = numbering::resolve_by_metadata($input, $alpha2, $level);

        $this->assertSame(
            $library ? array_intersect_key($library, $keys) : null,
            $fallback ? array_intersect_key($fallback, $keys) : null
        );
    }
}
