<?php
// Read-only checks for a freshly seeded database. Each query returns one number.
return [
    ['Tables', 25, "SELECT COUNT(*) FROM information_schema.tables
                     WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'"],
    ['Views', 9, "SELECT COUNT(*) FROM information_schema.tables
                  WHERE table_schema = DATABASE() AND table_type = 'VIEW'"],
    ['Verified shops', 6, "SELECT COUNT(*) FROM shop WHERE verification_status = 'verified'"],
    ['Pending shops', 1, "SELECT COUNT(*) FROM shop WHERE verification_status = 'pending'"],
    ['Area and type pairs', 6, "SELECT COUNT(DISTINCT area, shop_type) FROM shop
                                WHERE area IN ('Mirpur', 'Mohammadpur', 'Dhanmondi')"],
    ['Distinct coordinates', 7, 'SELECT COUNT(DISTINCT latitude, longitude) FROM shop'],
    ['Opening intervals', 36, 'SELECT COUNT(*) FROM shop_opening_hours'],
    ['Battery models', 4, 'SELECT COUNT(*) FROM battery_model'],
    ['Stock rows', 14, 'SELECT COUNT(*) FROM stocks'],
    ['Battery units', 48, 'SELECT SUM(quantity_on_hand) FROM stocks'],
    ['Sold-out rows', 4, 'SELECT COUNT(*) FROM stocks WHERE quantity_on_hand = 0'],
    ['Wrong brands at official shops', 0,
        'SELECT COUNT(*) FROM official_shop AS s
         JOIN stocks AS st ON st.shop_id = s.shop_id
         JOIN battery_model AS b ON b.battery_model_id = st.battery_model_id
         WHERE b.brand_id IS NULL OR b.brand_id <> s.represented_brand_id'],
    ['Service offers', 21, 'SELECT COUNT(*) FROM offers'],
    ['Unavailable offers', 3, 'SELECT COUNT(*) FROM offers WHERE is_available = 0'],
    ['Incorrectly priced offers', 0,
        'SELECT COUNT(*) FROM offers
         WHERE (service_type_id = 4 AND service_rate IS NOT NULL)
            OR (service_type_id <> 4 AND service_rate IS NULL)'],
    ['Initial swap fee (BDT)', 350, "SELECT flat_fee FROM swap_rate
                                   WHERE effective_from = '2026-01-01 00:00:00'"],
];
