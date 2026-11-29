// Helper bersama untuk semua halaman UI (Bagian Wawa).
// - api(): fetch ke /api/*.php, otomatis kirim cookie sesi + token CSRF
// - waktu selalu dari Cloud DB (field *_utc), ditampilkan dalam WIB
const App = {
    csrf: sessionStorage.getItem('csrf_token') || '',
    me: null,
    node: '',

    async api(path, {method = 'GET', body} = {}) {
        const opts = {method, credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'}};
        if (body !== undefined) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        if (method !== 'GET' && App.csrf) opts.headers['X-CSRF-Token'] = App.csrf;

        let res, json;
        try {
            res = await fetch('api/' + path, opts);
        } catch {
            throw Object.assign(new Error('Server aplikasi tidak dapat dijangkau. Cek Apache di Laragon menyala.'), {status: 0});
        }
        const text = await res.text();
        try {
            json = JSON.parse(text);
        } catch {
            // Biasanya PHP error/warning tercetak sebagai HTML: tampilkan potongannya
            const isi = text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 200);
            throw Object.assign(new Error('Balasan server bukan JSON: ' + (isi || '(kosong)')), {status: res.status});
        }
        if (!json.ok) {
            const msg = (json.error || 'Terjadi kesalahan.') + (json.detail ? ' — ' + json.detail : '');
            throw Object.assign(new Error(msg), {status: res.status, data: json.data});
        }
        return json.data;
    },

    saveSession(data) {
        if (data.csrf_token) {
            App.csrf = data.csrf_token;
            sessionStorage.setItem('csrf_token', data.csrf_token);
        }
        if (data.user) App.me = data.user;
        if (data.node_name) App.node = data.node_name;
    },

    // Dipanggil di halaman yang butuh login. Belum login -> ke login.php
    async requireLogin() {
        try {
            const data = await App.api('me.php');
            App.saveSession(data);
            App.fillHeader();
            return data;
        } catch (e) {
            if (e.status === 401) location.href = 'login.php';
            throw e;
        }
    },

    async logout() {
        try { await App.api('logout.php', {method: 'POST', body: {}}); } catch {}
        sessionStorage.removeItem('csrf_token');
        location.href = 'login.php';
    },

    fillHeader() {
        const who = document.querySelector('#who');
        if (who && App.me) who.textContent = `${App.me.display_name} (@${App.me.username})`;
        const node = document.querySelector('#node');
        if (node) node.textContent = App.node;
        document.querySelector('#logout')?.addEventListener('click', App.logout);
    },

    // "2026-11-29T16:20:01.123Z" (UTC dari Cloud DB) -> "23.20" / "29/11 23.20" WIB
    time(utc, withDate = false) {
        if (!utc) return '-';
        const d = new Date(utc);
        const opt = {timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit'};
        if (withDate) Object.assign(opt, {day: '2-digit', month: 'short', year: 'numeric', second: '2-digit'});
        return d.toLocaleString('id-ID', opt);
    },

    toast(msg, isError = false) {
        let el = document.querySelector('#toast');
        if (!el) {
            el = document.createElement('div');
            el.id = 'toast';
            document.body.append(el);
        }
        el.textContent = msg;
        el.className = isError ? 'show error' : 'show';
        clearTimeout(App._t);
        App._t = setTimeout(() => (el.className = ''), 3500);
    },
};
