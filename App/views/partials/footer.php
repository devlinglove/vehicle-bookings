<?php

/**
 * @var array $pageScripts
 */

$shell = $GLOBALS['appShell'] ?? null;   // 'sidebar' | 'guest' | null (page without navbar)
?>

<?php if ($shell) : ?>
  </main>

  <footer id="appFooter" class="border-t border-slate-200/70 px-4 py-5 text-xs text-slate-500 lg:px-8">
    <div class="flex flex-col items-center justify-between gap-2 sm:flex-row">
      <p>© <?= date('Y') ?> Safar · Traveling Assistant. All rights reserved.</p>
      <p class="flex items-center gap-4">
        <span><i class="fa-solid fa-lock mr-1"></i> Secure payments</span>
        <span><i class="fa-solid fa-headset mr-1"></i> 7 days support</span>
      </p>
    </div>
  </footer>
</div><!-- /#appMain -->

<script>
  (function () {
    // Guest layout: simple dropdown menu
    const guestBtn  = document.getElementById('guestMenuBtn');
    const guestMenu = document.getElementById('guestMenu');
    guestBtn?.addEventListener('click', () => guestMenu.classList.toggle('hidden'));

    // Logged-in layout: off-canvas sidebar on small screens
    const sidebar  = document.getElementById('appSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    if (!sidebar) return;
    const open  = () => { sidebar.classList.remove('-translate-x-full'); backdrop.classList.remove('hidden'); document.body.classList.add('overflow-hidden'); };
    const close = () => { sidebar.classList.add('-translate-x-full'); backdrop.classList.add('hidden'); document.body.classList.remove('overflow-hidden'); };
    document.getElementById('sidebarOpen')?.addEventListener('click', open);
    document.getElementById('sidebarClose')?.addEventListener('click', close);
    backdrop?.addEventListener('click', close);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
  })();
</script>
<?php else : ?>
  <footer class="px-4 py-5 text-center text-xs text-slate-500">© <?= date('Y') ?> Safar · Traveling Assistant</footer>
<?php endif; ?>

<?php if (!empty($pageScripts)): ?>
  <?php foreach ($pageScripts as $script): ?>
    <script src="/assets/js/<?= htmlspecialchars($script) ?>"></script>
  <?php endforeach; ?>
<?php endif; ?>

</body>
</html>
