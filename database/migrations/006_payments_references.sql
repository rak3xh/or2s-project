-- 006 Simulated payments and booking references
-- Records each simulated payment attempt, and gives bookings a random reference for web
-- addresses and the fare details shown on the ticket. No card or bank details are stored.

ALTER TABLE booking
  ADD COLUMN reference CHAR(16) NULL,
  ADD COLUMN fare_each INT NOT NULL DEFAULT 0 COMMENT 'Demonstration fare for each passenger',
  ADD COLUMN distance_km INT NOT NULL DEFAULT 0;

-- Fills in any booking made before this migration.
UPDATE booking JOIN trains ON trains.id = booking.train_id
SET booking.reference = LEFT(SHA2(CONCAT(UUID(), booking.id, RAND()), 256), 16),
    booking.fare_each = CEIL(booking.ticket_amount / booking.person),
    booking.distance_km = ROUND(trains.distance);

ALTER TABLE booking
  MODIFY reference CHAR(16) NOT NULL,
  ADD UNIQUE KEY booking_reference (reference);

CREATE TABLE payments (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  reference CHAR(16) NOT NULL,
  user_id INT NOT NULL,
  booking_id INT NULL,
  amount INT NOT NULL COMMENT 'Demonstration rupees',
  method ENUM('simulated_upi', 'simulated_card', 'simulated_netbanking') NULL,
  status ENUM('started', 'succeeded', 'failed', 'refunded') NOT NULL DEFAULT 'started',
  failure ENUM('declined', 'seat_taken', 'changed', 'expired') NULL,
  trip JSON NULL COMMENT 'The order being paid for. Cleared once it is no longer needed',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at DATETIME NULL,
  UNIQUE KEY payments_reference (reference),
  UNIQUE KEY payments_booking (booking_id),
  KEY payments_user (user_id, created_at),
  CONSTRAINT payments_user_link FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT payments_booking_link FOREIGN KEY (booking_id) REFERENCES booking (id) ON DELETE CASCADE,
  CONSTRAINT payments_amount CHECK (amount > 0),
  CONSTRAINT payments_failure CHECK ((status = 'failed') = (failure IS NOT NULL))
);
