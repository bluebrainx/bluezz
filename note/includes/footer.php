<?php require __DIR__ . '/menu.php'; ?>
</main>
<footer class="site-footer">
  <div class="wrap">
    <div class="f-brand"><strong><?= e($site_name) ?></strong><span><?= e($site_slogan) ?></span></div>
    <div class="f-info">
      <p class="f-links">
        <?php foreach ($footer_links as $l): ?><a href="<?= e(url($l[1])) ?>"><?= e($l[0]) ?></a><?php endforeach; ?>
        <?php if (is_admin()): ?>
          <a class="admin-link" href="<?= e(url('admin/index.php')) ?>">관리자</a>
          <form class="logout" method="post" action="<?= e(url('admin/logout.php')) ?>"><?= csrf_field() ?><button type="submit">로그아웃</button></form>
        <?php else: ?>
          <a class="admin-link" href="<?= e(url('admin/login.php')) ?>">Admin</a>
        <?php endif; ?>
      </p>
      <?php foreach ($footer_lines as $l): ?><p><?= e($l) ?></p><?php endforeach; ?>
      <p><?= e($footer_copy) ?></p>
    </div>
  </div>
</footer>
<script src="<?= e(url('assets/editor.js')) ?>"></script>
</body>
</html>
