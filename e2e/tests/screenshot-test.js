const base = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const SCREENSHOTS_ROOT = path.resolve(__dirname, '..', 'screenshots');

/**
 * Mengubah teks bebas menjadi nama folder/berkas yang bersih, aman untuk Windows,
 * dan dibatasi panjangnya agar tidak melebihi batas MAX_PATH (260 karakter).
 */
function sanitizeSegment(text, maxLen = 48) {
  const cleaned = String(text || 'langkah')
    .replace(/[<>:"/\\|?*\x00-\x1F]/g, ' ')
    .replace(/\s+/g, '-')
    .replace(/[^a-zA-Z0-9_-]/g, '-')
    .replace(/-+/g, '-')
    .replace(/^-|-$/g, '')
    .toLowerCase();

  return (cleaned || 'langkah').slice(0, maxLen).replace(/-$/g, '');
}

/**
 * Memetakan setiap suite / judul skenario ke nama folder fitur.
 */
function resolveFeatureFolderName(titlePath) {
  const joined = titlePath.join(' | ').toLowerCase();

  if (joined.includes('1a. login')) return 'coba fitur login';
  if (joined.includes('1b. registrasi')) return 'coba fitur registrasi visitor';
  if (joined.includes('1c. lupa kata sandi') || joined.includes('1d. ganti kata sandi')) {
    return 'coba fitur lupa dan ganti password';
  }
  if (joined.includes('1e. logout')) return 'coba fitur logout dan hak akses';

  if (joined.includes('2a.') || joined.includes('2b.') || joined.includes('2c.')) {
    return 'coba fitur kalender dan sesi kuliah';
  }

  if (joined.includes('3b.') || joined.includes('3b-2.')) {
    return 'coba fitur upload lampiran peminjaman';
  }
  if (joined.includes('3c.') || joined.includes('3e.')) {
    return 'coba fitur persetujuan dan ubah jadwal';
  }
  if (joined.includes('3a') || joined.includes('3d.')) {
    return 'coba fitur peminjaman';
  }

  if (joined.includes('4a.')) return 'coba fitur persetujuan akun visitor';
  if (joined.includes('4b.')) return 'coba fitur kelola pengguna dan peran';
  if (joined.includes('4c')) return 'coba fitur upload staf lab';
  if (joined.includes('4d')) return 'coba fitur import jadwal kuliah';

  if (joined.includes('5a.')) return 'coba fitur periode dan hari libur';
  if (joined.includes('5b.')) return 'coba fitur master data';
  if (joined.includes('5c.')) return 'coba fitur log audit';
  if (joined.includes('5d.')) return 'coba fitur jadwal kelas sections';

  return 'coba fitur lainnya';
}

/**
 * Smart Context Auto-Scroll pada browser sebelum screenshot diambil:
 * - Jika elemen berada di filter kalender / filter tabel / kotak search DataTables -> scroll ke atas .card
 *   agar filter DAN isi tabel hasil perubahannya terlihat utuh dalam satu layar (melewati gambar denah besar).
 * - Jika elemen berada di dalam .slot-item form peminjaman -> scroll agar input ruangan/tanggal/jam beserta
 *   kotak peringatan di bawahnya terlihat jelas.
 * - Jika elemen berada di berkas upload -> scroll agar tombol file + daftar preview berkas + progress bar terlihat.
 * - Jika elemen umum lainnya (di luar sidebar/modal) -> scroll ke tengah layar (block: 'center').
 */
async function scrollElementWithContext(locator) {
  try {
    await locator.first().evaluate(
      (el) => {
        if (!el || typeof el.getBoundingClientRect !== 'function') return;

        // Jangan geser scroll halaman utama jika klik dilakukan pada menu sidebar kiri
        if (el.closest('aside.sidebar')) return;

        // Jika di dalam modal Bootstrap yang sedang terbuka, scroll di dalam modal-body
        const openModal = el.closest('.modal.show');
        if (openModal) {
          el.scrollIntoView({ behavior: 'instant', block: 'center', inline: 'nearest' });
          return;
        }

        // Jika di dalam pop-up konfirmasi fixed (#appToastStack) atau drag popup fixed
        if (el.closest('#appToastStack') || el.closest('#bookingDragPopup')) return;

        const id = el.getAttribute('id') || '';
        const name = el.getAttribute('name') || '';
        const type = el.getAttribute('type') || '';

        // 1. Filter Kalender Beranda: posisikan kartu filter di bagian atas layar agar tabel jadwal di bawahnya langsung terlihat!
        if (
          id.startsWith('schedule') ||
          id === 'btnResetScheduleFilter'
        ) {
          const filterCard = el.closest('.card');
          if (filterCard) {
            const y = filterCard.getBoundingClientRect().top + window.scrollY - 12;
            window.scrollTo({ top: Math.max(0, y), behavior: 'instant' });
            return;
          }
        }

        // 2. Filter Tabel & Kotak Search DataTables: posisikan kartu tabel di atas layar agar filter + baris tabel hasil filter tampak bersama
        if (
          type === 'search' ||
          id.endsWith('Filter') ||
          id.startsWith('btnReset')
        ) {
          const tableCard = el.closest('.card');
          if (tableCard) {
            const y = tableCard.getBoundingClientRect().top + window.scrollY - 12;
            window.scrollTo({ top: Math.max(0, y), behavior: 'instant' });
            return;
          }
        }

        // 3. Input di dalam kartu slot ruangan (.slot-item) pada form peminjaman / reschedule
        const slotItem = el.closest('.slot-item');
        if (slotItem) {
          const y = slotItem.getBoundingClientRect().top + window.scrollY - 70;
          window.scrollTo({ top: Math.max(0, y), behavior: 'instant' });
          return;
        }

        // 4. Input file upload: posisikan kartu upload agak ke atas agar preview berkas & progress bar di bawahnya tampak penuh
        if (type === 'file' || id === 'btnSubmitImport') {
          const uploadCard = el.closest('.card') || el;
          const y = uploadCard.getBoundingClientRect().top + window.scrollY - 30;
          window.scrollTo({ top: Math.max(0, y), behavior: 'instant' });
          return;
        }

        // 5. Default: posisikan elemen tepat di tengah vertikal & horizontal layar
        el.scrollIntoView({ behavior: 'instant', block: 'center', inline: 'center' });
      },
      undefined,
      { timeout: 1500 }
    );
  } catch (_) {}
}

/**
 * Menyesuaikan posisi scroll halaman SETELAH klik tombol / submit / perpindahan halaman
 * agar hasil perubahan, tabel, atau pesan validasi langsung terlihat jelas di tangkapan layar.
 */
async function scrollPageToRelevantOutcome(page) {
  try {
    await page.evaluate(() => {
      // Jika ada modal terbuka atau konfirmasi dialog terbuka, biarkan posisi saat ini
      if (document.querySelector('.modal.show')) return;

      // 1. Jika terdapat pesan error validasi inline (.is-invalid / .invalid-feedback / .alert-danger di main), arahkan ke sana
      const inlineErr = document.querySelector(
        'main .is-invalid, main .invalid-feedback:not(:empty), main .alert-danger'
      );
      if (inlineErr && inlineErr.offsetParent !== null) {
        inlineErr.scrollIntoView({ behavior: 'instant', block: 'center' });
        return;
      }

      // 2. Jika sedang berada di halaman import jadwal & progress bar tampil, arahkan ke progress bar
      const prog = document.getElementById('progressContainer');
      if (prog && !prog.classList.contains('d-none')) {
        prog.scrollIntoView({ behavior: 'instant', block: 'center' });
        return;
      }

      // 3. Jika di Beranda Jadwal ('/' atau '/gwm-lantai8') dan ada filter aktif atau parameter query jadwal,
      //    pastikan kartu filter & tabel jadwal terlihat (melewati gambar Denah besar di bagian atas)
      const resetSchedBtn = document.getElementById('btnResetScheduleFilter');
      const schedFilterEl = document.getElementById('scheduleRoomFilter');
      const hasSchedQuery = /[?&](week|day|period_id)=/.test(window.location.search || '');
      if (
        (resetSchedBtn && !resetSchedBtn.classList.contains('d-none')) ||
        (schedFilterEl && hasSchedQuery)
      ) {
        const filterCard = (resetSchedBtn || schedFilterEl).closest('.card');
        if (filterCard) {
          const y = filterCard.getBoundingClientRect().top + window.scrollY - 12;
          window.scrollTo({ top: Math.max(0, y), behavior: 'instant' });
          return;
        }
      }
    });
  } catch (_) {}
}

let locatorPatched = false;

function ensureLocatorPatched(sampleLocator) {
  if (locatorPatched || !sampleLocator) return;
  const proto = Object.getPrototypeOf(sampleLocator);
  if (!proto) return;
  locatorPatched = true;

  async function describeElement(locator) {
    try {
      const info = await locator.first().evaluate(
        (el) => {
          const tag = (el.tagName || '').toLowerCase();
          const name = el.getAttribute('name') || '';
          const id = el.getAttribute('id') || '';
          const type = el.getAttribute('type') || '';
          const cls = el.className && typeof el.className === 'string' ? el.className : '';
          const title = el.getAttribute('title') || el.getAttribute('aria-label') || '';
          const text = (el.innerText || el.value || '').trim().slice(0, 32);
          return { tag, name, id, type, cls, title, text };
        },
        undefined,
        { timeout: 1500 }
      );
      return info;
    } catch (_) {
      return { tag: '', name: '', id: '', type: '', cls: '', title: '', text: '' };
    }
  }

  const origFill = proto.fill;
  proto.fill = async function (value, options) {
    const page = typeof this.page === 'function' ? this.page() : null;
    const rec = page && page.__stepRecorder;
    const info = rec && !rec.busy ? await describeElement(this) : null;

    if (rec && !rec.busy) {
      await scrollElementWithContext(this);
    }

    const result = await origFill.call(this, value, options);

    if (rec && !rec.busy) {
      await scrollElementWithContext(this);
      const fieldLabel = info.name || info.id || info.type || 'kolom';
      const isEmpty = String(value ?? '') === '';
      const isPwd =
        info.type === 'password' ||
        fieldLabel.toLowerCase().includes('password');
      let label;
      if (isEmpty) {
        label = `kosongkan-${fieldLabel}`;
      } else if (isPwd) {
        label = `isi-${fieldLabel}`;
      } else {
        const preview = String(value).slice(0, 18);
        label = `isi-${fieldLabel}-${preview}`;
      }
      await rec.capture(label, 160);
    }
    return result;
  };

  const origSelectOption = proto.selectOption;
  proto.selectOption = async function (values, options) {
    const page = typeof this.page === 'function' ? this.page() : null;
    const rec = page && page.__stepRecorder;
    const info = rec && !rec.busy ? await describeElement(this) : null;

    if (rec && !rec.busy) {
      await scrollElementWithContext(this);
    }

    const result = await origSelectOption.call(this, values, options);

    if (rec && !rec.busy) {
      await scrollElementWithContext(this);
      const fieldLabel = info.name || info.id || 'dropdown';
      const valStr = Array.isArray(values) ? values.join('-') : String(values ?? 'semua');
      await rec.capture(`pilih-${fieldLabel}-${valStr}`, 180);

      // Khusus dropdown Jam Selesai (.end-time-select) pada form Peminjaman / Ubah Jadwal:
      // scroll ke bagian Pratinjau Jadwal (#previewSection) & tombol Submit di bawahnya lalu ambil 1 screenshot tambahan!
      if (info.cls && info.cls.includes('end-time-select') && valStr !== '') {
        await page
          .evaluate(() => {
            const previewSec = document.getElementById('previewSection');
            if (previewSec) {
              const y = previewSec.getBoundingClientRect().top + window.scrollY - 40;
              window.scrollTo({ top: Math.max(0, y), behavior: 'instant' });
            }
          })
          .catch(() => {});
        await rec.capture(`pratinjau-jadwal-dan-tombol-submit`, 150);
      }
    }
    return result;
  };

  const origSetInputFiles = proto.setInputFiles;
  proto.setInputFiles = async function (files, options) {
    const page = typeof this.page === 'function' ? this.page() : null;
    const rec = page && page.__stepRecorder;
    const info = rec && !rec.busy ? await describeElement(this) : null;

    if (rec && !rec.busy) {
      await scrollElementWithContext(this);
    }

    const result = await origSetInputFiles.call(this, files, options);

    if (rec && !rec.busy) {
      await scrollElementWithContext(this);
      const fieldLabel = info.name || info.id || 'berkas';
      let fileDesc = 'file';
      if (typeof files === 'string') {
        fileDesc = path.basename(files);
      } else if (Array.isArray(files) && files.length > 0) {
        const first = files[0];
        fileDesc =
          files.length > 1
            ? `${files.length}-berkas`
            : typeof first === 'string'
              ? path.basename(first)
              : first.name || 'berkas';
      }
      await rec.capture(`pilih-file-${fieldLabel}-${fileDesc}`, 200);
    }
    return result;
  };

  const origCheck = proto.check;
  proto.check = async function (options) {
    const page = typeof this.page === 'function' ? this.page() : null;
    const rec = page && page.__stepRecorder;
    const info = rec && !rec.busy ? await describeElement(this) : null;
    if (rec && !rec.busy) await scrollElementWithContext(this);
    const result = await origCheck.call(this, options);
    if (rec && !rec.busy) {
      await scrollElementWithContext(this);
      await rec.capture(`centang-${info.name || info.id || 'opsi'}`, 160);
    }
    return result;
  };

  const origUncheck = proto.uncheck;
  proto.uncheck = async function (options) {
    const page = typeof this.page === 'function' ? this.page() : null;
    const rec = page && page.__stepRecorder;
    const info = rec && !rec.busy ? await describeElement(this) : null;
    if (rec && !rec.busy) await scrollElementWithContext(this);
    const result = await origUncheck.call(this, options);
    if (rec && !rec.busy) {
      await scrollElementWithContext(this);
      await rec.capture(`lepas-centang-${info.name || info.id || 'opsi'}`, 160);
    }
    return result;
  };

  const origClick = proto.click;
  proto.click = async function (options) {
    const page = typeof this.page === 'function' ? this.page() : null;
    const rec = page && page.__stepRecorder;
    const info = rec && !rec.busy ? await describeElement(this) : null;

    if (rec && !rec.busy) {
      await scrollElementWithContext(this);
    }

    const result = await origClick.call(this, options);

    if (rec && !rec.busy) {
      const btnDesc = info.text || info.title || info.id || info.name || 'tombol';
      await page.waitForLoadState('domcontentloaded', { timeout: 3000 }).catch(() => {});
      await page.waitForTimeout(260).catch(() => {});
      await scrollPageToRelevantOutcome(page);
      await rec.capture(`setelah-klik-${btnDesc}`, 80, false);

      // Jika klik mengarahkan ke halaman Detail Peminjaman (/bookings/{id}), ambil juga bagian bawah (Tabel Ruangan & Tombol Aksi)
      const currentPath = new URL(page.url()).pathname;
      if (/^\/bookings\/\d+$/.test(currentPath)) {
        const scrolled = await page
          .evaluate(() => {
            if (document.documentElement.scrollHeight > window.innerHeight + 120) {
              window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' });
              return true;
            }
            return false;
          })
          .catch(() => false);
        if (scrolled) {
          await rec.capture(`detail-peminjaman-bagian-bawah-ruangan-dan-aksi`, 100, false);
        }
      }
    }
    return result;
  };
}

const CAPTURE_STEPS_ENABLED = process.env.E2E_CAPTURE_STEPS === '1';

const test = base.test.extend({
  page: async ({ page }, use, testInfo) => {
    if (!CAPTURE_STEPS_ENABLED) {
      page.captureStep = async () => null;
      await use(page);
      return;
    }

    ensureLocatorPatched(page.locator('body'));

    const titlePath = testInfo.titlePath || [testInfo.title];
    const featureFolder = resolveFeatureFolderName(titlePath);
    const scenarioFolder = sanitizeSegment(testInfo.title, 46);
    const targetDir = path.join(SCREENSHOTS_ROOT, featureFolder, scenarioFolder);

    fs.rmSync(targetDir, { recursive: true, force: true });
    fs.mkdirSync(targetDir, { recursive: true });

    const recorder = {
      stepNo: 0,
      busy: false,
      targetDir,
      featureFolder,
      scenarioFolder,
      async capture(rawLabel, settleMs = 150, waitDom = false) {
        if (this.busy || page.isClosed()) return null;
        this.busy = true;
        try {
          if (waitDom) {
            await page.waitForLoadState('domcontentloaded', { timeout: 3000 }).catch(() => {});
          }
          if (settleMs > 0) {
            await page.waitForTimeout(settleMs).catch(() => {});
          }
          this.stepNo += 1;
          const prefix = String(this.stepNo).padStart(3, '0');
          const safeLabel = sanitizeSegment(rawLabel, 44);
          const fileName = `${prefix}-${safeLabel}.png`;
          const fullPath = path.join(this.targetDir, fileName);
          await page.screenshot({ path: fullPath, fullPage: false });
          return fullPath;
        } catch (_) {
          return null;
        } finally {
          this.busy = false;
        }
      },
    };

    page.__stepRecorder = recorder;
    page.captureStep = (label) => recorder.capture(label, 150, false);

    // Hook page.goto: rekam tampilan atas halaman, dan khusus Beranda / Detail Peminjaman yang panjang,
    // rekam juga tampilan tabel jadwal / bagian bawah halaman jika relevan
    const origGoto = page.goto.bind(page);
    page.goto = async (url, options) => {
      const resp = await origGoto(url, options);
      const urlClean = String(url || 'beranda').replace(/^https?:\/\/[^/]+/, '') || 'beranda';
      const statusSuffix = resp ? `-${resp.status()}` : '';
      await recorder.capture(`buka-${urlClean}${statusSuffix}`, 150, false);

      // Jika membuka Detail Peminjaman (/bookings/{id}), rekam juga tabel ruangan & tombol aksi di bagian bawah
      try {
        const pathname = new URL(page.url()).pathname;
        if (/^\/bookings\/\d+$/.test(pathname)) {
          const hasBottom = await page.evaluate(() => {
            if (document.documentElement.scrollHeight > window.innerHeight + 120) {
              window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' });
              return true;
            }
            return false;
          });
          if (hasBottom) {
            await recorder.capture(`buka-${urlClean}-bagian-bawah`, 100, false);
            await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
          }
        }
      } catch (_) {}

      return resp;
    };

    await use(page);

    // Screenshot status akhir skenario (baik BERHASIL maupun GAGAL) sebelum halaman ditutup
    if (!page.isClosed()) {
      await scrollPageToRelevantOutcome(page);
      const isPassed = testInfo.status === testInfo.expectedStatus;
      const finalTag = isPassed ? 'hasil-akhir-BERHASIL' : 'hasil-akhir-GAGAL';
      const finalShot = await recorder.capture(finalTag, 150, false);
      if (finalShot) {
        await testInfo
          .attach(`${featureFolder} - ${finalTag}`, {
            path: finalShot,
            contentType: 'image/png',
          })
          .catch(() => {});
      }
    }
  },
});

module.exports = {
  test,
  expect: base.expect,
  SCREENSHOTS_ROOT,
};
