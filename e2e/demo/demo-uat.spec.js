const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');
const { ACCOUNTS, loginAs, logout } = require('../tests/helpers');

/*
 * =============================================================================
 * KONFIGURASI LAYANAN EMAIL TESTING LOKAL (UNTUK LANGKAH 4 - RM 3)
 * =============================================================================
 * Jika Anda menjalankan Mailpit / Mailhog / Mailtrap lokal dengan Web UI,
 * arahkan variabel lingkungan MAIL_INBOX_URL ke alamat Web UI inbox Anda:
 *
 *   PowerShell:
 *     $env:MAIL_INBOX_URL = "http://127.0.0.1:8025"
 *     npm run demo:uat
 *
 * Jika MAIL_INBOX_URL tidak aktif, script otomatis membaca email notifikasi
 * asli yang baru ditulis Laravel ke `storage/logs/laravel.log` (MAIL_MAILER=log)
 * dan menampilkannya pada antarmuka Inbox Preview interaktif di browser yang sama.
 * =============================================================================
 */
const MAIL_INBOX_URL = process.env.MAIL_INBOX_URL || 'http://127.0.0.1:8025';
const BASE_URL = process.env.BASE_URL || 'http://127.0.0.1:8000';

const DEMO_DIR = __dirname;
const REPO_ROOT = path.resolve(DEMO_DIR, '..', '..');
const LARAVEL_LOG_PATH = path.join(REPO_ROOT, 'storage', 'logs', 'laravel.log');
const DEMO_FIXTURE_DIR = path.join(DEMO_DIR, 'fixtures');
const DEMO_PDF_FILENAME = 'Surat_Permohonan_Pelatihan_HMIF.pdf';
const DEMO_PDF_PATH = path.join(DEMO_FIXTURE_DIR, DEMO_PDF_FILENAME);
const VIDEO_OUTPUT_DIR = path.resolve(DEMO_DIR, '..', 'videos', 'demo-uat');
const VIDEO_TMP_DIR = path.join(VIDEO_OUTPUT_DIR, '.tmp-recording');
const VIDEO_FINAL_PATH = path.join(VIDEO_OUTPUT_DIR, 'demo-uat-lab-booking.webm');

const DEMO_DATA = {
  picName: 'Valentino Hose - HMIF',
  picPhone: '081298765432',
  purpose: 'Pelatihan Pengembangan Web HMIF',
  kaprodiNote: 'Disetujui tahap prodi. Pastikan konfigurasi perangkat lab dikembalikan rapi setelah pelatihan.',
  kalabNote: 'Disetujui Kepala Lab. Mohon koordinasi dengan Staf Lab 15 menit sebelum acara dimulai.',
  rescheduleReason: 'Penyesuaian kapasitas peserta Pelatihan Pengembangan Web HMIF dan koordinasi jadwal pemateri.',
};

/**
 * Membangun berkas PDF 1 halaman yang valid, ringan, dan terbaca
 * bila belum tersedia di e2e/demo/fixtures/Surat_Permohonan_Pelatihan_HMIF.pdf.
 */
function buildValidDemoPdfBuffer() {
  const escapePdfText = (s) => String(s).replace(/\\/g, '\\\\').replace(/\(/g, '\\(').replace(/\)/g, '\\)');
  const lines = [
    { size: 15, bold: true, y: 760, text: 'HIMPUNAN MAHASISWA INFORMATIKA (HMIF)' },
    { size: 11, bold: false, y: 742, text: 'Fakultas Teknologi Informasi - Gedung Grha Widya Maranatha Lt. 8' },
    { size: 10, bold: false, y: 724, text: '--------------------------------------------------------------------------' },
    { size: 13, bold: true, y: 696, text: 'SURAT PERMOHONAN PEMINJAMAN LABORATORIUM KOMPUTER' },
    { size: 10, bold: false, y: 676, text: 'Nomor   : 042/HMIF-FTI/XII/2026' },
    { size: 10, bold: false, y: 660, text: 'Perihal : Permohonan Izin Penggunaan Laboratorium Komputer' },
    { size: 10, bold: false, y: 632, text: 'Yth. Kepala Program Studi & Kepala Laboratorium Komputer,' },
    { size: 10, bold: false, y: 614, text: 'Dengan hormat,' },
    { size: 10, bold: false, y: 594, text: 'Sehubungan dengan penyelenggaraan kegiatan Pelatihan Pengembangan Web HMIF' },
    { size: 10, bold: false, y: 578, text: 'bagi mahasiswa Program Studi Teknik Informatika, kami mengajukan permohonan' },
    { size: 10, bold: false, y: 562, text: 'peminjaman ruang laboratorium komputer di GWM Lantai 8 sesuai jadwal yang' },
    { size: 10, bold: false, y: 546, text: 'tercantum pada sistem peminjaman ruangan.' },
    { size: 10, bold: true, y: 516, text: 'Rincian Kegiatan:' },
    { size: 10, bold: false, y: 498, text: '  Nama Kegiatan      : Pelatihan Pengembangan Web HMIF' },
    { size: 10, bold: false, y: 482, text: '  Penanggung Jawab   : Valentino Hose (Ketua Pelaksana HMIF)' },
    { size: 10, bold: false, y: 466, text: '  Kontak PIC         : 081298765432' },
    { size: 10, bold: false, y: 450, text: '  Estimasi Peserta   : 32 Mahasiswa' },
    { size: 10, bold: false, y: 422, text: 'Kami berkomitmen menjaga kebersihan, ketertiban, serta seluruh fasilitas' },
    { size: 10, bold: false, y: 406, text: 'perangkat keras maupun perangkat lunak selama kegiatan berlangsung.' },
    { size: 10, bold: false, y: 378, text: 'Atas perhatian dan persetujuan Bapak/Ibu, kami ucapkan terima kasih.' },
    { size: 10, bold: true, y: 332, text: 'Hormat kami,' },
    { size: 10, bold: false, y: 314, text: 'Panitia Pelatihan Pengembangan Web HMIF' },
    { size: 10, bold: true, y: 274, text: 'Valentino Hose' },
    { size: 10, bold: false, y: 258, text: 'Penanggung Jawab Kegiatan' },
  ];

  const streamCommands = ['BT'];
  for (const item of lines) {
    const fontKey = item.bold ? '/F2' : '/F1';
    streamCommands.push(`${fontKey} ${item.size} Tf`);
    streamCommands.push(`1 0 0 1 60 ${item.y} Tm`);
    streamCommands.push(`(${escapePdfText(item.text)}) Tj`);
  }
  streamCommands.push('ET');
  const contentStream = `${streamCommands.join('\n')}\n`;

  const objects = [
    '1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n',
    '2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n',
    '3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>\nendobj\n',
    '4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n',
    '5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>\nendobj\n',
    `6 0 obj\n<< /Length ${Buffer.byteLength(contentStream, 'utf8')} >>\nstream\n${contentStream}endstream\nendobj\n`,
  ];

  let pdf = '%PDF-1.4\n';
  const offsets = [0];
  for (const obj of objects) {
    offsets.push(Buffer.byteLength(pdf, 'utf8'));
    pdf += obj;
  }
  const xrefPos = Buffer.byteLength(pdf, 'utf8');
  pdf += `xref\n0 ${objects.length + 1}\n`;
  pdf += '0000000000 65535 f \n';
  for (let i = 1; i <= objects.length; i++) {
    pdf += `${String(offsets[i]).padStart(10, '0')} 00000 n \n`;
  }
  pdf += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xrefPos}\n%%EOF\n`;

  return Buffer.from(pdf, 'utf8');
}

function ensureDemoPdfFixture() {
  fs.mkdirSync(DEMO_FIXTURE_DIR, { recursive: true });
  if (!fs.existsSync(DEMO_PDF_PATH) || fs.statSync(DEMO_PDF_PATH).size < 200) {
    fs.writeFileSync(DEMO_PDF_PATH, buildValidDemoPdfBuffer());
  }
  return DEMO_PDF_PATH;
}

/**
 * Sinkronisasi presisi berbasis jam rekaman (audio VO `vo-demo-uat.wav` 141.12s).
 * Menunggu hingga waktu berjalan mencapai `targetSec` agar tiap adegan jatuh tepat
 * pada kalimat VO & caption terkait.
 */
async function waitUntilCue(page, recStartMs, targetSec, label) {
  const nowElapsed = (Date.now() - recStartMs) / 1000;
  const remainingMs = Math.round((targetSec - nowElapsed) * 1000);
  if (remainingMs > 20) {
    await page.waitForTimeout(remainingMs);
  }
  const actualSec = ((Date.now() - recStartMs) / 1000).toFixed(2);
  console.log(`[CUE] ${label.padEnd(32)} target=${targetSec.toFixed(2)}s | actual=${actualSec}s`);
}

async function smoothScrollToY(page, targetY, durationMs = 1000) {
  await page.evaluate(
    async ({ y, duration }) => {
      const startY = window.scrollY;
      const maxY = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
      const clampedY = Math.max(0, Math.min(y, maxY));
      const diff = clampedY - startY;
      if (Math.abs(diff) < 2) return;

      await new Promise((resolve) => {
        const t0 = performance.now();
        function frame(now) {
          const t = Math.min(1, (now - t0) / duration);
          const eased = t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
          window.scrollTo(0, startY + diff * eased);
          if (t < 1) requestAnimationFrame(frame);
          else resolve();
        }
        requestAnimationFrame(frame);
      });
    },
    { y: targetY, duration: durationMs }
  );
}

async function smoothScrollToSelector(page, selector, offsetTop = 24, durationMs = 850) {
  const y = await page.evaluate(
    ({ sel, offset }) => {
      const el = document.querySelector(sel);
      if (!el) return null;
      const rect = el.getBoundingClientRect();
      return Math.max(0, window.scrollY + rect.top - offset);
    },
    { sel: selector, offset: offsetTop }
  );
  if (y !== null) {
    await smoothScrollToY(page, y, durationMs);
  }
}

async function smoothScrollHorizontal(page, containerSelector, targetX, durationMs = 1800) {
  await page.evaluate(
    async ({ sel, x, duration }) => {
      const el = document.querySelector(sel);
      if (!el) return;
      const startX = el.scrollLeft;
      const maxX = Math.max(0, el.scrollWidth - el.clientWidth);
      const clampedX = x === 'end' ? maxX : Math.max(0, Math.min(x, maxX));
      const diff = clampedX - startX;
      if (Math.abs(diff) < 2) return;

      await new Promise((resolve) => {
        const t0 = performance.now();
        function frame(now) {
          const t = Math.min(1, (now - t0) / duration);
          const eased = t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
          el.scrollLeft = startX + diff * eased;
          if (t < 1) requestAnimationFrame(frame);
          else resolve();
        }
        requestAnimationFrame(frame);
      });
    },
    { sel: containerSelector, x: targetX, duration: durationMs }
  );
}

async function highlightElement(page, selector, durationMs = 1400) {
  await page.evaluate(
    ({ sel, ms }) => {
      const el = document.querySelector(sel);
      if (!el) return;
      const prevOutline = el.style.outline;
      const prevOffset = el.style.outlineOffset;
      const prevTransition = el.style.transition;
      el.style.transition = 'outline 0.2s ease';
      el.style.outline = '3px solid #f59e0b';
      el.style.outlineOffset = '3px';
      setTimeout(() => {
        el.style.outline = prevOutline;
        el.style.outlineOffset = prevOffset;
        el.style.transition = prevTransition;
      }, ms);
    },
    { sel: selector, ms: durationMs }
  );
}

/**
 * Menemukan 2 slot 2-jam (4 blok x 30 menit) yang kosong & dapat dipinjam Visitor (>= H+2, non-Minggu)
 * melalui konteks tanpa rekaman. Memprioritaskan PROG1 jam 13:00-15:00 agar 100% cocok dengan VO.
 */
async function findDemoSlots(browser) {
  const probeContext = await browser.newContext({
    baseURL: BASE_URL,
    viewport: { width: 1280, height: 720 },
    locale: 'id-ID',
    timezoneId: 'Asia/Jakarta',
  });
  const probePage = await probeContext.newPage();

  try {
    await loginAs(probePage, 'visitor');
    await probePage.goto('/');
    await probePage.waitForSelector('#scheduleWeekFilter', { state: 'visible' });
    await probePage.waitForSelector('#scheduleWeekFilter option', { state: 'attached' });

    const scheduleInfo = await probePage.evaluate(() => {
      const periodId = document.querySelector('#schedulePeriodFilter')?.value || '';
      const weekOptions = Array.from(document.querySelectorAll('#scheduleWeekFilter option')).map((opt) => ({
        value: opt.value,
        label: (opt.textContent || '').trim(),
        selected: opt.selected,
      }));
      const activeWeekOpt = weekOptions.find((w) => w.selected) || weekOptions[0];
      const holidayWeekOpt = weekOptions.find((w) => /libur|uts|uas/i.test(w.label));
      const roomOptions = Array.from(document.querySelectorAll('#scheduleRoomFilter option'))
        .filter((opt) => opt.value)
        .map((opt) => ({ id: opt.value, label: (opt.textContent || '').trim() }));

      return { periodId, weekOptions, activeWeekOpt, holidayWeekOpt, roomOptions };
    });

    const preferredPrimaryRooms = ['PROG1', 'PROG2', 'ADV1', 'ADV2', 'INT1', 'DB', 'MMD'];
    const preferredRescheduleRooms = ['INT2', 'INT1', 'MMD', 'ADV3', 'ADV4', 'ENT2', 'Network'];
    // Prioritaskan 13:00-15:00 (idx 12) agar cocok persis dengan narasi VO "Lab PROG1 jam 1 sampai 3 siang"
    const preferredStartIdxList = [12, 14, 4, 6, 10, 8, 16, 2, 18];

    const slotIdxToTime = (idx) => {
      const totalMinutes = 7 * 60 + idx * 30;
      const h = String(Math.floor(totalMinutes / 60)).padStart(2, '0');
      const m = String(totalMinutes % 60).padStart(2, '0');
      return `${h}:${m}`;
    };

    const weekCandidates = [];
    if (scheduleInfo.activeWeekOpt) {
      const activeIdx = scheduleInfo.weekOptions.findIndex((w) => w.value === scheduleInfo.activeWeekOpt.value);
      for (let i = Math.max(0, activeIdx); i < Math.min(scheduleInfo.weekOptions.length, activeIdx + 5); i++) {
        weekCandidates.push(scheduleInfo.weekOptions[i]);
      }
    }
    if (weekCandidates.length === 0) {
      weekCandidates.push(...scheduleInfo.weekOptions.slice(0, 4));
    }

    let primarySlot = null;
    let rescheduleSlot = null;

    for (const wk of weekCandidates) {
      if (primarySlot && rescheduleSlot) break;
      await probePage.locator('#scheduleWeekFilter').selectOption(wk.value);

      for (let dayNum = 1; dayNum <= 6; dayNum++) {
        if (primarySlot && rescheduleSlot) break;
        await probePage.locator('#scheduleDayFilter').selectOption(String(dayNum));
        await probePage.waitForTimeout(120);

        const isHoliday = await probePage.evaluate(() => {
          const badge = document.querySelector('#headerHolidayBadge');
          return Boolean(badge && !badge.classList.contains('d-none'));
        });
        if (isHoliday) continue;

        const bookableCells = await probePage.evaluate(() => {
          return Array.from(document.querySelectorAll('#scheduleGridTbody td.empty-slot[data-bookable="1"]')).map(
            (td) => ({
              roomId: td.dataset.roomId,
              date: td.dataset.date,
              slotIdx: Number(td.dataset.slotIdx),
            })
          );
        });
        if (bookableCells.length === 0) continue;

        const byRoom = new Map();
        for (const c of bookableCells) {
          if (!byRoom.has(c.roomId)) byRoom.set(c.roomId, { date: c.date, indices: new Set() });
          byRoom.get(c.roomId).indices.add(c.slotIdx);
        }

        const findBlockInRooms = (roomOrder, excludeRoomId = null) => {
          const allRoomIds = [...roomOrder, ...Array.from(byRoom.keys()).filter((r) => !roomOrder.includes(r))];
          for (const rId of allRoomIds) {
            if (excludeRoomId && rId === excludeRoomId) continue;
            const info = byRoom.get(rId);
            if (!info) continue;
            for (const startIdx of preferredStartIdxList) {
              if (
                info.indices.has(startIdx) &&
                info.indices.has(startIdx + 1) &&
                info.indices.has(startIdx + 2) &&
                info.indices.has(startIdx + 3)
              ) {
                const roomMeta = scheduleInfo.roomOptions.find((r) => r.id === rId);
                return {
                  periodId: scheduleInfo.periodId,
                  weekValue: wk.value,
                  weekLabel: wk.label,
                  dayValue: String(dayNum),
                  roomId: rId,
                  roomLabel: roomMeta ? roomMeta.label : rId,
                  date: info.date,
                  startIdx,
                  endIdx: startIdx + 3,
                  start: slotIdxToTime(startIdx),
                  end: slotIdxToTime(startIdx + 4),
                };
              }
            }
          }
          return null;
        };

        if (!primarySlot) {
          primarySlot = findBlockInRooms(preferredPrimaryRooms);
        }
        if (primarySlot && !rescheduleSlot) {
          rescheduleSlot = findBlockInRooms(preferredRescheduleRooms, primarySlot.roomId);
        }
      }
    }

    if (!primarySlot || !rescheduleSlot) {
      throw new Error(
        'Tidak ditemukan 2 slot kosong (2 jam, >= H+2, non-Minggu) pada periode aktif untuk perekaman demo UAT.'
      );
    }

    return {
      periodId: scheduleInfo.periodId,
      activeWeekOpt: scheduleInfo.activeWeekOpt,
      holidayWeekOpt: scheduleInfo.holidayWeekOpt || null,
      primarySlot,
      rescheduleSlot,
    };
  } finally {
    await probeContext.close();
  }
}

function decodeQuotedPrintable(input) {
  if (!input) return '';
  const cleaned = input.replace(/=\r?\n/g, '');
  const bytes = [];
  for (let i = 0; i < cleaned.length; i++) {
    if (cleaned[i] === '=' && /^[0-9A-Fa-f]{2}$/.test(cleaned.slice(i + 1, i + 3))) {
      bytes.push(parseInt(cleaned.slice(i + 1, i + 3), 16));
      i += 2;
    } else {
      bytes.push(cleaned.charCodeAt(i));
    }
  }
  return Buffer.from(bytes).toString('utf8');
}

function decodeMimeHeader(value) {
  if (!value) return '';
  return value.replace(/=\?utf-8\?([QB])\?([^?]+)\?=/gi, (_, enc, body) => {
    if (enc.toUpperCase() === 'B') {
      return Buffer.from(body, 'base64').toString('utf8');
    }
    return decodeQuotedPrintable(body.replace(/_/g, ' '));
  });
}

function readEmailsFromLaravelLog(startByteOffset) {
  if (!fs.existsSync(LARAVEL_LOG_PATH)) return [];
  const stat = fs.statSync(LARAVEL_LOG_PATH);
  if (stat.size <= startByteOffset) return [];

  const fd = fs.openSync(LARAVEL_LOG_PATH, 'r');
  try {
    const buf = Buffer.alloc(stat.size - startByteOffset);
    fs.readSync(fd, buf, 0, buf.length, startByteOffset);
    const chunk = buf.toString('utf8');

    const messages = [];
    const blocks = chunk.split(/(?=\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\] \w+\.DEBUG: From: )/);
    for (const block of blocks) {
      if (!block.includes('DEBUG: From: ')) continue;

      const tsMatch = block.match(/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]/);
      const fromMatch = block.match(/From:\s*([^\r\n]+)/);
      const toMatch = block.match(/\r?\nTo:\s*([^\r\n]+)/);
      const subjectMatch = block.match(/\r?\nSubject:\s*([^\r\n]+(?:\r?\n[ \t]+[^\r\n]+)*)/);

      const subjectRaw = subjectMatch ? subjectMatch[1].replace(/\r?\n[ \t]+/g, ' ').trim() : '(Tanpa Subjek)';
      const subject = decodeMimeHeader(subjectRaw);
      const from = decodeMimeHeader(fromMatch ? fromMatch[1].trim() : 'Lab GWM Lantai 8');
      const to = decodeMimeHeader(toMatch ? toMatch[1].trim() : '-');
      const timestamp = tsMatch ? tsMatch[1] : '';

      let htmlBody = '';
      const htmlPartMatch = block.match(
        /Content-Type:\s*text\/html[^\r\n]*\r?\nContent-Transfer-Encoding:\s*([^\r\n]+)\r?\n\r?\n([\s\S]*?)(?:\r?\n--[A-Za-z0-9_-]+--|\r?\n--[A-Za-z0-9_-]+\r?\n|$)/i
      );
      if (htmlPartMatch) {
        const encoding = htmlPartMatch[1].trim().toLowerCase();
        const rawHtml = htmlPartMatch[2].trim();
        htmlBody = encoding.includes('quoted-printable') ? decodeQuotedPrintable(rawHtml) : rawHtml;
      }

      let textBody = '';
      const textPartMatch = block.match(
        /Content-Type:\s*text\/plain[^\r\n]*\r?\nContent-Transfer-Encoding:\s*([^\r\n]+)\r?\n\r?\n([\s\S]*?)(?:\r?\n--[A-Za-z0-9_-]+)/i
      );
      if (textPartMatch) {
        const encoding = textPartMatch[1].trim().toLowerCase();
        const rawText = textPartMatch[2].trim();
        textBody = encoding.includes('quoted-printable') ? decodeQuotedPrintable(rawText) : rawText;
      }

      if (subject && (htmlBody || textBody)) {
        messages.push({ timestamp, from, to, subject, htmlBody, textBody });
      }
    }

    return messages.reverse();
  } finally {
    fs.closeSync(fd);
  }
}

function buildTemplateFallbackEmails(bookingId, slot) {
  const nowStr = new Date().toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' });
  const dateSlotStr = `${slot.date} (${slot.start} - ${slot.end})`;
  const wrapEmail = (greeting, lines, actionLabel) => `
    <div style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden;">
      <div style="background: #0d6efd; color: #ffffff; padding: 18px 24px; font-weight: 700; font-size: 16px;">
        Sistem Peminjaman Ruangan Lab GWM Lantai 8
      </div>
      <div style="padding: 24px; color: #1e293b; font-size: 14px; line-height: 1.6;">
        <p style="font-weight: 700; font-size: 16px; margin-top: 0;">${greeting}</p>
        ${lines.map((l) => `<p style="margin: 8px 0;">${l}</p>`).join('')}
        <div style="text-align: center; margin: 22px 0;">
          <span style="display: inline-block; background: #0d6efd; color: #fff; padding: 10px 22px; border-radius: 6px; font-weight: 600;">${actionLabel}</span>
        </div>
        <p style="color: #64748b; font-size: 12.5px; margin-bottom: 0;">Salam,<br>Sistem Peminjaman Ruangan Lab GWM Lantai 8</p>
      </div>
    </div>
  `;

  return [
    {
      timestamp: nowStr,
      from: 'Sistem Lab GWM Lantai 8 <noreply@lab-gwm.ac.id>',
      to: ACCOUNTS.visitor.email,
      subject: `Hasil Pengajuan Peminjaman Lab #${bookingId} - Diterima`,
      htmlBody: wrapEmail(
        `Halo ${DEMO_DATA.picName},`,
        [
          `Pengajuan peminjaman laboratorium Anda (ID: #${bookingId}) telah selesai diproses.`,
          '<strong>Status Keseluruhan:</strong> Diterima',
          `<strong>Catatan / Alasan:</strong> ${DEMO_DATA.kalabNote}`,
          '<strong>Detail per Ruangan:</strong>',
          `&bull; Ruangan ${slot.roomLabel} (${dateSlotStr}): <strong>Disetujui</strong>`,
        ],
        'Lihat Detail Peminjaman'
      ),
    },
    {
      timestamp: nowStr,
      from: 'Sistem Lab GWM Lantai 8 <noreply@lab-gwm.ac.id>',
      to: ACCOUNTS.kalab.email,
      subject: `Peminjaman Telah Disetujui Kaprodi - Menunggu Persetujuan Kalab #${bookingId}`,
      htmlBody: wrapEmail(
        'Yth. Kepala Laboratorium,',
        [
          'Pengajuan peminjaman laboratorium telah disetujui oleh Kepala Program Studi dan menunggu persetujuan Anda:',
          `<strong>Peminjam:</strong> ${DEMO_DATA.picName}`,
          `<strong>Tujuan:</strong> ${DEMO_DATA.purpose}`,
          `&bull; ${slot.roomId} (${dateSlotStr})`,
        ],
        'Tinjau Pengajuan'
      ),
    },
    {
      timestamp: nowStr,
      from: 'Sistem Lab GWM Lantai 8 <noreply@lab-gwm.ac.id>',
      to: ACCOUNTS.kaprodi.email,
      subject: `Pengajuan Peminjaman Lab Baru #${bookingId}`,
      htmlBody: wrapEmail(
        'Yth. Kepala Program Studi,',
        [
          'Ada pengajuan peminjaman laboratorium baru yang memerlukan persetujuan Anda:',
          `<strong>Peminjam:</strong> ${DEMO_DATA.picName}`,
          `<strong>Tujuan:</strong> ${DEMO_DATA.purpose}`,
          `&bull; ${slot.roomId} (${dateSlotStr})`,
        ],
        'Tinjau Pengajuan'
      ),
    },
    {
      timestamp: nowStr,
      from: 'Sistem Lab GWM Lantai 8 <noreply@lab-gwm.ac.id>',
      to: ACCOUNTS.visitor.email,
      subject: `Bukti Pengajuan Peminjaman Lab #${bookingId}`,
      htmlBody: wrapEmail(
        `Halo ${DEMO_DATA.picName},`,
        [
          'Pengajuan peminjaman laboratorium Anda telah berhasil terkirim ke sistem dan saat ini sedang menunggu proses persetujuan.',
          `<strong>Tujuan Kegiatan:</strong> ${DEMO_DATA.purpose}`,
          '<strong>Status Saat Ini:</strong> Menunggu Persetujuan Kaprodi (Tahap 1)',
          `&bull; ${slot.roomLabel} (${dateSlotStr})`,
        ],
        'Lihat Status Pengajuan'
      ),
    },
  ];
}

function renderLocalEmailInboxHtml(emails, sourceLabel) {
  const esc = (s) =>
    String(s || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');

  const safeJson = JSON.stringify(emails).replace(/</g, '\\u003c');

  return `<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Inbox Notifikasi Email - Lab GWM Lantai 8</title>
  <style>
    * { box-sizing: border-box; }
    body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f1f5f9; color: #0f172a; }
    .topbar { background: #1e293b; color: #fff; padding: 12px 22px; display: flex; align-items: center; justify-content: space-between; }
    .topbar .brand { font-weight: 700; font-size: 16px; display: flex; align-items: center; gap: 10px; }
    .topbar .pill { background: #0ea5e9; color: #0f172a; font-size: 11px; font-weight: 800; padding: 3px 10px; border-radius: 999px; }
    .topbar .source { font-size: 12px; color: #cbd5e1; }
    .layout { display: grid; grid-template-columns: 390px 1fr; height: calc(100vh - 50px); }
    .list-pane { background: #ffffff; border-right: 1px solid #cbd5e1; overflow-y: auto; }
    .list-header { padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-size: 12px; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.05em; background: #f8fafc; }
    .mail-item { padding: 13px 16px; border-bottom: 1px solid #e2e8f0; cursor: pointer; transition: background 0.15s ease; }
    .mail-item:hover { background: #f8fafc; }
    .mail-item.active { background: #eff6ff; border-left: 4px solid #2563eb; padding-left: 12px; }
    .mail-to { font-size: 11.5px; color: #2563eb; font-weight: 600; margin-bottom: 3px; }
    .mail-subj { font-size: 13.5px; font-weight: 700; color: #0f172a; margin-bottom: 4px; }
    .mail-time { font-size: 11px; color: #64748b; }
    .detail-pane { padding: 14px 22px 24px; overflow-y: auto; background: #f8fafc; }
    .detail-card { background: #ffffff; border: 1px solid #cbd5e1; border-radius: 10px; box-shadow: 0 4px 16px rgba(15, 23, 42, 0.06); overflow: hidden; }
    .detail-meta { padding: 12px 18px; border-bottom: 1px solid #e2e8f0; background: #ffffff; }
    .detail-subject { font-size: 16.5px; font-weight: 800; color: #0f172a; margin: 0 0 6px; }
    .meta-grid { display: grid; grid-template-columns: 72px 1fr; gap: 3px 10px; font-size: 12px; color: #475569; }
    .meta-label { font-weight: 600; color: #64748b; }
    .detail-body { padding: 10px 14px; background: #f8fafc; }
    iframe#emailBodyFrame { width: 100%; height: 470px; border: 0; background: #ffffff; border-radius: 6px; }
  </style>
</head>
<body>
  <div class="topbar">
    <div class="brand">
      <span>Inbox Pengujian Email Otomatis</span>
      <span class="pill">${emails.length} Email Masuk</span>
    </div>
    <div class="source">${esc(sourceLabel)}</div>
  </div>
  <div class="layout">
    <div class="list-pane">
      <div class="list-header">Kotak Masuk Notifikasi Sistem</div>
      <div id="emailList"></div>
    </div>
    <div class="detail-pane">
      <div class="detail-card">
        <div class="detail-meta">
          <h1 class="detail-subject" id="detailSubject">Pilih email untuk membaca isi notifikasi</h1>
          <div class="meta-grid">
            <div class="meta-label">Dari:</div><div id="detailFrom">-</div>
            <div class="meta-label">Kepada:</div><div id="detailTo">-</div>
            <div class="meta-label">Waktu:</div><div id="detailTime">-</div>
          </div>
        </div>
        <div class="detail-body" id="detailBodyWrap">
          <div style="text-align:center;color:#64748b;padding:48px 16px;">Klik salah satu pesan notifikasi di sisi kiri untuk meninjau isinya.</div>
        </div>
      </div>
    </div>
  </div>
  <script>
    const EMAILS = ${safeJson};
    const listEl = document.getElementById('emailList');

    function esc(v) {
      return String(v || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
    }

    function openEmail(idx) {
      const m = EMAILS[idx];
      if (!m) return;
      document.querySelectorAll('.mail-item').forEach((el, i) => {
        el.classList.toggle('active', i === idx);
      });
      document.getElementById('detailSubject').textContent = m.subject;
      document.getElementById('detailFrom').textContent = m.from;
      document.getElementById('detailTo').textContent = m.to;
      document.getElementById('detailTime').textContent = m.timestamp;

      const wrap = document.getElementById('detailBodyWrap');
      if (m.htmlBody) {
        wrap.innerHTML = '<iframe id="emailBodyFrame" sandbox="allow-same-origin"></iframe>';
        const frame = document.getElementById('emailBodyFrame');
        frame.srcdoc = m.htmlBody;
      } else {
        wrap.innerHTML = '<pre style="white-space:pre-wrap;font-family:inherit;margin:0;padding:12px;background:#fff;border-radius:6px;">' + esc(m.textBody) + '</pre>';
      }
    }

    EMAILS.forEach((m, idx) => {
      const item = document.createElement('div');
      item.className = 'mail-item';
      item.setAttribute('data-email-index', String(idx));
      item.innerHTML =
        '<div class="mail-to">Kepada: ' + esc(m.to) + '</div>' +
        '<div class="mail-subj">' + esc(m.subject) + '</div>' +
        '<div class="mail-time">' + esc(m.timestamp) + '</div>';
      item.addEventListener('click', () => openEmail(idx));
      listEl.appendChild(item);
    });
  </script>
</body>
</html>`;
}

async function isMailInboxReachable(url) {
  try {
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(), 1800);
    const resp = await fetch(url, { method: 'GET', signal: ctrl.signal });
    clearTimeout(timer);
    return resp.ok;
  } catch (_) {
    return false;
  }
}

async function showInlineAttachmentPreviewModal(page, attachmentUrl, fileName) {
  await page.evaluate(
    async ({ url, name }) => {
      const existing = document.getElementById('uatAttachmentPreviewModal');
      if (existing) existing.remove();

      let extractedLines = [];
      let sizeKb = '-';
      let mimeType = 'application/pdf';

      try {
        const resp = await fetch(url, { credentials: 'same-origin' });
        mimeType = resp.headers.get('content-type') || mimeType;
        const buf = await resp.arrayBuffer();
        sizeKb = `${(buf.byteLength / 1024).toFixed(1)} KB`;
        const rawText = new TextDecoder('latin1').decode(new Uint8Array(buf));
        const streamMatch = rawText.match(/BT[\s\S]*?ET/);
        if (streamMatch) {
          const re = /\/F(\d+)\s+(\d+)\s+Tf[\s\S]*?\(((?:\\.|[^\\)])*)\)\s*Tj/g;
          let m;
          while ((m = re.exec(streamMatch[0])) !== null) {
            const text = m[3].replace(/\\([()\\])/g, '$1');
            extractedLines.push({
              bold: m[1] === '2',
              size: Number(m[2]) || 10,
              text,
            });
          }
        }
      } catch (_) {}

      const esc = (s) =>
        String(s || '')
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;');

      const backdrop = document.createElement('div');
      backdrop.id = 'uatAttachmentPreviewModal';
      backdrop.style.cssText = [
        'position: fixed',
        'inset: 0',
        'z-index: 2147483000',
        'background: rgba(15, 23, 42, 0.72)',
        'display: flex',
        'align-items: center',
        'justify-content: center',
        'padding: 18px 28px 66px',
      ].join(';');

      const box = document.createElement('div');
      box.style.cssText = [
        'width: 780px',
        'max-width: 92vw',
        'height: 560px',
        'background: #e2e8f0',
        'border-radius: 12px',
        'overflow: hidden',
        'box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45)',
        'display: flex',
        'flex-direction: column',
      ].join(';');

      const header = document.createElement('div');
      header.style.cssText =
        'background:#1e293b;color:#fff;padding:10px 16px;display:flex;align-items:center;justify-content:space-between;font-size:13.5px;font-weight:700;';
      header.innerHTML = `<span>Pratinjau Lampiran: ${esc(name)}</span><span style="font-size:11.5px;color:#94a3b8;font-weight:500;">${esc(mimeType)} &bull; ${esc(sizeKb)}</span>`;

      const viewerBody = document.createElement('div');
      viewerBody.style.cssText =
        'flex:1;overflow-y:auto;padding:18px 28px;display:flex;justify-content:center;align-items:flex-start;';

      const paper = document.createElement('div');
      paper.style.cssText = [
        'width: 100%',
        'max-width: 640px',
        'background: #ffffff',
        'border: 1px solid #cbd5e1',
        'border-radius: 4px',
        'padding: 24px 34px',
        'box-shadow: 0 4px 18px rgba(15, 23, 42, 0.12)',
        'color: #0f172a',
        'font-family: "Times New Roman", Georgia, serif',
        'line-height: 1.46',
      ].join(';');

      if (extractedLines.length > 0) {
        paper.innerHTML = extractedLines
          .map((line, i) => {
            if (/^-{6,}$/.test(line.text.trim())) {
              return '<hr style="border:0;border-top:2px solid #0f172a;margin:8px 0 14px;">';
            }
            const fontPx = Math.max(12, Math.min(18, Math.round(line.size * 1.15)));
            const weight = line.bold ? 700 : 400;
            const align = i <= 3 ? 'center' : 'left';
            const mb = i === 3 ? '12px' : line.bold ? '6px' : '3px';
            return `<div style="font-size:${fontPx}px;font-weight:${weight};text-align:${align};margin-bottom:${mb};white-space:pre-wrap;">${esc(line.text)}</div>`;
          })
          .join('');
      } else {
        paper.innerHTML = `<div style="text-align:center;padding:40px 12px;color:#334155;">Dokumen PDF <strong>${esc(name)}</strong> berhasil dimuat dari server (${esc(sizeKb)}).</div>`;
      }

      viewerBody.appendChild(paper);
      box.appendChild(header);
      box.appendChild(viewerBody);
      backdrop.appendChild(box);
      document.body.appendChild(backdrop);
    },
    { url: attachmentUrl, name: fileName }
  );
}

async function closeInlineAttachmentPreviewModal(page) {
  await page.evaluate(() => {
    const el = document.getElementById('uatAttachmentPreviewModal');
    if (el) el.remove();
  });
}

test('Rekaman Video Demonstrasi UAT — Sistem Peminjaman Ruangan Lab GWM Lantai 8', async ({ browser }) => {
  ensureDemoPdfFixture();

  fs.mkdirSync(VIDEO_OUTPUT_DIR, { recursive: true });
  fs.rmSync(VIDEO_TMP_DIR, { recursive: true, force: true });
  fs.mkdirSync(VIDEO_TMP_DIR, { recursive: true });

  // 0. Pre-flight (TIDAK direkam): cari 2 slot kosong valid & catat offset log email
  const demoPlan = await findDemoSlots(browser);
  const { primarySlot, rescheduleSlot, activeWeekOpt, holidayWeekOpt } = demoPlan;
  const logStartOffset = fs.existsSync(LARAVEL_LOG_PATH) ? fs.statSync(LARAVEL_LOG_PATH).size : 0;

  // Buka konteks perekaman 1280x720 (HD) tanpa banner overlay besar agar layar bersih untuk caption kecil
  const context = await browser.newContext({
    baseURL: BASE_URL,
    viewport: { width: 1280, height: 720 },
    locale: 'id-ID',
    timezoneId: 'Asia/Jakarta',
    recordVideo: {
      dir: VIDEO_TMP_DIR,
      size: { width: 1280, height: 720 },
    },
  });

  const page = await context.newPage();
  const recStartMs = Date.now();
  const video = page.video();

  let createdBookingId = null;

  try {
    // =========================================================================
    // SKENARIO 1: TRANSPARANSI JADWAL & KETERSEDIAAN (RM 1) [00:00 – 00:28.5]
    // =========================================================================
    // [00:00–00:07.9] "Halo Bapak, Ibu... Lab Komputer GWM Lantai 8."
    await page.goto('/');
    await expect(page.locator('#scheduleGridTable')).toBeVisible();
    await waitUntilCue(page, recStartMs, 7.6, '1A-intro-denah-end');

    // [00:08.3–00:19.1] "Tanpa perlu login... periode aktif, kalender kuliah hingga pekan UTS, UAS, hari libur, warna prodi."
    await smoothScrollToSelector(page, '#schedulePeriodFilter', 32, 950);
    await highlightElement(page, '#scheduleWeekFilter', 1500);
    await waitUntilCue(page, recStartMs, 11.4, '1B-filter-show-holiday');

    if (holidayWeekOpt && activeWeekOpt && holidayWeekOpt.value !== activeWeekOpt.value) {
      await page.locator('#scheduleWeekFilter').selectOption(holidayWeekOpt.value);
      await waitUntilCue(page, recStartMs, 15.6, '1B-holiday-back-active');
      await page.locator('#scheduleWeekFilter').selectOption(activeWeekOpt.value);
    }
    await waitUntilCue(page, recStartMs, 18.8, '1B-prodi-legend-end');

    // [00:19.6–00:24.1] "Seluruh 13 ruang lab beserta kapasitasnya tampil transparan dalam satu grid."
    await smoothScrollToSelector(page, '.schedule-table-card', 16, 750);
    await smoothScrollHorizontal(page, '.schedule-scroll-container', 'end', 3300);
    await waitUntilCue(page, recStartMs, 24.1, '1C-13-rooms-end');

    // [00:24.5–00:28.5] "Slot kuliah yang terisi maupun slot kosong terlihat jelas secara real-time."
    await smoothScrollHorizontal(page, '.schedule-scroll-container', 0, 1400);
    await smoothScrollToY(page, 1020, 1200);
    await waitUntilCue(page, recStartMs, 28.5, '1D-realtime-slots-end');

    // =========================================================================
    // SKENARIO 2: PENGAJUAN PEMINJAMAN SATU PINTU (RM 2) [00:29.0 – 00:58.8]
    // =========================================================================
    // [00:29.0–00:34.3] "Sekarang mari kita lihat alur pengajuan satu pintu. Setelah login sebagai peminjam..."
    await loginAs(page, 'visitor');
    await page.goto('/');
    await expect(page.locator('#scheduleGridTable')).toBeVisible();
    await page.locator('#scheduleWeekFilter').selectOption(primarySlot.weekValue);
    await page.locator('#scheduleDayFilter').selectOption(primarySlot.dayValue);
    await smoothScrollToSelector(page, '.schedule-table-card', 16, 650);

    const startCellSel = `#scheduleGridTbody td.empty-slot[data-bookable="1"][data-room-id="${primarySlot.roomId}"][data-slot-idx="${primarySlot.startIdx}"]`;
    const endCellSel = `#scheduleGridTbody td.empty-slot[data-bookable="1"][data-room-id="${primarySlot.roomId}"][data-slot-idx="${primarySlot.endIdx}"]`;

    await page.evaluate((sel) => {
      const td = document.querySelector(sel);
      if (td) td.scrollIntoView({ behavior: 'instant', block: 'center', inline: 'center' });
    }, startCellSel);

    await waitUntilCue(page, recStartMs, 34.4, '2A-before-drag-slot');

    // [00:34.3–00:42.5] "kita cukup klik dan geser langsung pada slot kosong... misalnya di Lab PROG1 jam 1 sampai 3 siang, lalu klik Konfirmasi."
    const startCell = page.locator(startCellSel);
    const endCell = page.locator(endCellSel);
    await expect(startCell).toBeVisible();
    await expect(endCell).toBeVisible();

    const startBox = await startCell.boundingBox();
    const endBox = await endCell.boundingBox();
    if (!startBox || !endBox) {
      throw new Error('Bounding box sel slot kosong tidak ditemukan saat drag.');
    }

    await page.mouse.move(startBox.x + startBox.width / 2, startBox.y + startBox.height / 2);
    await page.mouse.down();
    await page.mouse.move(endBox.x + endBox.width / 2, endBox.y + endBox.height / 2, { steps: 12 });
    await page.mouse.up();

    await expect(page.locator('#bookingDragPopup.show')).toBeVisible();
    await waitUntilCue(page, recStartMs, 41.2, '2B-click-confirm-drag');

    await page.locator('#btnConfirmDragBooking').click();
    await expect(page).toHaveURL(/\/bookings\/create/);

    // [00:42.9–00:45.1] "Ruangan dan jam sudah terisi otomatis."
    await smoothScrollToSelector(page, '#slotsContainer', 90, 650);
    await waitUntilCue(page, recStartMs, 45.0, '2C-autofilled-slot-shown');

    // [00:45.3–00:50.0] "Kita tinggal melengkapi tujuan kegiatan, mengunggah surat permohonan dalam format PDF,"
    await smoothScrollToY(page, 0, 550);
    await page.locator('input[name="pic_name"]').fill(DEMO_DATA.picName);
    await page.locator('input[name="pic_phone"]').fill(DEMO_DATA.picPhone);
    await page.locator('textarea[name="purpose"]').fill(DEMO_DATA.purpose);
    await smoothScrollToSelector(page, '#attachments', 120, 500);
    await page.locator('#attachments').setInputFiles(DEMO_PDF_PATH);
    await expect(page.locator('#fileListPreview')).toContainText(DEMO_PDF_FILENAME);
    await waitUntilCue(page, recStartMs, 50.1, '2D-pdf-uploaded');

    // [00:50.3–00:54.3] "lalu memeriksa pratinjau yang langsung memvalidasi ketersediaan slot."
    await smoothScrollToSelector(page, '#previewSection', 60, 750);
    await expect(page.locator('#previewTablesContainer')).toContainText('Siap Diajukan');
    await expect(page.locator('#btnSubmit')).toBeEnabled();
    await waitUntilCue(page, recStartMs, 54.0, '2E-click-submit-booking');

    // [00:54.8–00:58.8] "Begitu dikirim, statusnya langsung tercatat sebagai Menunggu Kaprodi."
    await page.locator('#btnSubmit').click();
    await expect(page).toHaveURL(/\/bookings\/\d+/);
    const urlMatch = page.url().match(/\/bookings\/(\d+)/);
    createdBookingId = urlMatch ? urlMatch[1] : null;
    await expect(page.locator('.badge', { hasText: 'Menunggu Kaprodi' })).toBeVisible();
    await highlightElement(page, '.badge.text-bg-warning', 2200);
    await waitUntilCue(page, recStartMs, 58.6, '2F-menunggu-kaprodi-end');

    // =========================================================================
    // SKENARIO 3: PERSETUJUAN BERJENJANG KAPRODI KE KALAB (RM 2) [00:59.3 – 01:34.3]
    // =========================================================================
    // [00:59.4–01:05.8] "Masuk ke persetujuan berjenjang tahap pertama. Kaprodi melihat daftar antrean, membuka detail pengajuan,"
    await logout(page);
    await loginAs(page, 'kaprodi');
    await page.locator('aside.sidebar a[href$="/approvals"]').click();
    await expect(page.locator('#pendingBookingsTable')).toBeVisible();
    await waitUntilCue(page, recStartMs, 64.0, '3A-kaprodi-open-detail');

    const kaprodiRow = page.locator('#pendingBookingsTable tbody tr', { hasText: DEMO_DATA.purpose }).first();
    await expect(kaprodiRow).toBeVisible();
    await kaprodiRow.locator('a', { hasText: 'Detail & Proses' }).click();
    await expect(page).toHaveURL(/\/bookings\/\d+/);

    // [01:05.8–01:09.4] "dan meninjau langsung berkas surat permohonan sebelum menyetujuinya."
    const attachmentHref = await page
      .locator('a', { hasText: 'Buka / Pratinjau' })
      .first()
      .getAttribute('href');
    if (attachmentHref) {
      await showInlineAttachmentPreviewModal(page, attachmentHref, DEMO_PDF_FILENAME);
      await waitUntilCue(page, recStartMs, 69.3, '3A-close-pdf-preview');
      await closeInlineAttachmentPreviewModal(page);
    }

    // [01:09.9–01:13.9] "Dengan satu klik simpan, pengajuan otomatis diteruskan ke Kepala Lab."
    await smoothScrollToSelector(page, '#approvalChecklistForm', 70, 550);
    await page.locator('#approvalNotesInput').fill(DEMO_DATA.kaprodiNote);
    await page.locator('#btnSubmitChecklist').click();
    await expect(page).toHaveURL(/\/approvals/);
    await waitUntilCue(page, recStartMs, 73.7, '3A-kaprodi-saved-end');

    // [01:14.4–01:19.7] "Pada tahap kedua, Kepala Laboratorium menerima antrean tersebut lengkap dengan catatan Kaprodi."
    await logout(page);
    await loginAs(page, 'kalab');
    await page.locator('aside.sidebar a[href$="/approvals"]').click();
    await expect(page.locator('#pendingBookingsTable')).toBeVisible();
    await waitUntilCue(page, recStartMs, 79.0, '3B-kalab-open-detail');

    const kalabRow = page.locator('#pendingBookingsTable tbody tr', { hasText: DEMO_DATA.purpose }).first();
    await expect(kalabRow).toBeVisible();
    await kalabRow.locator('a', { hasText: 'Detail & Proses' }).click();
    await expect(page).toHaveURL(/\/bookings\/\d+/);
    await expect(page.locator('.badge', { hasText: 'Menunggu Kalab' })).toBeVisible();

    // [01:20.1–01:24.7] "Kepala Lab dapat menambahkan catatan koordinasi teknis, lalu mengesahkan peminjaman."
    await smoothScrollToSelector(page, '#approvalChecklistForm', 70, 600);
    await page.locator('#approvalNotesInput').fill(DEMO_DATA.kalabNote);
    await waitUntilCue(page, recStartMs, 83.2, '3B-kalab-submit');
    await page.locator('#btnSubmitChecklist').click();
    await expect(page).toHaveURL(/\/approvals/);

    // [01:25.1–01:34.3] "Hasilnya instan: jadwal yang baru disetujui langsung muncul sebagai blok biru muda di tabel utama, sehingga otomatis mencegah terjadinya jadwal bentrok."
    await page.goto('/');
    await expect(page.locator('#scheduleGridTable')).toBeVisible();
    await page.locator('#scheduleWeekFilter').selectOption(primarySlot.weekValue);
    await page.locator('#scheduleDayFilter').selectOption(primarySlot.dayValue);
    await smoothScrollToSelector(page, '.schedule-table-card', 16, 600);

    const approvedCell = page.locator('#scheduleGridTbody td', { hasText: DEMO_DATA.picName }).first();
    await expect(approvedCell).toBeVisible();
    await approvedCell.evaluate((td) => {
      td.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' });
      td.style.outline = '3px solid #2563eb';
      td.style.outlineOffset = '-3px';
    });
    await waitUntilCue(page, recStartMs, 94.3, '3C-approved-on-grid-end');

    // =========================================================================
    // SKENARIO 4: NOTIFIKASI EMAIL OTOMATIS (RM 3) [01:34.8 – 01:48.9]
    // =========================================================================
    // [01:34.8–01:40.8] "Di setiap tahap, sistem juga mengirim notifikasi email otomatis ke peminjam, Kaprodi, dan Kepala Lab."
    const mailInboxLive = await isMailInboxReachable(MAIL_INBOX_URL);
    if (mailInboxLive) {
      await page.goto(MAIL_INBOX_URL, { waitUntil: 'domcontentloaded' });
      await waitUntilCue(page, recStartMs, 100.8, '4A-click-mailpit-item');
      const firstInboxItem = page.locator('a.message, .messages .message, .msglist-message, table tbody tr').first();
      if ((await firstInboxItem.count()) > 0 && (await firstInboxItem.isVisible())) {
        await firstInboxItem.click();
      }
      await waitUntilCue(page, recStartMs, 108.8, '4B-mailpit-detail-end');
    } else {
      const capturedEmails = readEmailsFromLaravelLog(logStartOffset);
      const emailsToDisplay =
        capturedEmails.length > 0
          ? capturedEmails
          : buildTemplateFallbackEmails(createdBookingId || '1', primarySlot);
      const sourceLabel =
        capturedEmails.length > 0
          ? 'Sumber: Email Notifikasi Asli Laravel (storage/logs/laravel.log)'
          : 'Sumber: Pratinjau Templat Email Laravel (Konfigurasikan MAIL_INBOX_URL untuk Mailpit lokal)';

      await page.setContent(renderLocalEmailInboxHtml(emailsToDisplay, sourceLabel), {
        waitUntil: 'domcontentloaded',
      });
      await waitUntilCue(page, recStartMs, 100.8, '4A-open-final-email');

      // [01:41.1–01:48.9] "Isi email memuat status terbaru, detail ruangan, beserta catatan keputusan. Jadi tidak perlu lagi bolak-balik menanyakan status."
      const finalEmailRow = page.locator('.mail-item', { hasText: /Hasil Pengajuan|Diterima/i }).first();
      if ((await finalEmailRow.count()) > 0) {
        await finalEmailRow.click();
      } else {
        await page.locator('.mail-item').first().click();
      }
      await waitUntilCue(page, recStartMs, 108.8, '4B-email-detail-end');
    }

    // =========================================================================
    // SKENARIO 5: RIWAYAT, PERUBAHAN JADWAL & LOG AKTIVITAS (RM 3) [01:49.3 – 02:21.1]
    // =========================================================================
    // [01:49.3–01:55.9] "Peminjam juga bisa memantau seluruh riwayat pada periode aktif, lengkap dengan tanggal pengajuan dan catatan keputusan."
    await page.goto('/');
    await logout(page);
    await loginAs(page, 'visitor');
    await page.locator('aside.sidebar a[href$="/bookings"]').click();
    await expect(page.locator('#bookingsTable')).toBeVisible();
    await highlightElement(page, '#bookingPeriodFilter', 1500);
    await waitUntilCue(page, recStartMs, 113.5, '5A-open-history-detail');

    const historyRow = page.locator('#bookingsTable tbody tr', { hasText: DEMO_DATA.purpose }).first();
    await expect(historyRow).toBeVisible();
    await historyRow.locator('a', { hasText: 'Detail' }).click();
    await expect(page).toHaveURL(/\/bookings\/\d+/);
    await expect(page.locator('.badge', { hasText: 'Diterima' })).toBeVisible();
    await waitUntilCue(page, recStartMs, 116.2, '5A-history-detail-end');

    // [01:56.5–02:05.6] "Jika ada perubahan rencana, tersedia fitur ubah jadwal atau pindah ruangan, yang langsung menuju persetujuan Kepala Lab tanpa mengulang dari awal."
    await smoothScrollToSelector(page, 'a[href$="/change"]', 220, 500);
    await page.locator('a[href$="/change"]').click();
    await expect(page).toHaveURL(/\/bookings\/\d+\/change/);

    await page.locator('textarea[name="notes"]').fill(DEMO_DATA.rescheduleReason);
    await smoothScrollToSelector(page, '#slotsContainer', 80, 500);

    const changeSlotItem = page.locator('.slot-item').first();
    await changeSlotItem.locator('.room-select').selectOption(rescheduleSlot.roomId);
    await Promise.all([
      page.waitForResponse(
        (resp) => resp.url().includes('/availability') && resp.status() === 200,
        { timeout: 10000 }
      ),
      changeSlotItem.locator('.date-input').fill(rescheduleSlot.date),
    ]);

    const changeStartSelect = changeSlotItem.locator('.start-time-select');
    const changeEndSelect = changeSlotItem.locator('.end-time-select');
    await expect(changeStartSelect).toBeEnabled({ timeout: 10000 });
    await changeStartSelect.selectOption(rescheduleSlot.start);
    await expect(changeEndSelect).toBeEnabled({ timeout: 10000 });
    await changeEndSelect.selectOption(rescheduleSlot.end);

    await smoothScrollToSelector(page, '#previewSection', 60, 500);
    await expect(page.locator('#previewTablesContainer')).toContainText('Jadwal Pengganti');
    await page.locator('#changeForm button[type="submit"]').click();
    await expect(page).toHaveURL(/\/bookings\/\d+/);
    await expect(page.locator('.badge', { hasText: 'Menunggu Kalab' })).toBeVisible();
    await highlightElement(page, '.badge.text-bg-primary', 2000);
    await waitUntilCue(page, recStartMs, 125.7, '5B-reschedule-menunggu-kalab-end');

    // [02:06.2–02:21.1] "Terakhir, seluruh rangkaian aksi... terekam rapi di Log Audit untuk transparansi dan akuntabilitas penuh. Terima kasih, dan selamat mengisi kuesioner evaluasi!"
    await logout(page);
    await loginAs(page, 'kalab');
    await page.locator('aside.sidebar a[href$="/logs"]').click();
    await expect(page.locator('#logsTable')).toBeVisible();
    await waitUntilCue(page, recStartMs, 134.5, '5C-logs-scroll');
    await smoothScrollToY(page, 220, 1200);
    await waitUntilCue(page, recStartMs, 141.4, '5C-outro-end');
  } finally {
    await context.close();
  }

  if (video) {
    const recordedPath = await video.path();
    if (recordedPath && fs.existsSync(recordedPath)) {
      if (fs.existsSync(VIDEO_FINAL_PATH)) {
        fs.unlinkSync(VIDEO_FINAL_PATH);
      }
      fs.copyFileSync(recordedPath, VIDEO_FINAL_PATH);
    }
  }
  fs.rmSync(VIDEO_TMP_DIR, { recursive: true, force: true });

  expect(fs.existsSync(VIDEO_FINAL_PATH)).toBeTruthy();
  const stat = fs.statSync(VIDEO_FINAL_PATH);
  expect(stat.size).toBeGreaterThan(50 * 1024);
  console.log(`\n[DEMO UAT] Video bersih (sinkron VO) tersimpan: ${VIDEO_FINAL_PATH} (${(stat.size / (1024 * 1024)).toFixed(2)} MB)\n`);
});
