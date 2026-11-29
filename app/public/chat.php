<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Chat · Sisdis Chat</title>
<link rel="stylesheet" href="assets/app.css">
</head>
<body>
<header class="top">
    <b>Sisdis Chat</b>
    <span class="node" title="App server yang sedang dipakai">server: <span id="node"></span></span>
    <nav>
        <a href="chat.php" class="aktif">Chat</a>
        <a href="profile.php">Profil &amp; Backup</a>
        <a href="status.php">Status</a>
        <span id="who"></span>
        <button type="button" id="logout">Keluar</button>
    </nav>
</header>

<div class="chat">
    <aside class="kontak">
        <div class="cari"><input id="cari" type="search" placeholder="Cari kontak…" aria-label="Cari kontak"></div>
        <ul id="daftar-kontak"></ul>
    </aside>

    <section class="ruang">
        <div class="judul" id="judul">Pilih kontak untuk mulai chat</div>
        <div id="pesan"><p class="kosong">Belum ada percakapan yang dibuka.</p></div>
        <form class="kirim" id="form-kirim" hidden>
            <input id="isi" maxlength="2000" placeholder="Ketik pesan" autocomplete="off" required>
            <button type="submit">Kirim</button>
        </form>
    </section>
</div>

<script src="assets/app.js"></script>
<script>
const daftar = document.querySelector('#daftar-kontak');
const boxPesan = document.querySelector('#pesan');
const form = document.querySelector('#form-kirim');
const isi = document.querySelector('#isi');

let kontak = [];          // hasil contacts.php
let aktif = null;         // kontak yang sedang dibuka
let firstId = 0, lastId = 0;
let inboxId = 0;          // id pesan masuk terakhir (untuk badge)
const tampil = new Set(); // id pesan yang sudah dirender (cegah dobel)
const belumDibaca = {};   // {userId: jumlah}

// ---------- Daftar kontak ----------
function infoKontak(teks, error = false) {
    const li = document.createElement('li');
    li.className = 'info' + (error ? ' error' : '');
    li.textContent = teks;
    daftar.replaceChildren(li);
}

async function muatKontak() {
    const q = document.querySelector('#cari').value.trim();
    let data;
    try {
        data = await App.api('contacts.php' + (q ? '?q=' + encodeURIComponent(q) : ''));
    } catch (e) {
        if (e.status === 401) location.href = 'login.php';
        infoKontak('Gagal memuat kontak: ' + e.message + ' (HTTP ' + e.status + ')', true);
        return;
    }
    kontak = data.contacts;
    for (const k of kontak) if (k.last_message) inboxId = Math.max(inboxId, k.last_message.id);
    renderKontak();
}

function renderKontak() {
    if (!kontak.length) {
        infoKontak(document.querySelector('#cari').value.trim()
            ? 'Kontak tidak ditemukan.'
            : 'Belum ada kontak lain di database. Cek seed.sql sudah dijalankan.');
        return;
    }
    daftar.replaceChildren(...kontak.map(k => {
        const li = document.createElement('li');
        li.classList.toggle('aktif', aktif?.id === k.id);
        const nama = document.createElement('div');
        nama.className = 'nama';
        nama.textContent = k.display_name;
        if (belumDibaca[k.id]) {
            const b = document.createElement('span');
            b.className = 'badge';
            b.textContent = belumDibaca[k.id];
            nama.append(b);
        }
        const jam = document.createElement('small');
        jam.textContent = k.last_message ? App.time(k.last_message.created_at_utc) : '';
        nama.append(jam);
        const cuplik = document.createElement('div');
        cuplik.className = 'cuplik';
        cuplik.textContent = k.last_message
            ? (k.last_message.from_me ? 'Anda: ' : '') + k.last_message.body
            : '@' + k.username;
        li.append(nama, cuplik);
        li.addEventListener('click', () => bukaChat(k));
        return li;
    }));
}

// ---------- Percakapan ----------
function gelembung(m) {
    if (tampil.has(m.id)) return null;
    tampil.add(m.id);
    const div = document.createElement('div');
    div.className = 'gelembung' + (m.from_me ? ' saya' : '');
    div.textContent = m.body; // textContent = aman dari XSS
    const meta = document.createElement('span');
    meta.className = 'meta';
    meta.textContent = App.time(m.created_at_utc) + ' · ' + (m.origin_node || '-');
    meta.title = 'Waktu Cloud DB: ' + App.time(m.created_at_utc, true) + ' WIB';
    div.append(meta);
    return div;
}

function tambahPesan(list, diAtas = false) {
    const nodes = list.map(gelembung).filter(Boolean);
    if (!nodes.length) return;
    boxPesan.querySelector('.kosong')?.remove();
    if (diAtas) {
        const tinggi = boxPesan.scrollHeight;
        boxPesan.prepend(...nodes);
        boxPesan.scrollTop = boxPesan.scrollHeight - tinggi;
    } else {
        const diBawah = boxPesan.scrollHeight - boxPesan.scrollTop - boxPesan.clientHeight < 80;
        boxPesan.append(...nodes);
        if (diBawah || list.some(m => m.from_me)) boxPesan.scrollTop = boxPesan.scrollHeight;
    }
    firstId = Math.min(...[...tampil]);
    lastId = Math.max(lastId, ...list.map(m => m.id));
}

async function bukaChat(k) {
    aktif = k;
    delete belumDibaca[k.id];
    history.replaceState(null, '', '?with=' + k.id);
    tampil.clear();
    firstId = lastId = 0;
    document.querySelector('#judul').innerHTML = '';
    document.querySelector('#judul').append(k.display_name + ' ', Object.assign(document.createElement('small'), {textContent: '@' + k.username}));
    boxPesan.innerHTML = '<p class="kosong">Memuat…</p>';
    form.hidden = false;
    renderKontak();

    const data = await App.api('messages.php?with=' + k.id);
    boxPesan.innerHTML = data.messages.length ? '' : '<p class="kosong">Belum ada pesan. Sapa duluan!</p>';
    tambahPesan(data.messages);
    boxPesan.scrollTop = boxPesan.scrollHeight;
    isi.focus();
}

// Scroll ke atas -> riwayat lama
boxPesan.addEventListener('scroll', async () => {
    if (!aktif || boxPesan.scrollTop > 0 || !firstId || boxPesan.dataset.loading) return;
    boxPesan.dataset.loading = '1';
    try {
        const data = await App.api(`messages.php?with=${aktif.id}&before=${firstId}`);
        tambahPesan(data.messages, true);
    } finally {
        delete boxPesan.dataset.loading;
    }
});

// Kirim pesan
form.addEventListener('submit', async e => {
    e.preventDefault();
    const teks = isi.value.trim();
    if (!teks || !aktif) return;
    const btn = form.querySelector('button');
    btn.disabled = true;
    try {
        const data = await App.api('messages.php', {method: 'POST', body: {receiver_id: aktif.id, body: teks}});
        isi.value = '';
        tambahPesan([data.message]);
        muatKontak();
    } catch (err) {
        App.toast(err.message, true);
    } finally {
        btn.disabled = false;
        isi.focus();
    }
});

// ---------- Polling (HTTP, tiap 2,5 detik) ----------
async function poll() {
    try {
        if (aktif) {
            const id = aktif.id;
            const data = await App.api(`messages.php?with=${id}&after_id=${lastId}`);
            if (aktif?.id === id) tambahPesan(data.messages); // abaikan kalau sudah pindah chat
        }
        // Kotak masuk: pesan baru dari kontak lain -> badge
        const inbox = await App.api('messages.php?after_id=' + inboxId);
        if (inbox.messages.length) {
            inboxId = inbox.last_id;
            for (const m of inbox.messages) {
                if (m.sender_id !== aktif?.id) belumDibaca[m.sender_id] = (belumDibaca[m.sender_id] || 0) + 1;
            }
            await muatKontak();
        }
    } catch (e) {
        if (e.status === 401) location.href = 'login.php';
    } finally {
        setTimeout(poll, 2500);
    }
}

let cariTimer;
document.querySelector('#cari').addEventListener('input', () => {
    clearTimeout(cariTimer);
    cariTimer = setTimeout(muatKontak, 300);
});

(async () => {
    await App.requireLogin();
    await muatKontak();
    const withId = Number(new URLSearchParams(location.search).get('with'));
    const target = kontak.find(k => k.id === withId);
    if (target) await bukaChat(target);
    poll();
})().catch(e => App.toast(e.message, true));
</script>
</body>
</html>
