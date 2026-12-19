<?php

namespace Tests\Unit\Imports;

use App\Domain\Imports\Parsing\ChoiceParser;
use App\Domain\Imports\Parsing\DateParser;
use App\Domain\Imports\Parsing\InvalidValue;
use App\Domain\Imports\Parsing\MoneyParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ParsersTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function money(): array
    {
        return [
            'plain' => ['85000', '85000.00'],
            'symbol and commas' => ['$85,000', '85000.00'],
            'indian grouping' => ['₹12,50,000', '1250000.00'],
            'european' => ['85.000,50 €', '85000.50'],
            'decimals' => ['85000.555', '85000.56'],
            'k suffix' => ['85k', '85000.00'],
            'currency code' => ['USD 92,000', '92000.00'],
        ];
    }

    #[DataProvider('money')]
    public function test_money_values_are_parsed_exactly(string $input, string $expected)
    {
        $this->assertSame($expected, MoneyParser::parse($input));
    }

    public function test_text_is_not_money()
    {
        $this->expectException(InvalidValue::class);
        MoneyParser::parse('negotiable');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function dates(): array
    {
        return [
            'iso' => ['2024-03-15', DateParser::DMY, '2024-03-15'],
            'day first' => ['15/03/2024', DateParser::DMY, '2024-03-15'],
            'month first' => ['03/15/2024', DateParser::MDY, '2024-03-15'],
            'excel serial' => ['45366', DateParser::DMY, '2024-03-15'],
            'month name' => ['15 Mar 2024', DateParser::MDY, '2024-03-15'],
        ];
    }

    #[DataProvider('dates')]
    public function test_dates_are_parsed_in_the_chosen_order(string $input, string $order, string $expected)
    {
        $this->assertSame($expected, DateParser::parse($input, $order)->toDateString());
    }

    public function test_impossible_dates_are_rejected()
    {
        $this->expectException(InvalidValue::class);
        DateParser::parse('31/02/2024', DateParser::DMY);
    }

    public function test_choices_accept_common_spellings()
    {
        $this->assertSame('full_time', ChoiceParser::employmentType('Full-Time')->value);
        $this->assertSame('contract', ChoiceParser::employmentType('Contractor')->value);
        $this->assertSame('terminated', ChoiceParser::status('Resigned')->value);
        $this->assertSame('on_leave', ChoiceParser::status('On Leave')->value);
    }
}
