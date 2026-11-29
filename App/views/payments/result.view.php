<?php

/**
 * Payment result / ticket page. Everything comes from the database, never from the URL.
 *
 * @var object|false $booking      booking_id, trip_id, status, amount, payment_method, paid_at,
 *                                 route_name, stand_name, departure_time, vehicle_name, vehicle_number
 * @var array        $seatNumbers
 * @var array        $tickets      ticket_number, seat_number, passenger_name, fare, status, issued_at
 * @var string       $basketId     reference shown to the customer (Safepay tracker or voucher number)
 * @var string       $support      support phone number
 */

if (!$booking) {
    Framework\Session::set('checkout_error', 'We could not find that booking.');
    header('Location: /trips');
    exit;
}

$status  = $booking->status;
$paid    = $status === 'paid';
$refund  = $status === 'refund_required';
$waiting = in_array($status, ['pending', 'awaiting_payment'], true);

$departs = strtotime($booking->departure_time);
$vehicle = trim(($booking->vehicle_name ?: 'Vehicle') . ' #' . $booking->vehicle_number);

if ($paid) {
    [$title, $text, $badge] = ['Your tickets are confirmed', 'Show a ticket below (printed or on your phone) when you board.', 'border-green-300 bg-green-100 text-green-800'];
} elseif ($refund) {
    [$title, $text, $badge] = ['Payment received, seats unavailable', 'Your seats were taken before the payment completed. We will refund you in full.', 'border-amber-300 bg-amber-100 text-amber-800'];
} elseif ($waiting) {
    [$title, $text, $badge] = ['We are confirming your payment', 'This usually takes a few seconds. Refresh this page in a moment.', 'border-blue-300 bg-blue-100 text-blue-800'];
} else {
    [$title, $text, $badge] = ['Payment not completed', 'No tickets were issued for this booking.', 'border-red-300 bg-red-100 text-red-800'];
}
?>

<?php loadPartialView('header'); ?>
<?php loadPartialView('navbar'); ?>

<div class="mx-auto max-w-4xl px-4 py-6 lg:px-8">
    <div class="no-print mb-6">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-3xl font-extrabold tracking-tight text-slate-900"><?= $title ?></h1>
            <span class="rounded-full border px-3 py-1 text-sm font-medium <?= $badge ?>"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $status))) ?></span>
        </div>
        <p class="mt-2 text-slate-500"><?= $text ?></p>
        <p class="mt-1 text-sm text-slate-500">Booking #<?= (int) $booking->booking_id ?> · Reference <span class="font-mono"><?= htmlspecialchars($basketId) ?></span></p>
    </div>

    <?php if ($paid && $tickets) : ?>
        <div class="no-print mb-6 flex flex-wrap gap-3">
            <button type="button" onclick="window.print()" class="rounded-xl bg-blue-600 px-5 py-3 font-semibold text-white hover:bg-blue-700">⎙ &nbsp; Print / save tickets</button>
            <a href="/trips" class="rounded-xl border border-slate-300 px-5 py-3 font-semibold hover:bg-slate-50">Book another trip</a>
        </div>

        <div id="tickets" class="space-y-5">
            <?php foreach ($tickets as $t) : ?>
                <article class="ticket-card overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-lg">
                    <div class="flex items-center justify-between bg-blue-900 px-6 py-3 text-white">
                        <span class="font-semibold">Boarding ticket</span>
                        <span class="font-mono text-sm"><?= htmlspecialchars($t->ticket_number) ?></span>
                    </div>
                    <div class="grid gap-6 p-6 sm:grid-cols-[minmax(0,1fr)_140px]">
                        <div>
                            <p class="text-2xl font-bold text-slate-900"><?= htmlspecialchars($booking->route_name) ?></p>
                            <p class="text-sm text-slate-500"><?= htmlspecialchars($booking->stand_name) ?></p>

                            <dl class="mt-5 grid grid-cols-2 gap-4 text-sm">
                                <div><dt class="text-slate-500">Date</dt><dd class="font-semibold"><?= date('D, d M Y', $departs) ?></dd></div>
                                <div><dt class="text-slate-500">Departure</dt><dd class="font-semibold"><?= date('h:i A', $departs) ?></dd></div>
                                <div><dt class="text-slate-500">Vehicle</dt><dd class="font-semibold"><?= htmlspecialchars($vehicle) ?></dd></div>
                                <div><dt class="text-slate-500">Passenger</dt><dd class="font-semibold"><?= htmlspecialchars($t->passenger_name ?: '—') ?></dd></div>
                                <div><dt class="text-slate-500">Fare</dt><dd class="font-semibold">Rs. <?= number_format((float) $t->fare) ?></dd></div>
                                <div><dt class="text-slate-500">Status</dt><dd class="font-semibold"><?= htmlspecialchars(ucfirst($t->status)) ?></dd></div>
                            </dl>
                        </div>
                        <div class="flex flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-200 p-4 text-center">
                            <span class="text-xs uppercase tracking-wide text-slate-500">Seat</span>
                            <span class="text-5xl font-extrabold text-blue-700"><?= htmlspecialchars($t->seat_number) ?></span>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else : ?>
        <section class="rounded-2xl bg-white p-6 shadow-lg">
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">Route</dt><dd class="font-semibold"><?= htmlspecialchars($booking->route_name) ?></dd></div>
                <div><dt class="text-slate-500">Departure</dt><dd class="font-semibold"><?= date('D, d M Y · h:i A', $departs) ?></dd></div>
                <div><dt class="text-slate-500">Seats</dt><dd class="font-semibold"><?= htmlspecialchars(implode(', ', $seatNumbers)) ?></dd></div>
                <div><dt class="text-slate-500">Amount</dt><dd class="font-semibold">Rs. <?= number_format((float) $booking->amount) ?></dd></div>
            </dl>

            <div class="mt-6 flex flex-wrap gap-3">
                <?php if ($waiting) : ?>
                    <button type="button" onclick="location.reload()" class="rounded-xl bg-blue-600 px-5 py-3 font-semibold text-white hover:bg-blue-700">Refresh</button>
                <?php elseif (!$refund) : ?>
                    <a href="/trip?id=<?= (int) $booking->trip_id ?>" class="rounded-xl bg-blue-600 px-5 py-3 font-semibold text-white hover:bg-blue-700">Choose seats again</a>
                <?php endif; ?>
            </div>

            <?php if ($support && ($refund || !$waiting)) : ?>
                <p class="mt-4 text-sm text-slate-500">Questions? Call <strong><?= htmlspecialchars($support) ?></strong> with your reference.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>

<style>
    @media print {
        nav, header, footer, .no-print { display: none !important; }
        .ticket-card { break-inside: avoid; box-shadow: none !important; }
    }
</style>

<?php loadPartialView('footer'); ?>
