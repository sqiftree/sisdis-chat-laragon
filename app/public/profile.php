<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Profil &amp; Backup · Sisdis Chat</title>
<link rel="stylesheet" href="assets/app.css">
</head>
<body>
<header class="top">
    <b>Sisdis Chat</b>
    <span class="node" title="App server yang sedang dipakai">server: <span id="node"></span></span>
    <nav>
        <a href="chat.php">Chat</a>
        <a href="profile.php" class="aktif">Profil &amp; Backup</a>
        <a href="status.php">Status</a>
        <span id="who"></span>
        <button type="button" id="logout">Keluar</button>
    </nav>
</header>

<main class="halaman">
    <section class="panel">
        <h2>Profil Saya</h2>
        <dl class="info">
            <dt>Username</dt><dd id="p-username"></dd>
            <dt>Email</dt><dd id="p-email"></dd>
            <dt>Peran</dt><dd id="p-role"></dd>
            <dt>Terdaftar</dt><dd id="p-created"></dd>
            <dt>Login terakhir</dt><dd id="p-login"></dd>
            <dt>Waktu Cloud DB</dt><dd id="p-server"></dd>
        </dl>
        <p class="kecil">Data pribadi ini hanya bisa dilihat oleh pemilik akun (dicek server, anti-IDOR).</p>
    </section>

    <section class="panel">
        <h2>Ubah Profil</h2>
        <form id="form-profil">
            <label for="display_name">Nama tampilan</label>
            <input id="display_name" name="display_name" maxlength="80" required>
            <label for="current_password">Password saat ini <span class="kecil">(isi hanya jika ganti password)</span></label>
            <input id="current_password" name="current_password" type="password" autocomplete="current-password">
            <label for="new_password">Password baru</label>
            <input id="new_password" name="new_password" type="password" minlength="8" autocomplete="new-password">
            <p><button type="submit">Simpan</button></p>
        </form>
    </section>

    <section class="panel">
        <div class="baris">
            <h2 style="margin:0">Backup Database</h2>
            <button type="button" id="btn-backup">Backup Sekarang</button>
            <button type="button" class="sekunder" id="btn-refresh">Muat ulang</button>
        </div>
        <p class="kecil">Permintaan dikirim lewat HTTP dari app server ini ke PC Backup Storage, lalu hasilnya dicatat di tabel <code>backup_logs</code> (Cloud DB).</p>
        <table>
            <thead><tr><th>#</th><th>Waktu (WIB, dari Cloud DB)</th><th>Jenis</th><th>Status</th><th>File</th><th>Ukuran</th><th>Keterangan</th></tr></thead>
            <tbody id="log"><tr><td colspan="7" class="kecil">Memuat…</td></tr></tbody>
        </table>
    </section>

    <section class="panel" id="panel-restore" hidden>
        <h2>Pemulihan Database <span class="kecil">(khusus admin)</span></h2>
        <p class="kecil">Mengembalikan Cloud DB dari file backup di PC Backup Storage. Seluruh data pengguna dan pesan diganti isi file. Riwayat backup tetap tersimpan.</p>
        <div class="baris">
            <select id="file-restore" aria-label="File backup"><option value="">Memuat daftar file…</option></select>
            <button type="button" id="btn-restore">Restore</button>
            <button type="button" class="sekunder" id="btn-files">Muat ulang daftar</button>
        </div>
    </section>
</main>

<script src="assets/app.js"></script>
<script>
const $ = s => document.querySelector(s);

function isiProfil(data) {
    const u = data.user;
    $('#p-username').textContent = '@' + u.username;
    $('#p-email').textContent = u.email;
    $('#p-role').textContent = u.role;
    $('#p-created').textContent = App.time(u.created_at_utc, true);
    $('#p-login').textContent = App.time(u.last_login_at_utc, true);
    $('#p-server').textContent = App.time(data.server_time_utc, true) + ' WIB';
    $('#display_name').value = u.display_name;
}

$('#form-profil').addEventListener('submit', async e => {
    e.preventDefault();
    const body = Object.fromEntries(new FormData(e.target));
    if (!body.new_password) { delete body.new_password; delete body.current_password; }
    const btn = e.target.querySelector('button');
    btn.disabled = true;
    try {
        const data = await App.api('me.php', {method: 'POST', body});
        App.saveSession(data);
        App.fillHeader();
        isiProfil(data);
        $('#current_password').value = $('#new_password').value = '';
        App.toast('Profil tersimpan.');
    } catch (err) {
        App.toast(err.message, true);
    } finally {
        btn.disabled = false;
    }
});

// ---------- Backup ----------
function ukuran(b) {
    if (b == null) return '-';
    return b < 1024 ? b + ' B' : b < 1048576 ? (b / 1024).toFixed(1) + ' KB' : (b / 1048576).toFixed(2) + ' MB';
}

async function muatLog() {
    const data = await App.api('backup_request.php');
    const tbody = $('#log');
    if (!data.logs.length) {
        tbody.innerHTML = '<tr><td colspan="7" class="kecil">Belum ada riwayat backup.</td></tr>';
        return;
    }
    tbody.replaceChildren(...data.logs.map(l => {
        const tr = document.createElement('tr');
        const st = Object.assign(document.createElement('span'), {className: 'st ' + l.status, textContent: l.status});
        const sel = [l.id, App.time(l.created_at_utc, true), l.type, st, l.filename || '-', ukuran(l.size_bytes), l.message || '-'];
        for (const v of sel) {
            const td = document.createElement('td');
            td.append(v);
            tr.append(td);
        }
        return tr;
    }));
}

$('#btn-backup').addEventListener('click', async () => {
    const btn = $('#btn-backup');
    btn.disabled = true;
    btn.textContent = 'Memproses…';
    try {
        const data = await App.api('backup_request.php', {method: 'POST', body: {}});
        App.toast('Backup berhasil: ' + (data.log.filename || 'tersimpan'));
    } catch (err) {
        App.toast('Backup gagal: ' + err.message, true);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Backup Sekarang';
        muatLog();
        if (!$('#panel-restore').hidden) muatFile();
    }
});
$('#btn-refresh').addEventListener('click', muatLog);

// ---------- Restore (admin) ----------
async function muatFile() {
    const sel = $('#file-restore');
    try {
        const data = await App.api('backup_restore.php');
        sel.replaceChildren(...(data.files.length ? data.files.map(f => new Option(
            `${f.filename} (${ukuran(f.size_bytes)})`, f.filename)) : [new Option('Belum ada file backup', '')]));
    } catch (err) {
        sel.replaceChildren(new Option('Gagal memuat: ' + err.message, ''));
    }
}

$('#btn-files').addEventListener('click', muatFile);
$('#btn-restore').addEventListener('click', async () => {
    const filename = $('#file-restore').value;
    if (!filename) return App.toast('Pilih file backup dulu.', true);
    // Konfirmasi 2 langkah
    if (!confirm(`Restore Cloud DB dari ${filename}?\nSemua data pengguna & pesan akan diganti isi file ini.`)) return;
    const confirmText = prompt('Ketik RESTORE untuk melanjutkan:');
    if (confirmText !== 'RESTORE') return App.toast('Restore dibatalkan.', true);

    const btn = $('#btn-restore');
    btn.disabled = true;
    btn.textContent = 'Memulihkan…';
    try {
        await App.api('backup_restore.php', {method: 'POST', body: {filename, confirm: confirmText}});
        App.toast('Restore berhasil dari ' + filename);
    } catch (err) {
        App.toast('Restore gagal: ' + err.message, true);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Restore';
        muatLog();
    }
});

(async () => {
    const data = await App.requireLogin();
    isiProfil(data);
    await muatLog();
    if (data.user.role === 'admin') {
        $('#panel-restore').hidden = false;
        muatFile();
    }
})().catch(e => App.toast(e.message, true));
</script>
</body>
</html>
