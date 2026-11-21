-- EvenzA: make every event's ticket price MORE than LKR 7,500.
-- Run once in phpMyAdmin (SQL tab) or:  mysql -u root -p evenza < database/update_event_prices.sql
-- Change the two numbers below if you want a different minimum or a different new price.
USE evenza;

SET @min_price := 7500.00;   -- every ticket must cost MORE than this
SET @new_price := 8000.00;   -- price given to tickets that are at or below the minimum

-- 1) Ticket types priced at or below the minimum are raised. Higher prices (17,500, 170,000 ...) stay as they are.
UPDATE event_tickets SET price = @new_price WHERE price <= @min_price;

-- 2) Events that had no ticket type (free events) get one standard paid ticket.
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Standard Ticket', @new_price, 0
  FROM events e
 WHERE NOT EXISTS (SELECT 1 FROM event_tickets t WHERE t.event_id = e.id);

-- 3) Registrations that are still UNPAID follow the new price. Paid ones keep what was actually paid.
UPDATE registrations r
  JOIN event_tickets t ON t.event_id = r.event_id AND t.name = r.ticket_name
   SET r.amount_due = t.price
 WHERE r.payment_status = 'Unpaid';

UPDATE registrations r
  JOIN event_tickets t ON t.event_id = r.event_id AND t.name = 'Standard Ticket'
   SET r.ticket_name = t.name, r.amount_due = t.price
 WHERE r.payment_status = 'Unpaid' AND r.ticket_name IS NULL;

-- Check: this should return 0 rows (no event without a ticket above the minimum).
SELECT e.id, e.title, MIN(t.price) AS lowest_ticket
  FROM events e LEFT JOIN event_tickets t ON t.event_id = e.id
 GROUP BY e.id HAVING lowest_ticket IS NULL OR lowest_ticket <= @min_price;
