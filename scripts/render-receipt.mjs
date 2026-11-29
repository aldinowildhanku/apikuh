import fs from 'fs';
import puppeteer from 'puppeteer';

const args = process.argv.slice(2);
const htmlPath = args[0];
const outPath = args[1];
const format = args[2] || 'png'; // 'png' | 'pdf'

if (!htmlPath || !outPath) {
  console.error('Usage: node render-receipt.mjs <htmlPath> <outPath> <png|pdf>');
  process.exit(1);
}

const html = fs.readFileSync(htmlPath, 'utf8');

const browser = await puppeteer.launch({
  headless: true,
  args: ['--no-sandbox', '--disable-setuid-sandbox'],
});

try {
  const page = await browser.newPage();
  // 302px = 80mm pada 96 DPI
  await page.setViewport({ width: 302, height: 100, deviceScaleFactor: 2 });
  await page.setContent(html, { waitUntil: 'domcontentloaded', timeout: 0 });

  const bodyHeight = await page.evaluate(() => document.body.scrollHeight);

  if (format === 'pdf') {
    await page.pdf({
      path: outPath,
      width: '80mm',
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
  await browser.close();
}