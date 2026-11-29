<?php

namespace App\Controllers;

use Framework\BookingService;
use Framework\Database;
use Framework\Session;
use Framework\TripDb;
use Framework\UserValidator as FrameworkUserValidator;
use Framework\Validation;
use Framework\UserValidator;

class AdminController
{
    protected TripDb $db;

    public function __construct()
    {
        $config = require basePath('config/db2.php');
        $this->db = new TripDb($config);
    }

    public function index()
    {
        $listings = $this->db->query("SELECT * FROM listings")->fetchAll();
        loadView('listings/home', [
            'listings' =>  $listings
        ]);
    }

    public function create()
    {
        loadView('admin/create');
    }

    public function login()
    {
        loadView('admin/login');
    }

    public function authenticate(){
        $errors = UserValidator::validate(($_POST));
        $user = [
            'email' => $_POST['email'],
            'password' => $_POST['password'],
        ];
        if (!empty($errors)) {
            loadView('admin/login', [
                'errors' => $errors,
                'user' => $user
            ]);
            exit();
        }

        $params = [
            'email' => $user['email']
        ];

        $dbUser = $this->db->query("Select id, password, name, email, contact from admins where email =:email", $params)->fetch();
        
        if (!$dbUser) {
            $errors['incorrect'] = 'Incorrect email or password';
            loadView('admin/login', [
                'errors' => $errors,
                'user' => $user
            ]);
            exit();
        }

        if(password_verify($user['password'], $dbUser->password)){
            Session::set('admin', [
                'userId' => $dbUser->id,
                'email' => $dbUser->email,
                'name' => $dbUser->name
            ]);
            redirect(\Framework\Middleware\Authorize::intendedUrl('/admin/vouchers'));
        }

        if(!password_verify($user['password'], $dbUser->password)){
            $errors['incorrect'] = 'Incorrect email or password';
            loadView('admin/login', [
                'errors' => $errors,
                'user' => $user
            ]);
            exit();
        }
  
    }

    public function store()
    {
        $errors = UserValidator::validate(($_POST));

        $user = [
            'name' => $_POST['name'],
            'email' => $_POST['email'],
            'password' => $_POST['password'],
            'password_confirmation' => $_POST['password_confirmation'],
            //'city' => $_POST['city'],
            //'state' => $_POST['state'],
            'contact' => $_POST['contact']
        ];

        if (!empty($errors)) {
            loadView('admin/create', [
                'errors' => $errors,
                'user' => $user
            ]);
            exit();
        }

        $params = [
            'email' => $user['email']
        ];

        $dbUser = $this->db->query("Select email from admins where email =:email", $params)->fetch();
        if($dbUser){
            $errors['email'] = 'Admin already exists';
            loadView('admin/create', [
                'errors' => $errors,
                'user' => $user
            ]);
            exit();
        }

        $params = [
            'name' => $user['name'],
            'email' => $user['email'],
            'password' => password_hash($user['password'], PASSWORD_DEFAULT),
            'contact' => $user['contact']
            //'state' => $user['state']
        ];

        $sql = "INSERT INTO admins (name, email, password, contact)
        VALUES (:name, :email, :password, :contact)";

        $this->db->query($sql, $params);

        $userId = $this->db->getConn()->lastInsertId();

        // Session::set('admin', [
        //     'userId' => $userId
        // ]);

        Session::set('admin', [
            'userId' => $userId,
            'email' => $user['email'],
            'name' => $user['name']
        ]);


        redirect('/admin/vouchers');
        
    }


    

    /**
     * Voucher receipts for admin review. ?status=under_review (default) | paid | rejected
     */
    public function vouchers()
    {
        $status = $_GET['status'] ?? 'under_review';
        if (!in_array($status, ['under_review', 'paid', 'rejected'], true)) {
            $status = 'under_review';
        }

        $stmt = $this->db->getConn()->prepare("
            SELECT
                p.payment_id, p.booking_id, p.tracker, p.amount, p.status,
                p.created_at, p.reviewed_at, p.review_note,
                b.status AS booking_status, b.transaction_id, b.attachment_url,
                b.payment_response, b.expires_at, b.contact_phone, b.contact_email,
                r.route_name, tr.departure_time,
                (SELECT GROUP_CONCAT(ts.seat_number ORDER BY ts.seat_number SEPARATOR ', ')
                   FROM booking_seats bs
                   JOIN trip_seats ts ON ts.trip_seat_id = bs.trip_seat_id
                  WHERE bs.booking_id = b.booking_id) AS seats,
                (SELECT name FROM admins a WHERE a.id = p.reviewed_by) AS reviewed_by_name
            FROM payments p
            JOIN bookings b ON b.booking_id = p.booking_id
            JOIN trips tr   ON tr.trip_id   = b.trip_id
            JOIN routes r   ON r.route_id   = tr.route_id
            WHERE p.gateway = 'voucher' AND p.status = ?
            ORDER BY " . ($status === 'under_review' ? 'tr.departure_time ASC' : 'p.reviewed_at DESC') . "
            LIMIT 200
        ");
        $stmt->execute([$status]);

        $flash = Session::get('admin_flash');
        Session::clear('admin_flash');

        loadView('admin/vouchers', [
            'vouchers' => $stmt->fetchAll(),
            'status'   => $status,
            'flash'    => $flash,
        ]);
    }

    public function approveVoucher()
    {
        $payment = $this->findReviewablePayment();
        $adminId = (int) Session::get('admin')['userId'];

        try {
            $result = (new BookingService($this->db->getConn()))
                ->confirmPayment((int) $payment->booking_id, $payment->tracker, $adminId);
        } catch (\Throwable $e) {
            error_log('[voucher] approve failed for payment ' . $payment->payment_id . ': ' . $e);
            $this->backToVouchers('error', 'Could not approve voucher ' . $payment->tracker . '. Please try again.');
        }

        if ($result === 'refund_required') {
            $this->backToVouchers('error', "Payment for {$payment->tracker} recorded, but its seats were already taken. Booking marked for refund.");
        }

        $this->backToVouchers('success', "Voucher {$payment->tracker} approved and tickets issued.");
    }

    public function rejectVoucher()
    {
        $payment = $this->findReviewablePayment();
        $adminId = (int) Session::get('admin')['userId'];
        $note    = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 255);

        if ($note === '') {
            $this->backToVouchers('error', 'Please give a reason when rejecting a receipt.');
        }

        try {
            (new BookingService($this->db->getConn()))
                ->rejectVoucher((int) $payment->booking_id, $adminId, $note);
        } catch (\Throwable $e) {
            error_log('[voucher] reject failed for payment ' . $payment->payment_id . ': ' . $e);
            $this->backToVouchers('error', 'Could not reject voucher ' . $payment->tracker . ': ' . $e->getMessage());
        }

        $this->backToVouchers('success', "Voucher {$payment->tracker} rejected. Seats released.");
    }

    private function findReviewablePayment(): object
    {
        $paymentId = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);

        $stmt = $this->db->getConn()->prepare("
            SELECT payment_id, booking_id, tracker, status
            FROM payments
            WHERE payment_id = ? AND gateway = 'voucher'
        ");
        $stmt->execute([(int) $paymentId]);
        $payment = $stmt->fetch();

        if (!$payment) {
            $this->backToVouchers('error', 'Voucher payment not found.');
        }

        if ($payment->status !== 'under_review') {
            $this->backToVouchers('error', "Voucher {$payment->tracker} has already been reviewed.");
        }

        return $payment;
    }

    private function backToVouchers(string $type, string $message): never
    {
        Session::set('admin_flash', ['type' => $type, 'message' => $message]);
        redirect('/admin/vouchers');
    }

    public function logout()
    {
        Session::clearAll();

        $params = session_get_cookie_params();
        setcookie('PHPSESSID', '', time() - 86400, $params['path'], $params['domain']);

        redirect('/admin/login');
    }



}
