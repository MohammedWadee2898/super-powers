SET SESSION cte_max_recursion_depth = 100000;
INSERT INTO users (name, username, password, must_change_password, role, branch_id, is_active, created_at, updated_at)
SELECT CONCAT('محصل ', n), CONCAT('big_col', n), (SELECT password FROM users WHERE id=1), 0, 'collector', ((n-1) % 5) + 1, 1, NOW(), NOW()
FROM (WITH RECURSIVE s(n) AS (SELECT 1 UNION ALL SELECT n+1 FROM s WHERE n<10) SELECT n FROM s) x;
UPDATE users SET must_change_password=0;
INSERT INTO meter_boxes (name, box_number, branch_id, location, created_at, updated_at)
SELECT CONCAT('طبلون ', n), CONCAT('BIG-', n), ((n-1) % 5) + 1, 'حي', NOW(), NOW()
FROM (WITH RECURSIVE s(n) AS (SELECT 1 UNION ALL SELECT n+1 FROM s WHERE n<100) SELECT n FROM s) x;
INSERT INTO subscriptions (full_name, account_number, branch_id, tariff_id, registered_by, meter_box_id, circuit_breaker_id, status, initial_reading, phone, created_at, updated_at)
SELECT CONCAT('مشترك تجريبي ', n), 300000000 + n, ((n-1) % 5) + 1, (SELECT MIN(id) FROM tariffs), 1, ((n-1) % 100) + 1, (SELECT MIN(id) FROM circuit_breakers), 'active', 1000, CONCAT('0590', LPAD(n, 6, '0')), NOW(), NOW()
FROM (WITH RECURSIVE s(n) AS (SELECT 1 UNION ALL SELECT n+1 FROM s WHERE n<3000) SELECT n FROM s) x;
-- 12 weekly charges per subscriber over the last 84 days
INSERT INTO subscription_transactions (subscription_id, recorded_by, type, status, source_key, amount, currency, exchange_rate, created_at, updated_at)
SELECT s.id, 1, 'invoice', 'active', CONCAT('big:c:', s.id, ':', w.n), 20 + (s.id % 17) + w.n * 0.25, 'ILS', 1, TIMESTAMP('2026-12-17 08:00:00') - INTERVAL (w.n * 7) DAY, NOW()
FROM subscriptions s CROSS JOIN (WITH RECURSIVE s(n) AS (SELECT 0 UNION ALL SELECT n+1 FROM s WHERE n<11) SELECT n FROM s) w;
-- 10 cash payments per subscriber over the last 90 days by the branch's collectors
INSERT INTO subscription_transactions (subscription_id, recorded_by, type, status, source_key, amount, currency, exchange_rate, payment_method, voucher_number, created_at, updated_at)
SELECT s.id, (SELECT MIN(u.id) FROM users u WHERE u.role='collector' AND u.branch_id=s.branch_id) + (p.n % 2), 'payment', 'active', CONCAT('big:p:', s.id, ':', p.n), -(15 + (s.id % 13) + p.n * 0.35), 'ILS', 1, 'cash',
  s.id * 100 + p.n, TIMESTAMP('2026-12-17 09:00:00') - INTERVAL (p.n * 9 + (s.id % 5)) DAY + INTERVAL (s.id % 600) MINUTE, NOW()
FROM subscriptions s CROSS JOIN (WITH RECURSIVE s(n) AS (SELECT 0 UNION ALL SELECT n+1 FROM s WHERE n<9) SELECT n FROM s) p;
SELECT COUNT(*) FROM subscription_transactions;
