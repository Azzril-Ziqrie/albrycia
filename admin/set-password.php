<?php
/**
 * Atur password dashboard SEKALI PAKAI. Hanya bisa lewat link khusus (set-password.php#kode;
 * yang disimpan di sini hanya hash kodenya),
 * kedaluwarsa otomatis, dan mati setelah berhasil dipakai. Boleh dihapus setelah selesai.
 */
require_once __DIR__ . '/_auth.php';

const SETUP_CODE_HASH = '4495b87aad1b32f05b48cd01eac99b3846b9baf83337e5b1e1bc80730edfef72';
const SETUP_EXPIRES   = '2026-12-14 23:59:59 Asia/Jakarta';
const MIN_LENGTH      = 10;

$configFile = __DIR__ . '/../config/admin_auth.php';
$config     = is_file($configFile) ? adminConfig() : [];

if (time() > strtotime(SETUP_EXPIRES) || ($config['setup_used'] ?? '') === SETUP_CODE_HASH) {
    http_response_code(404);
    exit('Not found.');
}
$config += ['password_hash' => '', 'session_ttl' => 7200, 'max_attempts' => 5, 'lock_seconds' => 900];

adminStartSession();
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

function saveNewPassword(string $file, array $config, string $password): bool
{
    $config['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
    $config['setup_used']    = SETUP_CODE_HASH;
    $ok = file_put_contents($file, "<?php\nreturn " . var_export($config, true) . ";\n", LOCK_EX) !== false;
    if ($ok && function_exists('opcache_invalidate')) {
        opcache_invalidate($file, true);
    }
    return $ok;
}

$error = '';
$done  = false;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $password = (string)($_POST['password'] ?? '');
    if (is_file($configFile) && adminLockedSeconds() > 0) {
        $error = 'Terlalu banyak percobaan. Coba lagi nanti.';
    } elseif (!hash_equals(adminCsrfToken(), (string)($_POST['csrf'] ?? ''))) {
        $error = 'Sesi habis. Muat ulang halaman.';
    } elseif (!hash_equals(SETUP_CODE_HASH, hash('sha256', trim((string)($_POST['code'] ?? ''))))) {
        if (is_file($configFile)) {
            adminRegisterFailure();
        }
        usleep(500000);
        $error = 'Link tidak valid. Buka link lengkap yang Anda terima.';
    } elseif (strlen($password) < MIN_LENGTH) {
        $error = 'Password minimal ' . MIN_LENGTH . ' karakter.';
    } elseif ($password !== (string)($_POST['confirm'] ?? '')) {
        $error = 'Konfirmasi password tidak sama.';
    } elseif (!saveNewPassword($configFile, $config, $password)) {
        $error = 'Gagal menyimpan. Periksa izin tulis config/admin_auth.php.';
    } else {
        $done = true;
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>Atur Password Dashboard</title>
  <style>
    body{font-family:system-ui,sans-serif;max-width:360px;margin:48px auto;padding:0 16px;color:#1a1a1a}
    input,button{width:100%;box-sizing:border-box;padding:12px;margin:4px 0 14px;font:inherit;border:1px solid #ccc;border-radius:8px}
    button{background:#1a1a1a;color:#fff;cursor:pointer}
  </style>
</head>
<body>
  <h1>Atur Password Dashboard</h1>
  <?php if ($done): ?>
    <p>Password tersimpan. <a href="login.php">Masuk ke dashboard</a></p>
  <?php else: ?>
    <?php if ($error !== ''): ?><p role="alert" style="color:#b3261e"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(adminCsrfToken()) ?>">
      <input type="hidden" name="code" id="code" value="<?= htmlspecialchars((string)($_POST['code'] ?? '')) ?>">
      <label>Password baru <input type="password" name="password" required minlength="<?= MIN_LENGTH ?>" autocomplete="new-password"></label>
      <label>Ulangi password <input type="password" name="confirm" required autocomplete="new-password"></label>
      <button type="submit">Simpan</button>
    </form>
    <script>
      // Kode ada di bagian # pada link, jadi tidak ikut tercatat di log server.
      if (location.hash.length > 1) document.getElementById('code').value = location.hash.slice(1);
    </script>
  <?php endif; ?>
</body>
</html>
