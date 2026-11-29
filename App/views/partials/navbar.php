<?php

use Framework\Session;
use Framework\TripDb;

/*
 * App shell: sidebar + top bar, and opens the main container.
 * partials/footer.php closes it.
 */

$admin   = Session::get('admin');
$user    = Session::get('user');
$isAdmin = (bool) $admin;
$path    = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Guests get a simple top navbar; the sidebar dashboard is only for logged-in users/admins.
if (!$admin && !$user) {
  $GLOBALS['appShell'] = 'guest';
  $onAdminAuth = str_starts_with($path, '/admin');
?>
  <header id="appTopbar" class="sticky top-0 z-30 border-b border-slate-200/70 bg-white/85 backdrop-blur-md">
    <div class="mx-auto flex h-16 max-w-7xl items-center gap-4 px-4 lg:px-8">
      <a href="/auth/login" class="flex items-center gap-3">
        <span class="grid h-10 w-10 place-items-center rounded-xl bg-gradient-to-br from-blue-500 to-blue-700 text-white shadow-lg shadow-blue-600/30">
          <i class="fa-solid fa-bus-simple"></i>
        </span>
        <span class="text-lg font-extrabold text-slate-900">Safar</span>
      </a>

      <div class="ml-auto flex items-center gap-2">
        <?php if ($onAdminAuth) : ?>
          <a href="/auth/login" class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-100">Customer login</a>
        <?php else : ?>
          <a href="/auth/login" class="rounded-xl px-4 py-2.5 text-sm font-bold <?= $path === '/auth/login' ? 'bg-blue-50 text-blue-700' : 'text-slate-700 hover:bg-slate-100' ?>">Log in</a>
          <a href="/auth/register" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white shadow-lg shadow-blue-600/25 hover:bg-blue-700">Sign up</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <div id="appMain" class="flex min-h-[calc(100vh-4rem)] flex-col">
  <main id="appContent" class="flex-1">
<?php
  return;
}

$GLOBALS['appShell'] = 'sidebar';

$displayName = $isAdmin ? ($admin['name'] ?? 'Admin') : ($user['username'] ?? null);
$initials    = $displayName
  ? strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($displayName)), 0, 2))))
  : null;

// Admin: how many voucher receipts are waiting (badge in the sidebar)
$pendingVouchers = 0;
if ($isAdmin) {
  try {
    $pendingVouchers = (int) (new TripDb())->getConn()
      ->query("SELECT COUNT(*) FROM payments WHERE gateway = 'voucher' AND status = 'under_review'")
      ->fetchColumn();
  } catch (\Throwable $e) {
    $pendingVouchers = 0;
  }
}

// Customer: bookings made in this browser session, for quick access
$recent = [];
if (!$isAdmin) {
  foreach (array_reverse(Session::get('voucher_bookings', [])) as $id) {
    $recent[] = ['label' => 'Voucher #' . (int) $id, 'href' => '/voucher?booking_id=' . (int) $id, 'icon' => 'fa-receipt'];
  }
  $lastBooking = (int) Session::get('booking_id');
  if ($lastBooking && !in_array($lastBooking, Session::get('voucher_bookings', []), true)) {
    $recent[] = ['label' => 'Booking #' . $lastBooking, 'href' => '/ticket?booking_id=' . $lastBooking, 'icon' => 'fa-ticket'];
  }
  $recent = array_slice($recent, 0, 4);
}

if ($isAdmin) {
  $sections = [
    'Overview' => [
      ['label' => 'Voucher review', 'href' => '/admin/vouchers', 'icon' => 'fa-file-invoice-dollar', 'badge' => $pendingVouchers],
      ['label' => 'All trips',      'href' => '/trips',          'icon' => 'fa-route'],
    ],
    'Manage' => [
      ['label' => 'Create trip',        'href' => '/admin/trips/create',   'icon' => 'fa-calendar-plus'],
      ['label' => 'Transporters',       'href' => '/transporters',         'icon' => 'fa-bus'],
      ['label' => 'Add transporter',    'href' => '/transporters/create',  'icon' => 'fa-plus'],
      ['label' => 'Update transporter', 'href' => '/transporters/update',  'icon' => 'fa-pen-to-square'],
      ['label' => 'Delete transporter', 'href' => '/transporters/delete',  'icon' => 'fa-trash-can'],
      ['label' => 'Add admin',          'href' => '/admin/register',       'icon' => 'fa-user-shield'],
    ],
  ];
} else {
  $sections = [
    'Travel' => [
      ['label' => 'Home',       'href' => '/',      'icon' => 'fa-house'],
      ['label' => 'Find trips', 'href' => '/trips', 'icon' => 'fa-magnifying-glass-location'],
    ],
    'Account' => $user
      ? [['label' => 'My profile', 'href' => '/auth/profile', 'icon' => 'fa-user']]
      : [
          ['label' => 'Log in',         'href' => '/auth/login',    'icon' => 'fa-right-to-bracket'],
          ['label' => 'Create account', 'href' => '/auth/register', 'icon' => 'fa-user-plus'],
        ],
  ];
}

$isActive = function (string $href) use ($path): bool {
  $hrefPath = parse_url($href, PHP_URL_PATH);
  if ($hrefPath === '/') return $path === '/';
  return $path === $hrefPath || ($hrefPath === '/trips' && $path === '/trip');
};

// Theme classes
$t = $isAdmin
  ? [
      'sidebar'   => 'bg-slate-900 text-slate-300 border-r border-slate-800',
      'brandSub'  => 'text-slate-400',
      'heading'   => 'text-slate-500',
      'item'      => 'text-slate-300 hover:bg-white/5 hover:text-white',
      'active'    => 'bg-blue-600 text-white shadow-lg shadow-blue-900/40',
      'icon'      => 'text-slate-400 group-hover:text-white',
      'iconOn'    => 'text-white',
      'card'      => 'bg-white/5 ring-1 ring-white/10',
      'cardText'  => 'text-white',
      'cardSub'   => 'text-slate-400',
      'logout'    => 'text-slate-300 hover:bg-red-500/10 hover:text-red-300',
      'topbar'    => 'bg-white/80 border-b border-slate-200',
    ]
  : [
      'sidebar'   => 'bg-white text-slate-600 border-r border-slate-200/80',
      'brandSub'  => 'text-slate-400',
      'heading'   => 'text-slate-400',
      'item'      => 'text-slate-600 hover:bg-blue-50 hover:text-blue-800',
      'active'    => 'bg-gradient-to-r from-blue-600 to-blue-500 text-white shadow-lg shadow-blue-600/25',
      'icon'      => 'text-slate-400 group-hover:text-blue-700',
      'iconOn'    => 'text-white',
      'card'      => 'bg-gradient-to-br from-blue-50 to-white ring-1 ring-blue-100',
      'cardText'  => 'text-slate-900',
      'cardSub'   => 'text-slate-500',
      'logout'    => 'text-slate-500 hover:bg-red-50 hover:text-red-600',
      'topbar'    => 'bg-slate-50/80 border-b border-slate-200/70',
    ];
?>

<!-- Mobile backdrop -->
<div id="sidebarBackdrop" class="fixed inset-0 z-30 hidden bg-slate-900/50 backdrop-blur-sm lg:hidden"></div>

<!-- ============ Sidebar ============ -->
<aside id="appSidebar"
  class="<?= $t['sidebar'] ?> fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full flex-col transition-transform duration-300 lg:translate-x-0">

  <!-- Brand -->
  <div class="flex h-20 shrink-0 items-center gap-3 px-6">
    <a href="<?= $isAdmin ? '/admin/vouchers' : '/' ?>" class="flex items-center gap-3">
      <span class="grid h-11 w-11 place-items-center rounded-2xl bg-gradient-to-br from-blue-500 to-blue-700 text-lg text-white shadow-lg shadow-blue-600/30">
        <i class="fa-solid fa-bus-simple"></i>
      </span>
      <span>
        <span class="block text-lg font-extrabold leading-tight <?= $isAdmin ? 'text-white' : 'text-slate-900' ?>">Travelling Assistant</span>
        <span class="block text-xs font-medium <?= $t['brandSub'] ?>"><?= $isAdmin ? 'Admin console' : 'Book your seat in seconds' ?></span>
      </span>
    </a>
    <button id="sidebarClose" type="button" class="ml-auto grid h-9 w-9 place-items-center rounded-lg lg:hidden <?= $t['item'] ?>" aria-label="Close menu">
      <i class="fa-solid fa-xmark"></i>
    </button>
  </div>

  <!-- Navigation -->
  <nav class="scrollbar-thin flex-1 space-y-7 overflow-y-auto px-4 py-4">
    <?php foreach ($sections as $heading => $items) : ?>
      <div>
        <p class="mb-2 px-3 text-[11px] font-bold uppercase tracking-[0.14em] <?= $t['heading'] ?>"><?= $heading ?></p>
        <ul class="space-y-1">
          <?php foreach ($items as $item) : $on = $isActive($item['href']); ?>
            <li>
              <a href="<?= $item['href'] ?>"
                class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition <?= $on ? $t['active'] : $t['item'] ?>">
                <i class="fa-solid <?= $item['icon'] ?> w-5 text-center <?= $on ? $t['iconOn'] : $t['icon'] ?>"></i>
                <span class="flex-1"><?= $item['label'] ?></span>
                <?php if (!empty($item['badge'])) : ?>
                  <span class="min-w-6 rounded-full px-2 py-0.5 text-center text-xs font-bold <?= $on ? 'bg-white/20 text-white' : 'bg-amber-400 text-slate-900' ?>"><?= (int) $item['badge'] ?></span>
                <?php endif; ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>

    <?php if (!$isAdmin && $recent) : ?>
      <div>
        <p class="mb-2 px-3 text-[11px] font-bold uppercase tracking-[0.14em] <?= $t['heading'] ?>">Your bookings</p>
        <ul class="space-y-1">
          <?php foreach ($recent as $r) : $on = ($_SERVER['REQUEST_URI'] ?? '') === $r['href']; ?>
            <li>
              <a href="<?= $r['href'] ?>" class="group flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition <?= $on ? $t['active'] : $t['item'] ?>">
                <i class="fa-solid <?= $r['icon'] ?> w-5 text-center <?= $on ? $t['iconOn'] : $t['icon'] ?>"></i>
                <?= htmlspecialchars($r['label']) ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </nav>

  <!-- Promo / help card -->
  <div class="px-4 pb-3">
    <div class="rounded-2xl p-4 <?= $t['card'] ?>">
      <?php if ($isAdmin) : ?>
        <p class="text-sm font-bold <?= $t['cardText'] ?>"><i class="fa-solid fa-circle-info mr-1 text-blue-400"></i> Review tip</p>
        <p class="mt-1 text-xs leading-5 <?= $t['cardSub'] ?>">Match the reference ID and amount against the bank statement before approving.</p>
      <?php else : ?>
        <p class="text-sm font-bold <?= $t['cardText'] ?>">Where to next?</p>
        <p class="mt-1 text-xs leading-5 <?= $t['cardSub'] ?>">Pick a route, choose your seats and pay online or by bank voucher.</p>
        <a href="/trips" class="mt-3 inline-flex items-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-xs font-bold text-white hover:bg-blue-700">
          Browse trips <i class="fa-solid fa-arrow-right"></i>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <!-- User -->
  <div class="border-t px-4 py-4 <?= $isAdmin ? 'border-slate-800' : 'border-slate-200/80' ?>">
    <?php if ($displayName) : ?>
      <div class="flex items-center gap-3 px-2">
        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-gradient-to-br from-blue-400 to-blue-700 text-sm font-bold text-white"><?= htmlspecialchars($initials) ?></span>
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-bold <?= $isAdmin ? 'text-white' : 'text-slate-900' ?>"><?= htmlspecialchars($displayName) ?></p>
          <p class="truncate text-xs <?= $t['brandSub'] ?>"><?= $isAdmin ? 'Administrator' : htmlspecialchars($user['email'] ?? 'Traveller') ?></p>
        </div>
        <form method="POST" action="<?= $isAdmin ? '/admin/logout' : '/auth/logout' ?>">
          <button type="submit" title="Log out" class="grid h-9 w-9 place-items-center rounded-lg transition <?= $t['logout'] ?>">
            <i class="fa-solid fa-arrow-right-from-bracket"></i>
          </button>
        </form>
      </div>
    <?php else : ?>
      <a href="/admin/login" class="flex items-center gap-3 rounded-xl px-3 py-2 text-xs font-semibold <?= $t['item'] ?>">
        <i class="fa-solid fa-user-shield w-5 text-center"></i> Admin login
      </a>
    <?php endif; ?>
  </div>
</aside>

<!-- ============ Main column ============ -->
<div id="appMain" class="flex min-h-screen flex-col lg:ml-72">

  <!-- Top bar -->
  <header id="appTopbar" class="<?= $t['topbar'] ?> sticky top-0 z-20 backdrop-blur-md">
    <div class="flex h-16 items-center gap-3 px-4 lg:px-8">
      <button id="sidebarOpen" type="button" class="grid h-10 w-10 place-items-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-sm lg:hidden" aria-label="Open menu">
        <i class="fa-solid fa-bars"></i>
      </button>

      <div class="min-w-0">
        <p class="truncate text-sm font-semibold text-slate-900">
          <?php if ($displayName) : ?>
            <?= $isAdmin ? 'Welcome back' : 'Hi' ?>, <?= htmlspecialchars(strtok($displayName, ' ')) ?> 👋
          <?php else : ?>
            Welcome, traveller 👋
          <?php endif; ?>
        </p>
        <p class="hidden text-xs text-slate-500 sm:block"><?= date('l, d F Y') ?></p>
      </div>

      <div class="ml-auto flex items-center gap-2">
        <?php if ($isAdmin) : ?>
          <a href="/admin/vouchers" class="relative grid h-10 w-10 place-items-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-sm hover:text-blue-700" title="Vouchers waiting for review">
            <i class="fa-solid fa-bell"></i>
            <?php if ($pendingVouchers) : ?>
              <span class="absolute -right-1 -top-1 grid h-5 min-w-5 place-items-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white"><?= $pendingVouchers ?></span>
            <?php endif; ?>
          </a>
        <?php else : ?>
          <a href="/trips" class="hidden items-center gap-2 rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white shadow-lg shadow-blue-600/25 transition hover:bg-blue-700 sm:inline-flex">
            <i class="fa-solid fa-ticket"></i> Book a seat
          </a>
          <?php if (!$user) : ?>
            <a href="/auth/login" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 shadow-sm hover:bg-slate-50">Log in</a>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <!-- Page content -->
  <main id="appContent" class="flex-1">
