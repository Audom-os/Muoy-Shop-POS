<?php

namespace App\Http\Controllers\Admin;

use App\Exports\InventoryExport;
use App\Http\Controllers\Controller;
use App\Imports\InventoryImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** All products out to Excel, and in again. */
class InventoryController extends Controller
{
    public function export(Request $request): BinaryFileResponse
    {
        $file = tempnam(sys_get_temp_dir(), 'inventory');
        (new InventoryExport($request->user()->allows('cost')))->save($file);

        return response()->download($file, 'muoy-shop-inventory-'.today()->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** The page sends the file twice: once to see what would happen, and once to do it. */
    public function preview(Request $request): JsonResponse
    {
        return response()->json($this->read($request)->preview());
    }

    public function import(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mode' => 'required|in:'.implode(',', [InventoryImport::NEW_ONLY, InventoryImport::FILL, InventoryImport::UPDATE]),
            'visible' => 'required|boolean',
        ]);

        return response()->json($this->read($request)->run($data['mode'], $request->boolean('visible')));
    }

    private function read(Request $request): InventoryImport
    {
        $request->validate(['file' => 'required|file|extensions:xlsx,csv|max:4096'], [
            'file.max' => 'ឯកសារធំពេក (អតិបរមា 4 MB)',
            'file.*' => 'សូមជ្រើសឯកសារ Excel (.xlsx) ឬ CSV',
        ]);
        $import = new InventoryImport($request->user()->allows('cost'), $request->user()->allows('stock'));
        $file = $request->file('file');
        $error = match (true) {
            ! $import->read($file->getRealPath(), strtolower($file->getClientOriginalExtension())) => 'អានឯកសារនេះមិនបាន។ ជួរក្បាលត្រូវមាន «ឈ្មោះទំនិញ» និង «តម្លៃលក់ ($)» ដូចក្នុងឯកសារ Export។',
            $import->count() === 0 => 'ឯកសារនេះគ្មានទំនិញទេ',
            $import->count() > InventoryImport::MAX_ROWS => 'ឯកសារនេះមានទំនិញច្រើនពេក (អតិបរមា '.InventoryImport::MAX_ROWS.')',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['file' => $error]);
        }

        return $import;
    }
}
