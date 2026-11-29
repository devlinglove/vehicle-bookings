<?php

namespace Framework;

use PDO;
use RuntimeException;

/**
 * Turns a received payment into booked seats + tickets, and handles voucher rejection.
 * Shared by the online (Safepay) success flow and the admin voucher review.
 */
class BookingService
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Money for this booking has been received (Safepay tracker ended, or an admin
     * approved a voucher receipt). Books the seats and issues one ticket per seat.
     *
     * Safe to call more than once: the booking row is locked and an already
     * confirmed booking is returned as-is.
     *
     * @return string final booking status: 'paid' or 'refund_required'
     */
    public function confirmPayment(int $bookingId, string $tracker, ?int $reviewedBy = null): string
    {
        $pdo = $this->pdo;
        $pdo->beginTransaction();

        try {
            // Lock the booking so the success page, a refresh and an admin can't all process it
            $stmt = $pdo->prepare("
                SELECT booking_id, trip_id, status, hold_token
                FROM bookings WHERE booking_id = ? FOR UPDATE
            ");
            $stmt->execute([$bookingId]);
            $booking = $stmt->fetch(PDO::FETCH_OBJ);

            if (!$booking) {
                throw new RuntimeException("Booking {$bookingId} not found");
            }

            if (in_array($booking->status, ['paid', 'refund_required'], true)) {
                $pdo->commit();
                return $booking->status;
            }

            // Lock this booking's seats
            $stmt = $pdo->prepare("
                SELECT ts.trip_seat_id, ts.status, ts.held_by
                FROM booking_seats bs
                JOIN trip_seats ts ON ts.trip_seat_id = bs.trip_seat_id
                WHERE bs.booking_id = ?
                FOR UPDATE
            ");
            $stmt->execute([$bookingId]);
            $seats = $stmt->fetchAll(PDO::FETCH_OBJ);

            // Every seat must still be ours: held by our token, or released and still free
            $allOurs = !empty($seats);
            foreach ($seats as $seat) {
                $heldByUs = $seat->status === 'hold'
                    && ($booking->hold_token === null || $seat->held_by === $booking->hold_token);

                if ($seat->status !== 'available' && !$heldByUs) {
                    $allOurs = false;
                    break;
                }
            }

            // The money was received either way
            $pdo->prepare("
                UPDATE payments
                SET status = 'paid',
                    paid_at = NOW(),
                    reviewed_by = ?,
                    reviewed_at = IF(? IS NULL, reviewed_at, NOW())
                WHERE tracker = ?
            ")->execute([$reviewedBy, $reviewedBy, $tracker]);

            if (!$allOurs) {
                $pdo->prepare("UPDATE bookings SET status = 'refund_required', paid_at = NOW() WHERE booking_id = ?")
                    ->execute([$bookingId]);

                $this->releaseHeldSeats($bookingId, $booking->hold_token);

                $pdo->commit();
                error_log("[booking] REFUND NEEDED: booking {$bookingId} paid ({$tracker}) but its seats were taken");

                return 'refund_required';
            }

            $pdo->prepare("
                UPDATE trip_seats ts
                JOIN booking_seats bs ON bs.trip_seat_id = ts.trip_seat_id
                SET ts.status = 'booked', ts.held_by = NULL, ts.locked_until = NULL
                WHERE bs.booking_id = ?
            ")->execute([$bookingId]);

            $pdo->prepare("UPDATE bookings SET status = 'paid', paid_at = NOW() WHERE booking_id = ?")
                ->execute([$bookingId]);

            $this->issueTickets($bookingId);

            $pdo->commit();

            return 'paid';
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Admin did not accept a voucher receipt: payment rejected, booking failed,
     * seats go back on sale.
     */
    public function rejectVoucher(int $bookingId, int $reviewedBy, string $note): void
    {
        $pdo = $this->pdo;
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare("
                SELECT booking_id, status, order_ref, hold_token
                FROM bookings WHERE booking_id = ? FOR UPDATE
            ");
            $stmt->execute([$bookingId]);
            $booking = $stmt->fetch(PDO::FETCH_OBJ);

            if (!$booking || $booking->status !== 'awaiting_payment') {
                throw new RuntimeException('This voucher is no longer awaiting review.');
            }

            $stmt = $pdo->prepare("
                UPDATE payments
                SET status = 'rejected', reviewed_by = ?, reviewed_at = NOW(), review_note = ?
                WHERE tracker = ? AND gateway = 'voucher' AND status = 'under_review'
            ");
            $stmt->execute([$reviewedBy, $note !== '' ? $note : null, $booking->order_ref]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('This voucher has no receipt under review.');
            }

            $pdo->prepare("UPDATE bookings SET status = 'failed' WHERE booking_id = ?")
                ->execute([$bookingId]);

            $this->releaseHeldSeats($bookingId, $booking->hold_token);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Tickets for a booking, with trip details for display.
     */
    public function getTickets(int $bookingId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT t.ticket_id, t.ticket_number, t.seat_number, t.passenger_name, t.fare, t.status, t.issued_at
            FROM tickets t
            WHERE t.booking_id = ?
            ORDER BY t.seat_number
        ");
        $stmt->execute([$bookingId]);

        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * One ticket per seat in the booking. INSERT IGNORE + the unique
     * booking_seat_id key make this idempotent.
     */
    private function issueTickets(int $bookingId): void
    {
        $this->pdo->prepare("
            INSERT IGNORE INTO tickets
                (ticket_number, booking_id, booking_seat_id, trip_id, trip_seat_id, seat_number, passenger_name, fare)
            SELECT
                CONCAT('TK-', LPAD(bs.booking_id, 6, '0'), '-', ts.seat_number),
                bs.booking_id, bs.booking_seat_id, ts.trip_id, ts.trip_seat_id,
                ts.seat_number, bs.passenger_name, bs.fare
            FROM booking_seats bs
            JOIN trip_seats ts ON ts.trip_seat_id = bs.trip_seat_id
            WHERE bs.booking_id = ?
        ")->execute([$bookingId]);
    }

    /**
     * Put this booking's still-held seats back on sale.
     */
    private function releaseHeldSeats(int $bookingId, ?string $holdToken): void
    {
        $this->pdo->prepare("
            UPDATE trip_seats ts
            JOIN booking_seats bs ON bs.trip_seat_id = ts.trip_seat_id
            SET ts.status = 'available', ts.held_by = NULL, ts.locked_until = NULL
            WHERE bs.booking_id = ?
              AND ts.status = 'hold'
              AND (? IS NULL OR ts.held_by = ?)
        ")->execute([$bookingId, $holdToken, $holdToken]);
    }
}
