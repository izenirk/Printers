/**
 * Уровень тонера Brother — веб-интерфейс. Работает безотказно при повторных вызовах.
 * Вызов: node get_toner_brother.js <ip> [username] [password]
 * Вывод: одна строка JSON — { "toner": "45%", "pages_printed": 12345 } или { "toner": null, "error": "..." }
 */

import path from 'path';
import fs from 'fs';
import os from 'os';
import { fileURLToPath } from 'url';
import puppeteer from 'puppeteer';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

const fallbackTmp = path.join(__dirname, '..', 'storage', 'app', 'puppeteer_tmp');
try { fs.mkdirSync(fallbackTmp, { recursive: true }); } catch (_) {}

// При запуске из PHP на Windows TEMP/TMP могут быть undefined или строка "undefined" → mkdtemp падает
function getValidTmp() {
  const t = process.env.TEMP || process.env.TMP || '';
  if (t && t !== 'undefined' && t.length > 2) {
    try {
      if (fs.existsSync(t)) return t;
      fs.mkdirSync(t, { recursive: true });
      return t;
    } catch (_) {}
  }
  return fallbackTmp;
}
const safeTmp = getValidTmp();
process.env.TEMP = safeTmp;
process.env.TMP = safeTmp;

const lockPath = path.join(fallbackTmp, 'brother_toner.lock');
const LOCK_STALE_MS = 120000;  // блокировка старше 2 мин считаем мёртвой
const LOCK_WAIT_MS = 85000;
const LOCK_RETRY_MS = 500;
const BROWSER_CLOSE_TIMEOUT_MS = 6000;

function sleep(ms) {
  return new Promise((r) => setTimeout(r, ms));
}

function releaseLock() {
  try { fs.unlinkSync(lockPath); } catch (_) {}
}

function isLockStale() {
  try {
    const stat = fs.statSync(lockPath);
    return Date.now() - stat.mtimeMs > LOCK_STALE_MS;
  } catch (_) {
    return true;
  }
}

async function acquireLock() {
  const deadline = Date.now() + LOCK_WAIT_MS;
  let attempts = 0;
  while (true) {
    if (isLockStale()) {
      releaseLock();
    }
    try {
      fs.writeFileSync(lockPath, String(process.pid), { flag: 'wx' });
      return;
    } catch (e) {
      if (e.code !== 'EEXIST') throw e;
      if (Date.now() > deadline) {
        throw new Error('Другой запрос тонера выполняется. Подождите и повторите.');
      }
    }
    attempts++;
    await sleep(Math.min(LOCK_RETRY_MS, deadline - Date.now()));
  }
}

async function closeBrowser(browser, userDataDir) {
  try {
    await Promise.race([
      browser.close(),
      sleep(BROWSER_CLOSE_TIMEOUT_MS)
    ]);
  } catch (_) {}
  try {
    if (userDataDir) fs.rmSync(userDataDir, { recursive: true, force: true });
  } catch (_) {}
}

function out(obj) {
  console.log(JSON.stringify(obj));
}

// --- main

const printer_ip = (process.argv[2] || '').trim();
const username = (process.argv[3] || '').trim();
const password = (process.argv[4] || '').trim();

if (!printer_ip) {
  out({ toner: null, error: 'Не указан IP' });
  process.exit(1);
}

const urls = [
  `http://${printer_ip}/home/status.html`,
  `http://${printer_ip}/general/status.html`,
  `http://${printer_ip}/general/information.html`
];

(async () => {
  await acquireLock();

  const userDataDir = fs.mkdtempSync(path.join(safeTmp, 'pup-brother-'));
  let browser = null;

  try {

    browser = await puppeteer.launch({
      headless: true,
      userDataDir,
      args: [
        '--no-sandbox',
        '--disable-setuid-sandbox',
        '--disable-dev-shm-usage',
        '--ignore-certificate-errors',
        '--disable-gpu',
        '--no-first-run'
      ],
      ignoreHTTPSErrors: true
    });

    const page = await browser.newPage();
    if (username) await page.authenticate({ username, password });

    let toner = null;
    let pagesPrinted = null;
    let lastError = null;

    for (const url of urls) {
      try {
        await page.goto(url, { waitUntil: 'networkidle2', timeout: 10000 });

        const snapshot = await page.evaluate(() => {
          const el = document.querySelector('img.tonerremain[alt="Black"]');
          let tonerValue = null;
          if (el) {
            const currentHeight = el.height;
            const maxHeight = 50;
            let percent = Math.round((currentHeight / maxHeight) * 100);
            percent = Math.min(Math.max(percent, 0), 100);
            tonerValue = percent + '%';
          }

          const text = (document.body?.innerText || '').replace(/\s+/g, ' ');
          const patterns = [
            /page\s*counter\s*:\s*(\d+)/i,
            /page\s*counter\s*[:：]?\s*([\d\s]+)/i,
            /total\s*(?:pages?|impressions?)\s*:\s*(\d+)/i,
            /сч[её]тчик\s*страниц\s*:\s*(\d+)/iu,
            /всего\s*страниц\s*:\s*(\d+)/iu
          ];
          let pages = null;
          for (const re of patterns) {
            const m = text.match(re);
            if (m) {
              const digits = m[1].replace(/\D/g, '');
              if (digits) {
                pages = parseInt(digits, 10);
                break;
              }
            }
          }
          if (pages === null) {
            const labels = /page\s*counter|total\s*pages?|сч[её]тчик\s*страниц/i;
            for (const node of document.querySelectorAll('td, th, dt, dd, span, label, div')) {
              const label = (node.textContent || '').trim();
              if (!labels.test(label) || label.length > 80) continue;
              const sibling = node.nextElementSibling;
              const raw = (sibling?.textContent || label).replace(/\D/g, '');
              if (raw) {
                pages = parseInt(raw, 10);
                break;
              }
            }
          }

          return { toner: tonerValue, pages_printed: pages };
        });

        if (pagesPrinted === null && snapshot.pages_printed !== null) {
          pagesPrinted = snapshot.pages_printed;
        }
        if (toner === null && snapshot.toner !== null) {
          toner = snapshot.toner;
        }

        if (toner !== null) break;
      } catch (err) {
        lastError = err.message;
      }
    }

    await closeBrowser(browser, userDataDir);
    browser = null;
    releaseLock();

    if (toner !== null) {
      const payload = { toner };
      if (pagesPrinted !== null) payload.pages_printed = pagesPrinted;
      out(payload);
    } else {
      out({ toner: null, pages_printed: pagesPrinted, error: lastError || 'Тонер не найден' });
    }
  } catch (err) {
    if (browser) await closeBrowser(browser, userDataDir);
    releaseLock();
    out({ toner: null, error: err.message || 'Ошибка выполнения' });
    process.exit(1);
  }
})().catch((err) => {
  releaseLock();
  out({ toner: null, error: err.message || 'Ошибка выполнения' });
  process.exit(1);
});
