<?php

namespace App\Controllers;

use Exception;
use finfo;
use Framework\BookingService;
use Framework\Database;
use Framework\Pay;
use Framework\PayFastService;
use Framework\SafePay;
use Framework\Session;
use Framework\TripDb;
use Framework\UserValidator;
use PDO;
use Throwable;

class HomeController
{
    protected TripDb $db;
    protected SafePay $paymentService;
    protected mixed $cloudinary;
    

    public function __construct()
    {
        $config = require basePath('config/db2.php');
        $this->db = new TripDb($config);
        $this->paymentService = new SafePay();
        //$this->$cloudinary = require basePath('config/cloudinary.php');

    }

    public function index()
    {
        loadView('home');
    }

    function bookings()
    {
        $conn = $this->db->getConn();

        $user      = Session::get('user');
        $userId    = $user['userId'] ?? null;

        $tripId = (int) ($_POST['trip_id'] ?? 0);
        $holder = holdToken();

        //dd($holder);

        $back   = '/trip?id=' . $tripId;

        $seatIds = array_values(array_unique(array_filter(array_map('intval', $_POST['seat_ids'] ?? []))));
        
        if (!$tripId || !$seatIds || count($seatIds) > 4) {
            failTo($back, 'Choose between 1 and 4 seats.');
            //exit(1);
        }


        $respond = function (int $status, array $body) {
            http_response_code($status);
            echo json_encode($body);
            exit;
        };

        $bookingId = 0;

        $conn->beginTransaction();

        try {
            $in   = implode(',', array_fill(0, count($seatIds), '?'));
            $stmt = $conn->prepare("
                SELECT ts.trip_seat_id, tr.fare
                FROM trip_seats ts
                JOIN trips tr ON tr.trip_id = ts.trip_id
                WHERE ts.trip_id = ? AND ts.trip_seat_id IN ($in)
                AND ts.status = 'hold' AND held_by = ? AND ts.locked_until >= NOW()
                FOR UPDATE
            ");

            $stmt->execute([$tripId, ...$seatIds, $holder]);
            $rows = $stmt->fetchAll();

            if (count($rows) !== count($seatIds)) {

                $conn->rollBack();
                $lost = array_values(array_diff($seatIds, array_column($rows, 'trip_seat_id')));

                $respond(409, [
                    'message'    => 'Some of your seats are no longer held. Please choose again.',
                    'lost_seats' => $lost,
                ]);
            }

                $fareBySeat = [];
                $amount = 0;

                foreach ($rows as $row) {
                    $fareBySeat[$row->trip_seat_id] = $row->fare;
                    $amount += $row->fare;
                }

                $stmt = $conn->prepare("
                    INSERT INTO bookings (trip_id, user_id, hold_token, amount, status, expires_at)
                    VALUES (?, ?, ?, ?, 'pending', DATE_ADD(NOW(), INTERVAL 10 MINUTE))
                ");

                $stmt->execute([
                    $tripId,
                    $userId,
                    $holder,
                    $amount
                ]);

                $bookingId = (int) $conn->lastInsertId();

                $link = $conn->prepare("INSERT INTO booking_seats (booking_id, trip_seat_id, fare) VALUES (?, ?, ?)");

               foreach ($seatIds as $seatId) {
                    $fare = $fareBySeat[$seatId];
                    $link->execute([$bookingId, $seatId, $fare]);
                }

                // Extend the hold to cover the checkout time
                $stmt = $conn->prepare("
                    UPDATE trip_seats SET locked_until = DATE_ADD(NOW(), INTERVAL 10 MINUTE)
                    WHERE trip_id = ? AND trip_seat_id IN ($in) AND held_by = ?
                ");
        
                $stmt->execute([$tripId, ...$seatIds, $holder]);

                $conn->commit();
            
        } catch (\Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('[checkout] ' . $e);
            $respond(500, ['message' => 'Could not start checkout. Please try again.' . $e->getMessage()]);
        }

        Session::set('booking_id', $bookingId);   
        redirect('/checkout?booking=' . $bookingId . '&trip_id=' . $tripId);

        
    }

    function getBookingById($bookingId)
    {
        $sampleBookings = [
            4213 => [
                'id' => 4213,
                'voucher_number' => 'VB-2611-004213',
                'amount' => 5000,

                'route_from' => 'Lahore',
                'route_to' => 'Islamabad',

                'departure' => 'Sat, 28 Nov',
                'departure_time' => '09:30 AM',

                'seats' => ['12', '13'],
                'fare_per_seat' => 2500,

                'pay_by' => '6:00 PM today',

                'bank' => '[YOUR BANK]',
                'account_title' => '[ACCOUNT TITLE]',
                'iban' => '[YOUR IBAN]',

                'support_number' => '[SUPPORT NUMBER]'
            ]
        ];

        return $sampleBookings[$bookingId] ?? null;
    }


    private function getBooking(int $bookingId, int $userId)
    {
        $stmt = $this->db->getConn()->prepare("
            SELECT booking_id, trip_id, user_id, amount, status, TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS seconds_left
            FROM bookings
            WHERE booking_id = ?
        ");

        $stmt->execute([$bookingId]);
        $booking = $stmt->fetch();

        $ownsBooking = $booking && ((int) Session::get('booking_id') === $bookingId || ($userId && (int) $booking->user_id === (int) $userId));

        if (!$ownsBooking || $booking->status !== 'pending') {
            return failTo('/trips', 'This booking is no longer available.');
        }

        return $booking;
    }

    private function getTripDetails(int $tripId)
    {
        $stmt = $this->db->getConn()->prepare("
            SELECT 
                tr.trip_id, 
                tr.departure_time, 
                tr.fare,
                r.route_name, 
                s.stand_name,
                v.vehicle_name, 
                v.vehicle_number, 
                v.vehicle_type
            FROM trips tr
            JOIN routes r   ON r.route_id   = tr.route_id
            JOIN stands s   ON s.stand_id   = tr.departure_stand_id
            JOIN vehicles v ON v.vehicle_id = tr.vehicle_id
            WHERE tr.trip_id = ?
        ");

        $stmt->execute([$tripId]);
        return $trip = $stmt->fetch();
    }

    private function getBookingSeats(int $bookingId, string $holder)
    {
        $stmt = $this->db->getConn()->prepare("
            SELECT ts.trip_seat_id, ts.seat_number
            FROM booking_seats bs
            JOIN trip_seats ts ON ts.trip_seat_id = bs.trip_seat_id
            WHERE bs.booking_id = ?
            AND ts.status = 'hold'
            AND ts.held_by = ?
            ORDER BY ts.seat_number
        ");
        $stmt->execute([$bookingId, $holder]);
        $seats = $stmt->fetchAll();

        return $seats;
    }

    private function getTripSeats(int $tripId, string $holderUser)
    {
        $stmt = $this->db->getConn()->prepare("
            SELECT ts.trip_seat_id, ts.seat_number
            FROM trip_seats ts
            WHERE ts.trip_id = ?
            AND ts.status = 'hold'
            AND ts.held_by = ?
            ORDER BY ts.seat_number
        ");
        $stmt->execute([$tripId, $holderUser]);
        $seats = $stmt->fetchAll();

        return $seats;
    }



    function checkout(){
        $bookingId = (int) ($_GET['booking'] ?? 0);
        $holder    = holdToken();
        $userId    = Session::get('user')['userId'] ?? null;


        // $stmt = $this->db->getConn()->prepare("
        //     SELECT booking_id, trip_id, user_id, amount, status, TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS seconds_left
        //     FROM bookings
        //     WHERE booking_id = ?
        // ");

        // $stmt->execute([$bookingId]);
        // $booking = $stmt->fetch();

        // $ownsBooking = $booking && ((int) Session::get('booking_id') === $bookingId || ($userId && (int) $booking->user_id === (int) $userId));

        // if (!$ownsBooking || $booking->status !== 'pending') {
        //     return failTo('/trips', 'This booking is no longer available.');
        // }

        $booking = $this->getBooking($bookingId, $userId);

        $tripUrl = '/trip?id=' . (int) $booking->trip_id;

        if ((int) $booking->seconds_left <= 0) {
            return failTo($tripUrl, 'Your seat hold expired. Please choose your seats again.');
        }

        // 3. Trip details for the ticket summary
        // $stmt = $this->db->getConn()->prepare("
        //     SELECT 
        //         tr.trip_id, 
        //         tr.departure_time, 
        //         tr.fare,
        //         r.route_name, 
        //         s.stand_name,
        //         v.vehicle_name, 
        //         v.vehicle_number, 
        //         v.vehicle_type
        //     FROM trips tr
        //     JOIN routes r   ON r.route_id   = tr.route_id
        //     JOIN stands s   ON s.stand_id   = tr.departure_stand_id
        //     JOIN vehicles v ON v.vehicle_id = tr.vehicle_id
        //     WHERE tr.trip_id = ?
        // ");

        // $stmt->execute([$booking->trip_id]);
        // $trip = $stmt->fetch();

        $trip = $this->getTripDetails($booking->trip_id);

        // 4. Seats in this booking, still held by this session
        // $stmt = $this->db->getConn()->prepare("
        //     SELECT ts.trip_seat_id, ts.seat_number
        //     FROM booking_seats bs
        //     JOIN trip_seats ts ON ts.trip_seat_id = bs.trip_seat_id
        //     WHERE bs.booking_id = ?
        //     AND ts.status = 'hold'
        //     AND ts.held_by = ?
        //     ORDER BY ts.seat_number
        // ");
        // $stmt->execute([$bookingId, $holder]);
        // $seats = $stmt->fetchAll();


        $seats = $this->getTripSeats($booking->trip_id, $holder);

        if (!$trip || !$seats) {
            return failTo($tripUrl, 'Your seats are no longer held. Please choose again.');
        }

            // 5. Errors and old input from a failed payment submit (flash values)
            $errors = Session::get('checkout_errors') ?? [];
            $old    = Session::get('checkout_old') ?? [];
            Session::clear('checkout_errors');
            Session::clear('checkout_old');

            // 6. Give the view everything it needs
            loadView('checkout', [
                'booking'     => $booking,
                'trip'        => $trip,
                'seats'       => $seats,
                'secondsLeft' => (int) $booking->seconds_left,
                'errors'      => $errors,
                'old'         => $old,
            ]);
    }


    // private function getBookingById(int $bookingId)
    // {
    //     $stmt = $this->db->getConn()->prepare("
    //         SELECT booking_id, trip_id, user_id, amount, status, TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS seconds_left
    //         FROM bookings
    //         WHERE booking_id = ?
    //     ");

    //     $stmt->execute([$bookingId]);
    //     $booking = $stmt->fetch();

    //     return $booking;
    // }

    /**
     * True when the current visitor may act on this booking
     * (same session that created it, or the logged-in owner).
     */
    
    private function ownsBooking(object $booking): bool
    {
        $bookingId = (int) $booking->booking_id;
        $userId    = Session::get('user')['userId'] ?? null;

        return (int) Session::get('booking_id') === $bookingId
            || in_array($bookingId, Session::get('voucher_bookings', []), true)
            || ($userId && (int) $booking->user_id === (int) $userId);
    }

    /**
     * Voucher booking + the review state of its receipt (payments row), or null.
     */
    private function findVoucherBooking(int $bookingId)
    {
        $stmt = $this->db->getConn()->prepare("
            SELECT
                b.booking_id, b.trip_id, b.user_id, b.amount, b.status,
                b.order_ref, b.payment_method, b.transaction_id,
                b.attachment_url, b.expires_at,
                TIMESTAMPDIFF(SECOND, NOW(), b.expires_at) AS seconds_left,
                p.status AS review_status, p.review_note
            FROM bookings b
            LEFT JOIN payments p ON p.tracker = b.order_ref AND p.gateway = 'voucher'
            WHERE b.booking_id = ?
        ");
        $stmt->execute([$bookingId]);
        $booking = $stmt->fetch();

        if (!$booking || $booking->payment_method !== 'voucher' || !$booking->order_ref) {
            return null;
        }

        return $booking;
    }

    /**
     * All seats in a booking, whatever their current status.
     */
    private function getVoucherSeats(int $bookingId): array
    {
        $stmt = $this->db->getConn()->prepare("
            SELECT ts.trip_seat_id, ts.seat_number
            FROM booking_seats bs
            JOIN trip_seats ts ON ts.trip_seat_id = bs.trip_seat_id
            WHERE bs.booking_id = ?
            ORDER BY ts.seat_number
        ");
        $stmt->execute([$bookingId]);

        return $stmt->fetchAll();
    }

    public function voucher()
    {
        $bookingId = (int) ($_GET['booking_id'] ?? 0);

        $booking = $bookingId ? $this->findVoucherBooking($bookingId) : null;

        if (!$booking || !$this->ownsBooking($booking)) {
            return failTo('/trips', 'We could not find that voucher.');
        }

        // Deadline passed without a receipt: the voucher is dead and the
        // socket server has already released (or will release) the seats.
        if ($booking->status === 'awaiting_payment' && !$booking->review_status && (int) $booking->seconds_left <= 0) {
            $this->db->getConn()
                ->prepare("UPDATE bookings SET status = 'expired' WHERE booking_id = ? AND status = 'awaiting_payment'")
                ->execute([$bookingId]);
            $booking->status = 'expired';
        }

        $trip  = $this->getTripDetails((int) $booking->trip_id);
        $seats = $this->getVoucherSeats($bookingId);

        loadView('payments/voucher', [
            'booking'     => $booking,
            'trip'        => $trip,
            'seats'       => $seats,
            'bank'        => require basePath('config/voucher.php'),
            'secondsLeft' => max(0, (int) $booking->seconds_left),
        ]);
    }

    public function selection()
    {
        $bookingId = $_GET['booking_id'] ?? null;
        $tripId = $_GET['trip_id'] ?? null;
        $holder    = holdToken();
        $user      = Session::get('user');
        $userId    = $user['userId'] ?? null;

        $booking = $this->getBooking($bookingId, $userId);
        $trip = $this->getTripDetails($tripId);

        $seats = $this->getTripSeats($tripId, $holder);

        if (!$bookingId) {
           return failTo('/trips', 'We could not find that payment.');
        }

        loadView('payments/selection', [
            'trip' => $trip,
            'booking' => $booking,
            'seats' => $seats
        ]);
    }

    // function failTo(string $url, string $message): void
    // {
    //     Session::set('checkout_error', $message);
    //     header('Location: ' . $url);
    //     exit;
    // }

    public function success()
    {
        $tracker = $_GET['tracker'] ?? null;

        if (!$tracker) {
           return failTo('/trips', 'We could not find that payment.');
        }

        $pdo = $this->db->getConn();

        // 1. Find OUR payment first, so unknown trackers never reach Safepay's API
        $stmt = $pdo->prepare("SELECT payment_id, booking_id, status FROM payments WHERE tracker = ? AND gateway = 'safepay'");
        $stmt->execute([$tracker]);
        $payment = $stmt->fetch();

        if (!$payment) {
            return failTo('/trips', 'We could not find that payment.');
        }

        $bookingId = (int) $payment->booking_id;

        // 2. Already processed (page refreshed, or the webhook got there first)
        if ($payment->status === 'paid') {
            return $this->showResult($bookingId, $tracker);
        }

        // 3. Ask Safepay whether the money actually arrived. On an API error we
        //    show the "still processing" state instead of a crash.
        try {
            $state = $this->paymentService->fetchTrackerInfo($tracker);
        } catch (\Throwable $e) {
            error_log('[safepay] tracker check failed: ' . $e->getMessage());
            $state = null;
        }

        // 4. Paid: book the seats and issue the tickets
        if ($state === 'TRACKER_ENDED') {
            try {
                (new BookingService($pdo))->confirmPayment($bookingId, $tracker);
            } catch (\Throwable $e) {
                error_log('[safepay] confirmPayment failed for booking ' . $bookingId . ': ' . $e);
            }
        }

        return $this->showResult($bookingId, $tracker);
    }

    /**
     * Ticket page for a booking the visitor owns (online or voucher).
     */
    public function ticket()
    {
        $bookingId = (int) ($_GET['booking_id'] ?? 0);

        $stmt = $this->db->getConn()->prepare("
            SELECT b.booking_id, b.user_id, b.order_ref,
                   (SELECT p.tracker FROM payments p WHERE p.booking_id = b.booking_id ORDER BY p.payment_id DESC LIMIT 1) AS tracker
            FROM bookings b
            WHERE b.booking_id = ?
        ");
        $stmt->execute([$bookingId]);
        $booking = $stmt->fetch();

        if (!$booking || !$this->ownsBooking($booking)) {
            return failTo('/trips', 'We could not find that booking.');
        }

        return $this->showResult($bookingId, (string) ($booking->order_ref ?: $booking->tracker));
    }

    private function showResult(int $bookingId, string $reference)
    {
        $pdo = $this->db->getConn();

        $stmt = $pdo->prepare("
            SELECT b.booking_id, b.trip_id, b.status, b.amount, b.payment_method, b.paid_at,
                   r.route_name, s.stand_name, tr.departure_time,
                   v.vehicle_name, v.vehicle_number
            FROM bookings b
            JOIN trips tr   ON tr.trip_id   = b.trip_id
            JOIN routes r   ON r.route_id   = tr.route_id
            JOIN stands s   ON s.stand_id   = tr.departure_stand_id
            JOIN vehicles v ON v.vehicle_id = tr.vehicle_id
            WHERE b.booking_id = ?
        ");
        $stmt->execute([$bookingId]);
        $booking = $stmt->fetch(PDO::FETCH_OBJ);

        $stmt = $pdo->prepare("
            SELECT ts.seat_number
            FROM booking_seats bs
            JOIN trip_seats ts ON ts.trip_seat_id = bs.trip_seat_id
            WHERE bs.booking_id = ?
            ORDER BY ts.seat_number
        ");
        $stmt->execute([$bookingId]);

        loadView('payments/result', [
            'booking'     => $booking,
            'seatNumbers' => $stmt->fetchAll(PDO::FETCH_COLUMN),
            'tickets'     => $booking ? (new BookingService($pdo))->getTickets($bookingId) : [],
            'basketId'    => $reference,   // shown as "Reference"
            'support'     => (require basePath('config/voucher.php'))['support_number'] ?? '',
        ]);
    }



    public function cancel()
    {
        echo "Payment was cancelled by the customer.";
    }

    function initiatePayment(){

        $errors = UserValidator::validate($_POST);

        // if (!empty($errors)) {
        //     loadView('transporter/update', [
        //         'errors' => $errors
        //     ]);
        //     exit();
        // }

        $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);

        if (!$bookingId) {
            $errors['booking_id'][] = 'Invalid booking id';
        }

        $params = [
            'id' => $bookingId
        ];

        $sql =
            "SELECT 
                booking_id, 
                trip_id, 
                user_id, 
                amount, 
                status FROM 
                bookings 
            WHERE booking_id = :id
            ";

        $booking = $this->db->query($sql, $params)->fetch();

        if(!$booking){
            $errors['booking_id'][] = 'Order not found';
        }

        if ($booking->status !== 'pending') {
           $errors['booking_id'][] = 'Order cannot be paid right now.';
        }


        redirect('/checkout/selection?booking_id=' . $bookingId . '&trip_id=' . $booking->trip_id);

    }


    function pay(){

        $errors = UserValidator::validate($_POST);

        // if (!empty($errors)) {
        //     loadView('transporter/update', [
        //         'errors' => $errors
        //     ]);
        //     exit();
        // }

        $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);

        if (!$bookingId) {
            $errors['booking_id'][] = 'Invalid booking id';
        }

        $params = [
            'id' => $bookingId
        ];

        $sql =
            "SELECT 
                booking_id, 
                trip_id, 
                user_id, 
                amount, 
                status FROM 
                bookings 
            WHERE booking_id = :id
            ";

        $booking = $this->db->query($sql, $params)->fetch();

        if(!$booking){
            $errors['booking_id'][] = 'Order not found';
        }

        if ($booking->status !== 'pending') {
           $errors['booking_id'][] = 'Order cannot be paid right now.';
        }

        try {
            $url = $this->paymentService->createPayment($booking);
            redirect($url);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            http_response_code(500);
            echo 'Unable to initiate payment.' . $e->getMessage();
        }
    }

    function paymentRedirect(){

        $method = $_POST['payment_method'] ?? null;
        $booking_id = $_POST['booking_id'] ?? null;


        if ($method === 'online') {
            redirect('/pay?booking_id=' . $booking_id);
        }

        if ($method === 'voucher') {
            return $this->generateVoucher((int) $booking_id);
        }

        return failTo('/trips', 'Please choose a payment method.');
    }

    /**
     * Turn a pending booking into a voucher booking:
     * voucher number, pay-by deadline, and seats held until that deadline.
     */
    private function generateVoucher(int $bookingId)
    {
        $conn   = $this->db->getConn();
        $holder = holdToken();
        $cfg    = require basePath('config/voucher.php');

        $payHours   = (int) $cfg['pay_within_hours'];
        $cutoffMins = (int) $cfg['departure_cutoff_minutes'];

        if (!$bookingId) {
            return failTo('/trips', 'This booking is no longer available.');
        }

        $conn->beginTransaction();

        try {
            $stmt = $conn->prepare("
                SELECT
                    b.booking_id, b.trip_id, b.user_id, b.status, b.payment_method,
                    b.expires_at > NOW() AS still_held,
                    LEAST(
                        DATE_ADD(NOW(), INTERVAL {$payHours} HOUR),
                        DATE_SUB(tr.departure_time, INTERVAL {$cutoffMins} MINUTE)
                    ) AS deadline,
                    TIMESTAMPDIFF(MINUTE, NOW(), LEAST(
                        DATE_ADD(NOW(), INTERVAL {$payHours} HOUR),
                        DATE_SUB(tr.departure_time, INTERVAL {$cutoffMins} MINUTE)
                    )) AS minutes_to_pay
                FROM bookings b
                JOIN trips tr ON tr.trip_id = b.trip_id
                WHERE b.booking_id = ?
                FOR UPDATE
            ");
            $stmt->execute([$bookingId]);
            $booking = $stmt->fetch();

            if (!$booking || !$this->ownsBooking($booking)) {
                $conn->rollBack();
                return failTo('/trips', 'This booking is no longer available.');
            }

            $tripUrl = '/trip?id=' . (int) $booking->trip_id;

            // Voucher already generated (back button / double submit): just show it
            if ($booking->status === 'awaiting_payment' && $booking->payment_method === 'voucher') {
                $conn->commit();
                redirect('/voucher?booking_id=' . $bookingId);
            }

            if ($booking->status !== 'pending' || !$booking->still_held) {
                $conn->rollBack();
                return failTo($tripUrl, 'Your seat hold expired. Please choose your seats again.');
            }

            if ((int) $booking->minutes_to_pay < (int) $cfg['min_minutes_to_pay']) {
                $conn->rollBack();
                return failTo('/checkout/selection?booking_id=' . $bookingId . '&trip_id=' . (int) $booking->trip_id,
                    'Departure is too close for voucher payment. Please pay online.');
            }

            // Every seat in the booking must still be held by this visitor
            $stmt = $conn->prepare("
                SELECT
                    COUNT(*) AS total,
                    SUM(ts.status = 'hold' AND ts.held_by = ? AND ts.locked_until >= NOW()) AS held
                FROM booking_seats bs
                JOIN trip_seats ts ON ts.trip_seat_id = bs.trip_seat_id
                WHERE bs.booking_id = ?
                FOR UPDATE
            ");
            $stmt->execute([$holder, $bookingId]);
            $count = $stmt->fetch();

            if (!(int) $count->total || (int) $count->held !== (int) $count->total) {
                $conn->rollBack();
                return failTo($tripUrl, 'Your seats are no longer held. Please choose again.');
            }

            $voucherNumber = sprintf('VB-%s-%06d', date('ym'), $bookingId);

            $conn->prepare("
                UPDATE bookings
                SET status = 'awaiting_payment',
                    payment_method = 'voucher',
                    order_ref = ?,
                    expires_at = ?
                WHERE booking_id = ?
            ")->execute([$voucherNumber, $booking->deadline, $bookingId]);

            // Keep the seats out of the socket server's expiry sweep until the deadline
            $conn->prepare("
                UPDATE trip_seats ts
                JOIN booking_seats bs ON bs.trip_seat_id = ts.trip_seat_id
                SET ts.locked_until = ?
                WHERE bs.booking_id = ? AND ts.status = 'hold' AND ts.held_by = ?
            ")->execute([$booking->deadline, $bookingId, $holder]);

            $conn->commit();

        } catch (\Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('[voucher] generate failed for booking ' . $bookingId . ': ' . $e);
            return failTo('/trips', 'Could not create your voucher. Please try again.');
        }

        // Remember every voucher this session created, so the customer can come back to it
        $mine = Session::get('voucher_bookings', []);
        $mine[] = $bookingId;
        Session::set('voucher_bookings', array_values(array_unique($mine)));

        redirect('/voucher?booking_id=' . $bookingId);
    }


    function upload()
    {

        header('Content-Type: application/json');

        $conn     = $this->db->getConn();
        $uploaded = null;   // Cloudinary result, kept so we can clean up if the DB write fails

        try {

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                throw new Exception('Method not allowed');
            }

            // 1. Booking checks first, so nothing reaches Cloudinary for a bad request
            $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
            $booking   = $bookingId ? $this->findVoucherBooking($bookingId) : null;

            if (!$booking || !$this->ownsBooking($booking)) {
                http_response_code(404);
                throw new Exception('Voucher not found');
            }

            if ($booking->status !== 'awaiting_payment' || (int) $booking->seconds_left <= 0) {
                http_response_code(409);
                throw new Exception('This voucher can no longer accept a receipt.');
            }

            if ($booking->review_status) {
                http_response_code(409);
                throw new Exception('A receipt was already submitted for this voucher.');
            }

            $reference = trim((string) ($_POST['reference'] ?? ''));
            $paidWith  = trim((string) ($_POST['paid_with'] ?? ''));

            if (mb_strlen($reference) > 64) {
                http_response_code(400);
                throw new Exception('Reference ID is too long');
            }

            if (!in_array($paidWith, ['', 'Bank transfer', 'Bank branch', 'Mobile banking', 'Other'], true)) {
                http_response_code(400);
                throw new Exception('Invalid payment method');
            }

            // 2. File checks
            if (!isset($_FILES['file'])) {
                http_response_code(400);
                throw new Exception('No file received');
            }

            $file = $_FILES['file'];

            if ($file['error'] !== UPLOAD_ERR_OK) {
                http_response_code(400);
                throw new Exception('File upload failed');
            }

            // Maximum 5 MB
            if ($file['size'] > 5 * 1024 * 1024) {
                http_response_code(400);
                throw new Exception('Maximum file size is 5 MB');
            }

            // Validate actual MIME type
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);

            $allowedTypes = [
                'image/jpeg',
                'image/png',
                'image/webp'
            ];

            if (!in_array($mime, $allowedTypes, true)) {
                http_response_code(400);
                throw new Exception('Invalid image format');
            }

            // 3. Upload to Cloudinary
            $uploaded = cloudinary()->uploadApi()->upload(
                $file['tmp_name'],
                [
                    'folder' => 'my-app/uploads',
                    'resource_type' => 'image'
                ]
            );

            // 4. Record everything in one transaction
            $cfg = require basePath('config/voucher.php');

            $conn->beginTransaction();

            // Re-check under lock, in case two tabs submit at the same time
            $stmt = $conn->prepare("
                SELECT b.status, b.amount, b.order_ref,
                       b.expires_at > NOW() AS still_open,
                       DATE_SUB(tr.departure_time, INTERVAL ? MINUTE) AS review_until
                FROM bookings b
                JOIN trips tr ON tr.trip_id = b.trip_id
                WHERE b.booking_id = ?
                FOR UPDATE
            ");
            $stmt->execute([(int) $cfg['departure_cutoff_minutes'], $bookingId]);
            $locked = $stmt->fetch();

            $exists = $conn->prepare("SELECT 1 FROM payments WHERE tracker = ?");
            $exists->execute([$locked->order_ref]);

            if ($locked->status !== 'awaiting_payment' || !$locked->still_open || $exists->fetchColumn()) {
                http_response_code(409);
                throw new Exception('This voucher can no longer accept a receipt.');
            }

            $conn->prepare("
                INSERT INTO attachments (file_url, public_id, file_type)
                VALUES (?, ?, ?)
            ")->execute([
                $uploaded['secure_url'],
                $uploaded['public_id'],
                $uploaded['format']
            ]);

            // Receipt is in: keep the seats held until the departure cut-off so admin has time to verify
            $conn->prepare("
                UPDATE bookings
                SET attachment_public_id = ?,
                    attachment_url = ?,
                    transaction_id = ?,
                    payment_response = ?,
                    expires_at = ?
                WHERE booking_id = ?
            ")->execute([
                $uploaded['public_id'],
                $uploaded['secure_url'],
                $reference !== '' ? $reference : null,
                json_encode([
                    'paid_with'    => $paidWith ?: null,
                    'reference'    => $reference ?: null,
                    'submitted_at' => date('c'),
                ]),
                $locked->review_until,
                $bookingId
            ]);

            $conn->prepare("
                UPDATE trip_seats ts
                JOIN booking_seats bs ON bs.trip_seat_id = ts.trip_seat_id
                SET ts.locked_until = ?
                WHERE bs.booking_id = ? AND ts.status = 'hold'
            ")->execute([$locked->review_until, $bookingId]);

            $conn->prepare("
                INSERT INTO payments (booking_id, gateway, tracker, amount, status)
                VALUES (?, 'voucher', ?, ?, 'under_review')
            ")->execute([$bookingId, $locked->order_ref, $locked->amount]);

            $conn->commit();

            echo json_encode([
                'success' => true,
                'message' => 'Receipt submitted for review',
                'data' => [
                    'url' => $uploaded['secure_url'],
                    'public_id' => $uploaded['public_id'],
                    'format' => $uploaded['format']
                ]
            ]);

        } catch (\Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            // Don't leave an orphaned file in Cloudinary if we couldn't record it
            if ($uploaded) {
                try {
                    cloudinary()->uploadApi()->destroy($uploaded['public_id']);
                } catch (\Throwable $ignored) {
                }
            }

            $message = $e->getMessage();

            if ($e instanceof \PDOException && $e->getCode() === '23000') {
                // transaction_id is UNIQUE: same bank reference already used
                http_response_code(409);
                $message = 'This reference ID has already been used on another booking.';
            } elseif ($e instanceof \PDOException || !$e instanceof Exception) {
                error_log('[voucher] upload failed: ' . $e);
                $message = 'Could not save your receipt. Please try again.';
            }

            if (http_response_code() < 400) {
                http_response_code(500);
            }

            echo json_encode([
                'success' => false,
                'message' => $message
            ]);
        }
    }
}
