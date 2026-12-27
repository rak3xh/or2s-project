-- 005 Demonstration data
-- Every time, running day, fare, coach and seat below is fictional and must be labelled as
-- demonstration data wherever it is shown. Trains numbered 99001 onwards are invented.
-- Original values from the dump remain in the retired timetable columns.

-- Fares: distance multiplied by the class rate, with a minimum.
UPDATE train_class SET
  fare_per_km = ELT(class_id, 3.40, 4.80, 3.10, 2.20, 1.60, 0.90, 3.00, 0.60),
  minimum_fare = ELT(class_id, 350, 600, 400, 300, 150, 120, 350, 30);

-- Return trains and branch routes, so that twelve stations are connected in both directions.
INSERT INTO trains (train_num, train_name, distance, division_id, from_stop_id, to_stop_id) VALUES
(99001, 'Palash Express (Demo)', 168, 2, 309, 1),
(99002, 'Mahua Intercity (Demo)', 168, 2, 309, 1),
(99003, 'Shalbon Night Express (Demo)', 168, 2, 309, 1),
(99004, 'Steel Valley Intercity (Demo)', 130, 2, 234, 1),
(99005, 'Dalma Express (Demo)', 134, 2, 234, 309),
(99006, 'Dalma Return Express (Demo)', 134, 2, 309, 234),
(99007, 'Hundru Intercity (Demo)', 165, 4, 99, 1),
(99008, 'Jonha Express (Demo)', 270, 4, 99, 309),
(99009, 'Jonha Night Express (Demo)', 270, 4, 99, 309),
(99010, 'Sal Forest Express (Demo)', 155, 3, 177, 1),
(99011, 'Rupnarayan Superfast (Demo)', 108, 2, 361, 309),
(99012, 'Rupnarayan Evening (Demo)', 108, 2, 361, 309),
(99013, 'Hooghly Superfast (Demo)', 108, 2, 309, 361),
(99014, 'Hooghly Evening (Demo)', 108, 2, 309, 361),
(99015, 'Sea Breeze Express (Demo)', 116, 2, 309, 278),
(99016, 'Casuarina Express (Demo)', 116, 2, 309, 278),
(99017, 'Sunrise Coast Express (Demo)', 116, 2, 278, 309),
(99018, 'Sunset Coast Express (Demo)', 116, 2, 278, 309),
(99019, 'Kangsabati Shuttle (Demo)', 14, 2, 309, 330),
(99020, 'Kangsabati Evening Shuttle (Demo)', 14, 2, 309, 330),
(99021, 'Medinipur Shuttle (Demo)', 14, 2, 330, 309),
(99022, 'Medinipur Evening Shuttle (Demo)', 14, 2, 330, 309),
(99023, 'Terracotta Intercity (Demo)', 52, 1, 1, 5),
(99024, 'Terracotta Evening (Demo)', 52, 1, 1, 5),
(99025, 'Dhokra Intercity (Demo)', 52, 1, 5, 1),
(99026, 'Dhokra Evening (Demo)', 52, 1, 5, 1),
(99027, 'Chhau Express (Demo)', 40, 1, 1, 131),
(99028, 'Chhau Evening (Demo)', 40, 1, 1, 131),
(99029, 'Ajodhya Hill Express (Demo)', 40, 1, 131, 1),
(99030, 'Ajodhya Hill Evening (Demo)', 40, 1, 131, 1),
(99031, 'Damodar Express (Demo)', 56, 1, 131, 21),
(99032, 'Garga Express (Demo)', 56, 1, 21, 131),
(99033, 'Subarnarekha Valley Express (Demo)', 101, 3, 177, 225),
(99034, 'Brahmani Express (Demo)', 101, 3, 225, 177),
(99035, 'Koel Link Express (Demo)', 170, 3, 225, 99),
(99036, 'Koel Return Express (Demo)', 170, 4, 99, 225);

-- Timetable for the 29 original trains.
INSERT INTO timetable (train_id, depart_time, arrive_time, arrive_day, runs_on) VALUES
(1, '06:00:00', '09:15:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(2, '07:40:00', '10:55:00', 0, 'Mon,Wed,Fri'),
(3, '09:10:00', '12:30:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(4, '11:30:00', '14:45:00', 0, 'Tue,Thu,Sat'),
(5, '13:15:00', '16:30:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(6, '15:00:00', '18:15:00', 0, 'Mon,Thu,Sun'),
(7, '16:40:00', '20:00:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(8, '18:10:00', '21:30:00', 0, 'Mon,Tue,Wed,Thu,Fri'),
(9, '20:20:00', '23:35:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(10, '23:30:00', '02:45:00', 1, 'Wed,Sat,Sun'),
(11, '00:40:00', '04:25:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(12, '05:30:00', '08:40:00', 0, 'Mon,Wed,Fri,Sun'),
(13, '08:20:00', '11:15:00', 0, 'Tue,Sat'),
(14, '10:15:00', '14:00:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(15, '13:40:00', '16:50:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(16, '16:05:00', '19:50:00', 0, 'Thu,Sun'),
(17, '19:30:00', '23:15:00', 0, 'Mon,Fri'),
(18, '22:10:00', '01:55:00', 1, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(19, '04:45:00', '07:40:00', 0, 'Wed,Sun'),
(20, '07:20:00', '11:05:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(21, '10:50:00', '14:35:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(22, '14:25:00', '18:10:00', 0, 'Tue,Fri'),
(23, '17:15:00', '21:10:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(24, '21:40:00', '00:50:00', 1, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(25, '08:35:00', '11:10:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(26, '06:50:00', '12:00:00', 0, 'Mon,Wed,Fri,Sat'),
(27, '14:10:00', '19:20:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(28, '10:20:00', '13:40:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(29, '12:45:00', '15:45:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun')
AS new
ON DUPLICATE KEY UPDATE
  depart_time = new.depart_time, arrive_time = new.arrive_time,
  arrive_day = new.arrive_day, runs_on = new.runs_on;

-- Timetable for the invented trains, matched by train number.
INSERT INTO timetable (train_id, depart_time, arrive_time, arrive_day, runs_on)
SELECT trains.id, plan.depart_time, plan.arrive_time, plan.arrive_day, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'
FROM trains JOIN (
  SELECT 99001 AS train_num, '06:45:00' AS depart_time, '10:00:00' AS arrive_time, 0 AS arrive_day
  UNION ALL SELECT 99002, '14:30:00', '17:50:00', 0
  UNION ALL SELECT 99003, '22:15:00', '01:30:00', 1
  UNION ALL SELECT 99004, '17:20:00', '19:55:00', 0
  UNION ALL SELECT 99005, '06:10:00', '08:45:00', 0
  UNION ALL SELECT 99006, '18:20:00', '20:55:00', 0
  UNION ALL SELECT 99007, '15:30:00', '18:50:00', 0
  UNION ALL SELECT 99008, '07:15:00', '12:25:00', 0
  UNION ALL SELECT 99009, '21:00:00', '02:10:00', 1
  UNION ALL SELECT 99010, '09:40:00', '12:40:00', 0
  UNION ALL SELECT 99011, '06:20:00', '07:45:00', 0
  UNION ALL SELECT 99012, '17:45:00', '19:55:00', 0
  UNION ALL SELECT 99013, '09:30:00', '10:55:00', 0
  UNION ALL SELECT 99014, '20:00:00', '22:10:00', 0
  UNION ALL SELECT 99015, '08:50:00', '11:10:00', 0
  UNION ALL SELECT 99016, '15:40:00', '17:55:00', 0
  UNION ALL SELECT 99017, '05:50:00', '08:10:00', 0
  UNION ALL SELECT 99018, '18:30:00', '20:45:00', 0
  UNION ALL SELECT 99019, '07:30:00', '08:00:00', 0
  UNION ALL SELECT 99020, '18:45:00', '19:15:00', 0
  UNION ALL SELECT 99021, '05:20:00', '05:50:00', 0
  UNION ALL SELECT 99022, '16:50:00', '17:20:00', 0
  UNION ALL SELECT 99023, '07:10:00', '08:10:00', 0
  UNION ALL SELECT 99024, '19:00:00', '20:00:00', 0
  UNION ALL SELECT 99025, '09:15:00', '10:15:00', 0
  UNION ALL SELECT 99026, '20:50:00', '21:50:00', 0
  UNION ALL SELECT 99027, '10:30:00', '11:20:00', 0
  UNION ALL SELECT 99028, '18:15:00', '19:05:00', 0
  UNION ALL SELECT 99029, '08:00:00', '08:50:00', 0
  UNION ALL SELECT 99030, '19:40:00', '20:30:00', 0
  UNION ALL SELECT 99031, '12:20:00', '13:25:00', 0
  UNION ALL SELECT 99032, '16:10:00', '17:15:00', 0
  UNION ALL SELECT 99033, '13:20:00', '15:15:00', 0
  UNION ALL SELECT 99034, '07:00:00', '08:55:00', 0
  UNION ALL SELECT 99035, '14:00:00', '17:15:00', 0
  UNION ALL SELECT 99036, '06:40:00', '09:55:00', 0
) AS plan ON plan.train_num = trains.train_num;

-- Seats: one coach for each class a train offers.
INSERT INTO train_seats (train_id, class_id, coach, seat_no, berth_id)
WITH RECURSIVE numbers AS (
  SELECT 1 AS n UNION ALL SELECT n + 1 FROM numbers WHERE n < 48
),
capacity (class_id, seats) AS (
  VALUES ROW(1, 12), ROW(2, 12), ROW(3, 24), ROW(4, 32), ROW(5, 40), ROW(6, 40), ROW(7, 24), ROW(8, 48)
),
offers AS (
  -- Express trains: sleeper, 3-tier, 2-tier and second sitting
  SELECT trains.id AS train_id, capacity.class_id, capacity.seats FROM trains JOIN capacity
    ON capacity.class_id IN (6, 4, 3, 8)
   AND (trains.id IN (1, 2, 4, 5, 6, 9, 10, 11, 14, 16, 17, 18, 20, 21, 22, 26, 27, 29)
         OR trains.train_num IN (99001, 99003, 99005, 99006, 99008, 99009, 99010, 99016, 99018, 99031, 99032, 99033, 99034, 99035, 99036))
  UNION ALL
  -- Intercity trains: chair car and second sitting
  SELECT trains.id AS train_id, capacity.class_id, capacity.seats FROM trains JOIN capacity
    ON capacity.class_id IN (5, 8)
   AND (trains.id IN (3, 7, 8, 23, 25, 28)
         OR trains.train_num IN (99002, 99004, 99007, 99012, 99014, 99015, 99017, 99023, 99024, 99025, 99026, 99027, 99028, 99029, 99030))
  UNION ALL
  -- Premium expresses: first AC, 2-tier, 3-tier and sleeper
  SELECT trains.id AS train_id, capacity.class_id, capacity.seats FROM trains JOIN capacity
    ON capacity.class_id IN (2, 3, 4, 6)
   AND (trains.id IN (12, 15, 24))
  UNION ALL
  -- Humsafar trains: 3-tier and sleeper
  SELECT trains.id AS train_id, capacity.class_id, capacity.seats FROM trains JOIN capacity
    ON capacity.class_id IN (4, 6)
   AND (trains.id IN (13, 19))
  UNION ALL
  -- Superfast day trains: executive and chair car
  SELECT trains.id AS train_id, capacity.class_id, capacity.seats FROM trains JOIN capacity
    ON capacity.class_id IN (7, 5)
   AND (trains.train_num IN (99011, 99013))
  UNION ALL
  -- Shuttles: second sitting
  SELECT trains.id AS train_id, capacity.class_id, capacity.seats FROM trains JOIN capacity
    ON capacity.class_id IN (8)
   AND (trains.train_num IN (99019, 99020, 99021, 99022))
  UNION ALL
  -- Two trains also carry a first class coach
  SELECT trains.id, capacity.class_id, capacity.seats FROM trains JOIN capacity
    ON capacity.class_id = 1 AND trains.train_num IN (12886, 99006)
)
SELECT offers.train_id, offers.class_id, CONCAT(train_class.coach_prefix, '1'), numbers.n,
  CASE
    WHEN train_class.class_code IN ('FC', '1AC') THEN ELT((numbers.n - 1) % 2 + 1, 1, 3)
    WHEN train_class.class_code = '2A' THEN ELT((numbers.n - 1) % 6 + 1, 1, 3, 1, 3, 4, 5)
    WHEN train_class.class_code IN ('3A', 'SL') THEN ELT((numbers.n - 1) % 8 + 1, 1, 2, 3, 1, 2, 3, 4, 5)
    WHEN train_class.class_code = 'EC' THEN ELT((numbers.n - 1) % 4 + 1, 6, 8, 8, 6)
    WHEN train_class.class_code = 'CC' THEN ELT((numbers.n - 1) % 5 + 1, 6, 8, 8, 7, 6)
    ELSE ELT((numbers.n - 1) % 6 + 1, 6, 7, 8, 8, 7, 6)
  END
FROM offers
JOIN numbers ON numbers.n <= offers.seats
JOIN train_class ON train_class.class_id = offers.class_id
ORDER BY offers.train_id, offers.class_id, numbers.n;
