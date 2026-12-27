-- 003 Trains and timetable
-- Links trains to stations by ID and gives the timetable unambiguous columns.
-- Old columns stay for reference: trains.schedule_from, trains.schedule_to,
-- timetable.arr_time, dept_time, duration and days.

ALTER TABLE stops
  MODIFY ord INT NOT NULL DEFAULT 0 COMMENT 'Retired: not unique, use stop_id',
  ADD UNIQUE KEY stops_code (stop_code),
  ADD KEY stops_name (stop_name),
  ADD CONSTRAINT stops_division FOREIGN KEY (division_id) REFERENCES division (division_id);

ALTER TABLE trains
  MODIFY schedule_from VARCHAR(128) NOT NULL DEFAULT '' COMMENT 'Retired: use from_stop_id',
  MODIFY schedule_to VARCHAR(128) NOT NULL DEFAULT '' COMMENT 'Retired: use to_stop_id',
  ADD COLUMN from_stop_id INT NULL,
  ADD COLUMN to_stop_id INT NULL,
  ADD COLUMN is_active BOOLEAN NOT NULL DEFAULT TRUE;

-- schedule_from and schedule_to hold stops.ord, which is unique only where it is not zero.
UPDATE trains
  JOIN stops AS origin ON origin.ord > 0 AND origin.ord = CAST(trains.schedule_from AS UNSIGNED)
  JOIN stops AS destination ON destination.ord > 0 AND destination.ord = CAST(trains.schedule_to AS UNSIGNED)
SET trains.from_stop_id = origin.stop_id, trains.to_stop_id = destination.stop_id;

-- This fails, and stops the migration, if any train was left without a station.
ALTER TABLE trains
  MODIFY from_stop_id INT NOT NULL,
  MODIFY to_stop_id INT NOT NULL,
  ADD UNIQUE KEY trains_number (train_num),
  ADD KEY trains_route (from_stop_id, to_stop_id, is_active),
  ADD CONSTRAINT trains_from FOREIGN KEY (from_stop_id) REFERENCES stops (stop_id),
  ADD CONSTRAINT trains_to FOREIGN KEY (to_stop_id) REFERENCES stops (stop_id),
  ADD CONSTRAINT trains_division FOREIGN KEY (division_id) REFERENCES division (division_id),
  ADD CONSTRAINT trains_different_stations CHECK (from_stop_id <> to_stop_id),
  ADD CONSTRAINT trains_distance CHECK (distance > 0);

ALTER TABLE timetable
  MODIFY duration TIME NOT NULL DEFAULT '00:00:00' COMMENT 'Retired: calculated from the times',
  MODIFY days VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'Retired: use runs_on',
  ADD COLUMN depart_time TIME NULL,
  ADD COLUMN arrive_time TIME NULL,
  ADD COLUMN arrive_day TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Days after departure',
  ADD COLUMN runs_on SET('Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun') NULL COMMENT 'Departure days';

-- The customer pages show arr_time as the departure from the first station.
UPDATE timetable
SET depart_time = arr_time,
    arrive_time = dept_time,
    arrive_day = IF(dept_time <= arr_time, 1, 0),
    runs_on = LEFT(days, 3);

ALTER TABLE timetable
  MODIFY depart_time TIME NOT NULL,
  MODIFY arrive_time TIME NOT NULL,
  MODIFY runs_on SET('Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun') NOT NULL,
  ADD UNIQUE KEY timetable_train (train_id),
  ADD CONSTRAINT timetable_train_link FOREIGN KEY (train_id) REFERENCES trains (id),
  ADD CONSTRAINT timetable_order CHECK (arrive_day > 0 OR arrive_time > depart_time);

-- train_class is the list of classes. Its train_id is 0 on every row and links to nothing.
ALTER TABLE train_class
  MODIFY train_id INT NOT NULL DEFAULT 0 COMMENT 'Retired: see train_seats',
  MODIFY total_seats INT NOT NULL DEFAULT 0 COMMENT 'Retired: count train_seats',
  ADD COLUMN class_code VARCHAR(4) NULL,
  ADD COLUMN coach_prefix VARCHAR(2) NULL,
  ADD COLUMN fare_per_km DECIMAL(6, 2) NOT NULL DEFAULT 0 COMMENT 'Demonstration rate in rupees',
  ADD COLUMN minimum_fare INT NOT NULL DEFAULT 0 COMMENT 'Demonstration minimum in rupees';

UPDATE train_class SET
  class_code = ELT(class_id, 'FC', '1AC', '2A', '3A', 'CC', 'SL', 'EC', '2S'),
  coach_prefix = ELT(class_id, 'F', 'H', 'A', 'B', 'C', 'S', 'E', 'D');

ALTER TABLE train_class
  MODIFY class_code VARCHAR(4) NOT NULL,
  MODIFY coach_prefix VARCHAR(2) NOT NULL,
  ADD UNIQUE KEY train_class_code (class_code);

-- One row per physical seat. A train offers a class when it has seats in that class.
ALTER TABLE train_seats
  ADD COLUMN coach VARCHAR(4) NOT NULL,
  ADD UNIQUE KEY train_seats_seat (train_id, coach, seat_no),
  ADD KEY train_seats_class (train_id, class_id),
  ADD CONSTRAINT train_seats_train FOREIGN KEY (train_id) REFERENCES trains (id),
  ADD CONSTRAINT train_seats_class_link FOREIGN KEY (class_id) REFERENCES train_class (class_id);
