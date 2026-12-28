-- 007 Admin portal
-- Lets admins edit trains, stations and timetables without changing tickets already sold,
-- adds stops along the way, and records who changed what.

-- A ticket keeps the train and station names it was sold with, even if they are renamed later.
ALTER TABLE booking
  ADD COLUMN train_num INT NULL,
  ADD COLUMN train_name VARCHAR(255) NULL,
  ADD COLUMN from_code VARCHAR(11) NULL,
  ADD COLUMN from_name VARCHAR(255) NULL,
  ADD COLUMN to_code VARCHAR(11) NULL,
  ADD COLUMN to_name VARCHAR(255) NULL;

UPDATE booking
  JOIN trains ON trains.id = booking.train_id
  JOIN stops AS origin ON origin.stop_id = booking.from_stop_id
  JOIN stops AS destination ON destination.stop_id = booking.to_stop_id
SET booking.train_num = trains.train_num, booking.train_name = trains.train_name,
    booking.from_code = origin.stop_code, booking.from_name = origin.stop_name,
    booking.to_code = destination.stop_code, booking.to_name = destination.stop_name;

ALTER TABLE booking
  MODIFY train_num INT NOT NULL,
  MODIFY train_name VARCHAR(255) NOT NULL,
  MODIFY from_code VARCHAR(11) NOT NULL,
  MODIFY from_name VARCHAR(255) NOT NULL,
  MODIFY to_code VARCHAR(11) NOT NULL,
  MODIFY to_name VARCHAR(255) NOT NULL,
  ADD KEY booking_recent (book_date),
  ADD KEY booking_departure (status, departs_at);

-- Withdrawing a class keeps its seats, because sold tickets and reservations refer to them.
ALTER TABLE train_seats
  ADD COLUMN is_active BOOLEAN NOT NULL DEFAULT TRUE COMMENT 'FALSE: no longer sold';

-- Stops between the first and last station. For information: tickets cover the whole route.
CREATE TABLE train_stops (
  train_id INT NOT NULL,
  position TINYINT UNSIGNED NOT NULL,
  stop_id INT NOT NULL,
  arrives_after SMALLINT UNSIGNED NOT NULL COMMENT 'Minutes after leaving the first station',
  halt_minutes TINYINT UNSIGNED NOT NULL,
  distance_km SMALLINT UNSIGNED NOT NULL COMMENT 'From the first station',
  PRIMARY KEY (train_id, position),
  UNIQUE KEY train_stops_once (train_id, stop_id),
  CONSTRAINT train_stops_train FOREIGN KEY (train_id) REFERENCES trains (id),
  CONSTRAINT train_stops_stop FOREIGN KEY (stop_id) REFERENCES stops (stop_id),
  CONSTRAINT train_stops_values CHECK (arrives_after > 0 AND distance_km > 0 AND halt_minutes BETWEEN 1 AND 60)
);

-- Fictional stops at Bankura and Midnapore for the trains between Adra and Kharagpur.
INSERT INTO train_stops (train_id, position, stop_id, arrives_after, halt_minutes, distance_km)
SELECT trains.id, plan.position, stops.stop_id, plan.arrives_after, plan.halt_minutes, plan.distance_km
FROM trains
JOIN timetable ON timetable.train_id = trains.id
  AND TIME_TO_SEC(timetable.arrive_time) - TIME_TO_SEC(timetable.depart_time) + 86400 * timetable.arrive_day >= 10800
JOIN stops AS origin ON origin.stop_id = trains.from_stop_id
JOIN stops AS destination ON destination.stop_id = trains.to_stop_id
JOIN (
  SELECT 'ADRA' AS from_code, 'KGP' AS to_code, 1 AS position, 'BQA' AS stop_code, 60 AS arrives_after, 5 AS halt_minutes, 52 AS distance_km
  UNION ALL SELECT 'ADRA', 'KGP', 2, 'MDN', 155, 3, 154
  UNION ALL SELECT 'KGP', 'ADRA', 1, 'MDN', 20, 3, 14
  UNION ALL SELECT 'KGP', 'ADRA', 2, 'BQA', 115, 5, 116
) AS plan ON plan.from_code = origin.stop_code AND plan.to_code = destination.stop_code
JOIN stops ON stops.stop_code = plan.stop_code;

CREATE TABLE admin_audit (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id INT NOT NULL,
  action VARCHAR(40) NOT NULL,
  subject VARCHAR(20) NOT NULL,
  subject_id INT NULL,
  summary VARCHAR(255) NOT NULL COMMENT 'Never holds passwords, links or personal details',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY admin_audit_recent (created_at),
  KEY admin_audit_subject (subject, subject_id),
  CONSTRAINT admin_audit_admin FOREIGN KEY (admin_id) REFERENCES admin_profile (id)
);
