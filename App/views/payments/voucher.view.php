<?php

/**
 * @var object $booking      booking_id, trip_id, amount, status, order_ref, expires_at,
 *                           seconds_left, attachment_url, transaction_id, review_status, review_note
 * @var object $trip         trip_id, route_name, stand_name, departure_time, vehicle_*, fare
 * @var array  $seats        trip_seat_id, seat_number
 * @var array  $bank         bank, account_title, iban, support_number
 * @var int    $secondsLeft
 */

$voucherNumber = $booking->order_ref;
$amount        = (float) $booking->amount;
$payBy         = date('D, d M · h:i A', strtotime($booking->expires_at));

// One state drives the whole page
if ($booking->status === 'paid') {
  $state = 'verified';
} elseif ($booking->status === 'refund_required') {
  $state = 'refund';
} elseif ($booking->review_status === 'rejected') {
  $state = 'rejected';
} elseif ($booking->status === 'awaiting_payment' && $booking->review_status) {
  $state = 'review';
} elseif ($booking->status === 'awaiting_payment') {
  $state = 'awaiting';
} else {
  $state = 'expired';
}

$badges = [
  'awaiting' => ['Awaiting payment', 'border-amber-300 bg-amber-100 text-amber-800'],
  'review'   => ['Under review', 'border-blue-300 bg-blue-100 text-blue-800'],
  'verified' => ['Verified', 'border-green-300 bg-green-100 text-green-800'],
  'expired'  => ['Expired', 'border-red-300 bg-red-100 text-red-800'],
  'rejected' => ['Not verified', 'border-red-300 bg-red-100 text-red-800'],
  'refund'   => ['Refund due', 'border-amber-300 bg-amber-100 text-amber-800'],
];

$headings = [
  'awaiting' => ['Your voucher is ready', 'Download it, pay at your bank or in your banking app, then upload the receipt here.'],
  'review'   => ['Receipt received', 'We are checking your payment. Your seats stay held while we verify it.'],
  'verified' => ['Payment verified', 'Your payment is confirmed and your seats are booked.'],
  'expired'  => ['This voucher has expired', 'We did not receive a receipt in time, so the seats went back on sale.'],
  'rejected' => ['We could not verify your payment', 'Your receipt was checked and not accepted, so the seats went back on sale.'],
  'refund'   => ['Payment received, seats unavailable', 'Your payment was verified but the seats were no longer available. We will refund you in full.'],
];

// Progress steps: index of the step currently in progress
$stepIndex = ['awaiting' => 1, 'review' => 2, 'verified' => 4, 'expired' => 1, 'rejected' => 2, 'refund' => 2][$state];
$steps     = ['Voucher created', 'Pay and upload', 'Verified', 'Ticket issued'];
?>

<?php loadPartialView('header'); ?>
<?php loadPartialView('navbar'); ?>

<div class="mx-auto max-w-7xl px-4 py-6 lg:px-8">
  <!-- Progress -->
  <div class="mb-8 flex items-center gap-3 overflow-x-auto whitespace-nowrap text-sm font-semibold">
    <?php foreach ($steps as $i => $label) : ?>
      <?php if ($i > 0) : ?>
        <span class="h-0.5 w-10 <?= $i <= $stepIndex ? 'bg-blue-500' : 'bg-slate-300' ?>"></span>
      <?php endif; ?>
      <?php if ($i < $stepIndex) : ?>
        <span class="flex items-center gap-2 text-blue-600"><span class="grid h-7 w-7 place-items-center rounded-full bg-blue-600 text-white">✓</span> <?= $label ?></span>
      <?php elseif ($i === $stepIndex) : ?>
        <span class="flex items-center gap-2 text-blue-600"><span class="grid h-7 w-7 place-items-center rounded-full border-2 border-blue-500"><?= $i + 1 ?></span> <?= $label ?></span>
      <?php else : ?>
        <span class="text-slate-400">◉ <?= $label ?></span>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>

  <div class="mb-6">
    <div class="flex flex-wrap items-center gap-3">
      <h1 class="text-3xl font-extrabold tracking-tight text-slate-900"><?= $headings[$state][0] ?></h1>
      <span class="rounded-full border px-3 py-1 text-sm font-medium <?= $badges[$state][1] ?>"><?= $badges[$state][0] ?></span>
    </div>
    <p class="mt-2 text-slate-500"><?= $headings[$state][1] ?></p>
  </div>

  <div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_360px]">
    <div class="space-y-6">
      <!-- Voucher summary -->
      <section class="rounded-2xl bg-white p-6 shadow-lg">
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div>
            <p class="text-sm text-slate-500">Voucher number</p>
            <p id="voucherNumber" class="mt-1 font-mono text-3xl font-bold tracking-wide"><?= htmlspecialchars($voucherNumber) ?></p>
          </div>
          <button id="copyBtn" type="button" class="rounded-xl border border-slate-300 px-4 py-3 text-sm font-semibold hover:bg-slate-50">▢ &nbsp; Copy number</button>
        </div>
        <div class="my-5 border-t border-slate-100"></div>
        <div class="grid gap-5 sm:grid-cols-3">
          <div>
            <p class="text-sm text-slate-500">Amount</p>
            <p class="mt-1 text-xl font-bold">Rs. <?= number_format($amount) ?></p>
          </div>
          <div>
            <p class="text-sm text-slate-500"><?= $state === 'review' ? 'Verify by' : 'Pay by' ?></p>
            <p class="mt-1 text-xl font-bold"><?= htmlspecialchars($payBy) ?></p>
          </div>
          <div>
            <p class="text-sm text-slate-500">Booking</p>
            <p class="mt-1 text-xl font-bold">#<?= (int) $booking->booking_id ?></p>
          </div>
        </div>
        <?php if ($state === 'verified') : ?>
          <a href="/ticket?booking_id=<?= (int) $booking->booking_id ?>" class="mt-6 block rounded-xl bg-green-600 px-5 py-3 text-center font-semibold text-white hover:bg-green-700">View &amp; print your tickets</a>
        <?php endif; ?>
        <?php if ($state === 'awaiting') : ?>
          <div class="mt-6 grid gap-3 sm:grid-cols-2">
            <button id="downloadVoucher" type="button" class="rounded-xl bg-blue-600 px-5 py-3 font-semibold text-white hover:bg-blue-700">↓ &nbsp; Download voucher (PDF)</button>
            <button id="scrollUpload" type="button" class="rounded-xl border border-slate-300 px-5 py-3 font-semibold hover:bg-slate-50">↑ &nbsp; I've paid, upload receipt</button>
          </div>
        <?php endif; ?>
      </section>

      <?php if ($state === 'awaiting') : ?>
        <!-- Instructions -->
        <section class="rounded-2xl bg-white p-6 shadow-lg">
          <h2 class="text-xl font-bold">How to pay</h2>
          <div class="mt-5 grid gap-8 md:grid-cols-2">
            <div>
              <h3 class="font-semibold">In your banking app</h3>
              <ol class="mt-3 space-y-3 text-sm leading-6 text-slate-600">
                <li><span class="mr-2 inline-grid h-6 w-6 place-items-center rounded-full bg-blue-50 text-blue-700">1</span>Open bill or voucher payment.</li>
                <li><span class="mr-2 inline-grid h-6 w-6 place-items-center rounded-full bg-blue-50 text-blue-700">2</span>Enter voucher number <strong class="text-slate-900"><?= htmlspecialchars($voucherNumber) ?></strong>.</li>
                <li><span class="mr-2 inline-grid h-6 w-6 place-items-center rounded-full bg-blue-50 text-blue-700">3</span>Pay <strong class="text-slate-900">Rs. <?= number_format($amount) ?></strong> and take a screenshot of the receipt.</li>
              </ol>
            </div>
            <div>
              <h3 class="font-semibold">At a bank branch</h3>
              <p class="mt-3 text-sm leading-6 text-slate-600">Take the printed voucher. The bank stamps it and gives your copy back.</p>
              <dl class="mt-3 space-y-2 text-sm">
                <div class="flex justify-between gap-4">
                  <dt class="text-slate-500">Bank</dt>
                  <dd class="font-semibold"><?= htmlspecialchars($bank['bank']) ?></dd>
                </div>
                <div class="flex justify-between gap-4">
                  <dt class="text-slate-500">Account title</dt>
                  <dd class="font-semibold"><?= htmlspecialchars($bank['account_title']) ?></dd>
                </div>
                <div class="flex justify-between gap-4">
                  <dt class="text-slate-500">IBAN</dt>
                  <dd class="font-mono font-semibold"><?= htmlspecialchars($bank['iban']) ?></dd>
                </div>
              </dl>
            </div>
          </div>
          <div class="mt-6 rounded-xl bg-slate-100 p-4 text-sm text-slate-600">ⓘ &nbsp; Pay the exact amount. A different amount can delay your confirmation.</div>
        </section>

        <!-- Upload -->
        <section id="uploadSection" class="rounded-2xl bg-white p-6 shadow-lg">
          <h2 class="text-xl font-bold">Already paid? Upload your receipt</h2>
          <p class="mt-1 text-sm text-slate-500">A photo of the stamped voucher or a screenshot from your app is fine.</p>
          <form id="receiptForm" class="mt-5 space-y-5">
            <input type="hidden" name="booking_id" value="<?= (int) $booking->booking_id ?>">

            <label id="dropZone" for="receiptFile" class="flex min-h-40 cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 p-6 text-center hover:border-blue-400">
              <span class="grid h-12 w-12 place-items-center rounded-full bg-blue-50 text-xl text-blue-600">↑</span><span class="mt-3 font-semibold">Choose a file or drag it here</span><span class="mt-2 text-sm text-slate-500">JPG, PNG or WEBP, up to 5 MB</span>
              <input
                id="receiptFile"
                name="receipt"
                type="file"
                accept=".jpg,.jpeg,.png,.webp"
                class="hidden" />
            </label>

            <!-- Image Preview -->
            <div class="imagePreview hidden relative overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
              <img class="previewImg max-h-72 w-full object-contain p-2" src="" alt="Receipt preview" />
            </div>

            <div id="fileInfo" class="hidden flex items-center justify-between gap-4 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800">
              <span class="upload-file-info font-medium break-all"></span>

              <button
                type="button"
                class="remove-upload flex shrink-0 items-center gap-2 rounded-lg border border-red-200 bg-white px-3 py-2 font-medium text-red-600 transition hover:bg-red-50 hover:border-red-300 active:scale-95">
                <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                Remove
              </button>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
              <div><label for="reference" class="mb-2 block text-sm font-medium">Transaction or reference ID</label><input id="reference" name="reference" type="text" maxlength="64" placeholder="From your receipt" class="w-full rounded-xl border border-slate-300 px-3 py-3 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></div>
              <div><label for="paymentMethod" class="mb-2 block text-sm font-medium">Paid with</label><select id="paymentMethod" name="paid_with" class="w-full rounded-xl border border-slate-300 px-3 py-3 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                  <option value="">Choose one</option>
                  <option>Bank transfer</option>
                  <option>Bank branch</option>
                  <option>Mobile banking</option>
                  <option>Other</option>
                </select></div>
            </div>
            <button id="submitBtn" disabled type="submit" class="w-full rounded-xl bg-blue-600 px-5 py-3 font-semibold text-white disabled:cursor-not-allowed disabled:bg-slate-400">Submit for review</button>
            <p id="submitHint" class="text-center text-sm text-slate-500">Add your receipt to continue.</p>

            <div class="message text-center text-sm font-medium"></div>
          </form>
        </section>
      <?php endif; ?>

      <?php if ($state === 'review' || $state === 'verified') : ?>
        <!-- Submitted receipt -->
        <section class="rounded-2xl bg-white p-6 shadow-lg">
          <h2 class="text-xl font-bold">Your receipt</h2>
          <?php if ($booking->transaction_id) : ?>
            <p class="mt-1 text-sm text-slate-500">Reference: <span class="font-mono font-semibold text-slate-800"><?= htmlspecialchars($booking->transaction_id) ?></span></p>
          <?php endif; ?>
          <?php if ($booking->attachment_url) : ?>
            <a href="<?= htmlspecialchars($booking->attachment_url) ?>" target="_blank" rel="noopener" class="mt-4 block overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
              <img src="<?= htmlspecialchars($booking->attachment_url) ?>" alt="Uploaded receipt" class="max-h-80 w-full object-contain p-2">
            </a>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <?php if ($state === 'refund') : ?>
        <section class="rounded-2xl bg-white p-6 shadow-lg">
          <p class="text-slate-600">For your refund, call <strong><?= htmlspecialchars($bank['support_number']) ?></strong> with voucher number <strong><?= htmlspecialchars($voucherNumber) ?></strong>.</p>
        </section>
      <?php endif; ?>

      <?php if ($state === 'expired' || $state === 'rejected') : ?>
        <section class="rounded-2xl bg-white p-6 shadow-lg">
          <?php if ($state === 'rejected' && $booking->review_note) : ?>
            <p class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-red-800"><strong>Reason:</strong> <?= htmlspecialchars($booking->review_note) ?></p>
          <?php endif; ?>
          <p class="text-slate-600">If you already paid, call <strong><?= htmlspecialchars($bank['support_number']) ?></strong> with your voucher number.</p>
          <a href="/trip?id=<?= (int) $booking->trip_id ?>" class="mt-5 inline-block rounded-xl bg-blue-600 px-5 py-3 font-semibold text-white hover:bg-blue-700">Choose seats again</a>
        </section>
      <?php endif; ?>
    </div>

    <!-- Sidebar -->
    <aside class="space-y-6">
      <?php if ($state === 'awaiting') : ?>
        <section class="rounded-2xl border border-amber-300 bg-amber-50 p-5">
          <p class="font-semibold text-amber-800">◷ &nbsp; Time left to pay and upload</p>
          <p id="countdown" class="mt-3 text-3xl font-extrabold tabular-nums text-amber-900">--</p>
          <p class="mt-2 text-sm leading-6 text-amber-800">If we don't have your receipt by <?= htmlspecialchars($payBy) ?>, the seats go back on sale.</p>
        </section>
      <?php endif; ?>

      <?php if ($trip) : ?>
        <div class="overflow-hidden rounded-2xl shadow-lg">
          <?php loadPartialView('trip-detail', ['booking' => $booking, 'seats' => $seats, 'trip' => $trip]); ?>
          <div class="relative h-6 bg-white" aria-hidden="true">
            <div class="absolute inset-x-6 top-1/2 border-t-2 border-dashed border-gray-200"></div>
          </div>
          <div class="bg-white p-6 pt-3">
            <?php loadPartialView('trip-seats', ['booking' => $booking, 'seats' => $seats, 'trip' => $trip]); ?>
          </div>
        </div>
      <?php endif; ?>

      <p class="px-1 text-sm text-slate-500">Paid but can't upload? Call <strong><?= htmlspecialchars($bank['support_number']) ?></strong> with your voucher number.</p>
    </aside>
  </div>
</div>

<!-- Printable voucher content. Print stylesheet hides the rest of the UI. -->
<div id="printVoucher" class="hidden">
  <div class="p-8 font-sans">
    <h1 class="text-2xl font-bold">Payment Voucher</h1>
    <p class="mt-2">Booking #<?= (int) $booking->booking_id ?></p>
    <hr class="my-4">
    <p><strong>Voucher number:</strong> <?= htmlspecialchars($voucherNumber) ?></p>
    <p><strong>Amount due:</strong> Rs. <?= number_format($amount) ?></p>
    <p><strong>Pay by:</strong> <?= htmlspecialchars($payBy) ?></p>
    <?php if ($trip) : ?>
      <p><strong>Route:</strong> <?= htmlspecialchars($trip->route_name) ?></p>
      <p><strong>Departure:</strong> <?= date('D, d M Y h:i A', strtotime($trip->departure_time)) ?></p>
    <?php endif; ?>
    <p><strong>Seats:</strong> <?= htmlspecialchars(implode(', ', array_map(fn($s) => $s->seat_number, $seats))) ?></p>
    <hr class="my-4">
    <h2 class="font-bold">Bank payment details</h2>
    <p>Bank: <?= htmlspecialchars($bank['bank']) ?></p>
    <p>Account title: <?= htmlspecialchars($bank['account_title']) ?></p>
    <p>IBAN: <?= htmlspecialchars($bank['iban']) ?></p>
    <p class="mt-6 text-sm">Please pay the exact amount and retain the receipt.</p>
  </div>
</div>
<style>
  @media print {
    body * {
      visibility: hidden !important;
    }

    #printVoucher,
    #printVoucher * {
      visibility: visible !important;
    }

    #printVoucher {
      display: block !important;
      position: absolute;
      inset: 0;
      width: 100%;
      background: white;
      color: black;
    }
  }
</style>
<script>
  const voucherNumber = <?= json_encode($voucherNumber) ?>;

  document.getElementById('copyBtn').addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(voucherNumber);
      alert('Voucher number copied!');
    } catch {
      prompt('Copy your voucher number:', voucherNumber);
    }
  });
</script>

<?php if ($state === 'awaiting') : ?>
  <script>
    const fileInput = document.getElementById('receiptFile');
    const submitBtn = document.getElementById('submitBtn');
    const fileInfo = document.getElementById('fileInfo');
    const submitHint = document.getElementById('submitHint');
    const dropZone = document.getElementById('dropZone');
    const imagePreview = document.querySelector('.imagePreview');
    const previewImg = document.querySelector('.previewImg');
    const messageBox = document.querySelector('#receiptForm .message');

    const uploadFileInfo = document.querySelector('#fileInfo .upload-file-info');
    const removeUpload = document.querySelector('#fileInfo .remove-upload');

    document.getElementById('downloadVoucher').addEventListener('click', () => window.print());
    document.getElementById('scrollUpload').addEventListener('click', () => document.getElementById('uploadSection').scrollIntoView({
      behavior: 'smooth'
    }));

    // Countdown to the pay-by deadline (seconds come from the server clock)
    const countdownEl = document.getElementById('countdown');
    const deadline = Date.now() + <?= (int) $secondsLeft ?> * 1000;

    function tick() {
      const left = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
      const h = Math.floor(left / 3600);
      const m = Math.floor((left % 3600) / 60);
      const s = left % 60;
      countdownEl.textContent = h > 0 ? `${h}h ${m}m` : `${m}m ${String(s).padStart(2, '0')}s`;

      if (left === 0) {
        clearInterval(timer);
        window.location.reload(); // server shows the expired state
      }
    }
    const timer = setInterval(tick, 1000);
    tick();

    let previewUrl = null;

    function validateFile(file) {
      const allowed = ['image/jpeg', 'image/png', 'image/webp'];
      if (!file) return false;
      if (!allowed.includes(file.type) || file.size > 5 * 1024 * 1024) {
        alert('Choose a JPG, PNG or WEBP image no larger than 5 MB.');
        fileInput.value = '';
        resetPreview();
        submitBtn.disabled = true;
        return false;
      }

      uploadFileInfo.textContent = `Selected: ${file.name} (${(file.size / 1024 / 1024).toFixed(2)} MB)`;
      dropZone.classList.add('hidden');
      fileInfo.classList.remove('hidden');

      if (previewUrl) URL.revokeObjectURL(previewUrl);
      previewUrl = URL.createObjectURL(file);
      previewImg.src = previewUrl;
      imagePreview.classList.remove('hidden');

      submitBtn.disabled = false;
      submitHint.textContent = 'Receipt selected. Submit it for review.';
      return true;
    }

    function resetPreview() {
      if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
        previewUrl = null;
      }

      previewImg.src = '';
      imagePreview.classList.add('hidden');
      fileInfo.classList.add('hidden');
      dropZone.classList.remove('hidden');
    }

    removeUpload.addEventListener('click', () => {
      fileInput.value = '';
      resetPreview();
      submitBtn.disabled = true;
      submitHint.textContent = 'No file selected.';
    });

    fileInput.addEventListener('change', () => validateFile(fileInput.files[0]));
    ['dragenter', 'dragover'].forEach(evt => dropZone.addEventListener(evt, e => {
      e.preventDefault();
      dropZone.classList.add('border-blue-500', 'bg-blue-50');
    }));
    ['dragleave', 'drop'].forEach(evt => dropZone.addEventListener(evt, e => {
      e.preventDefault();
      dropZone.classList.remove('border-blue-500', 'bg-blue-50');
    }));
    dropZone.addEventListener('drop', e => {
      const f = e.dataTransfer.files[0];
      if (f) {
        fileInput.files = e.dataTransfer.files;
        validateFile(f);
      }
    });

    document.getElementById('receiptForm').addEventListener('submit', async function(e) {
      e.preventDefault();

      const file = fileInput.files[0];

      if (!file) {
        alert('Please select a file');
        return;
      }

      const formData = new FormData();
      formData.append('file', file);
      formData.append('booking_id', this.elements.booking_id.value);
      formData.append('reference', this.elements.reference.value.trim());
      formData.append('paid_with', this.elements.paid_with.value);

      messageBox.textContent = '';
      messageBox.className = 'message text-center text-sm font-medium';

      try {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Uploading...';

        const response = await fetch('/upload', {
          method: 'POST',
          body: formData
        });

        const result = await response.json();

        if (!response.ok || !result.success) {
          throw new Error(result.message || 'Upload failed');
        }

        messageBox.textContent = 'Receipt submitted. Refreshing…';
        messageBox.classList.add('text-green-700');

        // Reload so the server renders the "Under review" state
        setTimeout(() => window.location.reload(), 800);

      } catch (error) {
        messageBox.textContent = error.message;
        messageBox.classList.add('text-red-600');
        submitBtn.disabled = false;
        submitBtn.textContent = 'Submit for review';
      }
    });
  </script>
<?php endif; ?>

<?php loadPartialView('footer'); ?>
