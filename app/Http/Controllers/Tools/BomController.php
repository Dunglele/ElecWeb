<?php

namespace App\Http\Controllers\Tools;

use App\Http\Controllers\Controller;
use App\Models\Bom;
use App\Services\Tools\BomService;
use App\Services\Tools\BomSpreadsheetParser;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;

class BomController extends Controller
{
    private const SESSION_WORKING_BOM = 'tools.working_bom';

    public function __construct(
        private readonly BomSpreadsheetParser $parser,
        private readonly BomService $bomService,
    ) {}

    public function index(Request $request): View
    {
        $bom = null;
        $items = collect();
        $summary = [];
        $shareUrl = null;

        $requestedBomId = $request->query('bom_id');
        if (is_numeric($requestedBomId) && $request->user() !== null) {
            $bom = Bom::query()
                ->where('id', (int) $requestedBomId)
                ->where('user_id', $request->user()->id)
                ->with([
                    'items.matchedProduct.brand',
                    'items.matchedProduct.inventoryBalance',
                    'items.matchedProduct.priceTiers',
                    'items.suggestedProduct.brand',
                ])
                ->firstOrFail();

            $items = $bom->items;
            $summary = $this->bomService->summarizeItems($items);
            if ($bom->is_public_readonly && filled($bom->share_token)) {
                $shareUrl = url('/bom/share/'.rawurlencode((string) $bom->share_token));
            }
        } elseif ($request->session()->has(self::SESSION_WORKING_BOM)) {
            $draft = (array) $request->session()->get(self::SESSION_WORKING_BOM, []);
            $rawRows = is_array($draft['rows'] ?? null) ? $draft['rows'] : [];
            $multiplier = max(1, (int) ($draft['board_multiplier'] ?? 1));

            if ($rawRows !== []) {
                $matched = $this->bomService->matchRows($rawRows, $multiplier);
                $items = $matched['items'];
                $summary = $matched['summary'];

                $bom = new Bom([
                    'name' => (string) ($draft['name'] ?? ''),
                    'board_multiplier' => $multiplier,
                    'estimated_total' => $matched['estimated_total'],
                ]);
            }
        }

        return view('storefront.bom', [
            'bom' => $bom,
            'items' => $items,
            'summary' => $summary,
            'shareUrl' => $shareUrl,
            'isReadOnly' => false,
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bom_file' => ['nullable', 'file', 'max:2048', 'extensions:csv,txt,xlsx'],
            'raw_lines' => ['nullable', 'string', 'max:50000'],
            'col_mpn' => ['nullable', 'string', 'max:60'],
            'col_qty' => ['nullable', 'string', 'max:60'],
            'col_designator' => ['nullable', 'string', 'max:60'],
            'board_multiplier' => ['nullable', 'integer', 'min:1', 'max:'.BomService::MAX_BOARD_MULTIPLIER],
        ]);

        if (! $request->hasFile('bom_file') && trim((string) ($validated['raw_lines'] ?? '')) === '') {
            return back()->withErrors([
                'bom_file' => 'Vui lòng tải lên tệp CSV/XLSX hoặc dán danh sách mã linh kiện BOM.',
            ])->withInput();
        }

        $colMpn = trim((string) ($validated['col_mpn'] ?? '')) ?: 'MPN';
        $colQty = trim((string) ($validated['col_qty'] ?? '')) ?: 'Quantity';
        $colDesignator = trim((string) ($validated['col_designator'] ?? '')) ?: 'Designator';
        $multiplier = max(1, (int) ($validated['board_multiplier'] ?? 1));

        try {
            $sourceFilename = null;
            if ($request->hasFile('bom_file')) {
                $file = $request->file('bom_file');
                $sourceFilename = $file?->getClientOriginalName();
                $rows = $this->parser->parseUploadedFile($file, $colMpn, $colQty, $colDesignator);
            } else {
                $rows = $this->parser->parseRawLines((string) $validated['raw_lines'], $colMpn, $colQty, $colDesignator);
            }

            if ($rows === []) {
                return back()->withErrors([
                    'bom_file' => 'Không tìm thấy dòng mã linh kiện hợp lệ nào trong dữ liệu BOM.',
                ])->withInput();
            }

            // Pre-validate bounded qty * multiplier BEFORE saving into session
            $this->bomService->matchRows($rows, $multiplier);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['bom_file' => $e->getMessage()])->withInput();
        }

        $request->session()->put(self::SESSION_WORKING_BOM, [
            'name' => $sourceFilename ? pathinfo($sourceFilename, PATHINFO_FILENAME) : 'BOM '.now()->format('Y-m-d H:i'),
            'board_multiplier' => $multiplier,
            'source_filename' => $sourceFilename,
            'rows' => $rows,
        ]);

        return redirect('/bom')->with('status', 'Đã đối khớp '.count($rows).' dòng BOM với kho ElecWeb HUIT.');
    }

    public function recalculate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bom_id' => ['nullable', 'integer'],
            'board_multiplier' => ['required', 'integer', 'min:1', 'max:'.BomService::MAX_BOARD_MULTIPLIER],
        ]);

        $multiplier = (int) $validated['board_multiplier'];

        try {
            if (! empty($validated['bom_id']) && $request->user() !== null) {
                $bom = Bom::query()
                    ->where('id', (int) $validated['bom_id'])
                    ->where('user_id', $request->user()->id)
                    ->firstOrFail();

                $this->bomService->recalculateBom($bom, $multiplier);

                return redirect('/bom?bom_id='.$bom->id)
                    ->with('status', "Đã tính lại giá bậc thang theo hệ số ×{$multiplier} mạch.");
            }

            $draft = (array) $request->session()->get(self::SESSION_WORKING_BOM, []);
            if (empty($draft['rows'])) {
                return redirect('/bom')->withErrors(['bom' => 'Chưa có danh sách BOM đang làm việc để tính lại.']);
            }

            $this->bomService->matchRows((array) $draft['rows'], $multiplier);
            $draft['board_multiplier'] = $multiplier;
            $request->session()->put(self::SESSION_WORKING_BOM, $draft);
        } catch (InvalidArgumentException $e) {
            return redirect('/bom')->withErrors(['bom' => $e->getMessage()]);
        }

        return redirect('/bom')->with('status', "Đã cập nhật hệ số ×{$multiplier} mạch và bậc giá tương ứng.");
    }

    public function save(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bom_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'min:2', 'max:200'],
            'board_multiplier' => ['nullable', 'integer', 'min:1', 'max:'.BomService::MAX_BOARD_MULTIPLIER],
            'enable_share' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        if ($user === null) {
            return redirect('/login')->with('status', 'Vui lòng đăng nhập để lưu dự án BOM vào tài khoản của bạn.');
        }

        $multiplier = max(1, (int) ($validated['board_multiplier'] ?? 1));
        $existingBom = null;
        $rawRows = [];
        $sourceFilename = null;

        if (! empty($validated['bom_id'])) {
            $existingBom = Bom::query()
                ->where('id', (int) $validated['bom_id'])
                ->where('user_id', $user->id)
                ->with('items')
                ->firstOrFail();

            $rawRows = $existingBom->items->map(static fn ($i): array => [
                'line_number' => (int) $i->line_number,
                'raw_mpn' => (string) $i->raw_mpn,
                'quantity_per_board' => (int) $i->quantity_per_board,
                'designator' => $i->designator,
                'raw_description' => $i->raw_description,
            ])->values()->all();
        } else {
            $draft = (array) $request->session()->get(self::SESSION_WORKING_BOM, []);
            $rawRows = is_array($draft['rows'] ?? null) ? $draft['rows'] : [];
            $sourceFilename = is_string($draft['source_filename'] ?? null) ? $draft['source_filename'] : null;
        }

        if ($rawRows === []) {
            return redirect('/bom')->withErrors(['name' => 'Chưa có dòng linh kiện nào để lưu thành dự án BOM.']);
        }

        try {
            $savedBom = $this->bomService->persistForUser(
                $user,
                trim((string) $validated['name']),
                $rawRows,
                $multiplier,
                $existingBom,
                $sourceFilename
            );
        } catch (InvalidArgumentException $e) {
            return redirect('/bom')->withErrors(['name' => $e->getMessage()]);
        }

        if ($request->boolean('enable_share', true)) {
            $this->bomService->enableReadonlyShare($savedBom);
        }

        $request->session()->forget(self::SESSION_WORKING_BOM);

        return redirect('/bom?bom_id='.$savedBom->id)
            ->with('status', 'Đã lưu dự án BOM "'.$savedBom->name.'" thành công.');
    }

    public function addToCart(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bom_id' => ['nullable', 'integer'],
            'board_multiplier' => ['nullable', 'integer', 'min:1', 'max:'.BomService::MAX_BOARD_MULTIPLIER],
        ]);

        $multiplier = max(1, (int) ($validated['board_multiplier'] ?? 1));
        $items = collect();

        try {
            if (! empty($validated['bom_id']) && $request->user() !== null) {
                $bom = Bom::query()
                    ->where('id', (int) $validated['bom_id'])
                    ->where('user_id', $request->user()->id)
                    ->with(['items.matchedProduct.inventoryBalance', 'items.matchedProduct.priceTiers'])
                    ->firstOrFail();

                if ((int) $bom->board_multiplier !== $multiplier) {
                    $bom = $this->bomService->recalculateBom($bom, $multiplier);
                }
                $items = $bom->items;
            } else {
                $draft = (array) $request->session()->get(self::SESSION_WORKING_BOM, []);
                $rawRows = is_array($draft['rows'] ?? null) ? $draft['rows'] : [];
                if ($rawRows !== []) {
                    $matched = $this->bomService->matchRows($rawRows, $multiplier);
                    $items = $matched['items'];
                }
            }

            if ($items->isEmpty()) {
                return redirect('/bom')->withErrors(['bom' => 'Không có dòng BOM nào để đẩy vào giỏ hàng.']);
            }

            $result = $this->bomService->pushItemsToCart(
                $items,
                $multiplier,
                $request->user(),
                $request->hasSession() ? $request->session()->getId() : null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['bom' => $e->getMessage()]);
        }

        return redirect('/cart')->with(
            'status',
            "Đã thêm {$result['added']} dòng linh kiện hợp lệ từ BOM vào giỏ hàng (bỏ qua {$result['skipped']} dòng chưa khớp hoặc không đủ tồn)."
        );
    }

    public function export(Request $request, Bom $bom): Response
    {
        $token = is_scalar($request->query('token')) ? (string) $request->query('token') : '';
        $isOwner = $request->user() !== null && (int) $bom->user_id === (int) $request->user()->id;
        $hasValidShareToken = $bom->is_public_readonly && filled($bom->share_token) && hash_equals((string) $bom->share_token, $token);

        if (! $isOwner && ! $hasValidShareToken) {
            abort(403);
        }

        $format = strtolower((string) $request->query('format', 'csv'));
        $safeSlug = preg_replace('/[^A-Za-z0-9\-_]+/', '-', (string) $bom->name) ?: 'bom-'.$bom->id;

        if ($format === 'pdf') {
            $pdf = $this->bomService->exportQuotationPdf($bom);

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$safeSlug.'-quotation.pdf"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $csv = $this->bomService->exportCsv($bom);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$safeSlug.'.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function showShared(string $token): View
    {
        $bom = Bom::query()
            ->where('share_token', $token)
            ->where('is_public_readonly', true)
            ->with([
                'items.matchedProduct.brand',
                'items.matchedProduct.inventoryBalance',
                'items.matchedProduct.priceTiers',
                'items.suggestedProduct.brand',
            ])
            ->firstOrFail();

        return view('storefront.bom', [
            'bom' => $bom,
            'items' => $bom->items,
            'summary' => $this->bomService->summarizeItems($bom->items),
            'shareUrl' => url('/bom/share/'.rawurlencode((string) $bom->share_token)),
            'isReadOnly' => true,
        ]);
    }
}
