<?php
declare(strict_types=1);

function validateProfile(array $data): void
{
    foreach (['shop_name' => 160, 'area' => 100, 'street_address' => 255] as $field => $limit) {
        if ($data[$field] === '' || mb_strlen($data[$field], 'UTF-8') > $limit) {
            throw new InvalidArgumentException('Check the shop name, area and street address.');
        }
    }
    foreach (['latitude' => 90, 'longitude' => 180] as $field => $limit) {
        if (!is_numeric($data[$field]) || abs((float) $data[$field]) > $limit) {
            throw new InvalidArgumentException('Enter a valid latitude and longitude.');
        }
    }
}

// Accept multiple intervals per day. A blank day means closed.
function parseHours(array $hours, array $days): array
{
    $intervals = [];
    $time = '(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?';
    foreach ($days as $day => $name) {
        if ($hours[$day] === '') continue;
        $previousEnd = '';
        foreach (explode(',', $hours[$day]) as $part) {
            if (!preg_match("/^($time)\\s*-\\s*($time|24:00)$/D", trim($part), $match)) {
                throw new InvalidArgumentException("Check $name. Use 09:00-18:00 or leave it blank.");
            }
            $start = strlen($match[1]) === 5 ? $match[1] . ':00' : $match[1];
            $end = strlen($match[2]) === 5 ? $match[2] . ':00' : $match[2];
            if ($start >= $end || $start < $previousEnd) {
                throw new InvalidArgumentException("Check $name. Enter non-overlapping hours in time order.");
            }
            $intervals[] = [$day, $start, $end];
            $previousEnd = $end;
        }
    }
    return $intervals;
}
