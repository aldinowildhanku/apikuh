import fs from 'fs';
import os from 'os';
import path from 'path';
import puppeteer from 'puppeteer';

const args = process.argv.slice(2);
const htmlPath = args[0];
const outPath = args[1];
const format = args[2] || 'png'; // 'png' | 'pdf'
const paperWidth = args[3] || '80mm'; // '80mm' | '50mm'

if (!htmlPath || !outPath) {
  console.error('Usage: node render-receipt.mjs <htmlPath> <outPath> <png|pdf> <80mm|50mm>');
  process.exit(1);
}

const mmValue = parseFloat(String(paperWidth).replace(/[^0-9.]/g, '')) || 80;
const viewportWidth = Math.max(120, Math.round((mmValue / 25.4) * 96));

const html = fs.readFileSync(htmlPath, 'utf8');
const userDataDir = fs.mkdtempSync(path.join(os.tmpdir(), 'pptr-profile-'));

const browser = await puppeteer.launch({
  headless: true,
  userDataDir,
  timeout: 30000,
  protocolTimeout: 30000,
  args: [
    '--no-sandbox',
    '--disable-setuid-sandbox',
    '--disable-dev-shm-usage',
  ],
});

try {
  const page = await browser.newPage();
  await page.setViewport({ width: viewportWidth, height: 100, deviceScaleFactor: 2 });
  await page.setContent(html, { waitUntil: 'domcontentloaded', timeout: 15000 });

  const bodyHeight = await page.evaluate(() => document.body.scrollHeight);

  if (format === 'pdf') {
    await page.pdf({
      path: outPath,
      width: `${mmValue}mm`,
      height: `${bodyHeight}px`,
      printBackground: true,
      pageRanges: '1',
    });
  } else {
    await page.screenshot({
      path: outPath,
      type: 'png',
      fullPage: true,
    });
  }
} finally {
  await browser.close().catch(() => {});
  fs.rmSync(userDataDir, { recursive: true, force: true });
}