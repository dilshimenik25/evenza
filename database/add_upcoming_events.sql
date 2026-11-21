-- 15 upcoming events with full details + ticket types (Nov 2026 – Feb 2027).
-- Select the `evenza` database in phpMyAdmin > SQL tab > paste > Go.
-- Safe to run more than once: an event whose title already exists is skipped.
-- Requires the event_tickets table (database/upgrade_ticket_types.sql or a fresh schema.sql import).


-- ASIA CLOUD & CYBER SECURITY SUMMIT 2026
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'ASIA CLOUD & CYBER SECURITY SUMMIT 2026', 'Securing Asia’s Digital Future. Empowering Tomorrow’s Innovation!
Join us for an exciting day of cutting-edge insights, live demonstrations, and expert discussions on the latest developments in Cloud, AI, and Cybersecurity.

Featured Sessions Include:
- Beyond Cloud Adoption: Building Secure, AI-Ready & Resilient Digital Enterprises.
- AI-Powered Offensive Cybersecurity: Next-Generation Red Teaming & AI-Driven Attack Techniques.
- Defending Sri Lanka’s Digital Frontiers: National Cyber Resilience & Critical Infrastructure.
- The Algorithmic Battlespace: AI Governance, Machine-Speed Cyber Warfare & Post-Quantum Defence.
- Ethical Hacking Demonstration / Simulation.
- Is Sri Lanka Ready for Secure Cloud Adoption? Sovereignty, Shared Responsibility & Enterprise Risk.
..... and many more exciting sessions, expert-led discussions, cutting-edge technology showcases, and interactive cybersecurity experiences.', 'Technology', 'Monarch Imperial, Sri Lanka', '2026-11-18', '08:00:00', 300, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'ASIA CLOUD & CYBER SECURITY SUMMIT 2026');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Early Bird Ticket', 17500.00, 0 FROM events e WHERE e.title = 'ASIA CLOUD & CYBER SECURITY SUMMIT 2026'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Early Bird Ticket');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Table of 10', 170000.00, 1 FROM events e WHERE e.title = 'ASIA CLOUD & CYBER SECURITY SUMMIT 2026'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Table of 10');

-- Data Careers Forum
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'Data Careers Forum', 'Hear from data professionals and learn how to start your path in data.

What to expect:
- Keynote: the data job market in Sri Lanka and where it is heading.
- Panel: data analyst, data engineer and data scientist roles explained.
- CV clinic and mock interviews with hiring managers.
- Networking lunch with partner companies.

Who should attend: final-year students and recent graduates in IT, statistics, engineering or business.
What to bring: your CV and student ID.', 'Career', 'Nelum Pokuna Theatre, Colombo 07', '2026-11-23', '11:00:00', 250, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'Data Careers Forum');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'General Entry', 0.00, 0 FROM events e WHERE e.title = 'Data Careers Forum'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'General Entry');

-- Startup Pitch Night 2026
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'Startup Pitch Night 2026', 'Ten early-stage Sri Lankan start-ups pitch their ideas live to a panel of investors and mentors.

Programme:
- 5:30 PM Registration and welcome drinks
- 6:15 PM Ten five-minute pitches followed by Q&A
- 8:00 PM Judges’ decision and audience-choice award
- 8:30 PM Networking dinner

Investor Pass includes reserved seating, the founders’ pitch decks and a private investor lounge.', 'Business', 'Shangri-La Hotel, Colombo 02', '2026-11-27', '17:30:00', 180, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'Startup Pitch Night 2026');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Audience Pass', 2500.00, 0 FROM events e WHERE e.title = 'Startup Pitch Night 2026'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Audience Pass');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Investor Pass', 10000.00, 1 FROM events e WHERE e.title = 'Startup Pitch Night 2026'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Investor Pass');

-- Women in Leadership Conference
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'Women in Leadership Conference', 'A full-day conference on building confident, inclusive leadership in Sri Lanka’s workplaces.

Highlights:
- Keynote talks from senior executives across banking, technology and public service.
- Workshops: negotiation, public speaking and managing high-performing teams.
- Mentor circles where you can meet leaders one-to-one.
- Closing panel: breaking barriers and creating opportunities for the next generation.

Lunch, tea and conference materials are included.', 'Conference', 'BMICH, Colombo 07', '2026-12-02', '09:00:00', 500, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'Women in Leadership Conference');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Standard', 6500.00, 0 FROM events e WHERE e.title = 'Women in Leadership Conference'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Standard');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Student', 3000.00, 1 FROM events e WHERE e.title = 'Women in Leadership Conference'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Student');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Corporate Table of 10', 55000.00, 2 FROM events e WHERE e.title = 'Women in Leadership Conference'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Corporate Table of 10');

-- Digital Marketing Masterclass
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'Digital Marketing Masterclass', 'A practical three-hour online masterclass on growing a brand with social media, search and email.

You will learn:
- How to plan a content calendar and measure results.
- Facebook, Instagram and TikTok ad basics.
- Search engine optimisation (SEO) and Google Ads for beginners.
- Using free tools to track traffic and conversions.

Bring a laptop. The session recording and slides are shared with all participants afterwards.', 'Workshop', 'Online event (Zoom)', '2026-12-05', '14:00:00', 150, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'Digital Marketing Masterclass');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Live Access', 3500.00, 0 FROM events e WHERE e.title = 'Digital Marketing Masterclass'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Live Access');

-- Annual Tech Expo 2026
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'Annual Tech Expo 2026', 'Sri Lanka’s technology showcase: new products, start-ups, robotics and AI demonstrations under one roof.

On the floor:
- 80+ exhibitors from software, hardware and telecom.
- Live robotics and drone demonstrations.
- Hands-on AI and gaming zones.
- Daily talks on the future of work and technology.

VIP Pass includes fast-track entry, a VIP lounge and a networking session with exhibitors.', 'Technology', 'SLECC, Colombo 02', '2026-12-10', '09:30:00', 1200, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'Annual Tech Expo 2026');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Visitor', 1000.00, 0 FROM events e WHERE e.title = 'Annual Tech Expo 2026'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Visitor');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'VIP Pass', 5000.00, 1 FROM events e WHERE e.title = 'Annual Tech Expo 2026'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'VIP Pass');

-- Green Energy & Sustainability Forum
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'Green Energy & Sustainability Forum', 'Policy makers, engineers and entrepreneurs discuss Sri Lanka’s path to a cleaner energy future.

Topics:
- Solar, wind and hydro: where Sri Lanka stands and what comes next.
- Financing renewable projects and attracting investment.
- Sustainable cities, waste management and the circular economy.
- Case studies from local companies cutting their carbon footprint.

Includes lunch, refreshments and the full report pack.', 'Conference', 'Cinnamon Grand, Colombo 03', '2026-12-12', '09:00:00', 300, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'Green Energy & Sustainability Forum');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Delegate', 8000.00, 0 FROM events e WHERE e.title = 'Green Energy & Sustainability Forum'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Delegate');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Student', 2500.00, 1 FROM events e WHERE e.title = 'Green Energy & Sustainability Forum'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Student');

-- Youth Leadership Camp
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'Youth Leadership Camp', 'A two-day residential camp that builds communication, teamwork and leadership skills through outdoor challenges and group projects.

Programme:
- Day 1: team-building activities, public speaking and a leadership talk.
- Day 2: group project, community-service planning and closing ceremony with certificates.

Accommodation, meals and transport from Colombo are included. Ages 18–25. Please bring comfortable clothing and a water bottle.', 'Workshop', 'Nuwara Eliya Leadership Centre', '2026-12-18', '08:00:00', 120, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'Youth Leadership Camp');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Camper (2 days)', 7500.00, 0 FROM events e WHERE e.title = 'Youth Leadership Camp'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Camper (2 days)');

-- New Year Alumni Networking Evening
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'New Year Alumni Networking Evening', 'An evening for alumni to reconnect, share career stories and build new professional links before the new year.

What to expect:
- Welcome drinks and a short address by the alumni president.
- Speed-networking rounds by industry.
- Dinner buffet and live acoustic music.
- Career board: companies sharing open positions.

Smart casual dress. Your ticket includes dinner and one drink.', 'Networking', 'Galle Face Hotel, Colombo 03', '2026-12-22', '18:00:00', 200, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'New Year Alumni Networking Evening');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Alumni', 3000.00, 0 FROM events e WHERE e.title = 'New Year Alumni Networking Evening'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Alumni');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Guest', 4000.00, 1 FROM events e WHERE e.title = 'New Year Alumni Networking Evening'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Guest');

-- AI & Machine Learning Bootcamp
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'AI & Machine Learning Bootcamp', 'A one-day hands-on bootcamp that takes you from the basics of machine learning to building and testing your first model.

Agenda:
- Morning: machine learning concepts, data preparation and model training.
- Afternoon: build a prediction model in Python, then a short group demo.
- Final session: how AI is used in Sri Lankan industry, and how to continue learning.

Prerequisites: basic Python. Bring your own laptop. Lunch and certificate included.', 'Workshop', 'SLIIT Malabe Campus', '2027-01-09', '09:00:00', 100, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'AI & Machine Learning Bootcamp');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Student', 4500.00, 0 FROM events e WHERE e.title = 'AI & Machine Learning Bootcamp'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Student');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Professional', 9000.00, 1 FROM events e WHERE e.title = 'AI & Machine Learning Bootcamp'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Professional');

-- Career Fair 2027
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'Career Fair 2027', 'Meet top employers and explore graduate opportunities in one day.

Highlights:
- 60+ companies across IT, banking, engineering, marketing and more.
- On-the-spot interviews and CV reviews.
- Career talks: how to prepare for interviews and assessments.
- Internship and graduate-trainee programme announcements.

Bring several printed copies of your CV and your NIC or student ID.', 'Career', 'SLECC, Colombo 02', '2027-01-16', '10:00:00', 900, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'Career Fair 2027');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Free Entry', 0.00, 0 FROM events e WHERE e.title = 'Career Fair 2027'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Free Entry');

-- Photography & Creative Media Workshop
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'Photography & Creative Media Workshop', 'A creative day for beginners and hobbyists who want to improve their photography and visual storytelling.

You will:
- Learn camera basics, composition and natural lighting.
- Go on a guided photo walk around Colombo 07.
- Edit your photos using free mobile and desktop tools.
- Receive feedback from professional photographers.

Bring a camera or a smartphone. Tea and lunch are included.', 'Workshop', 'Lionel Wendt Art Centre, Colombo 07', '2027-01-23', '10:00:00', 60, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'Photography & Creative Media Workshop');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Participant', 5500.00, 0 FROM events e WHERE e.title = 'Photography & Creative Media Workshop'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Participant');

-- Annual Business Summit
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'Annual Business Summit', 'Business leaders, entrepreneurs and economists explore how Sri Lankan companies can grow in a changing global economy.

Sessions:
- Economic outlook for 2027 and what it means for business.
- Exporting from Sri Lanka: success stories and practical steps.
- Digital transformation for small and medium enterprises.
- Fireside chat with founders of leading Sri Lankan brands.

Includes lunch, networking tea and summit proceedings.', 'Business', 'Hilton Colombo', '2027-02-05', '08:30:00', 400, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'Annual Business Summit');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Delegate', 12000.00, 0 FROM events e WHERE e.title = 'Annual Business Summit'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Delegate');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Corporate Table of 10', 110000.00, 1 FROM events e WHERE e.title = 'Annual Business Summit'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Corporate Table of 10');

-- Health & Wellness Expo
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'Health & Wellness Expo', 'A family-friendly community expo on healthy living.

What you can do:
- Free health screenings: blood pressure, blood sugar and BMI.
- Talks on nutrition, mental well-being and healthy ageing.
- Yoga, Zumba and fitness demonstrations.
- Healthy food stalls and wellness product exhibitors.

Open to all ages. Wear comfortable clothes.', 'Community', 'Viharamahadevi Park, Colombo 07', '2027-02-13', '09:00:00', 800, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'Health & Wellness Expo');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Free Entry', 0.00, 0 FROM events e WHERE e.title = 'Health & Wellness Expo'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Free Entry');

-- Cultural Festival & Talent Show
INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
SELECT 'Cultural Festival & Talent Show', 'An evening celebrating Sri Lankan culture, music and dance, followed by an open talent show for students.

Programme:
- 4:00 PM Doors open and traditional welcome
- 4:30 PM Cultural performances: Kandyan, low-country and Sabaragamuwa dance, folk music
- 6:30 PM Talent show: singing, dance, comedy and instruments
- 8:30 PM Prize giving and closing

Premium Seat includes front-section seating.', 'Cultural', 'Nelum Pokuna Theatre, Colombo 07', '2027-02-20', '16:00:00', 700, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title = 'Cultural Festival & Talent Show');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Standard', 1500.00, 0 FROM events e WHERE e.title = 'Cultural Festival & Talent Show'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Standard');
INSERT INTO event_tickets (event_id, name, price, sort_order)
SELECT e.id, 'Premium Seat', 3500.00, 1 FROM events e WHERE e.title = 'Cultural Festival & Talent Show'
AND NOT EXISTS (SELECT 1 FROM event_tickets x WHERE x.event_id = e.id AND x.name = 'Premium Seat');

-- The demo database already has a short 'Data Careers Forum': give it the full description too.
UPDATE events SET description = 'Hear from data professionals and learn how to start your path in data.

What to expect:
- Keynote: the data job market in Sri Lanka and where it is heading.
- Panel: data analyst, data engineer and data scientist roles explained.
- CV clinic and mock interviews with hiring managers.
- Networking lunch with partner companies.

Who should attend: final-year students and recent graduates in IT, statistics, engineering or business.
What to bring: your CV and student ID.' WHERE title = 'Data Careers Forum' AND CHAR_LENGTH(description) < 120;
