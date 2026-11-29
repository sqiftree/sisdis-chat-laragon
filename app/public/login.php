<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk · Sisdis Chat</title>
<link rel="stylesheet" href="assets/app.css">
</head>
<body>
<main class="kartu">
    <h1>Sisdis Chat</h1>
    <p class="kecil">Arsitektur WhatsApp sederhana · Cloud DB + Backup Storage</p>

    <div class="tab">
        <button type="button" data-tab="masuk" class="aktif">Masuk</button>
        <button type="button" data-tab="daftar">Daftar</button>
    </div>

    <form id="masuk">
        <label for="identifier">Username atau email</label>
        <input id="identifier" name="identifier" autocomplete="username" required>
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button type="submit">Masuk</button>
    </form>

    <form id="daftar" hidden>
        <label for="r-username">Username</label>
        <input id="r-username" name="username" pattern="[A-Za-z0-9_]{3,50}" title="3-50 huruf, angka, atau underscore" required>
        <label for="r-display">Nama tampilan</label>
        <input id="r-display" name="display_name" maxlength="80" required>
        <label for="r-email">Email</label>
        <input id="r-email" name="email" type="email" required>
        <label for="r-password">Password (min. 8 karakter)</label>
        <input id="r-password" name="password" type="password" minlength="8" autocomplete="new-password" required>
        <button type="submit">Daftar</button>
    </form>

    <p class="err" id="err" role="alert"></p>
    <p class="kecil"><a href="status.php">Status Sistem</a></p>
</main>

<script src="assets/app.js"></script>
<script>
const err = document.querySelector('#err');

// Kalau sudah login, langsung ke chat
App.api('me.php').then(() => (location.href = 'chat.php')).catch(() => {});

document.querySelectorAll('.tab button').forEach(btn => btn.addEventListener('click', () => {
    document.querySelectorAll('.tab button').forEach(b => b.classList.toggle('aktif', b === btn));
    document.querySelector('#masuk').hidden = btn.dataset.tab !== 'masuk';
    document.querySelector('#daftar').hidden = btn.dataset.tab !== 'daftar';
    err.textContent = '';
}));

async function submit(form, endpoint) {
    const btn = form.querySelector('button[type=submit]');
    btn.disabled = true;
    err.textContent = '';
    try {
        const data = await App.api(endpoint, {method: 'POST', body: Object.fromEntries(new FormData(form))});
        App.saveSession(data);
        location.href = 'chat.php';
    } catch (e) {
        err.textContent = e.message;
    } finally {
        btn.disabled = false;
    }
}

document.querySelector('#masuk').addEventListener('submit', e => { e.preventDefault(); submit(e.target, 'login.php'); });
document.querySelector('#daftar').addEventListener('submit', e => { e.preventDefault(); submit(e.target, 'register.php'); });
</script>
</body>
</html>
