-- EvenzA demo data (import AFTER database/schema.sql).
-- Passwords:  admin@evenza.lk = Admin@12345   |   all participants = Event@12345
USE evenza;

INSERT INTO users (full_name, email, password_hash, role) VALUES
 ('Nora Hayes',             'admin@evenza.lk',    '$2y$10$.OM/umDDIznb5bRHdJRrdeEa.wggp5n./UdGV1ROZ/75p8XqcMUKe', 'Administrator'),
 ('Kasun Perera',           'kasun@example.lk',   '$2y$10$5X91kMUKQRRWvTL1fu0L.OcBZEHVEIeTCneg6JVIwLBOXy8Ow1iTO', 'Participant'),
 ('Nimali Fernando',        'nimali@example.lk',  '$2y$10$5X91kMUKQRRWvTL1fu0L.OcBZEHVEIeTCneg6JVIwLBOXy8Ow1iTO', 'Participant'),
 ('Tharindu Jayasinghe',    'tharindu@example.lk','$2y$10$5X91kMUKQRRWvTL1fu0L.OcBZEHVEIeTCneg6JVIwLBOXy8Ow1iTO', 'Participant'),
 ('Sanduni Wickramasinghe', 'sanduni@example.lk', '$2y$10$5X91kMUKQRRWvTL1fu0L.OcBZEHVEIeTCneg6JVIwLBOXy8Ow1iTO', 'Participant'),
 ('Arun Selvarajah',        'arun@example.lk',    '$2y$10$5X91kMUKQRRWvTL1fu0L.OcBZEHVEIeTCneg6JVIwLBOXy8Ow1iTO', 'Participant'),
 ('Ayesha Fazil',           'ayesha@example.lk',  '$2y$10$5X91kMUKQRRWvTL1fu0L.OcBZEHVEIeTCneg6JVIwLBOXy8Ow1iTO', 'Participant');

-- (demo events below are inserted as Published)
-- Dates are relative to the day you import, so the demo always has upcoming + completed events.
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by) VALUES
 ('Youth Leadership Summit',    'A summit for young leaders to share ideas and projects.',        'Workshop',   'Nelum Pokuna Theatre, Colombo 07', CURDATE() - INTERVAL 60 DAY, '09:00:00', 400, 1),
 ('Career Fair 2026',           'Meet top employers and explore graduate opportunities.',         'Career',     'SLECC, Colombo 02',                CURDATE() - INTERVAL 45 DAY, '10:00:00', 900, 1),
 ('Women in Tech Forum',        'Stories and panels from women building careers in technology.',  'Technology', 'BMICH, Colombo 07',                CURDATE() - INTERVAL 30 DAY, '09:30:00', 500, 1),
 ('Campus Innovation Webinar',  'Live online talks on student start-ups and new ideas.',          'Technology', 'Online event',                     CURDATE() - INTERVAL 18 DAY, '13:00:00', 500, 1),
 ('Digital Skills Summit 2026', 'A full day of talks and workshops on in-demand digital skills.', 'Technology', 'SLECC, Colombo 02',                CURDATE() - INTERVAL 9 DAY,  '09:00:00', 900, 1),
 ('Leadership Workshop',        'Hands-on session on leading teams with confidence.',             'Workshop',   'BMICH, Colombo 07',                CURDATE(),                   '10:30:00', 100, 1),
 ('Data Careers Forum',         'Hear from data professionals and learn how to start your path.', 'Career',     'Nelum Pokuna Theatre, Colombo 07', CURDATE() + INTERVAL 9 DAY,  '11:00:00', 250, 1),
 ('Alumni Networking Evening',  'An evening to reconnect and build new professional links.',      'Networking', 'Galle Face Hotel, Colombo 03',     CURDATE() + INTERVAL 20 DAY, '18:00:00', 200, 1),
 ('Digital Marketing Bootcamp', 'Two practical hours on social media and search marketing.',      'Workshop',   'Online event',                     CURDATE() + INTERVAL 35 DAY, '14:00:00', 3,   1);

INSERT INTO registrations (event_id, user_id, status, ticket_code, registered_at) VALUES
 (1,2,'Approved','K1A2B3C401', NOW() - INTERVAL 150 DAY),
 (1,3,'Approved','N2B3C4D502', NOW() - INTERVAL 148 DAY),
 (2,2,'Approved','K3C4D5E603', NOW() - INTERVAL 120 DAY),
 (2,4,'Approved','T4D5E6F704', NOW() - INTERVAL 118 DAY),
 (2,5,'Approved','S5E6F7A805', NOW() - INTERVAL 100 DAY),
 (3,3,'Approved','N6F7A8B906', NOW() - INTERVAL 80 DAY),
 (3,6,'Approved','A7A8B9C007', NOW() - INTERVAL 75 DAY),
 (4,2,'Approved','K8B9C0D108', NOW() - INTERVAL 60 DAY),
 (4,5,'Approved','S9C0D1E209', NOW() - INTERVAL 55 DAY),
 (4,7,'Approved','F0D1E2F310', NOW() - INTERVAL 50 DAY),
 (5,2,'Approved','K1E2F3A411', NOW() - INTERVAL 35 DAY),
 (5,3,'Approved','N2F3A4B512', NOW() - INTERVAL 33 DAY),
 (5,4,'Approved','T3A4B5C613', NOW() - INTERVAL 30 DAY),
 (6,2,'Approved','K4B5C6D714', NOW() - INTERVAL 12 DAY),
 (6,4,'Pending', 'T5C6D7E815', NOW() - INTERVAL 3 DAY),
 (6,7,'Pending', 'F6D7E8F916', NOW() - INTERVAL 2 DAY),
 (7,2,'Approved','K7E8F9A017', NOW() - INTERVAL 6 DAY),
 (7,6,'Pending', 'A8F9A0B118', NOW() - INTERVAL 1 DAY),
 (7,3,'Approved','N9A0B1C219', NOW() - INTERVAL 1 DAY),
 (8,2,'Pending', 'K0B1C2D320', NOW());

-- Past check-ins (registration 10 = absent). Registration 14 is today's ticket: try scanning K4B5C6D714
INSERT INTO attendance (registration_id, checked_in_at, status)
SELECT r.id, TIMESTAMP(e.event_date, e.start_time) + INTERVAL 10 MINUTE, 'Present'
FROM registrations r JOIN events e ON e.id = r.event_id
WHERE r.id IN (1,2,3,4,5,6,7,8,9,11,12,13);
UPDATE attendance SET status = 'Late' WHERE registration_id IN (4,9);

UPDATE registrations SET certificate_issued_at = NOW() - INTERVAL 5 DAY WHERE id IN (1,2,3,5,6);
UPDATE registrations SET booking_ref = ticket_code WHERE booking_ref IS NULL;

-- Demo events are live: mark them Published
UPDATE events SET status='Published', end_date = event_date, end_time = IF(start_time > '15:59:00', '23:59:00', ADDTIME(start_time,'08:00:00'));   -- never past midnight (an 18:00 start used to end at 26:00)
