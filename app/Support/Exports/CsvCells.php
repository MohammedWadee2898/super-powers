<?php

namespace App\Support\Exports;

/**
 * A CSV row a spreadsheet opens safely: text that starts like a formula
 * (= + @ - tab or return) is written with a leading quote so it shows as
 * text, while numbers, negative ones included, stay numbers.
 */
class CsvCells
{
    /**
     * @param  array<int, mixed>  $cells
     * @param  array<int, int>  $textColumns  the cells that hold a code made of digits, such as a voucher number, kept as text
     * @return array<int, mixed>
     */
    public static function safe(array $cells, array $textColumns = []): array
    {
        $cells = array_map(
            fn (mixed $cell): mixed => is_string($cell) && ! is_numeric($cell) && preg_match('/^[=+@\-\t\r]/u', $cell) ? "'".$cell : $cell,
            $cells,
        );

        foreach ($textColumns as $column) {
            $cells[$column] = self::text($cells[$column] ?? null);
        }

        return $cells;
    }

    /**
     * A code of digits written so a spreadsheet keeps its leading zeros
     * (`="000057"` shows as 000057, not 57). Anything else is left as it is;
     * only digits are wrapped, so nothing else can be run as a formula.
     */
    public static function text(mixed $cell): mixed
    {
        return is_string($cell) && preg_match('/^\d+$/', $cell) === 1 ? '="'.$cell.'"' : $cell;
    }
}
