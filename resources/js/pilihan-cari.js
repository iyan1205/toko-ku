/**
 * Pilihan yang bisa dicari untuk SEMUA <select> tunggal di aplikasi.
 *
 * <select> asli tetap dipakai: nilainya, x-model Alpine, required, disabled, label, dan tampilannya.
 * Yang diganti hanya daftar pilihannya: saat select diklik/ditekan (panah, Enter, spasi, atau mulai
 * mengetik), muncul panel dengan kotak cari, grup (optgroup), tanda terpilih, dan navigasi keyboard.
 * Memilih mengisi select.value lalu memicu event input & change, jadi x-model dan x-on:change ikut jalan.
 * Di layar kecil panel tampil sebagai lembar dari bawah.
 *
 * Dikecualikan: <select multiple>, <select size> > 1, dan <select data-native> (pakai daftar bawaan browser).
 */
const MAKS_TAMPIL = 200;
const MIN_KOTAK_CARI = 6; // kotak cari muncul bila pilihan lebih dari 5

const IKON_CARI = '<svg class="pointer-events-none absolute left-5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.45 4.39l3.08 3.08a.75.75 0 1 1-1.06 1.06l-3.08-3.08A7 7 0 0 1 2 9Z" clip-rule="evenodd"/></svg>';
const IKON_CENTANG = '<svg class="h-4 w-4 shrink-0 text-primary-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0l-3.5-3.5a1 1 0 1 1 1.4-1.4l2.8 2.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>';

let terbuka = null; // { select, panel, latar, input, list, items, tampil, aktif }
let urutId = 0;

/** Huruf kecil tanpa tanda aksen, untuk pencarian. */
function normal(teks) {
    return String(teks ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
}

function bisaDipakai(select) {
    return select instanceof HTMLSelectElement
        && !select.multiple
        && !(select.size > 1)
        && !select.hasAttribute('data-native')
        && !select.matches(':disabled');
}

function judul(select) {
    const label = select.labels?.[0]?.textContent || select.getAttribute('aria-label') || '';
    return label.replace(/\s+/g, ' ').replace(/\*$/, '').trim();
}

function bacaPilihan(select) {
    return Array.from(select.options).map((opt) => ({
        index: opt.index,
        value: opt.value,
        teks: opt.textContent.replace(/\s+/g, ' ').trim(),
        cari: normal(opt.textContent),
        grup: opt.parentElement instanceof HTMLOptGroupElement ? opt.parentElement.label : null,
        nonaktif: opt.disabled || (opt.parentElement instanceof HTMLOptGroupElement && opt.parentElement.disabled),
        kosong: opt.value === '',
    }));
}

function tutup(kembaliFokus = true) {
    if (!terbuka) {
        return;
    }
    const { select, panel, latar } = terbuka;
    panel.remove();
    latar?.remove();
    select.removeAttribute('aria-expanded');
    terbuka = null;
    if (kembaliFokus && select.isConnected) {
        select.focus({ preventScroll: true });
    }
}

function pilih(item) {
    if (!terbuka || !item || item.nonaktif) {
        return;
    }
    const { select } = terbuka;
    const berubah = select.selectedIndex !== item.index;
    select.selectedIndex = item.index;
    tutup();
    if (berubah) {
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }
}

function setAktif(i, gulir = true) {
    const t = terbuka;
    const pilihan = t.tampil.filter((x) => !x.nonaktif);
    if (pilihan.length === 0) {
        t.aktif = -1;
        return;
    }
    t.aktif = Math.max(0, Math.min(i, pilihan.length - 1));
    const target = pilihan[t.aktif];
    t.list.querySelectorAll('[role="option"]').forEach((li) => {
        const ya = Number(li.dataset.index) === target.index;
        li.classList.toggle('bg-primary-50', ya);
        li.setAttribute('data-aktif', ya ? '1' : '0');
        if (ya) {
            (t.input ?? t.list).setAttribute('aria-activedescendant', li.id);
            if (gulir) {
                li.scrollIntoView?.({ block: 'nearest' });
            }
        }
    });
}

function render(kata = '') {
    const t = terbuka;
    const kataKata = normal(kata).split(/\s+/).filter(Boolean);
    const cocok = t.items.filter((x) => kataKata.every((k) => x.cari.includes(k)));
    t.tampil = cocok.slice(0, MAKS_TAMPIL);
    const terpilih = t.select.selectedIndex;

    const ul = t.list;
    ul.innerHTML = '';
    let grupTerakhir = null;
    for (const item of t.tampil) {
        if (item.grup !== null && item.grup !== grupTerakhir) {
            const h = document.createElement('li');
            h.setAttribute('role', 'presentation');
            h.className = 'px-3 pb-1 pt-2 text-xs font-semibold uppercase tracking-wide text-slate-400';
            h.textContent = item.grup;
            ul.appendChild(h);
        }
        grupTerakhir = item.grup;

        const li = document.createElement('li');
        li.id = `pilihan-cari-${t.id}-${item.index}`;
        li.dataset.index = String(item.index);
        li.setAttribute('role', 'option');
        li.setAttribute('aria-selected', item.index === terpilih ? 'true' : 'false');
        if (item.nonaktif) {
            li.setAttribute('aria-disabled', 'true');
        }
        li.className = [
            'flex items-center gap-2 px-3 py-2 text-sm',
            item.grup !== null ? 'pl-5' : '',
            item.nonaktif ? 'cursor-not-allowed text-slate-300' : 'cursor-pointer hover:bg-slate-50',
            !item.nonaktif && item.index === terpilih ? 'font-medium text-primary-700' : '',
            !item.nonaktif && item.index !== terpilih ? (item.kosong ? 'text-slate-500' : 'text-slate-800') : '',
        ].join(' ');
        const teks = document.createElement('span');
        teks.className = 'min-w-0 flex-1 break-words';
        teks.textContent = item.teks || ' ';
        li.appendChild(teks);
        if (item.index === terpilih) {
            li.insertAdjacentHTML('beforeend', IKON_CENTANG);
        }
        ul.appendChild(li);
    }

    if (t.tampil.length === 0) {
        const kosong = document.createElement('li');
        kosong.setAttribute('role', 'presentation');
        kosong.className = 'px-3 py-6 text-center text-sm text-slate-500';
        kosong.textContent = 'Tidak ada pilihan yang cocok.';
        ul.appendChild(kosong);
    } else if (cocok.length > MAKS_TAMPIL) {
        const lebih = document.createElement('li');
        lebih.setAttribute('role', 'presentation');
        lebih.className = 'px-3 py-2 text-center text-xs text-slate-500';
        lebih.textContent = `${cocok.length - MAKS_TAMPIL} pilihan lain. Ketik untuk mempersempit.`;
        ul.appendChild(lebih);
    }

    // Aktifkan yang terpilih (saat dibuka tanpa kata cari), atau hasil pertama.
    const pilihan = t.tampil.filter((x) => !x.nonaktif);
    const posisi = kataKata.length === 0 ? pilihan.findIndex((x) => x.index === terpilih) : 0;
    setAktif(posisi >= 0 ? posisi : 0);
}

function atur() {
    const t = terbuka;
    if (!t) {
        return;
    }
    if (t.lembar) {
        return; // lembar bawah: posisi tetap
    }
    const r = t.select.getBoundingClientRect();
    const lebar = Math.min(Math.max(r.width, 240), window.innerWidth - 16);
    const kiri = Math.max(8, Math.min(r.left, window.innerWidth - lebar - 8));
    const bawah = window.innerHeight - r.bottom - 8;
    const atas = r.top - 8;
    const keAtas = bawah < 260 && atas > bawah;
    const ruang = Math.max(160, Math.min(360, keAtas ? atas : bawah));

    Object.assign(t.panel.style, { left: `${kiri}px`, width: `${lebar}px`, top: '', bottom: '' });
    if (keAtas) {
        t.panel.style.bottom = `${window.innerHeight - r.top + 4}px`;
    } else {
        t.panel.style.top = `${r.bottom + 4}px`;
    }
    t.list.style.maxHeight = `${ruang - (t.input ? 56 : 8)}px`;
}

function buka(select, kataAwal = '') {
    tutup(false);
    const items = bacaPilihan(select);
    const lembar = window.innerWidth < 640;
    const pakaiCari = items.length >= MIN_KOTAK_CARI || kataAwal !== '';
    const id = ++urutId;

    const panel = document.createElement('div');
    panel.className = lembar
        ? 'fixed inset-x-0 bottom-0 z-[70] flex max-h-[75vh] flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl'
        : 'fixed z-[70] flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl ring-1 ring-slate-900/5';
    panel.setAttribute('data-pilihan-cari', '');

    let latar = null;
    if (lembar) {
        latar = document.createElement('div');
        latar.className = 'fixed inset-0 z-[69] bg-slate-900/40';
        latar.addEventListener('mousedown', (e) => { e.preventDefault(); tutup(); });
        latar.addEventListener('touchend', (e) => { e.preventDefault(); tutup(); });
        document.body.appendChild(latar);

        const kepala = document.createElement('div');
        kepala.className = 'flex items-center justify-between border-b border-slate-100 px-4 py-3';
        const h = document.createElement('p');
        h.className = 'text-sm font-semibold text-slate-900';
        h.textContent = judul(select) || 'Pilih';
        const x = document.createElement('button');
        x.type = 'button';
        x.className = 'rounded-lg px-2 py-1 text-sm font-medium text-slate-500 hover:bg-slate-100';
        x.textContent = 'Tutup';
        x.addEventListener('click', () => tutup());
        kepala.append(h, x);
        panel.appendChild(kepala);
    }

    let input = null;
    if (pakaiCari) {
        const kotak = document.createElement('div');
        kotak.className = 'relative border-b border-slate-100 p-2';
        kotak.innerHTML = IKON_CARI;
        input = document.createElement('input');
        input.type = 'search';
        input.autocomplete = 'off';
        input.placeholder = 'Cari…';
        input.className = 'block w-full rounded-lg border-0 bg-slate-50 py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:bg-white focus:ring-2 focus:ring-primary-500';
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-expanded', 'true');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', `pilihan-cari-${id}`);
        input.setAttribute('aria-label', `Cari ${judul(select) || 'pilihan'}`.trim());
        input.value = kataAwal;
        kotak.appendChild(input);
        panel.appendChild(kotak);
    }

    const list = document.createElement('ul');
    list.id = `pilihan-cari-${id}`;
    list.setAttribute('role', 'listbox');
    list.tabIndex = -1;
    list.className = lembar ? 'min-h-0 flex-1 overflow-y-auto overscroll-contain py-1 pb-6' : 'overflow-y-auto overscroll-contain py-1 focus:outline-none';
    if (judul(select)) {
        list.setAttribute('aria-label', judul(select));
    }
    panel.appendChild(list);

    document.body.appendChild(panel);
    terbuka = { select, panel, latar, input, list, items, tampil: [], aktif: -1, id, lembar };
    select.setAttribute('aria-expanded', 'true');

    list.addEventListener('mousedown', (e) => e.preventDefault()); // fokus tetap di kotak cari
    list.addEventListener('click', (e) => {
        const li = e.target.closest('[role="option"]');
        if (li) {
            pilih(terbuka.items.find((x) => x.index === Number(li.dataset.index)));
        }
    });
    list.addEventListener('mousemove', (e) => {
        const li = e.target.closest('[role="option"]:not([aria-disabled])');
        if (li && li.getAttribute('data-aktif') !== '1') {
            setAktif(terbuka.tampil.filter((x) => !x.nonaktif).findIndex((x) => x.index === Number(li.dataset.index)), false);
        }
    });
    input?.addEventListener('input', () => render(input.value));
    (input ?? list).addEventListener('keydown', tombolPanel);

    render(kataAwal);
    atur();
    (input ?? list).focus({ preventScroll: true });
}

function tombolPanel(e) {
    const t = terbuka;
    if (!t) {
        return;
    }
    const pilihan = t.tampil.filter((x) => !x.nonaktif);
    switch (e.key) {
        case 'ArrowDown': e.preventDefault(); setAktif(t.aktif + 1); break;
        case 'ArrowUp': e.preventDefault(); setAktif(t.aktif - 1); break;
        case 'PageDown': e.preventDefault(); setAktif(t.aktif + 8); break;
        case 'PageUp': e.preventDefault(); setAktif(t.aktif - 8); break;
        case 'Home': if (!t.input) { e.preventDefault(); setAktif(0); } break;
        case 'End': if (!t.input) { e.preventDefault(); setAktif(pilihan.length - 1); } break;
        case 'Enter': e.preventDefault(); pilih(pilihan[t.aktif]); break;
        case 'Escape': e.preventDefault(); e.stopPropagation(); tutup(); break;
        case 'Tab': e.preventDefault(); tutup(); break;
        default:
            // Tanpa kotak cari: huruf pertama melompat ke pilihan yang diawali huruf itu.
            if (!t.input && e.key.length === 1) {
                const i = pilihan.findIndex((x) => x.cari.startsWith(normal(e.key)));
                if (i >= 0) {
                    setAktif(i);
                }
            }
    }
}

/** Pasang sekali untuk seluruh halaman (berlaku juga untuk select yang muncul belakangan). */
export default function pasangPilihanCari() {
    if (window.__pilihanCari) {
        return;
    }
    window.__pilihanCari = true;

    // Klik mouse: cegah daftar bawaan browser, buka panel.
    document.addEventListener('mousedown', (e) => {
        if (terbuka && !terbuka.panel.contains(e.target) && e.target !== terbuka.select) {
            tutup(false);
        }
        const select = e.target.closest?.('select');
        if (e.button !== 0 || !bisaDipakai(select)) {
            return;
        }
        e.preventDefault();
        if (terbuka?.select === select) {
            tutup();

            return;
        }
        select.focus({ preventScroll: true });
        buka(select);
    }, true);

    // Sentuhan (HP): ketukan (tanpa menggeser) membuka panel, bukan pemilih bawaan.
    let awalSentuh = null;
    document.addEventListener('touchstart', (e) => {
        const p = e.touches[0];
        awalSentuh = p ? { x: p.clientX, y: p.clientY } : null;
    }, { capture: true, passive: true });
    document.addEventListener('touchend', (e) => {
        const select = e.target.closest?.('select');
        if (!bisaDipakai(select) || !awalSentuh) {
            return;
        }
        const p = e.changedTouches[0];
        if (p && Math.hypot(p.clientX - awalSentuh.x, p.clientY - awalSentuh.y) > 10) {
            return; // menggulir, bukan mengetuk
        }
        e.preventDefault();
        buka(select);
    }, { capture: true, passive: false });

    // Keyboard pada select yang sedang fokus.
    document.addEventListener('keydown', (e) => {
        const select = e.target;
        if (!bisaDipakai(select) || e.ctrlKey || e.metaKey) {
            return;
        }
        if (['ArrowDown', 'ArrowUp', 'Enter', ' ', 'F4'].includes(e.key)) {
            e.preventDefault();
            buka(select);
        } else if (e.key.length === 1 && !e.altKey) {
            e.preventDefault();
            buka(select, e.key);
        }
    }, true);

    // Gulir halaman di luar panel menutup panel (seperti daftar bawaan); ubah ukuran: atur ulang posisi.
    document.addEventListener('scroll', (e) => {
        if (terbuka && !terbuka.lembar && !terbuka.panel.contains(e.target)) {
            tutup(false);
        }
    }, true);
    window.addEventListener('resize', () => atur());
}
