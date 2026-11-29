-- Tickets + payment confirmation support
-- Run once against vehicle_bookings_management.

-- 1. Remember which hold token owns a booking's seats, so payment confirmation
--    can tell "our held seats" apart from seats someone else has taken since.
ALTER TABLE bookings
    ADD COLUMN hold_token VARCHAR(80) NULL AFTER user_id;

-- 2. Money received but the seats were gone: needs a manual refund.
ALTER TABLE bookings
    MODIFY COLUMN status ENUM('pending','awaiting_payment','paid','failed','expired','cancelled','refund_required')
    NOT NULL DEFAULT 'pending';

-- 3. One ticket per booked seat.
CREATE TABLE IF NOT EXISTS tickets (
    ticket_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_number    VARCHAR(40)  NOT NULL,
    booking_id       INT          NOT NULL,
    booking_seat_id  INT UNSIGNED NOT NULL,
    trip_id          INT UNSIGNED NOT NULL,
    trip_seat_id     INT UNSIGNED NOT NULL,
    seat_number      VARCHAR(20)  NOT NULL,
    passenger_name   VARCHAR(100) NULL,
    fare             DECIMAL(10,2) NOT NULL,
    status           ENUM('issued','cancelled','used') NOT NULL DEFAULT 'issued',
    issued_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ticket_id),
    UNIQUE KEY uq_tickets_number (ticket_number),
    UNIQUE KEY uq_tickets_booking_seat (booking_seat_id),
    KEY idx_tickets_booking (booking_id),
    KEY idx_tickets_trip (trip_id),
    CONSTRAINT fk_tickets_booking      FOREIGN KEY (booking_id)      REFERENCES bookings (booking_id) ON DELETE CASCADE,
    CONSTRAINT fk_tickets_booking_seat FOREIGN KEY (booking_seat_id) REFERENCES booking_seats (booking_seat_id) ON DELETE CASCADE,
    CONSTRAINT fk_tickets_trip         FOREIGN KEY (trip_id)         REFERENCES trips (trip_id),
    CONSTRAINT fk_tickets_trip_seat    FOREIGN KEY (trip_seat_id)    REFERENCES trip_seats (trip_seat_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
