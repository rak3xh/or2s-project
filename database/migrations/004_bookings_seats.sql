-- 004 Bookings and seats
-- Gives bookings an identity, PNR, journey and status, stores passengers,
-- and makes it impossible to sell one seat twice for the same date.

CREATE TABLE berth (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(40) NOT NULL UNIQUE
);

INSERT INTO berth (id, name) VALUES
(1, 'Lower'), (2, 'Middle'), (3, 'Upper'), (4, 'Side Lower'), (5, 'Side Upper'),
(6, 'Window'), (7, 'Middle Seat'), (8, 'Aisle');

ALTER TABLE train_seats
  ADD COLUMN berth_id INT NULL,
  ADD CONSTRAINT train_seats_berth FOREIGN KEY (berth_id) REFERENCES berth (id);

-- The booking table is empty in the dump, so required columns can be added directly.
-- The journey is copied onto the booking so that later timetable edits never alter a ticket.
ALTER TABLE booking
  ADD COLUMN id INT NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST,
  ADD COLUMN pnr CHAR(10) NOT NULL,
  ADD COLUMN journey_date DATE NOT NULL,
  ADD COLUMN from_stop_id INT NOT NULL,
  ADD COLUMN to_stop_id INT NOT NULL,
  ADD COLUMN departs_at DATETIME NOT NULL,
  ADD COLUMN arrives_at DATETIME NOT NULL,
  ADD COLUMN payment_method ENUM('simulated_upi', 'simulated_card', 'simulated_netbanking') NOT NULL,
  ADD COLUMN status ENUM('confirmed', 'cancelled') NOT NULL DEFAULT 'confirmed',
  ADD COLUMN cancelled_at DATETIME NULL,
  MODIFY book_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  MODIFY ticket_amount INT NOT NULL COMMENT 'Demonstration total in rupees',
  ADD UNIQUE KEY booking_pnr (pnr),
  ADD KEY booking_history (user_id, journey_date),
  ADD KEY booking_train_day (train_id, journey_date),
  ADD CONSTRAINT booking_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  ADD CONSTRAINT booking_train FOREIGN KEY (train_id) REFERENCES trains (id),
  ADD CONSTRAINT booking_class FOREIGN KEY (class_id) REFERENCES train_class (class_id),
  ADD CONSTRAINT booking_quota FOREIGN KEY (quota_id) REFERENCES train_quota (quota_id),
  ADD CONSTRAINT booking_from FOREIGN KEY (from_stop_id) REFERENCES stops (stop_id),
  ADD CONSTRAINT booking_to FOREIGN KEY (to_stop_id) REFERENCES stops (stop_id),
  ADD CONSTRAINT booking_pnr_format CHECK (REGEXP_LIKE(pnr, '^[0-9]{10}$')),
  ADD CONSTRAINT booking_party CHECK (person BETWEEN 1 AND 6),
  ADD CONSTRAINT booking_amount CHECK (ticket_amount > 0),
  ADD CONSTRAINT booking_times CHECK (arrives_at > departs_at),
  ADD CONSTRAINT booking_cancelled CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL));

-- coach and seat_no are the ticket's own record and remain after cancellation.
CREATE TABLE passengers (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  f_name VARCHAR(80) NOT NULL,
  l_name VARCHAR(80) NOT NULL,
  age TINYINT UNSIGNED NOT NULL,
  gender ENUM('Female', 'Male', 'Other') NOT NULL,
  preferred_berth_id INT NULL,
  coach VARCHAR(4) NOT NULL,
  seat_no INT NOT NULL,
  UNIQUE KEY passengers_id_booking (id, booking_id),
  KEY passengers_booking (booking_id),
  CONSTRAINT passengers_booking_link FOREIGN KEY (booking_id) REFERENCES booking (id) ON DELETE CASCADE,
  CONSTRAINT passengers_berth FOREIGN KEY (preferred_berth_id) REFERENCES berth (id),
  CONSTRAINT passengers_age CHECK (age BETWEEN 1 AND 120)
);

-- A seat is taken while its row is here. The primary key allows each seat once per date,
-- even when two people book at the same moment. Cancelling deletes the row and frees the seat.
CREATE TABLE seat_reservations (
  train_seat_id INT NOT NULL,
  journey_date DATE NOT NULL,
  booking_id INT NOT NULL,
  passenger_id INT NOT NULL,
  PRIMARY KEY (train_seat_id, journey_date),
  UNIQUE KEY seat_reservations_passenger (passenger_id),
  CONSTRAINT seat_reservations_seat FOREIGN KEY (train_seat_id) REFERENCES train_seats (id),
  CONSTRAINT seat_reservations_passenger_link FOREIGN KEY (passenger_id, booking_id)
    REFERENCES passengers (id, booking_id) ON DELETE CASCADE
);
