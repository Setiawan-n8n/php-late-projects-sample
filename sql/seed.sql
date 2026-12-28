-- Made-up demo data. Run the API with ?as_of=2027-01-11 to get the
-- results shown in the README.

INSERT INTO projects (id, code, customer, part_name, due_date, status) VALUES
    (1, 'MLD-2401', 'Demo Plastics', 'Bumper clip mold, 4 cavity', '2027-01-08', 'open'),
    (2, 'MLD-2402', 'Sample Auto Parts', 'Door handle insert', '2027-01-13', 'open'),
    (3, 'DIE-2403', 'Example Metalworks', 'Bracket progressive die', '2027-01-29', 'open'),
    (4, 'MLD-2404', 'Demo Plastics', 'Cap mold, 8 cavity', '2027-01-15', 'open'),
    (5, 'DIE-2399', 'Example Metalworks', 'Old trim die', '2026-12-18', 'closed');

INSERT INTO operations (project_id, seq, name, planned_hours, done_hours) VALUES
    -- MLD-2401: due date already passed, still has work left -> late
    (1, 10, 'CNC roughing',   12.00, 12.00),
    (1, 20, 'EDM cavities',   16.00, 10.00),
    (1, 30, 'Polishing',       6.00,  0.00),
    -- MLD-2402: 30 h left = 4 working days, ends Thu 14 Jan, due Wed 13 Jan -> at risk
    (2, 10, 'CNC roughing',   10.00, 10.00),
    (2, 20, 'CNC finishing',  14.00,  2.00),
    (2, 30, 'Grinding',        8.00,  0.00),
    (2, 40, 'Fitting',        10.00,  0.00),
    -- DIE-2403: 36 h left, ends Fri 15 Jan, due Fri 29 Jan -> on track
    (3, 10, 'Wire cut',       20.00,  4.00),
    (3, 20, 'Heat treatment',  8.00,  0.00),
    (3, 30, 'Assembly',       12.00,  0.00),
    -- MLD-2404: 15 h left = 2 working days, ends Tue 12 Jan, due Fri 15 Jan -> on track
    (4, 10, 'CNC finishing',  10.00,  5.00),
    (4, 20, 'Polishing',      10.00,  0.00),
    -- DIE-2399: closed, ignored by the report
    (5, 10, 'Assembly',        6.00,  6.00);
