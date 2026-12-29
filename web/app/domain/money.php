<?php
declare(strict_types=1);

/** Money is text such as "1000000.00" outside the database and whole cents while calculating. Never a float. */
function money_to_cents(string|int $money): int
{
    if (!preg_match('/^(-?)(\d{1,16})(?:\.(\d{1,2}))?$/', (string) $money, $m)) {
        throw new InvalidArgumentException('Not a money amount.');
    }
    $cents = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '', 2, '0');
    return $m[1] === '-' ? -$cents : $cents;
}

function cents_to_money(int $cents): string
{
    return ($cents < 0 ? '-' : '') . intdiv(abs($cents), 100) . '.' . str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
}

/** Reads what a person typed, such as "1,000,000" or "UGX 50000". Returns null when it is not an amount. */
function parse_money(mixed $value): ?string
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $text = preg_replace('/^UGX\s*|\s+/i', '', trim((string) $value));
    if (!preg_match('/^-?(\d{1,3}(,\d{3})+|\d{1,15})(\.\d{1,2})?$/', $text)) {
        return null;
    }
    return cents_to_money(money_to_cents(str_replace(',', '', $text)));
}

function sum_money(iterable $amounts): string
{
    $total = 0;
    foreach ($amounts as $amount) {
        $total += money_to_cents((string) $amount);
    }
    return cents_to_money($total);
}

/** For display: whole shillings without decimals, otherwise two decimals. */
function show_money(string|int|null $money): string
{
    if ($money === null || $money === '') {
        return '';
    }
    $cents = money_to_cents($money);
    $text = number_format(intdiv(abs($cents), 100)) . (abs($cents) % 100 ? '.' . str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT) : '');
    return ($cents < 0 ? '-' : '') . $text;
}
