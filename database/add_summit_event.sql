-- Adds the Asia Cloud & Cyber Security Summit 2026 with full description and ticket types.
-- Select the `evenza` database in phpMyAdmin, open SQL (or Import) and run ONCE.
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
VALUES (
'ASIA CLOUD & CYBER SECURITY SUMMIT 2026',
'Securing Asia’s Digital Future. Empowering Tomorrow’s Innovation!
Join us for an exciting day of cutting-edge insights, live demonstrations, and expert discussions on the latest developments in Cloud, AI, and Cybersecurity.

Featured Sessions Include:
- Beyond Cloud Adoption: Building Secure, AI-Ready & Resilient Digital Enterprises.
- AI-Powered Offensive Cybersecurity: Next-Generation Red Teaming & AI-Driven Attack Techniques.
- Defending Sri Lanka’s Digital Frontiers: National Cyber Resilience & Critical Infrastructure.
- The Algorithmic Battlespace: AI Governance, Machine-Speed Cyber Warfare & Post-Quantum Defence.
- Ethical Hacking Demonstration / Simulation.
- Is Sri Lanka Ready for Secure Cloud Adoption? Sovereignty, Shared Responsibility & Enterprise Risk.
..... and many more exciting sessions, expert-led discussions, cutting-edge technology showcases, and interactive cybersecurity experiences.',
'Technology', 'Monarch Imperial, Sri Lanka', '2026-11-18', '08:00:00', 300, 1);

INSERT INTO event_tickets (event_id, name, price, sort_order) VALUES (LAST_INSERT_ID(), 'Early Bird Ticket', 17500.00, 0);
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT id, 'Table of 10', 170000.00, 1 FROM events WHERE title = 'ASIA CLOUD & CYBER SECURITY SUMMIT 2026' ORDER BY id DESC LIMIT 1;
