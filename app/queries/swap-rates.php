<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';

// #25 The swap fee is one network-wide price with a history. Each change is a
// new swap_rate row keyed by its start time. Old rows are never edited, because
// recorded swaps point at the rate version they used.

// Every version, newest first, with how many swaps used it.
function swapRateHistory(): array
{
    return db()->query('SELECT r.effective_from, r.flat_fee, COUNT(s.activity_id) AS swaps_used
                        FROM swap_rate r
                        LEFT JOIN battery_swap s ON s.rate_effective_from = r.effective_from
                        GROUP BY r.effective_from, r.flat_fee
                        ORDER BY r.effective_from DESC')->fetch_all(MYSQLI_ASSOC);
}

// $startsAt and $now are Dhaka times as 'Y-m-d H:i:s'. Past starts are refused
// so that a new fee can never change which fee an earlier swap appears to use.
function addSwapRate(string $startsAt, string $fee, string $now): void
{
    if ($startsAt < $now) {
        throw new InvalidArgumentException('The start time cannot be in the past. Leave it blank to start now.');
    }
    $stmt = db()->prepare('INSERT INTO swap_rate (effective_from, flat_fee) VALUES (?, ?)');
    $stmt->bind_param('ss', $startsAt, $fee);
    try {
        $stmt->execute();
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() === 1062) {
            throw new InvalidArgumentException('A fee already starts at that exact time. Choose another time.');
        }
        throw $error;
    }
}
