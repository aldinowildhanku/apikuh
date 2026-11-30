<?php

namespace App\Http\Controllers;

use App\Models\Receipt;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

class ReceiptGeneratorController extends Controller
{
    private const THEMES = [
        0 => [
            'name' => 'Klasik POS Dot-Matrix',
            'bg' => '#ffffff',
            'text' => '#111111',
            'muted' => '#333333',
            'accent' => '#111111',
            'font' => "'Courier New', Courier, monospace",
            'divider' => '1px dashed #222222',
            'double' => '2px double #222222',
            'summary_bg' => 'transparent',
        ],
        1 => [
            'name' => 'Cloud POS Modern Clean',
            'bg' => '#ffffff',
            'text' => '#1f2937',
            'muted' => '#4b5563',
            'accent' => '#111827',
            'font' => 'Arial, Helvetica, sans-serif',
            'divider' => '1px solid #d1d5db',
            'double' => '2px solid #111827',
            'summary_bg' => '#f3f4f6',
        ],
        2 => [
            'name' => 'Thermal Krem / Gading',
            'bg' => '#fdfaf2',
            'text' => '#292218',
            'muted' => '#5c4d36',
            'accent' => '#3b3122',
            'font' => "'Courier New', Courier, monospace",
            'divider' => '1px dashed #5c4d36',
            'double' => '2px solid #3b3122',
            'summary_bg' => '#f7f1e1',
        ],
        3 => [
            'name' => 'Modern Bistro Dark Header',
            'bg' => '#ffffff',
            'text' => '#18181b',
            'muted' => '#52525b',
            'accent' => '#18181b',
            'font' => "'Trebuchet MS', sans-serif",
            'divider' => '1px dashed #71717a',
            'double' => '2px solid #18181b',
            'summary_bg' => '#f4f4f5',
        ],
        4 => [
            'name' => 'Thermal Ice-Blue POS',
            'bg' => '#f4f9fd',
            'text' => '#0f2942',
            'muted' => '#334155',
            'accent' => '#1e3a8a',
            'font' => 'Verdana, Geneva, sans-serif',
            'divider' => '1px dotted #64748b',
            'double' => '2px solid #1d4ed8',
            'summary_bg' => '#e6f0fa',
        ],
        5 => [
            'name' => 'Mesin Kasir Rata Kiri',
            'bg' => '#ffffff',
            'text' => '#1a1a1a',
            'muted' => '#404040',
            'accent' => '#000000',
            'font' => "'Lucida Console', Monaco, monospace",
            'divider' => '1px dashed #333333',
            'double' => '2px dashed #000000',
            'summary_bg' => 'transparent',
        ],
        6 => [
            'name' => 'Thermal Mint Fresh',
            'bg' => '#f3faf6',
            'text' => '#143625',
            'muted' => '#2d5a43',
            'accent' => '#166534',
            'font' => 'Tahoma, Geneva, sans-serif',
            'divider' => '1px dashed #4d7c63',
            'double' => '2px solid #166534',
            'summary_bg' => '#e2f3ea',
        ],
        7 => [
            'name' => 'Thermal Canary Kuning',
            'bg' => '#fefce8',
            'text' => '#3b2f0b',
            'muted' => '#665214',
            'accent' => '#713f12',
            'font' => "'Courier New', Courier, monospace",
            'divider' => '1px dotted #713f12',
            'double' => '2px double #713f12',
            'summary_bg' => '#fef9c3',
        ],
        8 => [
            'name' => 'Slate Minimalist POS',
            'bg' => '#ffffff',
            'text' => '#0f172a',
            'muted' => '#475569',
            'accent' => '#334155',
            'font' => "'Segoe UI', Tahoma, sans-serif",
            'divider' => '1px solid #cbd5e1',
            'double' => '2px solid #334155',
            'summary_bg' => '#f8fafc',
        ],
        9 => [
            'name' => 'Classic Maroon Thermal',
            'bg' => '#fffafa',
            'text' => '#3b1219',
            'muted' => '#6e2b37',
            'accent' => '#881337',
            'font' => "'Courier New', Courier, monospace",
            'divider' => '1px dashed #9f1239',
            'double' => '2px solid #881337',
            'summary_bg' => '#ffe4e6',
        ],
    ];

    public function templates()
    {
        $list = [];
        foreach (self::THEMES as $id => $theme) {
            $list[] = [
                'id' => $id,
                'name' => $theme['name'],
            ];
        }

        return response()->json([
            'status' => 'ok',
            'paper_widths' => ['80mm', '50mm'],
            'templates' => $list,
        ]);
    }

    public function generateBatch(Request $request)
    {
        $validated = $request->validate([
            'export_format' => 'nullable|in:json,pdf,png',
            'save_history' => 'nullable|boolean',
            'receipts' => 'required|array|min:1|max:50',
            'receipts.*.type' => 'required|in:resto,non_resto',
            'receipts.*.paper_width' => 'nullable|in:80mm,50mm',
            'receipts.*.theme_id' => 'nullable|integer|min:0|max:9',
            'receipts.*.store_name' => 'required|string|max:150',
            'receipts.*.store_address' => 'required|string|max:255',
            'receipts.*.store_phone' => 'nullable|string|max:50',
            'receipts.*.cashier_name' => 'required|string|max:50',
            'receipts.*.date' => 'required|date',
            'receipts.*.time' => 'nullable|string|max:10',
            'receipts.*.table_number' => 'nullable|string|max:20',
            'receipts.*.include_tax' => 'nullable|boolean',
            'receipts.*.items' => 'required|array|min:1',
            'receipts.*.items.*.name' => 'required|string|max:150',
            'receipts.*.items.*.qty' => 'required|numeric|min:0.01',
            'receipts.*.items.*.unit' => 'required|string|max:30',
            'receipts.*.items.*.price' => 'required|numeric|min:0',
        ]);

        $exportFormat = $validated['export_format'] ?? 'json';
        $saveHistory = (bool) ($validated['save_history'] ?? false);
        $results = [];

        foreach ($validated['receipts'] as $index => $input) {
            $type = $input['type'];
            $paperWidth = $input['paper_width'] ?? '80mm';
            $themeId = (int) ($input['theme_id'] ?? 0);
            $theme = self::THEMES[$themeId] ?? self::THEMES[0];

            $dateCarbon = Carbon::parse($input['date']);
            $timeFormatted = !empty($input['time']) ? trim($input['time']) : now()->format('H:i');

            $receiptNumber = $this->generateReceiptNumber($input['store_name'], $dateCarbon, $index);
            $tableNumber = $type === 'resto' ? ($input['table_number'] ?? null) : null;
            $includeTax = $type === 'resto' ? (bool) ($input['include_tax'] ?? false) : false;

            $itemsDetail = [];
            $subtotal = 0;

            foreach ($input['items'] as $item) {
                $qty = (float) $item['qty'];
                $price = (float) $item['price'];
                $lineTotal = (int) round($qty * $price);
                $subtotal += $lineTotal;

                $itemsDetail[] = [
                    'name' => trim($item['name']),
                    'qty' => $qty,
                    'unit' => trim($item['unit']),
                    'price' => (int) round($price),
                    'price_formatted' => $this->formatRupiah($price),
                    'total' => $lineTotal,
                    'total_formatted' => $this->formatRupiah($lineTotal),
                ];
            }

            $taxAmount = $includeTax ? (int) round($subtotal * 0.10) : 0;
            $grandTotal = $subtotal + $taxAmount;
            $cashierName = strtoupper(trim($input['cashier_name']));

            $recordData = [
                'uuid' => (string) Str::uuid(),
                'receipt_number' => $receiptNumber,
                'type' => $type,
                'paper_width' => $paperWidth,
                'theme_id' => $themeId,
                'store_name' => trim($input['store_name']),
                'store_address' => trim($input['store_address']),
                'store_phone' => $input['store_phone'] ?? '-',
                'receipt_date' => $dateCarbon->format('Y-m-d'),
                'receipt_time' => $timeFormatted,
                'table_number' => $tableNumber,
                'cashier_name' => $cashierName,
                'items' => $itemsDetail,
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
            ];

            if ($saveHistory) {
                Receipt::create($recordData);
            }

            $html = $this->renderThermalHtml($recordData, $theme, $paperWidth);

            $results[] = [
                'index' => $index,
                'uuid' => $recordData['uuid'],
                'receipt_number' => $receiptNumber,
                'type' => $type,
                'paper_width' => $paperWidth,
                'theme_id' => $themeId,
                'theme_name' => $theme['name'],
                'table_number' => $tableNumber,
                'cashier_name' => $cashierName,
                'subtotal' => $subtotal,
                'subtotal_formatted' => $this->formatRupiah($subtotal),
                'tax_amount' => $taxAmount,
                'tax_formatted' => $this->formatRupiah($taxAmount),
                'grand_total' => $grandTotal,
                'grand_total_formatted' => $this->formatRupiah($grandTotal),
                'items' => $itemsDetail,
                'html' => $html,
            ];
        }

        if ($exportFormat === 'pdf' || $exportFormat === 'png') {
            $extension = $exportFormat === 'pdf' ? 'pdf' : 'png';
            $mimeType = $exportFormat === 'pdf' ? 'application/pdf' : 'image/png';

            if (count($results) === 1) {
                $binary = $this->renderBinaryWithPuppeteer(
                    $results[0]['html'],
                    $extension,
                    $results[0]['paper_width']
                );
                $filename = $results[0]['receipt_number'] . '.' . $extension;

                return response($binary, 200, [
                    'Content-Type' => $mimeType,
                    'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                ]);
            }

            $files = [];
            foreach ($results as $item) {
                $binary = $this->renderBinaryWithPuppeteer(
                    $item['html'],
                    $extension,
                    $item['paper_width']
                );
                $encoded = base64_encode($binary);

                $fileEntry = [
                    'index' => $item['index'],
                    'uuid' => $item['uuid'],
                    'receipt_number' => $item['receipt_number'],
                    'paper_width' => $item['paper_width'],
                    'filename' => $item['receipt_number'] . '.' . $extension,
                    'base64' => $encoded,
                ];

                if ($exportFormat === 'pdf') {
                    $fileEntry['pdf_base64'] = $encoded;
                } else {
                    $fileEntry['png_base64'] = $encoded;
                }

                $files[] = $fileEntry;
            }

            return response()->json([
                'status' => 'ok',
                'format' => $exportFormat,
                'count' => count($files),
                'files' => $files,
            ], 200);
        }

        return response()->json([
            'status' => 'ok',
            'format' => 'json',
            'count' => count($results),
            'saved_to_db' => $saveHistory,
            'receipts' => $results,
        ], 200);
    }

    private function renderBinaryWithPuppeteer(string $html, string $format, string $paperWidth = '80mm'): string
    {
        $tempDir = storage_path('app/temp-receipts');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $id = (string) Str::uuid();
        $htmlFile = $tempDir . DIRECTORY_SEPARATOR . $id . '.html';
        $outFile = $tempDir . DIRECTORY_SEPARATOR . $id . '.' . $format;

        file_put_contents($htmlFile, $html);

        try {
            $scriptPath = base_path('scripts/render-receipt.mjs');
            $nodeBinary = $this->resolveNodeBinary();

            $result = Process::timeout(60)->run([
                $nodeBinary,
                $scriptPath,
                $htmlFile,
                $outFile,
                $format,
                $paperWidth,
            ]);

            if (!$result->successful() || !file_exists($outFile)) {
                throw new \RuntimeException('Puppeteer gagal merender nota: ' . $result->errorOutput());
            }

            return file_get_contents($outFile);
        } finally {
            if (file_exists($htmlFile)) {
                @unlink($htmlFile);
            }
            if (file_exists($outFile)) {
                @unlink($outFile);
            }
        }
    }

    private function resolveNodeBinary(): string
    {
        foreach (['/usr/bin/node', '/usr/local/bin/node'] as $candidate) {
            if (file_exists($candidate)) {
                return $candidate;
            }
        }

        return 'node';
    }

    private function generateReceiptNumber(string $storeName, Carbon $date, int $index): string
    {
        $words = preg_split('/\s+/', strtoupper(trim($storeName))) ?: [];
        $initials = '';

        foreach ($words as $word) {
            $clean = preg_replace('/[^A-Z]/', '', $word);
            if ($clean !== '') {
                $initials .= $clean[0];
            }
            if (strlen($initials) === 3) {
                break;
            }
        }

        if (strlen($initials) < 2) {
            $fallback = preg_replace('/[^A-Z]/', '', strtoupper($storeName));
            $initials = str_pad(substr($fallback, 0, 3), 3, 'X');
        }

        $datePart = $date->format('ymd');
        $randomPart = random_int(1000, 9999);
        $seq = str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);

        return "{$initials}-{$datePart}-{$randomPart}{$seq}";
    }

    private function formatRupiah(float|int $amount): string
    {
        return 'Rp' . number_format((int) round($amount), 0, ',', '.');
    }

    private function renderThermalHtml(array $data, array $theme, string $paperWidth = '80mm'): string
    {
        $isCompact = $paperWidth === '50mm';
        $bodyPadding = $isCompact ? '10px' : '14px';
        $baseFontSize = $isCompact ? '9.5px' : '11px';
        $storeFontSize = $isCompact ? '11.5px' : '13.5px';
        $metaFontSize = $isCompact ? '8.5px' : '10px';
        $grandFontSize = $isCompact ? '11.5px' : '13.5px';
        $footerFontSize = $isCompact ? '8px' : '9px';

        $badgeText = $data['type'] === 'resto'
            ? ('DINE-IN' . (!empty($data['table_number']) ? ' • MEJA ' . e($data['table_number']) : ''))
            : 'TUNAI / LUNAS';

        $itemsHtml = '';
        foreach ($data['items'] as $item) {
            $qtyDisplay = fmod((float) $item['qty'], 1.0) === 0.0
                ? (string) (int) $item['qty']
                : (string) $item['qty'];

            $itemsHtml .= '<div class="item">'
                . '<div class="item-name">' . e($item['name']) . '</div>'
                . '<div class="item-detail">'
                . '<span>' . e($qtyDisplay) . ' ' . e($item['unit']) . ' x ' . e($item['price_formatted']) . '</span>'
                . '<span>' . e($item['total_formatted']) . '</span>'
                . '</div></div>';
        }

        $taxHtml = $data['type'] === 'resto' && $data['tax_amount'] > 0
            ? '<div class="row"><span>SUBTOTAL</span><span>' . e($this->formatRupiah($data['subtotal'])) . '</span></div>'
            . '<div class="row"><span>PPN / PB1 (10%)</span><span>' . e($this->formatRupiah($data['tax_amount'])) . '</span></div>'
            : '';

        $footerText = $data['type'] === 'resto'
            ? 'Terima kasih telah bersantap bersama kami!<br>Simpan struk ini sebagai bukti transaksi'
            : 'Terima kasih sudah berbelanja!<br>Simpan struk ini sebagai bukti pembayaran sah';

        return '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><style>'
            . '@page { size: ' . $paperWidth . ' auto; margin: 0; }'
            . '* { box-sizing: border-box; }'
            . 'html, body { width: ' . $paperWidth . '; margin: 0; padding: 0; background: ' . $theme['bg'] . '; }'
            . 'body { padding: ' . $bodyPadding . '; color: ' . $theme['text'] . '; font-family: ' . $theme['font'] . '; font-size: ' . $baseFontSize . '; }'
            . '.center { text-align: center; }'
            . '.store-name { font-size: ' . $storeFontSize . '; font-weight: bold; color: ' . $theme['accent'] . '; }'
            . '.muted { font-size: ' . $metaFontSize . '; color: ' . $theme['muted'] . '; margin-top: 2px; }'
            . '.badge { display: inline-block; margin-top: 6px; padding: 2px 6px; border: 1px solid ' . $theme['accent'] . '; font-size: ' . $footerFontSize . '; font-weight: bold; }'
            . '.line { border-top: ' . $theme['divider'] . '; margin: 7px 0; }'
            . '.double-line { border-top: ' . $theme['double'] . '; margin: 5px 0; }'
            . '.meta, .row, .item-detail { display: flex; justify-content: space-between; font-size: ' . $metaFontSize . '; color: ' . $theme['muted'] . '; margin-bottom: 3px; gap: 4px; }'
            . '.item { margin-bottom: 6px; }'
            . '.item-name { font-weight: bold; color: ' . $theme['text'] . '; word-break: break-word; }'
            . '.summary { background: ' . $theme['summary_bg'] . '; padding: 6px; border-radius: 4px; margin-top: 6px; }'
            . '.grand { display: flex; justify-content: space-between; font-size: ' . $grandFontSize . '; font-weight: bold; color: ' . $theme['accent'] . '; margin-top: 4px; gap: 4px; }'
            . '.footer { text-align: center; font-size: ' . $footerFontSize . '; color: ' . $theme['muted'] . '; margin-top: 10px; line-height: 1.4; }'
            . '</style></head><body>'
            . '<div class="center">'
            . '<div class="store-name">' . e($data['store_name']) . '</div>'
            . '<div class="muted">' . e($data['store_address']) . '</div>'
            . '<div class="muted">Telp: ' . e($data['store_phone']) . '</div>'
            . '<div class="badge">' . $badgeText . '</div>'
            . '</div>'
            . '<div class="line"></div>'
            . '<div class="meta"><span>No. Struk</span><strong>' . e($data['receipt_number']) . '</strong></div>'
            . '<div class="meta"><span>Tanggal</span><span>' . e($data['receipt_date']) . ' ' . e($data['receipt_time']) . '</span></div>'
            . '<div class="meta"><span>Kasir</span><span>' . e($data['cashier_name']) . '</span></div>'
            . '<div class="line"></div>'
            . $itemsHtml
            . '<div class="summary">'
            . $taxHtml
            . '<div class="double-line"></div>'
            . '<div class="grand"><span>TOTAL</span><span>' . e($this->formatRupiah($data['grand_total'])) . '</span></div>'
            . '</div>'
            . '<div class="footer">' . $footerText . '</div>'
            . '</body></html>';
    }
}