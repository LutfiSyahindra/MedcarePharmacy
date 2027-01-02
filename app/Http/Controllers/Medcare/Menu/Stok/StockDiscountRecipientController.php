<?php

namespace App\Http\Controllers\Medcare\Menu\Stok;

use App\Http\Controllers\Controller;
use App\Services\Menu\Stok\StockDiscountRecipientService;
use App\Support\BranchAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StockDiscountRecipientController extends Controller
{
    public function __construct(private readonly StockDiscountRecipientService $service) {}

    public function references(Request $request)
    {
        $data = $request->validate([
            'tingkat' => ['required', Rule::in(array_keys(StockDiscountRecipientService::LEVELS))],
            'q' => ['nullable', 'string', 'max:200'],
        ]);

        return response()->json(['results' => $this->service->references($data['tingkat'], trim($data['q'] ?? ''))]);
    }

    public function preview(Request $request)
    {
        return response()->json($this->service->preview($this->validateScope($request, false)));
    }

    public function apply(Request $request)
    {
        $result = $this->service->apply($this->validateScope($request, true));

        return response()->json([
            'status' => 'success',
            'message' => 'Penerima diskon '.$result['changed_count'].' batch berhasil diperbarui.',
            ...$result,
        ]);
    }

    private function validateScope(Request $request, bool $apply): array
    {
        $base = $request->validate([
            'branch_id' => ['required', 'integer', Rule::in(BranchAccess::userBranchIds())],
            'tingkat' => ['required', Rule::in(array_keys(StockDiscountRecipientService::LEVELS))],
            'diskon_untuk' => ['required', Rule::in(['pasien', 'apotek'])],
        ], ['branch_id.in' => 'Cabang tidak dapat diakses.']);
        $model = StockDiscountRecipientService::MODELS[$base['tingkat']];

        return [...$base, ...$request->validate([
            'reference_ids' => ['required', 'array', 'min:1', 'max:200'],
            'reference_ids.*' => ['required', 'integer', 'distinct', Rule::exists((new $model)->getTable(), 'id')],
            'alasan' => [$apply ? 'required' : 'nullable', 'string', 'max:1000'],
            'preview_token' => [$apply ? 'required' : 'nullable', 'string', 'size:64'],
        ])];
    }
}
