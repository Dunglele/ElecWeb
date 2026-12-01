<?php

namespace App\Services\Tools;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Cart;
use App\Models\Product;
use App\Models\ProductCrossReference;
use App\Models\User;
use App\Services\Cart\CartService;
use App\Services\Documents\PdfService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class BomService
{
    public const MAX_QTY_PER_BOARD = 1_000_000;

    public const MAX_BOARD_MULTIPLIER = 10_000;

    public const MAX_TOTAL_LINE_QTY = 10_000_000;

    public function __construct(
        private readonly CartService $cartService,
        private readonly PdfService $pdfService,
    ) {}

    /**
     * Match raw BOM rows against active ElecWeb HUIT catalog using TWO-PASS aggregate SKU matching:
     * - Pass 0: Strictly validate positive integer `quantity_per_board`, `board_multiplier`, and `qty * multiplier` bounds BEFORE matching/persisting (prevents int/float/SQL overflow).
     * - Pass 1: Aggregate normalized MPN demand across designators to pick the best packaging variant (minimal MOQ overbuy), align each line to MOQ/order_multiple (matching CartService per-line rule), and sum `aggregate_effective_qty` per SKU.
     * - Pass 2: Evaluate aggregate tier pricing (`resolveTierPricing($aggregateEffectiveQty)`) AND aggregate SKU stock (`available >= $aggregateEffectiveQty`) so BOM quote & match_status stay 100% consistent with CartService::addMany!
     *
     * @param  list<array{line_number: int, raw_mpn: string, quantity_per_board: int|string, designator: ?string, raw_description: ?string}>  $rawRows
     * @return array{
     *   items: Collection<int, BomItem>,
     *   summary: array{matched: int, insufficient: int, unmatched: int},
     *   estimated_total: string
     * }
     */
    public function matchRows(array $rawRows, int $boardMultiplier = 1): array
    {
        $multiplier = $this->validateBoardMultiplier($boardMultiplier);

        if ($rawRows === []) {
            return [
                'items' => collect(),
                'summary' => ['matched' => 0, 'insufficient' => 0, 'unmatched' => 0],
                'estimated_total' => '0.00',
            ];
        }

        // Pass 0: Validate every row's positive integer quantity & product-multiplier bound BEFORE touching DB
        $normalizedRows = [];
        $normalizedMpns = [];
        $rawStrings = [];
        $demandByNormMpn = [];

        foreach ($rawRows as $idx => $row) {
            $lineNo = (int) ($row['line_number'] ?? ($idx + 1));
            $rawMpn = trim((string) ($row['raw_mpn'] ?? ''));
            $qtyPerBoard = $this->validatePositiveIntQuantity($row['quantity_per_board'] ?? null, $lineNo, $rawMpn);
            $requestedQty = $this->safeMultiplyQuantity($qtyPerBoard, $multiplier, $lineNo, $rawMpn);

            $norm = Product::normalizeMpn($rawMpn);
            if ($norm !== '') {
                $normalizedMpns[] = $norm;
                $demandByNormMpn[$norm] = min(self::MAX_TOTAL_LINE_QTY, ($demandByNormMpn[$norm] ?? 0) + $requestedQty);
            }
            $rawStrings[] = $rawMpn;

            $normalizedRows[] = [
                'line_number' => $lineNo,
                'raw_mpn' => $rawMpn,
                'norm_mpn' => $norm,
                'qty_per_board' => $qtyPerBoard,
                'requested_qty' => $requestedQty,
                'designator' => $row['designator'] ?? null,
                'raw_description' => $row['raw_description'] ?? null,
            ];
        }

        $normalizedMpns = array_values(array_unique($normalizedMpns));
        $rawStrings = array_values(array_unique($rawStrings));

        // Batch-load all candidate matching active products (with active brands!) + cross-references (zero N+1)
        $candidates = Product::query()
            ->where('is_active', true)
            ->where('lifecycle_status', '!=', 'draft')
            ->whereHas('brand', static fn ($b) => $b->where('brands.is_active', true))
            ->where(function ($q) use ($normalizedMpns, $rawStrings): void {
                if ($normalizedMpns !== []) {
                    $q->whereIn('mpn_normalized', $normalizedMpns);
                }
                if ($rawStrings !== []) {
                    $q->orWhereIn('elecweb_sku', $rawStrings)
                        ->orWhereIn('mpn', $rawStrings);
                }
            })
            ->with([
                'brand',
                'priceTiers',
                'inventoryBalance',
                'crossReferences.relatedProduct.inventoryBalance',
                'crossReferences.relatedProduct.priceTiers',
                'crossReferences.relatedProduct.brand',
            ])
            ->get();

        $bySku = $candidates->keyBy(static fn (Product $p): string => strtoupper((string) $p->elecweb_sku));
        $byNormMpn = $candidates->groupBy('mpn_normalized');

        $crossRefsByTarget = ProductCrossReference::query()
            ->whereIn('target_mpn', $rawStrings)
            ->where('is_verified', true)
            ->with(['product.inventoryBalance', 'product.brand', 'relatedProduct.inventoryBalance', 'relatedProduct.brand'])
            ->get()
            ->keyBy(static fn (ProductCrossReference $ref): string => Product::normalizeMpn((string) $ref->target_mpn));

        // Pass 1: Match each line to SKU, resolve per-line MOQ/multiple effective_qty, and aggregate SKU demand across all lines!
        $staged = [];
        $aggregateEffectiveByProduct = [];
        $lineCountByProduct = [];

        foreach ($normalizedRows as $row) {
            /** @var ?Product $matched */
            $matched = $bySku->get(strtoupper($row['raw_mpn']));
            if ($matched === null && $row['norm_mpn'] !== '' && $byNormMpn->has($row['norm_mpn'])) {
                $totalMpnDemand = $demandByNormMpn[$row['norm_mpn']] ?? $row['requested_qty'];
                $matched = $this->pickBestPackagingVariant($byNormMpn->get($row['norm_mpn']), $totalMpnDemand);
            }

            $effectiveQty = $row['requested_qty'];
            if ($matched !== null) {
                $effectiveQty = $this->alignQuantityToMoqAndMultiple($matched, $row['requested_qty']);
                $pid = (int) $matched->id;
                $newAgg = ($aggregateEffectiveByProduct[$pid] ?? 0) + $effectiveQty;
                if ($newAgg > self::MAX_TOTAL_LINE_QTY) {
                    throw new InvalidArgumentException("Tổng số lượng đặt hàng cho SKU {$matched->elecweb_sku} vượt quá giới hạn tối đa (".self::MAX_TOTAL_LINE_QTY.').');
                }
                $aggregateEffectiveByProduct[$pid] = $newAgg;
                $lineCountByProduct[$pid] = ($lineCountByProduct[$pid] ?? 0) + 1;
            }

            $staged[] = [
                'row' => $row,
                'matched' => $matched,
                'effective_qty' => $effectiveQty,
            ];
        }

        // Pass 2: Evaluate aggregate tier pricing & aggregate stock availability per SKU, then allocate per line!
        $items = collect();
        $summary = ['matched' => 0, 'insufficient' => 0, 'unmatched' => 0];
        $estimatedTotal = '0.00';

        foreach ($staged as $entry) {
            $row = $entry['row'];
            /** @var ?Product $matched */
            $matched = $entry['matched'];
            $effectiveQty = (int) $entry['effective_qty'];
            $requestedQty = (int) $row['requested_qty'];

            $suggested = null;
            $matchStatus = 'unmatched';
            $unitPriceCached = null;
            $notes = [];

            if ($matched !== null) {
                $pid = (int) $matched->id;
                $aggregateQty = $aggregateEffectiveByProduct[$pid];
                $available = (int) ($matched->inventoryBalance?->available ?? 0);

                // Tier pricing ALWAYS evaluated on aggregate SKU quantity (consistent with Core CartService!)
                $tierPricing = $matched->resolveTierPricing($aggregateQty);
                $unitPriceCached = $tierPricing['unit_price'];

                if ($effectiveQty !== $requestedQty) {
                    $notes[] = "Điều chỉnh MOQ/bội số ({$matched->moq}/{$matched->order_multiple}): yêu cầu {$requestedQty} -> đặt {$effectiveQty}.";
                }

                if ($available >= $aggregateQty) {
                    $matchStatus = 'matched';
                    $summary['matched']++;
                    $lineRaw = bcmul($unitPriceCached, (string) $effectiveQty, 6);
                    $estimatedTotal = bcadd($estimatedTotal, Product::roundDecimalHalfUp($lineRaw, 2), 2);
                } elseif ($available > 0) {
                    $matchStatus = 'insufficient_stock';
                    $summary['insufficient']++;
                    if (($lineCountByProduct[$pid] ?? 1) > 1 && $available >= $effectiveQty) {
                        $notes[] = "Tổng nhu cầu BOM cộng gộp cho SKU {$matched->elecweb_sku} là {$aggregateQty} (vượt tồn kho khả dụng {$available}).";
                    }
                    $suggested = $this->findBestAlternative($matched, $aggregateQty);
                    $lineRaw = bcmul($unitPriceCached, (string) $effectiveQty, 6);
                    $estimatedTotal = bcadd($estimatedTotal, Product::roundDecimalHalfUp($lineRaw, 2), 2);
                } else {
                    $matchStatus = 'out_of_stock';
                    $summary['unmatched']++;
                    $suggested = $this->findBestAlternative($matched, $aggregateQty);
                }
            } else {
                $summary['unmatched']++;
                if ($row['norm_mpn'] !== '' && $crossRefsByTarget->has($row['norm_mpn'])) {
                    /** @var ProductCrossReference $ref */
                    $ref = $crossRefsByTarget->get($row['norm_mpn']);
                    $candidateAlt = $ref->relatedProduct ?? $ref->product;
                    if ($candidateAlt !== null && $candidateAlt->is_active) {
                        $suggested = $candidateAlt;
                    }
                }
            }

            $item = new BomItem([
                'line_number' => $row['line_number'],
                'raw_mpn' => $row['raw_mpn'],
                'raw_description' => $row['raw_description'],
                'designator' => $row['designator'],
                'quantity_per_board' => $row['qty_per_board'],
                'matched_product_id' => $matched?->id,
                'match_status' => $matchStatus,
                'suggested_product_id' => $suggested?->id,
                'unit_price_cached' => $unitPriceCached,
                'notes' => $notes !== [] ? implode(' ', $notes) : null,
            ]);
            $item->setAttribute('requested_qty', $requestedQty);
            $item->setAttribute('effective_qty', $effectiveQty);
            $item->setRelation('matchedProduct', $matched);
            $item->setRelation('suggestedProduct', $suggested);

            $items->push($item);
        }

        return [
            'items' => $items,
            'summary' => $summary,
            'estimated_total' => $estimatedTotal,
        ];
    }

    /**
     * Persist or update a user's BOM project and its matched items in a transaction.
     *
     * @param  list<array{line_number: int, raw_mpn: string, quantity_per_board: int|string, designator: ?string, raw_description: ?string}>  $rawRows
     */
    public function persistForUser(
        User $user,
        string $name,
        array $rawRows,
        int $boardMultiplier = 1,
        ?Bom $existingBom = null,
        ?string $sourceFilename = null
    ): Bom {
        $multiplier = $this->validateBoardMultiplier($boardMultiplier);
        $matched = $this->matchRows($rawRows, $multiplier);

        return DB::transaction(function () use ($user, $name, $multiplier, $existingBom, $sourceFilename, $matched): Bom {
            if ($existingBom !== null) {
                $existingBom->update([
                    'name' => $name,
                    'board_multiplier' => $multiplier,
                    'estimated_total' => $matched['estimated_total'],
                    'last_matched_at' => now(),
                    'source_filename' => $sourceFilename ?? $existingBom->source_filename,
                ]);
                $bom = $existingBom;
                $bom->items()->delete();
            } else {
                $bom = Bom::create([
                    'user_id' => $user->id,
                    'name' => $name,
                    'board_multiplier' => $multiplier,
                    'share_token' => null,
                    'is_public_readonly' => false,
                    'source_filename' => $sourceFilename,
                    'estimated_total' => $matched['estimated_total'],
                    'last_matched_at' => now(),
                ]);
            }

            foreach ($matched['items'] as $item) {
                $bom->items()->create([
                    'line_number' => $item->line_number,
                    'raw_mpn' => $item->raw_mpn,
                    'raw_description' => $item->raw_description,
                    'designator' => $item->designator,
                    'quantity_per_board' => $item->quantity_per_board,
                    'matched_product_id' => $item->matched_product_id,
                    'match_status' => $item->match_status,
                    'suggested_product_id' => $item->suggested_product_id,
                    'unit_price_cached' => $item->unit_price_cached,
                    'notes' => $item->notes,
                ]);
            }

            return $bom->load(['items.matchedProduct.brand', 'items.matchedProduct.inventoryBalance', 'items.matchedProduct.priceTiers', 'items.suggestedProduct.brand']);
        });
    }

    public function recalculateBom(Bom $bom, int $boardMultiplier): Bom
    {
        $bom->load('items');
        $rawRows = $bom->items->map(static fn (BomItem $i): array => [
            'line_number' => (int) $i->line_number,
            'raw_mpn' => (string) $i->raw_mpn,
            'quantity_per_board' => (int) $i->quantity_per_board,
            'designator' => $i->designator,
            'raw_description' => $i->raw_description,
        ])->values()->all();

        return $this->persistForUser($bom->user, (string) $bom->name, $rawRows, $boardMultiplier, $bom);
    }

    public function enableReadonlyShare(Bom $bom): Bom
    {
        if (! filled($bom->share_token)) {
            $bom->share_token = Str::random(32);
        }
        $bom->is_public_readonly = true;
        $bom->save();

        return $bom;
    }

    public function duplicateForUser(Bom $source, User $user): Bom
    {
        $source->load('items');
        $rawRows = $source->items->map(static fn (BomItem $i): array => [
            'line_number' => (int) $i->line_number,
            'raw_mpn' => (string) $i->raw_mpn,
            'quantity_per_board' => (int) $i->quantity_per_board,
            'designator' => $i->designator,
            'raw_description' => $i->raw_description,
        ])->values()->all();

        return $this->persistForUser(
            $user,
            mb_substr($source->name.' (Bản sao)', 0, 200),
            $rawRows,
            max(1, (int) $source->board_multiplier)
        );
    }

    /**
     * Atomically (ALL-OR-NOTHING) push valid matched BOM lines into the active cart via Core CartService::addMany.
     * Core CartService enforces MOQ/multiple, aggregate SKU availability across all designators + existing cart,
     * and preserves existing cart quantities untouched on any failure.
     *
     * @param  Collection<int, BomItem>  $items
     * @return array{added: int, skipped: int, cart: Cart}
     */
    public function pushItemsToCart(Collection $items, int $boardMultiplier, ?User $user, ?string $sessionId): array
    {
        $multiplier = $this->validateBoardMultiplier($boardMultiplier);
        $cart = $this->cartService->resolveCart($user, (string) ($sessionId ?: Str::random(40)), true);

        $entries = [];
        $skipped = 0;

        foreach ($items as $item) {
            $product = $item->relationLoaded('matchedProduct')
                ? $item->matchedProduct
                : ($item->matched_product_id ? Product::with(['inventoryBalance', 'priceTiers'])->find($item->matched_product_id) : null);

            if ($product === null || ! $product->is_active || $item->match_status !== 'matched') {
                $skipped++;

                continue;
            }

            $qtyPerBoard = $this->validatePositiveIntQuantity($item->quantity_per_board, (int) $item->line_number, (string) $item->raw_mpn);
            $desiredQty = $this->safeMultiplyQuantity($qtyPerBoard, $multiplier, (int) $item->line_number, (string) $item->raw_mpn);
            $effectiveQty = $this->alignQuantityToMoqAndMultiple($product, $desiredQty);
            $customerRef = mb_substr(trim((string) ($item->designator ?? '')), 0, 120);

            $entries[] = [
                'product_id' => (int) $product->id,
                'quantity' => $effectiveQty,
                'customer_reference' => $customerRef,
            ];
        }

        if ($entries === []) {
            return ['added' => 0, 'skipped' => $skipped, 'cart' => $cart];
        }

        try {
            $this->cartService->addMany($cart, $entries);
        } catch (ValidationException $e) {
            throw new InvalidArgumentException((string) collect($e->errors())->flatten()->first());
        }

        return [
            'added' => count($entries),
            'skipped' => $skipped,
            'cart' => $cart,
        ];
    }

    /**
     * @param  Collection<int, BomItem>  $items
     * @return array{matched: int, insufficient: int, unmatched: int}
     */
    public function summarizeItems(Collection $items): array
    {
        $matched = 0;
        $insufficient = 0;
        $unmatched = 0;

        foreach ($items as $item) {
            if ($item->match_status === 'matched') {
                $matched++;
            } elseif ($item->match_status === 'insufficient_stock') {
                $insufficient++;
            } else {
                $unmatched++;
            }
        }

        return [
            'matched' => $matched,
            'insufficient' => $insufficient,
            'unmatched' => $unmatched,
        ];
    }

    /**
     * Export a BOM to RFC-4180 CSV with formula-injection neutralization and effective MOQ quantities.
     */
    public function exportCsv(Bom $bom): string
    {
        $bom->loadMissing(['items.matchedProduct.brand']);
        $multiplier = max(1, (int) $bom->board_multiplier);

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");

        fputcsv($handle, [
            'Line',
            'Raw MPN',
            'Matched SKU',
            'Matched MPN',
            'Brand',
            'Designator',
            'Qty Per Board',
            'Board Multiplier',
            'Requested Qty',
            'Effective Order Qty',
            'Match Status',
            'Unit Price (VND Excl VAT)',
            'Line Total (VND Excl VAT)',
            'Notes',
        ]);

        foreach ($bom->items as $item) {
            $requestedQty = max(1, (int) $item->quantity_per_board) * $multiplier;
            $effectiveQty = $item->matchedProduct
                ? $this->alignQuantityToMoqAndMultiple($item->matchedProduct, $requestedQty)
                : $requestedQty;
            $unitPrice = (string) ($item->unit_price_cached ?? ($item->matchedProduct?->base_price ?? '0.0000'));
            $lineTotal = Product::roundDecimalHalfUp(bcmul($unitPrice, (string) $effectiveQty, 6), 2);

            fputcsv($handle, [
                (int) $item->line_number,
                $this->neutralizeCsvFormula((string) $item->raw_mpn),
                $this->neutralizeCsvFormula((string) ($item->matchedProduct?->elecweb_sku ?? '')),
                $this->neutralizeCsvFormula((string) ($item->matchedProduct?->mpn ?? '')),
                $this->neutralizeCsvFormula((string) ($item->matchedProduct?->brand?->name ?? '')),
                $this->neutralizeCsvFormula((string) ($item->designator ?? '')),
                (int) $item->quantity_per_board,
                $multiplier,
                $requestedQty,
                $effectiveQty,
                (string) $item->match_status,
                $unitPrice,
                $lineTotal,
                $this->neutralizeCsvFormula((string) ($item->notes ?? '')),
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $csv;
    }

    /**
     * Render a genuine multi-page Unicode Vietnamese PDF via Core PdfService containing ALL BOM rows (no silent truncation).
     */
    public function exportQuotationPdf(Bom $bom): string
    {
        $bom->loadMissing(['items.matchedProduct.brand']);
        $multiplier = max(1, (int) $bom->board_multiplier);

        $rowsHtml = '';
        foreach ($bom->items as $item) {
            $requestedQty = max(1, (int) $item->quantity_per_board) * $multiplier;
            $effectiveQty = $item->matchedProduct
                ? $this->alignQuantityToMoqAndMultiple($item->matchedProduct, $requestedQty)
                : $requestedQty;
            $unitPrice = (string) ($item->unit_price_cached ?? '0.0000');
            $lineTotal = Product::roundDecimalHalfUp(bcmul($unitPrice, (string) $effectiveQty, 6), 2);

            $qtyDisplay = $effectiveQty !== $requestedQty
                ? "{$effectiveQty} (YC {$requestedQty})"
                : (string) $effectiveQty;

            $rowsHtml .= '<tr>'
                .'<td>'.(int) $item->line_number.'</td>'
                .'<td>'.e((string) $item->raw_mpn).'</td>'
                .'<td>'.e((string) ($item->matchedProduct?->elecweb_sku ?? '—')).'</td>'
                .'<td>'.e((string) ($item->designator ?: '—')).'</td>'
                .'<td style="text-align:right">'.e($qtyDisplay).'</td>'
                .'<td>'.e((string) $item->match_status).'</td>'
                .'<td style="text-align:right">'.e(number_format((float) $unitPrice, 0, ',', '.')).' ₫</td>'
                .'<td style="text-align:right">'.e(number_format((float) $lineTotal, 0, ',', '.')).' ₫</td>'
                .'</tr>';
        }

        $html = '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><style>'
            .'@page { margin: 28px 24px; }'
            .'body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#1A202C;}'
            .'h1{color:#003366;font-size:15px;margin:0 0 4px;}'
            .'.note{background:#FEF3C7;border:1px solid #B45309;padding:6px 8px;margin:8px 0;font-size:9.5px;}'
            .'table{width:100%;border-collapse:collapse;margin-top:8px;}'
            .'thead{display:table-header-group;}'
            .'tr{page-break-inside:avoid;}'
            .'th,td{border:1px solid #D0D7DE;padding:4px 5px;}'
            .'th{background:#F4F6F9;color:#003366;text-align:left;}'
            .'.summary{margin-top:10px;text-align:right;font-size:11px;font-weight:bold;color:#004A85;}'
            .'</style></head><body>'
            .'<h1>ElecWeb HUIT — Báo giá Dự toán BOM: '.e((string) $bom->name).'</h1>'
            .'<div>Hệ số mạch: ×'.$multiplier.' | Tổng số dòng: '.$bom->items->count().' | Ngày xuất: '.now()->format('d/m/Y H:i').'</div>'
            .'<div class="note">[BÁO GIÁ DỰ TOÁN / NON-TAX DOCUMENT] Tài liệu ước tính giá linh kiện BOM (chưa VAT), không phải hóa đơn thuế hợp lệ.</div>'
            .'<table><thead><tr>'
            .'<th>#</th><th>MPN yêu cầu</th><th>ElecWeb SKU</th><th>Designator</th>'
            .'<th style="text-align:right">SL đặt</th><th>Trạng thái</th>'
            .'<th style="text-align:right">Đơn giá</th><th style="text-align:right">Thành tiền</th>'
            .'</tr></thead><tbody>'.($rowsHtml ?: '<tr><td colspan="8">Không có dòng linh kiện.</td></tr>').'</tbody></table>'
            .'<div class="summary">Tổng ước tính (Chưa VAT): '.e(number_format((float) $bom->estimated_total, 0, ',', '.')).' ₫</div>'
            .'</body></html>';

        return $this->pdfService->render($html, 'A4', 'landscape');
    }

    public function alignQuantityToMoqAndMultiple(Product $product, int $desiredQty): int
    {
        $moq = max(1, (int) ($product->moq ?? 1));
        $multiple = max(1, (int) ($product->order_multiple ?? 1));

        $qty = max($moq, $desiredQty);
        $remainder = $qty % $multiple;
        if ($remainder !== 0) {
            $qty += ($multiple - $remainder);
        }

        return $qty;
    }

    private function validateBoardMultiplier(int $boardMultiplier): int
    {
        if ($boardMultiplier < 1 || $boardMultiplier > self::MAX_BOARD_MULTIPLIER) {
            throw new InvalidArgumentException('Hệ số mạch (board_multiplier) phải là số nguyên từ 1 đến '.self::MAX_BOARD_MULTIPLIER.'.');
        }

        return $boardMultiplier;
    }

    private function validatePositiveIntQuantity(mixed $rawQty, int $lineNo, string $mpn): int
    {
        if (is_int($rawQty)) {
            $qty = $rawQty;
        } elseif (is_string($rawQty) && preg_match('/^\d+$/', trim($rawQty)) && strlen(trim($rawQty)) <= 9) {
            $qty = (int) trim($rawQty);
        } else {
            throw new InvalidArgumentException("Dòng {$lineNo} ({$mpn}): số lượng linh kiện phải là số nguyên dương hợp lệ.");
        }

        if ($qty < 1 || $qty > self::MAX_QTY_PER_BOARD) {
            throw new InvalidArgumentException("Dòng {$lineNo} ({$mpn}): số lượng mỗi mạch phải nằm trong khoảng 1 đến ".self::MAX_QTY_PER_BOARD.'.');
        }

        return $qty;
    }

    private function safeMultiplyQuantity(int $qtyPerBoard, int $multiplier, int $lineNo, string $mpn): int
    {
        if ($qtyPerBoard > intdiv(self::MAX_TOTAL_LINE_QTY, $multiplier)) {
            throw new InvalidArgumentException("Dòng {$lineNo} ({$mpn}): tổng số lượng ({$qtyPerBoard} × {$multiplier}) vượt quá giới hạn tối đa cho phép (".self::MAX_TOTAL_LINE_QTY.').');
        }

        return $qtyPerBoard * $multiplier;
    }

    /**
     * Pick the packaging variant with minimal overbuy for `$requestedQty`:
     * 1) Prefer fulfillable variants (`available >= effectiveQty`)
     * 2) Prefer smallest `effectiveQty` (avoid picking MOQ=3000 Reel when qty=2 can use Cut Tape MOQ=10!)
     * 3) Prefer lowest line subtotal (`effectiveQty * unit_price`)
     * 4) Prefer highest available stock
     *
     * @param  Collection<int, Product>  $variants
     */
    private function pickBestPackagingVariant(Collection $variants, int $requestedQty): ?Product
    {
        return $variants->sort(function (Product $a, Product $b) use ($requestedQty): int {
            $effA = $this->alignQuantityToMoqAndMultiple($a, $requestedQty);
            $effB = $this->alignQuantityToMoqAndMultiple($b, $requestedQty);
            $availA = (int) ($a->inventoryBalance?->available ?? 0);
            $availB = (int) ($b->inventoryBalance?->available ?? 0);

            $fulfillA = $availA >= $effA ? 0 : 1;
            $fulfillB = $availB >= $effB ? 0 : 1;
            if ($fulfillA !== $fulfillB) {
                return $fulfillA <=> $fulfillB;
            }

            if ($effA !== $effB) {
                return $effA <=> $effB;
            }

            $costA = bcmul($a->resolveTierPricing($effA)['unit_price'], (string) $effA, 4);
            $costB = bcmul($b->resolveTierPricing($effB)['unit_price'], (string) $effB, 4);
            $costCmp = bccomp($costA, $costB, 4);
            if ($costCmp !== 0) {
                return $costCmp;
            }

            return $availB <=> $availA;
        })->first();
    }

    private function findBestAlternative(Product $product, int $requestedQty): ?Product
    {
        $refs = $product->relationLoaded('crossReferences') ? $product->crossReferences : collect();
        $candidates = collect();

        foreach ($refs as $ref) {
            $alt = $ref->relatedProduct;
            if ($alt !== null && $alt->is_active && (int) ($alt->inventoryBalance?->available ?? 0) > 0) {
                $candidates->push($alt);
            }
        }

        return $candidates->isNotEmpty() ? $this->pickBestPackagingVariant($candidates, $requestedQty) : null;
    }

    private function neutralizeCsvFormula(string $cell): string
    {
        if ($cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$cell;
        }

        return $cell;
    }
}
