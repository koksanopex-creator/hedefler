<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\MasterDataTypeM;
use App\Models\MasterDataItemM;
use App\Models\MasterDataBatchM;
use App\Models\UserM;
use App\Services\FormFieldS;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MasterDataC extends Controller
{
    public function index()
    {
        // Türkçe alfabetik sıralı tipleri getir; öğeler kendi kategorisinin sort_mode ayarına göre sıralanır
        $driver = DB::connection()->getDriverName();
        $nameOrder = $driver === 'mysql' ? 'name COLLATE utf8mb4_turkish_ci ASC' : 'name ASC';

        $allTypes = MasterDataTypeM::with(['parent', 'items'])
            ->orderByRaw($nameOrder)
            ->get();

        // Hiyerarşik ağaç (DFS) düzleştirme ve derinlik (depth) hesaplama
        $tree = [];
        $buildTree = function($parentId, $depth) use (&$buildTree, $allTypes, &$tree) {
            foreach ($allTypes->where('parent_id', $parentId) as $type) {
                $type->depth = $depth;
                $tree[] = $type;
                $buildTree($type->id, $depth + 1);
            }
        };
        $buildTree(null, 0);
        $types = collect($tree);

        $typesList = $types->map(fn($t) => [
            'id' => $t->id,
            'name' => $t->name,
            'parent_id' => $t->parent_id,
            'sort_mode' => $t->sort_mode ?? 'alphabetical',
        ])->keyBy('id');
        
        $allTypesData = $types->map(function($type) {
            return [
                'id' => $type->id,
                'sort_mode' => $type->sort_mode ?? 'alphabetical',
                'items' => $type->items->map(function($i) { 
                    return [
                        'id' => $i->id, 
                        'name' => $i->name, 
                        'parent_id' => $i->parent_id,
                        'sort_order' => (int) ($i->sort_order ?? 0),
                        'user_id' => $i->user_id
                    ]; 
                })->values()->toArray()
            ];
        })->keyBy('id');

        // Geri alma seçenekleri için son aktif toplu eklemeler
        $recentBatches = MasterDataBatchM::with(['type', 'user'])
            ->where('is_undone', false)
            ->latest()
            ->take(5)
            ->get();

        return view('master_data.index', compact('types', 'typesList', 'allTypesData', 'recentBatches'));
    }

    public function storeType(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'parent_id' => 'nullable|exists:master_data_types,id',
            'sort_mode' => 'nullable|in:alphabetical,custom',
        ]);

        MasterDataTypeM::create([
            'name' => $request->name,
            'slug' => Str::slug($request->name, '_') . '_' . time(),
            'parent_id' => $request->parent_id,
            'sort_mode' => $request->input('sort_mode', 'alphabetical'),
        ]);

        return back()->with('success', 'Master Data Tipi başarıyla eklendi.');
    }

    public function destroyType(MasterDataTypeM $type)
    {
        // Eğer formlarda kullanılıyorsa silinmesini engelleyebiliriz ama şimdilik cascade delete var
        $type->delete();
        return back()->with('success', 'Master Data Tipi başarıyla silindi.');
    }

    public function updateType(Request $request, MasterDataTypeM $type)
    {
        $request->validate([
            'parent_id' => 'nullable|exists:master_data_types,id'
        ]);

        if ($request->parent_id == $type->id) {
            return back()->with('error', 'Bir kategori kendisinin üst kategorisi olamaz.');
        }

        $type->update([
            'parent_id' => $request->parent_id
        ]);

        return back()->with('success', 'Kategori bağı başarıyla güncellendi.')->with('selectedTypeId', $type->id);
    }

    /**
     * Kategorinin sıralama modunu (alphabetical / custom) günceller.
     */
    public function updateSortMode(Request $request, MasterDataTypeM $type)
    {
        $request->validate([
            'sort_mode' => 'required|in:alphabetical,custom',
        ]);

        DB::transaction(function () use ($request, $type) {
            $type->update(['sort_mode' => $request->sort_mode]);

            // İlk kez özel sıralamaya geçiliyorsa henüz numarası olmayan öğelere başlangıç sırası ver
            if ($request->sort_mode === 'custom') {
                $hasAnyOrder = MasterDataItemM::where('type_id', $type->id)
                    ->where('sort_order', '>', 0)
                    ->exists();

                if (!$hasAnyOrder) {
                    $existingItems = MasterDataItemM::where('type_id', $type->id)
                        ->orderBy('id', 'asc')
                        ->get(['id']);

                    foreach ($existingItems as $index => $existingItem) {
                        MasterDataItemM::where('id', $existingItem->id)
                            ->update(['sort_order' => $index + 1]);
                    }
                }
            }
        });

        $type->load('items');
        $freshItems = $type->items->map(fn($i) => [
            'id' => $i->id,
            'name' => $i->name,
            'parent_id' => $i->parent_id,
            'sort_order' => (int) ($i->sort_order ?? 0),
            'user_id' => $i->user_id,
        ])->values()->toArray();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'sort_mode' => $type->sort_mode,
                'items' => $freshItems,
                'message' => __('Sıralama modu güncellendi.'),
            ]);
        }

        return back()->with('success', __('Sıralama modu güncellendi.'))->with('selectedTypeId', $type->id);
    }

    /**
     * Özel sıralı kategoride öğelerin sort_order sırasını topluca kaydeder.
     */
    public function reorderItems(Request $request, MasterDataTypeM $type)
    {
        $request->validate([
            'item_ids' => 'required|array|min:1',
            'item_ids.*' => 'integer',
        ]);

        $orderedIds = array_values(array_unique(array_map('intval', $request->item_ids)));

        DB::transaction(function () use ($type, $orderedIds) {
            foreach ($orderedIds as $index => $itemId) {
                MasterDataItemM::where('type_id', $type->id)
                    ->where('id', $itemId)
                    ->update(['sort_order' => $index + 1]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => __('Sıralama kaydedildi.'),
        ]);
    }

    public function storeItem(Request $request)
    {
        $request->validate([
            'type_id' => 'required|exists:master_data_types,id',
            'name' => 'required|string',
            'parent_id' => 'nullable|exists:master_data_items,id'
        ]);

        // Eğer eklendiği tipin bir parent tipi varsa, parent_id zorunlu olmalı ki zincir kırılamasın
        $type = MasterDataTypeM::find($request->type_id);
        if ($type->parent_id && !$request->parent_id) {
            return back()->with('error', 'Bu öğe bir alt tip olduğu için, bir üst öğeye (parent) bağlanmalıdır.');
        }

        // Noktalı virgül veya yeni satır (\n, \r) ile ayır
        $names = preg_split('/[\n\r;]+/', $request->name);
        $createdIds = [];
        $addedNames = [];

        // 1. Çoklu veri eklemede N+1 sorgusunu önlemek için tüm kullanıcıları tek seferde hafızaya al
        $userMap = UserM::select('id', 'name')->get()->keyBy(function($u) {
            return mb_strtolower(trim($u->name));
        });

        // 2. Binlerce satır eklense dahi veri bütünlüğünü ve hızı garantiye almak için DB Transaction
        $maxSortOrder = (int) MasterDataItemM::where('type_id', $request->type_id)->max('sort_order');

        DB::beginTransaction();
        try {
            foreach ($names as $name) {
                $name = trim($name);
                if (!empty($name)) {
                    // İsim sistemdeki bir kullanıcının adıyla eşleşiyorsa otomatik user_id bağla
                    $matchedUser = $userMap->get(mb_strtolower($name));

                    $item = MasterDataItemM::create([
                        'type_id' => $request->type_id,
                        'name' => $name,
                        'parent_id' => $request->parent_id,
                        'sort_order' => ++$maxSortOrder,
                        'user_id' => $matchedUser ? $matchedUser->id : null
                    ]);
                    $createdIds[] = $item->id;
                    $addedNames[] = $name;
                }
            }

            $count = count($createdIds);
            if ($count > 0) {
                $preview = implode(', ', array_slice($addedNames, 0, 4)) . ($count > 4 ? " ... (+" . ($count - 4) . " veri)" : '');
                
                $batch = MasterDataBatchM::create([
                    'user_id' => auth()->id(),
                    'type_id' => $request->type_id,
                    'count' => $count,
                    'item_ids' => $createdIds,
                    'preview' => $preview,
                    'is_undone' => false,
                ]);

                DB::commit();

                $message = $count > 1 ? "$count adet veri başarıyla eklendi." : "Veri başarıyla eklendi.";
                
                return back()->with('success', $message)
                    ->with('last_batch_id', $batch->id)
                    ->with('last_batch_count', $count)
                    ->with('last_batch_type_name', $type->name)
                    ->with('selectedTypeId', $request->type_id);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Veriler kaydedilirken bir hata oluştu: ' . $e->getMessage())->with('selectedTypeId', $request->type_id);
        }

        return back()->with('error', 'Geçerli bir veri girilmedi.')->with('selectedTypeId', $request->type_id);
    }

    public function undoBatch(MasterDataBatchM $batch)
    {
        if ($batch->is_undone) {
            return back()->with('error', 'Bu işlem grubu daha önce zaten geri alınmış.');
        }

        $itemIds = $batch->item_ids ?? [];
        $deletedCount = MasterDataItemM::whereIn('id', $itemIds)->delete();

        $batch->update(['is_undone' => true]);

        $typeName = $batch->type?->name ?? 'Kategori';
        return back()->with('success', "Geri Alma Başarılı: '{$typeName}' kategorisine eklenen son {$deletedCount} adet veri silindi.")
                     ->with('selectedTypeId', $batch->type_id);
    }

    public function destroyItem(MasterDataItemM $item)
    {
        $typeId = $item->type_id;
        $item->delete();
        return back()->with('success', 'Veri başarıyla silindi.')->with('selectedTypeId', $typeId);
    }

    public function updateItem(Request $request, MasterDataItemM $item, FormFieldS $formFieldService)
    {
        $request->validate([
            'name' => 'required|string',
            'parent_id' => 'nullable|exists:master_data_items,id'
        ]);

        $oldName = trim((string) $item->name);
        $newName = trim((string) $request->name);
        $syncedFieldCount = 0;

        DB::transaction(function () use ($item, $request, $oldName, $newName, $formFieldService, &$syncedFieldCount) {
            $item->update([
                'name' => $newName,
                'parent_id' => $request->parent_id
            ]);

            if ($oldName !== $newName) {
                $syncedFieldCount = $formFieldService->syncMasterDataItemRename((int) $item->type_id, $oldName, $newName);
            }
        });

        $msg = 'Veri başarıyla güncellendi.';
        if ($syncedFieldCount > 0) {
            $msg .= " ({$syncedFieldCount} form şablonu alan koşulu otomatik senkronize edildi.)";
        }

        return back()->with('success', $msg)->with('selectedTypeId', $item->type_id);
    }

    public function destroyMultipleItems(Request $request)
    {
        $request->validate([
            'item_ids' => 'required|array',
            'item_ids.*' => 'exists:master_data_items,id',
            'type_id' => 'required|exists:master_data_types,id'
        ]);

        MasterDataItemM::whereIn('id', $request->item_ids)->delete();

        return back()->with('success', count($request->item_ids) . ' adet veri başarıyla silindi.')->with('selectedTypeId', $request->type_id);
    }

    // API end-point for cascading dropdowns
    public function getItems(Request $request, MasterDataTypeM $type)
    {
        $query = MasterDataItemM::where('type_id', $type->id);
        
        if ($request->has('parent_id') && $request->parent_id != '') {
            $query->where('parent_id', $request->parent_id);
        }

        $items = $query->orderedForType($type)->get(['id', 'name', 'sort_order']);
        
        return response()->json($items);
    }

    /**
     * Seçili Master Data kategorisinin verilerini Excel (.xlsx) olarak dışa aktarır.
     */
    public function exportExcel(Request $request, MasterDataTypeM $type)
    {
        $type->load('parent');
        $hasParent = !empty($type->parent_id);
        $search = trim((string) $request->query('search', ''));

        $query = MasterDataItemM::where('type_id', $type->id);
        if ($hasParent) {
            $query->with('parent:id,name');
        }
        $items = $query->orderedForType($type)->get(['id', 'name', 'parent_id', 'sort_order']);

        if ($search !== '') {
            $needle = mb_strtolower($search, 'UTF-8');
            $items = $items->filter(function ($item) use ($needle, $hasParent) {
                $nameMatch = str_contains(mb_strtolower((string) $item->name, 'UTF-8'), $needle);
                if ($nameMatch) {
                    return true;
                }
                if ($hasParent && $item->parent) {
                    return str_contains(mb_strtolower((string) $item->parent->name, 'UTF-8'), $needle);
                }
                return false;
            })->values();
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheetTitle = mb_substr(preg_replace('/[\\\\\/\?\*\[\]\:]/', '', $type->name) ?: 'MasterData', 0, 31, 'UTF-8');
        $sheet->setTitle($sheetTitle);

        $headers = $hasParent
            ? ['Sıra', $type->parent?->name ?? 'Üst Kategori', $type->name]
            : ['Sıra', $type->name];

        $lastCol = $hasParent ? 'C' : 'B';

        // Başlık satırı
        foreach ($headers as $idx => $title) {
            $col = chr(ord('A') + $idx);
            $sheet->setCellValueExplicit($col . '1', $this->sanitizeExcelCell($title), DataType::TYPE_STRING);
        }

        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A8A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$lastCol}1");

        // Veri satırları
        $rowNum = 2;
        foreach ($items as $idx => $item) {
            $sheet->setCellValue('A' . $rowNum, $idx + 1);
            if ($hasParent) {
                $parentName = $item->parent?->name ?? '';
                $sheet->setCellValueExplicit('B' . $rowNum, $this->sanitizeExcelCell($parentName), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('C' . $rowNum, $this->sanitizeExcelCell((string) $item->name), DataType::TYPE_STRING);
            } else {
                $sheet->setCellValueExplicit('B' . $rowNum, $this->sanitizeExcelCell((string) $item->name), DataType::TYPE_STRING);
            }
            $rowNum++;
        }

        $sheet->getColumnDimension('A')->setWidth(10);
        $sheet->getColumnDimension('B')->setWidth($hasParent ? 32 : 55);
        if ($hasParent) {
            $sheet->getColumnDimension('C')->setWidth(55);
        }

        $slugName = Str::slug($type->name, '_') ?: 'master_data';
        $fileName = $slugName . '_' . now()->format('Ymd_His') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Excel CSV/Formula Injection koruması (=, +, -, @, tab, CR ile başlayan metinleri etkisizleştirir).
     */
    private function sanitizeExcelCell(string $value): string
    {
        if ($value !== '' && preg_match('/^[\=\+\-\@\t\r]/', $value)) {
            return "'" . $value;
        }
        return $value;
    }
}
