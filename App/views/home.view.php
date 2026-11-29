<?php

use Framework\Session;

$user = Session::get('user');

$quick = [
  ['icon' => 'fa-magnifying-glass-location', 'title' => 'Find a trip',     'text' => 'See every scheduled departure and live seat availability.', 'href' => '/trips',        'cta' => 'Browse trips'],
  ['icon' => 'fa-ticket',                    'title' => 'Get your ticket', 'text' => 'Paid already? Open your booking to view and print tickets.',  'href' => (Session::get('booking_id') ? '/ticket?booking_id=' . (int) Session::get('booking_id') : '/trips'), 'cta' => 'Open my booking'],
  ['icon' => 'fa-receipt',                   'title' => 'Pay by voucher',  'text' => 'No card? Pay at your bank or app, then upload the receipt.', 'href' => '/trips',        'cta' => 'Start a booking'],
];

$steps = [
  ['fa-route',             'Pick a route',       'Choose where and when you want to travel.'],
  ['fa-couch',             'Choose your seats',  'Live seat map — your seats are held while you check out.'],
  ['fa-credit-card',       'Pay your way',       'Card online, or a bank voucher you pay within hours.'],
  ['fa-qrcode',            'Board with a ticket','Show your ticket on your phone or printed.'],
];
?>

<?php loadPartialView('header'); ?>
<?php loadPartialView('navbar'); ?>

<div class="mx-auto max-w-7xl space-y-8 px-4 py-6 lg:px-8">

  <!-- Hero -->
  <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-blue-700 via-blue-600 to-blue-500 p-8 text-white shadow-xl shadow-blue-700/20 sm:p-12">
    <div class="pointer-events-none absolute -right-16 -top-16 h-64 w-64 rounded-full bg-white/10"></div>
    <div class="pointer-events-none absolute -bottom-24 right-32 h-72 w-72 rounded-full bg-white/5"></div>
    <i class="fa-solid fa-bus-simple pointer-events-none absolute bottom-6 right-8 hidden text-[9rem] text-white/10 md:block"></i>

    <div class="relative max-w-2xl">
      <span class="inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-1 text-xs font-bold uppercase tracking-wider ring-1 ring-white/25">
        <i class="fa-solid fa-bolt"></i> Live seat availability
      </span>
      <h1 class="mt-5 text-4xl font-extrabold leading-tight tracking-tight sm:text-5xl">
        <?= $user ? 'Ready for your next trip, ' . htmlspecialchars(strtok($user['username'], ' ')) . '?' : 'Your seat is a few taps away.' ?>
      </h1>
      <p class="mt-4 text-lg text-blue-50/90">Compare departures, pick the exact seat you want and get your ticket instantly.</p>

      <div class="mt-8 flex flex-wrap gap-3">
        <a href="/trips" class="inline-flex items-center gap-2 rounded-2xl bg-white px-6 py-3.5 font-bold text-blue-700 shadow-lg transition hover:-translate-y-0.5 hover:shadow-xl">
          <i class="fa-solid fa-magnifying-glass"></i> Find trips
        </a>
        <?php if (!$user) : ?>
          <a href="/auth/register" class="inline-flex items-center gap-2 rounded-2xl bg-white/10 px-6 py-3.5 font-bold text-white ring-1 ring-white/30 transition hover:bg-white/20">
            Create free account
          </a>
        <?php endif; ?>
      </div>
    </div>

    <dl class="relative mt-10 grid max-w-xl grid-cols-3 gap-4">
      <div><dt class="text-xs text-blue-100/80">Seat hold</dt><dd class="text-2xl font-extrabold">10 min</dd></div>
      <div><dt class="text-xs text-blue-100/80">Seats per booking</dt><dd class="text-2xl font-extrabold">Up to 4</dd></div>
      <div><dt class="text-xs text-blue-100/80">Payment</dt><dd class="text-2xl font-extrabold">Card · Bank</dd></div>
    </dl>
  </section>

  <!-- Quick actions -->
  <section class="grid gap-5 md:grid-cols-3">
    <?php foreach ($quick as $q) : ?>
      <a href="<?= htmlspecialchars($q['href']) ?>" class="group rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70 transition hover:-translate-y-1 hover:shadow-xl hover:ring-blue-200">
        <span class="grid h-12 w-12 place-items-center rounded-2xl bg-blue-50 text-xl text-blue-600 transition group-hover:bg-blue-600 group-hover:text-white">
          <i class="fa-solid <?= $q['icon'] ?>"></i>
        </span>
        <h2 class="mt-5 text-lg font-bold text-slate-900"><?= $q['title'] ?></h2>
        <p class="mt-1 text-sm leading-6 text-slate-500"><?= $q['text'] ?></p>
        <span class="mt-4 inline-flex items-center gap-2 text-sm font-bold text-blue-700">
          <?= $q['cta'] ?> <i class="fa-solid fa-arrow-right transition group-hover:translate-x-1"></i>
        </span>
      </a>
    <?php endforeach; ?>
  </section>

  <!-- How it works -->
  <section class="rounded-3xl bg-white p-8 shadow-sm ring-1 ring-slate-200/70">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-xs font-bold uppercase tracking-[0.14em] text-blue-600">How it works</p>
        <h2 class="mt-1 text-2xl font-extrabold tracking-tight text-slate-900">From search to seat in four steps</h2>
      </div>
      <a href="/trips" class="text-sm font-bold text-blue-700 hover:underline">Start now →</a>
    </div>

    <ol class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
      <?php foreach ($steps as $i => [$icon, $title, $text]) : ?>
        <li class="relative">
          <div class="flex items-center gap-3">
            <span class="grid h-11 w-11 place-items-center rounded-xl bg-gradient-to-br from-blue-500 to-blue-700 text-white shadow-md shadow-blue-600/30">
              <i class="fa-solid <?= $icon ?>"></i>
            </span>
            <span class="text-xs font-bold text-slate-400">STEP <?= $i + 1 ?></span>
          </div>
          <h3 class="mt-4 font-bold text-slate-900"><?= $title ?></h3>
          <p class="mt-1 text-sm leading-6 text-slate-500"><?= $text ?></p>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>
</div>

<?php loadPartialView('footer'); ?>
