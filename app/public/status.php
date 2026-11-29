<!doctype html>
<html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Status Sistem · Sisdis</title>
<style>
body{font:1.1rem/1.6 system-ui;color:#192e2a;background:#f1f6f4;margin:0;padding:8vh 6vw}
main{max-width:38rem;background:white;padding:2rem;margin:auto;border-top:5px solid #19775e}
h1{margin:0}dt{font-weight:bold}dd{margin:0 0 .8rem}button{font:inherit;padding:.4rem 1rem;cursor:pointer}
.kecil{font-size:.9rem;color:#667781}a{color:#19775e}
</style>
<main>
<h1>Status Sistem</h1><p id="state" role="status">Memeriksa koneksi…</p>
<dl hidden>
  <dt>Server aplikasi</dt><dd id="node"></dd>
  <dt>Waktu Cloud DB (WIB)</dt><dd id="time"></dd>
  <dt>Jam perangkat ini (WIB)</dt><dd id="device"></dd>
  <dt>Selisih jam perangkat vs Cloud DB</dt><dd id="offset"></dd>
  <dt>Waktu respons database</dt><dd id="latency"></dd>
  <dt>Backup sukses terakhir</dt><dd id="backup"></dd>
</dl>
<button type="button">Periksa lagi</button>
<p class="kecil">Semua timestamp pesan memakai waktu Cloud DB, bukan jam perangkat. <a href="login.php">Masuk ke aplikasi</a></p>
</main>
<script>
const button = document.querySelector('button');
const fmt = d => d.toLocaleString('id-ID', {timeZone: 'Asia/Jakarta', dateStyle: 'medium', timeStyle: 'medium'});
async function refresh() {
    button.disabled = true;
    const details = document.querySelector('dl');
    details.hidden = true;
    const state = document.querySelector('#state');
    try {
        const sent = Date.now();
        // URL relatif: tetap jalan di port 80/8080 dan nama folder apa pun
        const response = await fetch('api/status.php', {cache: 'no-store'});
        const result = await response.json();
        if (!result.ok) {
            state.textContent = result.error;
            return;
        }
        const d = result.data;
        const received = Date.now();
        const cloud = new Date(d.server_time_utc);
        // Perkiraan jam perangkat saat DB menjawab = titik tengah request
        const device = new Date((sent + received) / 2);
        const offsetMs = device - cloud;
        document.querySelector('#node').textContent = d.node_name;
        document.querySelector('#time').textContent = fmt(cloud);
        document.querySelector('#device').textContent = fmt(device);
        document.querySelector('#offset').textContent = Math.abs(offsetMs) < 1000
            ? `${offsetMs} ms (sinkron)`
            : `${(offsetMs / 1000).toFixed(1)} detik ${offsetMs > 0 ? 'lebih cepat' : 'lebih lambat'} dari Cloud DB`;
        document.querySelector('#latency').textContent = `${d.fetched_in_ms} ms (query) · ${received - sent} ms (total HTTP)`;
        document.querySelector('#backup').textContent = d.last_backup_utc ? fmt(new Date(d.last_backup_utc)) : 'Belum ada';
        state.textContent = 'Database terhubung';
        details.hidden = false;
    } catch {
        state.textContent = 'Server aplikasi tidak dapat dijangkau.';
    } finally {
        button.disabled = false;
    }
}
button.addEventListener('click', refresh);
refresh();
</script></html>
