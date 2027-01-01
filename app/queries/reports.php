<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../operator-tools.php';

// #22 shop reports and #26 platform reports. Every figure is read from the
// stored rows for a Dhaka date range [start, end). Money is summed in SQL as
// DECIMAL and shown with bdt(), never through floats.
//
// Dates used per activity: payments by recorded_at, sales by
// sale_completed_at, charging by ended_at, swaps by swapped_at, service jobs
// and emergency requests by their activity created_at (the schema stores no
// completion time for them).

const REPORT_PRESETS = ['today' => 'Today', '7' => 'Last 7 days', '30' => 'Last 30 days', 'all' => 'All time'];

// Read ?range= or ?from=&to= into a range. Unknown input falls back to 30 days.
function reportRange(array $query, DateTimeImmutable $now): array
{
    $today = $now->setTime(0, 0);
    $preset = is_string($query['range'] ?? null) ? $query['range'] : '';
    $error = '';
    $from = $to = null;
    if ($preset === '' && (isset($query['from']) || isset($query['to']))) {
        $from = reportDate($query['from'] ?? '');
        $to = reportDate($query['to'] ?? '');
        if (!$from || !$to) {
            $error = 'Enter both dates as a valid day.';
        } elseif ($from > $to) {
            $error = 'The start date must be on or before the end date.';
        } else {
            $preset = 'custom';
        }
    }
    if ($preset !== 'custom') {
        if (!isset(REPORT_PRESETS[$preset])) $preset = '30';
        $to = $today;
        $from = match ($preset) {
            'today' => $today,
            '7' => $today->modify('-6 days'),
            '30' => $today->modify('-29 days'),
            'all' => null,
        };
    }
    $label = $from === null ? 'All time'
        : ($from == $to ? $from->format('j M Y') : $from->format('j M Y') . ' – ' . $to->format('j M Y'));
    return [
        'preset' => $preset, 'error' => $error, 'label' => $label,
        'from' => $from ? $from->format('Y-m-d') : '', 'to' => $to->format('Y-m-d'),
        'start' => $from ? sqlTime($from) : '1000-01-01 00:00:00',
        'end' => sqlTime($to->modify('+1 day')),
    ];
}

function reportDate($value): ?DateTimeImmutable
{
    if (!is_string($value)) return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Dhaka'));
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}

function reportRows(string $sql, string $types, array $params): array
{
    $stmt = db()->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// A shop filter: one shop (#22) or every shop (#26, $shopId null).
function shopFilter(?int $shopId, string $column): array
{
    return $shopId === null ? ['1 = 1', '', []] : ["$column = ?", 'i', [$shopId]];
}

// Payments recorded in the range, by method and status.
function paymentSummary(?int $shopId, array $range): array
{
    [$where, $t, $p] = shopFilter($shopId, 'a.handling_shop_id');
    return reportRows("SELECT p.payment_method, p.payment_status, COUNT(*) AS payments, SUM(p.amount) AS amount
                       FROM payment p JOIN activity a ON a.activity_id = p.activity_id
                       WHERE $where AND a.handling_shop_id IS NOT NULL AND p.recorded_at >= ? AND p.recorded_at < ?
                       GROUP BY p.payment_method, p.payment_status
                       ORDER BY p.payment_status, p.payment_method",
                      $t . 'ss', array_merge($p, [$range['start'], $range['end']]));
}

// Completed battery sales by channel: counter, online pickup or delivery, emergency.
function salesSummary(?int $shopId, array $range): array
{
    [$where, $t, $p] = shopFilter($shopId, 'a.handling_shop_id');
    return reportRows("SELECT CASE WHEN o.emergency_request_id IS NOT NULL THEN 'Emergency delivery'
                                   WHEN o.sales_channel = 'counter' THEN 'Counter sale'
                                   WHEN o.fulfillment_type = 'delivery' THEN 'Online delivery'
                                   ELSE 'Online pickup' END AS channel,
                              COUNT(*) AS sales,
                              SUM((SELECT SUM(i.quantity) FROM order_item i WHERE i.order_id = o.activity_id)) AS units,
                              SUM(t.total_amount) AS value, SUM(o.delivery_fee_charged) AS delivery_fees
                       FROM battery_order o
                       JOIN activity a ON a.activity_id = o.activity_id
                       JOIN order_total t ON t.order_id = o.activity_id
                       WHERE $where AND o.sale_completed_at >= ? AND o.sale_completed_at < ?
                       GROUP BY channel ORDER BY value DESC",
                      $t . 'ss', array_merge($p, [$range['start'], $range['end']]));
}

// Orders placed in the range by their current status (open work and cancellations).
function orderStatusSummary(?int $shopId, array $range): array
{
    [$where, $t, $p] = shopFilter($shopId, 'a.handling_shop_id');
    return reportRows("SELECT o.order_status, COUNT(*) AS orders
                       FROM battery_order o JOIN activity a ON a.activity_id = o.activity_id
                       WHERE $where AND a.created_at >= ? AND a.created_at < ?
                       GROUP BY o.order_status",
                      $t . 'ss', array_merge($p, [$range['start'], $range['end']]));
}

function bestSellers(?int $shopId, array $range, int $limit = 10): array
{
    [$where, $t, $p] = shopFilter($shopId, 'a.handling_shop_id');
    return reportRows("SELECT m.model_number, COALESCE(b.brand_name, 'Local') AS brand_name,
                              SUM(i.quantity) AS units, SUM(i.quantity * i.unit_price) AS value
                       FROM order_item i
                       JOIN battery_order o ON o.activity_id = i.order_id
                       JOIN activity a ON a.activity_id = o.activity_id
                       JOIN battery_model m ON m.battery_model_id = i.battery_model_id
                       LEFT JOIN brand b ON b.brand_id = m.brand_id
                       WHERE $where AND o.sale_completed_at >= ? AND o.sale_completed_at < ?
                       GROUP BY m.battery_model_id, m.model_number, b.brand_name
                       ORDER BY units DESC, value DESC, m.model_number LIMIT ?",
                      $t . 'ssi', array_merge($p, [$range['start'], $range['end'], $limit]));
}

// Walk-in and booked services. Their charges have no payment row, so they
// are reported from the job cost, charging total and swap fee instead.
function serviceSummary(?int $shopId, array $range): array
{
    [$where, $t, $p] = shopFilter($shopId, 'a.handling_shop_id');
    $between = [$range['start'], $range['end']];
    $rows = [];

    $jobs = reportRows("SELECT SUM(j.job_status = 'completed') AS completed, SUM(j.job_status = 'cancelled') AS cancelled,
                               SUM(j.job_status IN ('open', 'booked')) AS current,
                               SUM(a.customer_id IS NOT NULL) AS booked_online,
                               SUM(CASE WHEN j.job_status = 'completed' THEN j.cost END) AS charges
                        FROM service_job j JOIN activity a ON a.activity_id = j.activity_id
                        WHERE $where AND a.created_at >= ? AND a.created_at < ?",
                       $t . 'ss', array_merge($p, $between))[0];
    $rows['jobs'] = $jobs;

    $rows['charging'] = reportRows("SELECT COUNT(*) AS sessions,
                                           SUM(TIMESTAMPDIFF(MINUTE, c.started_at, c.ended_at)) AS minutes,
                                           SUM(c.total_cost) AS charges
                                    FROM charging_session c JOIN activity a ON a.activity_id = c.activity_id
                                    WHERE $where AND c.ended_at >= ? AND c.ended_at < ?",
                                   $t . 'ss', array_merge($p, $between))[0];

    $rows['swaps'] = reportRows("SELECT COUNT(*) AS swaps, SUM(r.flat_fee) AS charges
                                 FROM battery_swap s
                                 JOIN activity a ON a.activity_id = s.activity_id
                                 JOIN swap_rate r ON r.effective_from = s.rate_effective_from
                                 WHERE $where AND s.swapped_at >= ? AND s.swapped_at < ?",
                                $t . 'ss', array_merge($p, $between))[0];
    return $rows;
}

// Emergency requests routed to one shop: how the shop answered.
function shopEmergencySummary(int $shopId, array $range): array
{
    return reportRows("SELECT r.assignment_status, COUNT(*) AS requests
                       FROM routed_to r JOIN activity a ON a.activity_id = r.request_id
                       WHERE r.shop_id = ? AND a.created_at >= ? AND a.created_at < ?
                       GROUP BY r.assignment_status",
                      'iss', [$shopId, $range['start'], $range['end']]);
}

// Emergency requests on the whole platform by request status.
function emergencyStatusSummary(array $range): array
{
    return reportRows("SELECT e.request_type, e.request_status, COUNT(*) AS requests
                       FROM emergency_request e JOIN activity a ON a.activity_id = e.activity_id
                       WHERE a.created_at >= ? AND a.created_at < ?
                       GROUP BY e.request_type, e.request_status",
                      'ss', [$range['start'], $range['end']]);
}

// One row per verified shop: settled revenue and completed work in the range.
// Completed work uses the same rules as the completed_transaction view.
function shopLeaderboard(array $range): array
{
    $s = $range['start'];
    $e = $range['end'];
    return reportRows("SELECT sh.shop_id, sh.shop_name, sh.area, sh.shop_type,
                              COALESCE((SELECT SUM(p.amount) FROM payment p JOIN activity a ON a.activity_id = p.activity_id
                                        WHERE a.handling_shop_id = sh.shop_id AND p.payment_status = 'settled'
                                          AND p.recorded_at >= ? AND p.recorded_at < ?), 0.00) AS revenue,
                              (SELECT COUNT(*) FROM battery_order o JOIN activity a ON a.activity_id = o.activity_id
                               WHERE a.handling_shop_id = sh.shop_id AND o.sale_completed_at >= ? AND o.sale_completed_at < ?) AS sales,
                              (SELECT COUNT(*) FROM service_job j JOIN activity a ON a.activity_id = j.activity_id
                               WHERE a.handling_shop_id = sh.shop_id AND j.job_status = 'completed'
                                 AND a.created_at >= ? AND a.created_at < ?) AS jobs,
                              (SELECT COUNT(*) FROM charging_session c JOIN activity a ON a.activity_id = c.activity_id
                               WHERE a.handling_shop_id = sh.shop_id AND c.ended_at >= ? AND c.ended_at < ?) AS charging,
                              (SELECT COUNT(*) FROM battery_swap w JOIN activity a ON a.activity_id = w.activity_id
                               WHERE a.handling_shop_id = sh.shop_id AND w.swapped_at >= ? AND w.swapped_at < ?) AS swaps
                       FROM shop sh
                       WHERE sh.verification_status = 'verified'
                       ORDER BY revenue DESC, sh.shop_name",
                      str_repeat('s', 10), [$s, $e, $s, $e, $s, $e, $s, $e, $s, $e]);
}

// Completed transactions by shop area in the range (time-filtered busiest_areas).
function busiestAreas(array $range): array
{
    $s = $range['start'];
    $e = $range['end'];
    return reportRows("SELECT sh.area, COUNT(*) AS transactions
                       FROM (SELECT o.activity_id FROM battery_order o WHERE o.sale_completed_at >= ? AND o.sale_completed_at < ?
                             UNION ALL
                             SELECT j.activity_id FROM service_job j JOIN activity x ON x.activity_id = j.activity_id
                             WHERE j.job_status = 'completed' AND x.created_at >= ? AND x.created_at < ?
                             UNION ALL
                             SELECT c.activity_id FROM charging_session c WHERE c.ended_at >= ? AND c.ended_at < ?
                             UNION ALL
                             SELECT w.activity_id FROM battery_swap w WHERE w.swapped_at >= ? AND w.swapped_at < ?) AS t
                       JOIN activity a ON a.activity_id = t.activity_id
                       JOIN shop sh ON sh.shop_id = a.handling_shop_id
                       GROUP BY sh.area ORDER BY transactions DESC, sh.area",
                      str_repeat('s', 8), [$s, $e, $s, $e, $s, $e, $s, $e]);
}

// Network counts that have no date: accounts, shops, catalog and stock alerts.
function networkCounts(): array
{
    return db()->query("SELECT (SELECT COUNT(*) FROM customer) AS customers,
                               (SELECT COUNT(*) FROM shop WHERE verification_status = 'verified') AS verified_shops,
                               (SELECT COUNT(*) FROM shop WHERE verification_status = 'pending') AS pending_shops,
                               (SELECT COUNT(*) FROM bike) AS bikes,
                               (SELECT COUNT(*) FROM battery_model) AS battery_models,
                               (SELECT COUNT(*) FROM low_stock) AS low_stock_rows")->fetch_assoc();
}

// Sum a column of DECIMAL strings exactly, using two-decimal integer cents.
function sumMoney(array $rows, string $column): string
{
    $cents = 0;
    foreach ($rows as $row) {
        if ($row[$column] === null) continue;
        [$whole, $fraction] = array_pad(explode('.', (string) $row[$column]), 2, '');
        $cents += (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }
    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

function minutesText($minutes): string
{
    $minutes = (int) $minutes;
    return intdiv($minutes, 60) . ' h ' . ($minutes % 60) . ' min';
}
