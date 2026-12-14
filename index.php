<?php
session_start();

$host = 'localhost';
$db = 'inventaris_alat';
$user = 'root';
$pass = ''; // Sesuaikan dengan konfigurasi MySQL Anda

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die('Koneksi database gagal. Periksa pengaturan database di index.php.');
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function notify($message, $type = 'success') {
    $_SESSION['notice'] = ['message' => $message, 'type' => $type];
}
function redirectHome() {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'tambah_alat') {
        $nama = trim($_POST['nama_alat'] ?? '');
        $kategori = trim($_POST['kategori'] ?? '');
        $kondisi = $_POST['kondisi'] ?? 'Baik';
        $stok = filter_var($_POST['stok'] ?? null, FILTER_VALIDATE_INT);

        if ($nama === '' || $kategori === '' || !in_array($kondisi, ['Baik','Perlu Perbaikan'], true)
            || $stok === false || $stok < 0) {
            notify('Periksa kembali data alat.', 'error');
        } else {
            $stmt = $pdo->prepare('INSERT INTO alat (nama_alat,kategori,kondisi,stok) VALUES (?,?,?,?)');
            $stmt->execute([$nama,$kategori,$kondisi,$stok]);
            notify('Data alat berhasil ditambahkan.');
        }
        redirectHome();
    }

    if ($action === 'pinjam') {
        $nama = trim($_POST['nama_peminjam'] ?? '');
        $kelas = trim($_POST['kelas_bagian'] ?? '');
        $alatId = filter_var($_POST['alat_id'] ?? null, FILTER_VALIDATE_INT);
        $jumlah = filter_var($_POST['jumlah'] ?? null, FILTER_VALIDATE_INT);
        $tglPinjam = $_POST['tanggal_pinjam'] ?? '';
        $tglKembali = $_POST['tanggal_kembali'] ?? '';

        if ($nama === '' || $kelas === '' || !$alatId || !$jumlah || $jumlah < 1 ||
            !$tglPinjam || !$tglKembali || $tglKembali < $tglPinjam) {
            notify('Lengkapi data peminjaman dengan benar.', 'error');
            redirectHome();
        }

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT stok, kondisi FROM alat WHERE id = ? FOR UPDATE");
            $stmt->execute([$alatId]);
            $alat = $stmt->fetch();

            if (!$alat || $alat['kondisi'] !== 'Baik' || (int)$alat['stok'] < $jumlah) {
                $pdo->rollBack();
                notify('Stok tidak mencukupi atau kondisi alat tidak layak dipinjam.', 'error');
            } else {
                $stmt = $pdo->prepare('INSERT INTO peminjaman
                    (nama_peminjam,kelas_bagian,alat_id,jumlah,tanggal_pinjam,tanggal_kembali)
                    VALUES (?,?,?,?,?,?)');
                $stmt->execute([$nama,$kelas,$alatId,$jumlah,$tglPinjam,$tglKembali]);
                $stmt = $pdo->prepare('UPDATE alat SET stok = stok - ? WHERE id = ?');
                $stmt->execute([$jumlah,$alatId]);
                $pdo->commit();
                notify('Peminjaman alat berhasil dicatat.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            notify('Peminjaman gagal diproses.', 'error');
        }
        redirectHome();
    }

    if ($action === 'kembalikan') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id) {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("SELECT alat_id,jumlah FROM peminjaman WHERE id = ? AND status = 'Dipinjam' FOR UPDATE");
                $stmt->execute([$id]);
                $loan = $stmt->fetch();

                if ($loan) {
                    $pdo->prepare("UPDATE peminjaman SET status = 'Dikembalikan' WHERE id = ?")->execute([$id]);
                    $pdo->prepare('UPDATE alat SET stok = stok + ? WHERE id = ?')
                        ->execute([(int)$loan['jumlah'], (int)$loan['alat_id']]);
                    $pdo->commit();
                    notify('Alat berhasil dikembalikan dan stok diperbarui.');
                } else {
                    $pdo->rollBack();
                    notify('Transaksi tidak ditemukan atau sudah selesai.', 'error');
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                notify('Pengembalian gagal diproses.', 'error');
            }
        }
        redirectHome();
    }
}

$alatList = $pdo->query('SELECT * FROM alat ORDER BY nama_alat')->fetchAll();
$loans = $pdo->query('SELECT p.*, a.nama_alat, a.kategori FROM peminjaman p
                      JOIN alat a ON a.id = p.alat_id ORDER BY p.id DESC')->fetchAll();
$totalAlat = (int)$pdo->query('SELECT COUNT(*) FROM alat')->fetchColumn();
$totalStok = (int)$pdo->query('SELECT COALESCE(SUM(stok),0) FROM alat')->fetchColumn();
$activeLoans = (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='Dipinjam'")->fetchColumn();
$needsRepair = (int)$pdo->query("SELECT COUNT(*) FROM alat WHERE kondisi='Perlu Perbaikan'")->fetchColumn();
$notice = $_SESSION['notice'] ?? null;
unset($_SESSION['notice']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GearDesk - Peminjaman Alat</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app">
  <aside class="sidebar">
    <div class="logo">Gear<span>Desk</span></div>
    <div class="nav-caption">Menu utama</div>
    <a class="nav-link active" href="#dashboard"><span class="nav-icon">▦</span>Dashboard</a>
    <a class="nav-link" href="#alat"><span class="nav-icon">▣</span>Data Alat</a>
    <a class="nav-link" href="#peminjaman"><span class="nav-icon">⇄</span>Peminjaman</a>
    <a class="nav-link" href="#riwayat"><span class="nav-icon">◷</span>Riwayat</a>
    <div class="side-bottom"><strong>GearDesk Inventory</strong>Kelola alat sekolah atau kantor dalam satu tempat.</div>
  </aside>

  <main class="main" id="dashboard">
    <div class="topbar">
      <div class="crumb">Workspace / Inventaris / Dashboard</div>
      <div class="profile"><div class="avatar">A</div><span>Administrator</span></div>
    </div>

    <div class="heading-row">
      <div><h1>Dashboard Inventaris</h1><p class="subtitle">Ringkasan dan aktivitas peminjaman peralatan.</p></div>
      <div class="date-chip">◷ &nbsp; <?= date('d M Y') ?></div>
    </div>

    <?php if ($notice): ?>
      <div class="alert <?= e($notice['type']) ?>"><?= e($notice['message']) ?></div>
    <?php endif; ?>

    <section class="stats">
      <div class="stat"><div class="stat-icon">▣</div><div><div class="stat-label">Jenis Alat</div><div class="stat-number"><?= $totalAlat ?></div></div></div>
      <div class="stat"><div class="stat-icon">▤</div><div><div class="stat-label">Stok Tersedia</div><div class="stat-number"><?= $totalStok ?></div></div></div>
      <div class="stat"><div class="stat-icon">⇄</div><div><div class="stat-label">Sedang Dipinjam</div><div class="stat-number"><?= $activeLoans ?></div></div></div>
      <div class="stat"><div class="stat-icon">⚠</div><div><div class="stat-label">Perlu Perbaikan</div><div class="stat-number"><?= $needsRepair ?></div></div></div>
    </section>

    <section class="work-area">
      <div class="panel form-panel" id="alat">
        <h2 class="panel-title">Tambah Peralatan</h2>
        <p class="panel-desc">Masukkan alat baru ke inventaris.</p>
        <form method="post">
          <input type="hidden" name="action" value="tambah_alat">
          <label>Nama alat</label><input name="nama_alat" required placeholder="Contoh: Laptop Acer">
          <label>Kategori</label>
          <select name="kategori" required>
            <option value="">Pilih kategori</option>
            <option>Elektronik</option><option>Multimedia</option><option>Perkakas</option><option>Aksesori</option><option>Lainnya</option>
          </select>
          <div class="form-row">
            <div><label>Kondisi</label><select name="kondisi"><option>Baik</option><option>Perlu Perbaikan</option></select></div>
            <div><label>Jumlah stok</label><input type="number" name="stok" min="0" value="1" required></div>
          </div>
          <button class="btn full" type="submit">+ Simpan Peralatan</button>
        </form>
      </div>

      <div class="panel form-panel" id="peminjaman">
        <h2 class="panel-title">Form Peminjaman</h2>
        <p class="panel-desc">Catat peminjam dan peralatan yang digunakan.</p>
        <form method="post">
          <input type="hidden" name="action" value="pinjam">
          <label>Nama peminjam</label><input name="nama_peminjam" required placeholder="Nama lengkap">
          <label>Kelas / Bagian</label><input name="kelas_bagian" required placeholder="Contoh: XI RPL / Lab Komputer">
          <label>Pilih peralatan</label>
          <select name="alat_id" required>
            <option value="">Pilih alat</option>
            <?php foreach ($alatList as $a): if ((int)$a['stok'] > 0 && $a['kondisi'] === 'Baik'): ?>
              <option value="<?= (int)$a['id'] ?>"><?= e($a['nama_alat']) ?> — stok <?= (int)$a['stok'] ?></option>
            <?php endif; endforeach; ?>
          </select>
          <div class="form-row">
            <div><label>Jumlah</label><input type="number" name="jumlah" min="1" value="1" required></div>
            <div><label>Tanggal pinjam</label><input type="date" name="tanggal_pinjam" value="<?= date('Y-m-d') ?>" required></div>
          </div>
          <label>Rencana tanggal kembali</label><input type="date" name="tanggal_kembali" min="<?= date('Y-m-d') ?>" required>
          <button class="btn full" type="submit">Catat Peminjaman →</button>
        </form>
      </div>
    </section>

    <section class="table-panel">
      <div class="table-head"><h2>Daftar Peralatan</h2><span class="table-note"><?= $totalAlat ?> jenis terdaftar</span></div>
      <div class="table-scroll"><table>
        <thead><tr><th>Nama alat</th><th>Kategori</th><th>Kondisi</th><th>Stok tersedia</th></tr></thead>
        <tbody>
        <?php if (!$alatList): ?><tr><td colspan="4" class="empty">Belum ada data peralatan.</td></tr>
        <?php else: foreach ($alatList as $a): ?>
          <tr><td><strong><?= e($a['nama_alat']) ?></strong></td><td><?= e($a['kategori']) ?></td>
          <td><span class="tag <?= $a['kondisi']==='Baik'?'':'repair' ?>"><?= e($a['kondisi']) ?></span></td>
          <td><?= (int)$a['stok'] ?> unit</td></tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    </section>

    <section class="table-panel" id="riwayat">
      <div class="table-head"><h2>Riwayat Peminjaman</h2><span class="table-note">Transaksi terbaru</span></div>
      <div class="table-scroll"><table>
        <thead><tr><th>Peminjam</th><th>Kelas / Bagian</th><th>Peralatan</th><th>Jumlah</th><th>Tanggal kembali</th><th>Status / Aksi</th></tr></thead>
        <tbody>
        <?php if (!$loans): ?><tr><td colspan="6" class="empty">Belum ada transaksi peminjaman.</td></tr>
        <?php else: foreach ($loans as $loan): ?>
          <tr>
            <td><strong><?= e($loan['nama_peminjam']) ?></strong></td><td><?= e($loan['kelas_bagian']) ?></td>
            <td><?= e($loan['nama_alat']) ?></td><td><?= (int)$loan['jumlah'] ?></td>
            <td><?= e($loan['tanggal_kembali']) ?></td>
            <td>
              <?php if ($loan['status']==='Dipinjam'): ?>
                <form method="post" style="margin:0" onsubmit="return confirm('Konfirmasi alat sudah dikembalikan?')">
                  <input type="hidden" name="action" value="kembalikan"><input type="hidden" name="id" value="<?= (int)$loan['id'] ?>">
                  <button class="btn btn-return" type="submit">Kembalikan</button>
                </form>
              <?php else: ?><span class="tag done">Dikembalikan</span><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    </section>
  </main>
</div>
</body>
</html>
