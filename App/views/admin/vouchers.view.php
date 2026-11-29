<?php

/**
 * Admin voucher review.
 *
 * @var array       $vouchers  payment_id, booking_id, tracker, amount, status, created_at, reviewed_at,
 *                             review_note, booking_status, transaction_id, attachment_url, payment_response,
 *                             expires_at, route_name, departure_time, seats, reviewed_by_name
 * @var string      $status    current filter
 * @var array|null  $flash     ['type' => success|error, 'message' => string]
 */

$tabs = [
    'under_review' => 'Waiting for review',
    'paid'         => 'Approved',
    'rejected'     => 'Rejected',
];
?>

<?php loadPartialView('header'); ?>
<?php loadPartialView('navbar'); ?>

<div class="mx-auto max-w-7xl px-4 py-6 lg:px-8">
    <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">Voucher payments</h1>
    <p class="mt-1 text-slate-500">Check each receipt against your bank statement before approving. Approving books the seats and issues the tickets.</p>

    <?php if ($flash) : ?>
        <div class="mt-5 rounded-xl border px-4 py-3 <?= $flash['type'] === 'success' ? 'border-green-200 bg-green-50 text-green-800' : 'border-red-200 bg-red-50 text-red-800' ?>">
            <?= htmlspecialchars($flash['message']) ?>
        </div>
    <?php endif; ?>

    <nav class="mt-6 flex gap-2 border-b border-slate-200">
        <?php foreach ($tabs as $key => $label) : ?>
            <a href="/admin/vouchers?status=<?= $key ?>"
               class="-mb-px border-b-2 px-4 py-2 text-sm font-semibold <?= $status === $key ? 'border-blue-600 text-blue-700' : 'border-transparent text-slate-500 hover:text-slate-800' ?>">
                <?= $label ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if (!$vouchers) : ?>
        <p class="mt-10 text-center text-slate-500">Nothing here.</p>
    <?php endif; ?>

    <div class="mt-6 space-y-6">
        <?php foreach ($vouchers as $v) : ?>
            <?php
            $details   = json_decode((string) $v->payment_response, true) ?: [];
            $departs   = strtotime($v->departure_time);
            $overdue   = $v->status === 'under_review' && strtotime($v->expires_at) <= time();
            ?>
            <section class="grid gap-6 rounded-2xl bg-white p-6 shadow-lg md:grid-cols-[260px_minmax(0,1fr)]">
                <div>
                    <?php if ($v->attachment_url) : ?>
                        <a href="<?= htmlspecialchars($v->attachment_url) ?>" target="_blank" rel="noopener" class="block overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                            <img src="<?= htmlspecialchars($v->attachment_url) ?>" alt="Receipt for <?= htmlspecialchars($v->tracker) ?>" class="max-h-72 w-full object-contain p-2">
                        </a>
                        <p class="mt-2 text-center text-xs text-slate-500">Click to open full size</p>
                    <?php else : ?>
                        <div class="grid h-40 place-items-center rounded-xl border border-dashed border-slate-300 text-sm text-slate-500">No receipt image</div>
                    <?php endif; ?>
                </div>

                <div>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="font-mono text-xl font-bold"><?= htmlspecialchars($v->tracker) ?></p>
                            <p class="text-sm text-slate-500">Booking #<?= (int) $v->booking_id ?> · submitted <?= date('d M, h:i A', strtotime($v->created_at)) ?></p>
                        </div>
                        <p class="text-2xl font-bold tabular-nums">Rs. <?= number_format((float) $v->amount) ?></p>
                    </div>

                    <dl class="mt-4 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Route</dt><dd class="font-semibold"><?= htmlspecialchars($v->route_name) ?></dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Departure</dt><dd class="font-semibold"><?= date('D, d M · h:i A', $departs) ?></dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Seats</dt><dd class="font-semibold"><?= htmlspecialchars((string) $v->seats) ?></dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Reference ID</dt><dd class="font-mono font-semibold"><?= htmlspecialchars($v->transaction_id ?? '—') ?></dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Paid with</dt><dd class="font-semibold"><?= htmlspecialchars($details['paid_with'] ?? '—') ?></dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Booking status</dt><dd class="font-semibold"><?= htmlspecialchars($v->booking_status) ?></dd></div>
                        <?php if ($v->status === 'under_review') : ?>
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Seats held until</dt><dd class="font-semibold <?= $overdue ? 'text-red-600' : '' ?>"><?= date('d M, h:i A', strtotime($v->expires_at)) ?></dd></div>
                        <?php else : ?>
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Reviewed</dt><dd class="font-semibold"><?= $v->reviewed_at ? date('d M, h:i A', strtotime($v->reviewed_at)) : '—' ?><?= $v->reviewed_by_name ? ' by ' . htmlspecialchars($v->reviewed_by_name) : '' ?></dd></div>
                        <?php endif; ?>
                    </dl>

                    <?php if ($overdue) : ?>
                        <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                            The seat hold for this voucher has run out. Approving still records the payment; if the seats were taken meanwhile the booking is marked for refund.
                        </p>
                    <?php endif; ?>

                    <?php if ($v->review_note) : ?>
                        <p class="mt-4 rounded-xl bg-slate-100 px-4 py-3 text-sm text-slate-700"><strong>Note:</strong> <?= htmlspecialchars($v->review_note) ?></p>
                    <?php endif; ?>

                    <?php if ($v->status === 'under_review') : ?>
                        <div class="mt-6 grid gap-3 md:grid-cols-[auto_minmax(0,1fr)]">
                            <form method="POST" action="/admin/vouchers/approve"
                                  onsubmit="return confirm('Approve <?= htmlspecialchars($v->tracker) ?> for Rs. <?= number_format((float) $v->amount) ?>? This books the seats and issues tickets.')">
                                <input type="hidden" name="payment_id" value="<?= (int) $v->payment_id ?>">
                                <button type="submit" class="w-full rounded-xl bg-green-600 px-5 py-3 font-semibold text-white hover:bg-green-700">✓ &nbsp; Approve</button>
                            </form>

                            <form method="POST" action="/admin/vouchers/reject" class="flex gap-2"
                                  onsubmit="return confirm('Reject this receipt? The seats go back on sale.')">
                                <input type="hidden" name="payment_id" value="<?= (int) $v->payment_id ?>">
                                <input type="text" name="note" required maxlength="255" placeholder="Reason for rejecting (shown to customer)"
                                       class="min-w-0 flex-1 rounded-xl border border-slate-300 px-3 py-3 text-sm outline-none focus:border-red-400 focus:ring-2 focus:ring-red-100">
                                <button type="submit" class="rounded-xl border border-red-300 px-5 py-3 font-semibold text-red-700 hover:bg-red-50">Reject</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</div>

<?php loadPartialView('footer'); ?>
