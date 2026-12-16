<?php

namespace App\Services;

use App\Models\FormEntryM;
use App\Models\FormEntryVersionM;
use App\Models\FormTemplateM;
use App\Models\MasterDataItemM;
use App\Models\UserM;
use Illuminate\Support\Facades\DB;

class FormEntryS
{
    private static ?int $cachedMaxPacketBytes = null;

    /**
     * MySQL sunucusunun max_allowed_packet değerini (byte cinsinden) önbellekli çözer.
     */
    private function resolveMaxAllowedPacketBytes(): int
    {
        if (self::$cachedMaxPacketBytes !== null) {
            return self::$cachedMaxPacketBytes;
        }

        try {
            $row = DB::selectOne("SHOW VARIABLES LIKE 'max_allowed_packet'");
            $val = isset($row->Value) ? (int) $row->Value : 0;
            self::$cachedMaxPacketBytes = $val > 0 ? $val : 1048576;
        } catch (\Throwable $e) {
            self::$cachedMaxPacketBytes = 1048576;
        }

        return self::$cachedMaxPacketBytes;
    }

    /**
     * Veri girişini veya güncellemesini gerçekleştirir
     */
    public function saveEntry(FormTemplateM $template, UserM $user, string $entryDate, array $rowsData, string $status = 'draft', ?FormEntryM $existingEntry = null, ?string $partitionValue = null): FormEntryM
    {
        return DB::transaction(function () use ($template, $user, $entryDate, $rowsData, $status, $existingEntry, $partitionValue) {

            // Mevcut bir kayıt varsa onu kullan, yoksa yeni oluştur
            $entry = $existingEntry;
            if (!$entry) {
                $entry = new FormEntryM([
                    'form_template_id' => $template->id,
                    'user_id' => $user->id,
                    'entry_date' => $entryDate,
                ]);
            } else {
                $entry->entry_date = $entryDate;
            }

            // Bölümlenmiş (Partition) bilgi ve Başlık ataması
            if ($partitionValue !== null && $partitionValue !== '') {
                $entry->partition_value = $partitionValue;
                $entry->partition_field_id = $template->partition_field_id;
                $dateFormatted = \Carbon\Carbon::parse($entryDate)->format('d.m.Y');
                $entry->title = "{$partitionValue} - {$template->name} ({$dateFormatted})";
            } elseif (empty($entry->title)) {
                $dateFormatted = \Carbon\Carbon::parse($entryDate)->format('d.m.Y');
                $entry->title = "{$template->name} ({$dateFormatted})";
            }

            // Snapshot mantığı (Eğer ilk defa oluşturuluyorsa veya daha snapshot alınmadıysa)
            // Bu sayede şablon değişse bile bu kayıttaki kolonlar bozulmaz.
            if (empty($entry->template_snapshot)) {
                $template->load('fields');
                $entry->template_snapshot = $template->fields->toArray();
            }

            // Status ve Submitted Date mantığı
            if (in_array($status, ['draft', 'submitted'])) {
                $entry->status = $status;
                if ($status === 'submitted') {
                    $entry->submitted_at = now();
                } else {
                    $entry->submitted_at = null;
                }
            }

            $template->loadMissing('fields');
            $entry->target_year = app(FormArchiveS::class)->resolveTargetYearFromRows($template, $rowsData, $entryDate);

            $entry->save();

            // Güvenlik Doğrulaması & Otomatik Satışçı Ataması: filter_by_user_group alanları
            $template->loadMissing('fields');
            $restrictedFields = $template->fields->where('filter_by_user_group', true);
            if ($restrictedFields->isNotEmpty()) {
                $formEntryC = app(\App\Http\Controllers\FormEntryC::class);
                $userScope = $formEntryC->getUserScope($user);

                if (!$userScope['is_admin']) {
                    $allowedNames = array_values(array_filter(array_map('trim', $userScope['allowed_user_names'] ?? [])));
                    $singleAllowedName = count($allowedNames) === 1 ? $allowedNames[0] : null;
                    $allowedNamesNormMap = [];
                    foreach ($allowedNames as $n) {
                        $nNorm = $this->normalizeCompareValue($n);
                        if ($nNorm !== '') {
                            $allowedNamesNormMap[$nNorm] = true;
                        }
                    }

                    $checkRowNum = 0;
                    foreach ($rowsData as $rowKey => $rowData) {
                        $checkRowNum++;
                        if (empty(array_filter($rowData)))
                            continue;

                        foreach ($restrictedFields as $field) {
                            // Yetki kapsamı sadece kullanıcının kendisi ise, hücrede ne yazarsa yazsın kendi adını otomatik ata
                            if ($singleAllowedName !== null) {
                                $rowsData[$rowKey][$field->id] = $singleAllowedName;
                                continue;
                            }

                            $val = $rowData[$field->id] ?? null;
                            if ($val !== null && trim((string) $val) !== '') {
                                $valNorm = $this->normalizeCompareValue((string) $val);
                                if (empty($allowedNamesNormMap[$valNorm])) {
                                    throw new \Exception("Yetkisiz veri girişi (Satır {$checkRowNum}): '{$field->label}' alanında '{$val}' seçme yetkiniz bulunmamaktadır.");
                                }
                            }
                        }
                    }
                }
            }

            // Mevcut satırları temizle ve bellek üzerinde toplu (bulk) insert için hazırla
            $entry->rows()->delete();

            $fieldTypes = $template->fields->pluck('type', 'id');
            $partitionFieldId = $template->partition_field_id;

            // Koşul haritalarını satır döngüsü dışında tek seferde hazırla (pasif alan hayalet verisini temizlemek için)
            $disabledConditionMap = [];
            $requiredConditionMap = [];
            foreach ($template->fields as $fItem) {
                $fId = (int) $fItem->id;
                if (!empty($fItem->disabled_condition_value)) {
                    $condKeys = array_filter(array_map(
                        fn($s) => $this->normalizeCompareValue((string) $s),
                        explode(',', (string) $fItem->disabled_condition_value)
                    ), fn($s) => $s !== '');
                    if (!empty($condKeys)) {
                        $disabledConditionMap[$fId] = array_flip($condKeys);
                    }
                }
                if (!empty($fItem->condition_value)) {
                    $reqKeys = array_filter(array_map(
                        fn($s) => $this->normalizeCompareValue((string) $s),
                        explode(',', (string) $fItem->condition_value)
                    ), fn($s) => $s !== '');
                    if (!empty($reqKeys)) {
                        $requiredConditionMap[$fId] = array_flip($reqKeys);
                    }
                }
            }

            // Otomatik veya varsayılan doldurulan alanlar (kullanıcının girdiği asıl veri sayılmayanlar)
            $nonUserDataFieldIds = $template->fields
                ->filter(fn($f) => in_array($f->type, ['auto_user', 'year']) || (!empty($partitionValue) && $partitionFieldId && $f->id == $partitionFieldId))
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->toArray();

            $rowOrder = 0;
            $preparedRows = [];
            $snapshotRows = [];

            foreach ($rowsData as $rowData) {
                // Eğer satırda otomatik/bölüm alanları haricinde girilmiş hiçbir gerçek veri yoksa bu boş şablon satırını atla
                $hasRealUserInput = false;
                foreach ($rowData as $fieldId => $fVal) {
                    if (in_array((int) $fieldId, $nonUserDataFieldIds)) {
                        continue;
                    }
                    if ($fVal !== null && $fVal !== '' && trim((string) $fVal) !== '') {
                        $hasRealUserInput = true;
                        break;
                    }
                }

                if (!$hasRealUserInput) {
                    continue;
                }

                // Bölümlenmiş form ise kilitli kriter alanını (Örn: İŞYERİ) backend seviyesinde kesinleştir
                if ($partitionValue && $partitionFieldId) {
                    $rowData[$partitionFieldId] = $partitionValue;
                }

                // Pasif veya koşullu pasif alanlarda kalan eski ("hayalet") verileri temizle
                foreach ($template->fields as $tField) {
                    $tfId = (int) $tField->id;
                    if ($this->isFieldDisabledForRow(
                        $tField,
                        $rowData,
                        $partitionValue,
                        $partitionFieldId,
                        $disabledConditionMap[$tfId] ?? null,
                        $requiredConditionMap[$tfId] ?? null
                    )) {
                        $rowData[$tfId] = '';
                    }
                }

                $normalizedValues = [];
                foreach ($rowData as $fieldId => $value) {
                    $fType = $fieldTypes[$fieldId] ?? null;
                    if ($fType === 'number' && is_string($value) && $value !== '') {
                        $trimmed = trim($value);
                        if ($trimmed === '-') {
                            $value = '';
                        } elseif (($normNum = $this->normalizeNumericString($trimmed)) !== null) {
                            $value = $normNum;
                        }
                    } elseif ($fType === 'date' && is_string($value) && trim($value) !== '') {
                        if (($normDate = $this->normalizeDateValue($value)) !== null) {
                            $value = $normDate;
                        }
                    }

                    $normalizedValues[(int) $fieldId] = is_array($value) ? json_encode($value) : $value;
                }

                $currentOrder = $rowOrder++;
                $preparedRows[] = [
                    'row_order' => $currentOrder,
                    'values' => $normalizedValues,
                ];
                $snapshotRows[] = [
                    'row_order' => $currentOrder,
                    'values' => $normalizedValues,
                ];
            }

            if (!empty($preparedRows)) {
                $now = now();
                $rowInsertRecords = [];
                foreach ($preparedRows as $pRow) {
                    $rowInsertRecords[] = [
                        'form_entry_id' => $entry->id,
                        'row_order' => $pRow['row_order'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                foreach (array_chunk($rowInsertRecords, 500) as $rowChunk) {
                    DB::table('form_entry_rows')->insert($rowChunk);
                }

                $rowIdByOrder = DB::table('form_entry_rows')
                    ->where('form_entry_id', $entry->id)
                    ->orderBy('row_order')
                    ->pluck('id', 'row_order')
                    ->all();

                $valueBatch = [];
                foreach ($preparedRows as $pRow) {
                    $rowId = $rowIdByOrder[$pRow['row_order']] ?? null;
                    if (!$rowId) {
                        continue;
                    }
                    foreach ($pRow['values'] as $fieldId => $storedVal) {
                        $valueBatch[] = [
                            'form_entry_row_id' => (int) $rowId,
                            'form_field_id' => (int) $fieldId,
                            'value' => $storedVal,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                        if (count($valueBatch) >= 500) {
                            DB::table('form_entry_values')->insert($valueBatch);
                            $valueBatch = [];
                        }
                    }
                }
                if (!empty($valueBatch)) {
                    DB::table('form_entry_values')->insert($valueBatch);
                }
            }

            if (!empty($snapshotRows)) {
                $this->createVersionSnapshot($entry, $user, $status, $snapshotRows);
            }

            return $entry;
        });
    }

    /**
     * Form entry için versiyon snapshot'ı oluşturur (Değişiklik yoksa mükerrer oluşturmaz, en fazla 10 sürüm saklar)
     */
    public function createVersionSnapshot(FormEntryM $entry, UserM $user, string $status, array $snapshotRows, ?string $actionType = null): ?FormEntryVersionM
    {
        $rowCount = count($snapshotRows);
        if ($rowCount === 0) {
            return null;
        }

        $lastVersion = FormEntryVersionM::where('form_entry_id', $entry->id)
            ->orderBy('version_number', 'desc')
            ->first();

        $newJson = json_encode($snapshotRows, JSON_UNESCAPED_UNICODE);
        if ($newJson === false) {
            $newJson = '';
        }

        $safePacketBytes = max(262144, (int) floor($this->resolveMaxAllowedPacketBytes() * 0.65));
        $isPayloadOversized = ($newJson === '') || (strlen($newJson) > $safePacketBytes);

        // Eğer son versiyon varsa ve satır sayısı + içeriği tamamen aynıysa gereksiz mükerrer versiyon oluşturma
        if ($lastVersion && !$isPayloadOversized) {
            $lastJson = is_array($lastVersion->rows_data)
                ? json_encode($lastVersion->rows_data, JSON_UNESCAPED_UNICODE)
                : (string) $lastVersion->rows_data;
            if ($lastJson === $newJson && $lastVersion->status === $status) {
                return $lastVersion;
            }
        }

        $nextVersionNum = $lastVersion ? ($lastVersion->version_number + 1) : 1;

        if (!$actionType) {
            $actionType = $status === 'submitted' ? 'submit' : ($lastVersion ? 'update' : 'initial_draft');
        }

        $summary = "{$rowCount} satır veri kaydedildi.";
        if ($lastVersion) {
            $diffCount = $rowCount - $lastVersion->row_count;
            if ($diffCount > 0) {
                $summary .= " (+{$diffCount} yeni satır)";
            } elseif ($diffCount < 0) {
                $summary .= " (" . abs($diffCount) . " satır silindi)";
            }
        }
        if ($isPayloadOversized) {
            $summary .= ' (Yüksek satır hacmi nedeniyle özet sürüm kaydedildi)';
        }

        $newVersion = FormEntryVersionM::create([
            'form_entry_id' => $entry->id,
            'version_number' => $nextVersionNum,
            'status' => $status,
            'action_type' => $actionType,
            'user_id' => $user->id,
            'row_count' => $rowCount,
            'rows_data' => $isPayloadOversized ? [] : $snapshotRows,
            'summary' => $summary,
        ]);

        // Versiyon geçmişi en fazla 10 adet tutulur
        $allVersionsCount = FormEntryVersionM::where('form_entry_id', $entry->id)->count();
        if ($allVersionsCount > 10) {
            $excess = $allVersionsCount - 10;
            $oldestIds = FormEntryVersionM::where('form_entry_id', $entry->id)
                ->orderBy('version_number', 'asc')
                ->take($excess)
                ->pluck('id');
            FormEntryVersionM::whereIn('id', $oldestIds)->delete();
        }

        return $newVersion;
    }

    /**
     * Kullanıcının görebileceği entry'leri yetkilerine göre filtreler
     */
    public function getVisibleEntriesQuery(UserM $user)
    {
        $permissionS = app(PermissionS::class);
        $query = FormEntryM::with(['template', 'user'])->where('is_master_merge', false);

        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi')
            || $permissionS->hasPermission($user, 'roles.manage')
            || (int) $user->id === 1;

        if ($isSuperAdmin || $permissionS->hasPermission($user, 'form_entries.view_all')) {
            return $query; // Herkesin verisi (Ana Veri Formları hariç - özerk /master-forms alanındadır)
        }

        if ($permissionS->hasPermission($user, 'form_entries.view_group')) {
            // Yöneticisi olduğu gruplardaki kullanıcıların verileri
            $managedGroupIds = $user->managedGroups()->pluck('groups.id');
            $userIdsInGroups = UserM::whereIn('group_id', $managedGroupIds)->pluck('id')->toArray();

            // Kendi verilerini de görebilmeli
            $userIdsInGroups[] = $user->id;

            return $query->whereIn('user_id', array_unique($userIdsInGroups));
        }

        if ($permissionS->hasPermission($user, 'form_entries.view_own')) {
            return $query->where('user_id', $user->id);
        }

        // Hiçbir yetkisi yoksa
        return $query->where('id', 0);
    }

    /**
     * Seçilen parçalı form kayıtlarını tek bir ana (konsolide) form altında birleştirir
     * veya kullanıcının aynı şablon için mevcut konsolide formuna ekler.
     */
    public function consolidateEntries(array $entryIds, UserM $performedBy): FormEntryM
    {
        return DB::transaction(function () use ($entryIds, $performedBy) {
            $entries = FormEntryM::with(['template.fields', 'rows.values', 'user'])
                ->whereIn('id', $entryIds)
                ->orderBy('entry_date', 'asc')
                ->get();

            if ($entries->isEmpty()) {
                throw new \Exception('Birleştirilecek form parçası bulunamadı.');
            }

            if ($entries->contains(fn($e) => $e->is_consolidated || $e->parent_id !== null)) {
                throw new \Exception('Seçilen kayıtlardan bazıları zaten bir konsolide forma bağlı veya konsolide ana formdur.');
            }

            $templateIds = $entries->pluck('form_template_id')->unique();
            if ($templateIds->count() > 1) {
                throw new \Exception('Yalnızca aynı şablona ait formlar birleştirilebilir.');
            }

            $userIds = $entries->pluck('user_id')->unique();
            if ($userIds->count() > 1) {
                throw new \Exception('Farklı personellere ait form parçaları birleştirilemez. Yalnızca aynı personelin girdiği parçalar birleştirilebilir.');
            }

            $template = $entries->first()->template;
            $firstEntry = $entries->first();

            // Aynı kullanıcı + aynı şablon için mevcut benzersiz konsolide kaydı kontrol et
            $existingConsolidated = FormEntryM::with(['children'])
                ->where('form_template_id', $template->id)
                ->where('user_id', $firstEntry->user_id)
                ->where('is_consolidated', true)
                ->orderBy('id', 'asc')
                ->first();

            if ($existingConsolidated) {
                if ($existingConsolidated->status === 'approved') {
                    throw new \Exception("#{$existingConsolidated->id} numaralı konsolide form onaylandığı için yeni parça eklenemez. Önce onay geri alma veya revizyon işlemi yapılmalıdır.");
                }

                $startOrder = ($existingConsolidated->rows()->max('row_order') ?? -1) + 1;
                $this->appendEntriesToConsolidatedParent($existingConsolidated, $entries, $startOrder);

                $existingConsolidated->load('children');
                $allPartLabels = $existingConsolidated->children->map(function ($e) {
                    return $e->partition_value ?: "#{$e->id}";
                })->unique()->filter()->values()->toArray();

                $allPartsStr = implode(', ', $allPartLabels);
                $dateFormatted = $existingConsolidated->entry_date
                    ? $existingConsolidated->entry_date->format('d.m.Y')
                    : now()->format('d.m.Y');

                $existingConsolidated->title = "Konsolide Form ({$allPartsStr}) - {$template->name} ({$dateFormatted})";
                if ($entries->contains(fn($e) => $e->status === 'draft')) {
                    $existingConsolidated->status = 'draft';
                    $existingConsolidated->submitted_at = null;
                }
                $existingConsolidated->save();

                return $existingConsolidated;
            }

            if ($entries->count() < 2) {
                throw new \Exception('İlk birleştirme işlemi için en az 2 adet parçalı form seçilmelidir.');
            }

            // Bölüm isimlerini topla (Örn: KAPAK, PREFORM, LEVHA)
            $partitionLabels = $entries->map(function ($e) {
                return $e->partition_value ?: "#{$e->id}";
            })->unique()->filter()->values()->toArray();

            $partsStr = implode(', ', $partitionLabels);
            $entryDate = $firstEntry->entry_date ? $firstEntry->entry_date->format('Y-m-d') : now()->format('Y-m-d');
            $dateFormatted = \Carbon\Carbon::parse($entryDate)->format('d.m.Y');

            // Durum tespiti: Tüm parçalar 'approved' ise 'approved', en az bir parça 'draft' ise 'draft', aksi halde 'submitted'
            $allApproved = $entries->every(fn($e) => $e->status === 'approved');
            $hasDraft = $entries->contains(fn($e) => $e->status === 'draft');
            $status = $allApproved ? 'approved' : ($hasDraft ? 'draft' : 'submitted');

            // Konsolide Parent Entry Oluştur
            $parent = new FormEntryM([
                'form_template_id' => $template->id,
                'user_id' => $firstEntry->user_id,
                'entry_date' => $entryDate,
                'status' => $status,
                'is_consolidated' => true,
                'parent_id' => null,
                'partition_value' => null,
                'partition_field_id' => $template->partition_field_id,
                'title' => "Konsolide Form ({$partsStr}) - {$template->name} ({$dateFormatted})",
                'submitted_at' => $status === 'draft' ? null : now(),
            ]);

            if ($allApproved) {
                $latestApprovedChild = $entries
                    ->filter(fn($e) => !empty($e->approved_by))
                    ->sortByDesc('approved_at')
                    ->first();

                $parent->approved_by = $latestApprovedChild?->approved_by ?? $performedBy->id;
                $parent->approved_at = $latestApprovedChild?->approved_at ?? now();
                $parent->submitted_at = $latestApprovedChild?->submitted_at
                    ?? $entries->pluck('submitted_at')->filter()->min()
                    ?? now();
            }

            $template->loadMissing('fields');
            $parent->template_snapshot = $template->fields->toArray();
            $parent->save();

            $this->appendEntriesToConsolidatedParent($parent, $entries, 0);

            return $parent;
        });
    }

    /**
     * Seçilen parçalı kayıtların satırlarını konsolide ana forma kopyalar ve parent_id bağını kurar.
     */
    private function appendEntriesToConsolidatedParent(FormEntryM $parent, $entries, int $startOrder = 0): void
    {
        $parentRowOrder = $startOrder;
        foreach ($entries as $childEntry) {
            foreach ($childEntry->rows as $childRow) {
                $newRow = $parent->rows()->create([
                    'row_order' => $parentRowOrder++
                ]);

                foreach ($childRow->values as $childVal) {
                    $newRow->values()->create([
                        'form_field_id' => $childVal->form_field_id,
                        'value' => $childVal->value
                    ]);
                }
            }

            $childEntry->parent_id = $parent->id;
            $childEntry->save();
        }
    }

    /**
     * Konsolide ana form düzenlendiğinde/onaya gönderildiğinde güncel satırları ve statüyü bağlı parçalara senkronize eder.
     */
    public function syncConsolidatedParentToChildren(FormEntryM $parent, string $status): void
    {
        if (!$parent->is_consolidated) {
            return;
        }

        DB::transaction(function () use ($parent, $status) {
            $parent->load(['children', 'rows.values', 'template']);
            $partitionFieldId = $parent->partition_field_id ?: $parent->template?->partition_field_id;

            $groupedRows = collect();
            if ($partitionFieldId) {
                $groupedRows = $parent->rows->groupBy(function ($row) use ($partitionFieldId) {
                    $valObj = $row->values->firstWhere('form_field_id', $partitionFieldId);
                    return mb_strtolower(trim((string) ($valObj?->value ?? '')), 'UTF-8');
                });
            }

            foreach ($parent->children as $child) {
                if ($partitionFieldId) {
                    $childKey = mb_strtolower(trim((string) $child->partition_value), 'UTF-8');
                    $matchingRows = $groupedRows->get($childKey, collect());

                    if ($matchingRows->isNotEmpty()) {
                        $child->rows()->delete();
                        $rowOrder = 0;
                        foreach ($matchingRows as $pRow) {
                            $newChildRow = $child->rows()->create(['row_order' => $rowOrder++]);
                            foreach ($pRow->values as $pVal) {
                                $newChildRow->values()->create([
                                    'form_field_id' => $pVal->form_field_id,
                                    'value' => $pVal->value,
                                ]);
                            }
                        }
                    }
                }

                if ($status === 'submitted' && $child->status === 'draft') {
                    $child->status = 'submitted';
                    $child->submitted_at = now();
                    $child->save();
                } elseif ($status === 'draft' && $child->status === 'submitted') {
                    $child->status = 'draft';
                    $child->submitted_at = null;
                    $child->save();
                }
            }
        });
    }

    /**
     * Bir alt parça yeniden onaylandığında bağlı olduğu konsolide ana formun satırlarını
     * tüm alt parçaların güncel satırlarından yeniden derler.
     */
    public function rebuildConsolidatedParentRows(FormEntryM $parent): void
    {
        if (!$parent->is_consolidated) {
            return;
        }

        DB::transaction(function () use ($parent) {
            $parent->load([
                'children' => fn($q) => $q->orderBy('id', 'asc'),
                'children.rows.values',
            ]);

            $parent->rows()->delete();

            $parentRowOrder = 0;
            foreach ($parent->children as $child) {
                foreach ($child->rows as $childRow) {
                    $newRow = $parent->rows()->create([
                        'row_order' => $parentRowOrder++,
                    ]);

                    foreach ($childRow->values as $childVal) {
                        $newRow->values()->create([
                            'form_field_id' => $childVal->form_field_id,
                            'value' => $childVal->value,
                        ]);
                    }
                }
            }

            $parent->touch();
        });
    }

    /**
     * Konsolide formu dağıtır (çözer) ve parçaları bağımsız hale getirir.
     */
    public function dissolveConsolidation(FormEntryM $parentEntry, UserM $performedBy): bool
    {
        return DB::transaction(function () use ($parentEntry) {
            if (!$parentEntry->is_consolidated) {
                throw new \Exception('Bu form bir konsolide ana form değildir.');
            }

            // Alt parçaların parent_id bağını kopar
            $parentEntry->children()->update(['parent_id' => null]);

            // Ana formun satırlarını ve kendisini sil
            $parentEntry->rows()->delete();
            $parentEntry->delete();

            return true;
        });
    }

    /**
     * Form kaydının onaya gönderilmeden önce tüm zorunlu alanlarının (koşullu zorunluluk dahil)
     * ve hiyerarşik (cascading) master_data eşleşmelerinin eksiksiz/geçerli olup olmadığını doğrular.
     *
     * @return string[] Hata mesajları listesi (boşsa geçerlidir)
     */
    public function validateEntryForSubmission(FormEntryM $entry): array
    {
        $entry->loadMissing(['template.fields.masterDataType', 'rows.values']);

        $partLabel = !empty($entry->partition_value) ? $entry->partition_value : null;
        $partitionFieldId = $entry->partition_field_id ?: $entry->template?->partition_field_id;

        $rows = [];
        foreach ($entry->rows as $row) {
            $rows[] = $row->values->pluck('value', 'form_field_id')->toArray();
        }

        if (!$entry->template) {
            return ['Form şablonu bulunamadı.'];
        }

        return $this->validateRowsForSubmission(
            $entry->template,
            $rows,
            $partLabel,
            $partitionFieldId,
            $partLabel
        );
    }

    /**
     * Ham satır dizisi üzerinde zorunlu alan ve bağlı (cascading) master_data
     * (örn. ÜLKE -> ŞEHİR, İŞYERİ -> RENK) tutarlılık kontrollerini çalıştırır.
     *
     * @return string[] Hata mesajları listesi (boşsa geçerlidir)
     */
    public function validateRowsForSubmission(
        FormTemplateM $template,
        array $rows,
        ?string $partitionValue = null,
        ?int $partitionFieldId = null,
        ?string $partLabel = null
    ): array {
        $template->loadMissing('fields.masterDataType');

        $fields = $template->fields ?? collect();
        $prefix = $partLabel ? "[{$partLabel}] Parçası - " : '';

        if (empty($rows)) {
            return [
                $partLabel
                ? "[{$partLabel}] Parçası: Onaya gönderilecek kayıtlı veri satırı bulunmamaktadır."
                : "Formda onaya gönderilecek kayıtlı veri satırı bulunmamaktadır."
            ];
        }

        // Bağlı (cascading) master_data alanları için tip öğelerini tek hafif sorguda çekip O(1) hash haritaları kur
        $masterTypeIds = $fields->where('type', 'master_data')
            ->pluck('master_data_type_id')
            ->filter()
            ->unique();
        $parentTypeIds = $fields->where('type', 'master_data')
            ->map(fn($f) => $f->masterDataType?->parent_id)
            ->filter()
            ->unique();
        $allNeededTypeIds = $masterTypeIds->merge($parentTypeIds)->unique()->values()->all();

        $masterFieldByTypeId = [];
        foreach ($fields as $fItem) {
            if (($fItem->type ?? null) === 'master_data' && !empty($fItem->master_data_type_id)) {
                $masterFieldByTypeId[(int) $fItem->master_data_type_id] = $fItem;
            }
        }

        $typeHasItems = [];          // [type_id] => bool
        $parentLookup = [];          // [type_id][normName] => ['id' => int, 'name' => string]
        $parentFoldLookup = [];      // [type_id][foldName] => ['id' => int, 'name' => string]
        $childLookup = [];           // [type_id][parent_id][normName] => true
        $childFoldLookup = [];       // [type_id][parent_id][foldName] => true
        $hasChildrenByParent = [];   // [type_id][parent_id] => bool

        if (!empty($allNeededTypeIds)) {
            $rawMdItems = DB::table('master_data_items')
                ->whereIn('type_id', $allNeededTypeIds)
                ->get(['id', 'type_id', 'parent_id', 'name']);

            foreach ($rawMdItems as $mdItem) {
                $tId = (int) $mdItem->type_id;
                $pId = $mdItem->parent_id !== null ? (int) $mdItem->parent_id : 0;
                $nameStr = (string) $mdItem->name;
                $nameNorm = $this->normalizeCompareValue($nameStr);
                $nameFold = $this->foldTurkishValue($nameStr);

                $typeHasItems[$tId] = true;
                if ($nameNorm !== '' && !isset($parentLookup[$tId][$nameNorm])) {
                    $parentLookup[$tId][$nameNorm] = ['id' => (int) $mdItem->id, 'name' => $nameStr];
                }
                if ($nameFold !== '' && !isset($parentFoldLookup[$tId][$nameFold])) {
                    $parentFoldLookup[$tId][$nameFold] = ['id' => (int) $mdItem->id, 'name' => $nameStr];
                }
                if ($pId > 0) {
                    $hasChildrenByParent[$tId][$pId] = true;
                    if ($nameNorm !== '') {
                        $childLookup[$tId][$pId][$nameNorm] = true;
                    }
                    if ($nameFold !== '') {
                        $childFoldLookup[$tId][$pId][$nameFold] = true;
                    }
                }
            }
        }

        $effectivePartitionFieldId = $partitionFieldId ?: $template->partition_field_id;
        $disabledConditionMap = [];
        $requiredConditionMap = [];
        $calcConditionMap = [];
        $allowedYearsByField = [];
        $allowedYearsDisplay = [];
        $allowedSelectByField = [];
        $allowedUsersByField = [];
        $allowedUsersFoldByField = [];
        $hasUserListField = false;

        foreach ($fields as $fItem) {
            $fId = (int) $fItem->id;
            $fType = $fItem->type ?? null;
            if ($fType === 'user_list') {
                $hasUserListField = true;
            }
            if ($fType === 'year') {
                $years = $this->resolveAllowedYears($fItem);
                if (!empty($years)) {
                    $allowedYearsByField[$fId] = array_flip($years);
                    $allowedYearsDisplay[$fId] = implode(', ', $years);
                }
            } elseif ($fType === 'select') {
                $selectOpts = $this->resolveAllowedSelectOptions($fItem);
                foreach ($selectOpts as $sOpt) {
                    $sNorm = $this->normalizeCompareValue($sOpt);
                    if ($sNorm !== '') {
                        $allowedSelectByField[$fId][$sNorm] = true;
                    }
                }
            }

            if (!empty($fItem->disabled_condition_value)) {
                $condKeys = array_filter(array_map(
                    fn($s) => $this->normalizeCompareValue((string) $s),
                    explode(',', (string) $fItem->disabled_condition_value)
                ), fn($s) => $s !== '');
                if (!empty($condKeys)) {
                    $disabledConditionMap[$fId] = array_flip($condKeys);
                }
            }
            if (!empty($fItem->condition_value)) {
                $reqKeys = array_filter(array_map(
                    fn($s) => $this->normalizeCompareValue((string) $s),
                    explode(',', (string) $fItem->condition_value)
                ), fn($s) => $s !== '');
                if (!empty($reqKeys)) {
                    $requiredConditionMap[$fId] = array_flip($reqKeys);
                }
            }
            if (!empty($fItem->calc_condition_value)) {
                $calcKeys = array_filter(array_map(
                    fn($s) => $this->normalizeCompareValue((string) $s),
                    explode(',', (string) $fItem->calc_condition_value)
                ), fn($s) => $s !== '');
                if (!empty($calcKeys)) {
                    $calcConditionMap[$fId] = array_flip($calcKeys);
                }
            }
        }

        if ($hasUserListField) {
            $activeUsers = DB::table('users')
                ->where('is_active', true)
                ->get(['id', 'name']);

            foreach ($fields as $fItem) {
                if (($fItem->type ?? null) !== 'user_list') {
                    continue;
                }
                $fId = (int) $fItem->id;
                $excludedIds = $this->resolveExcludedUserIds($fItem);
                $excludedMap = !empty($excludedIds) ? array_flip($excludedIds) : [];
                $allowedUsersByField[$fId] = [];
                $allowedUsersFoldByField[$fId] = [];

                foreach ($activeUsers as $u) {
                    if (isset($excludedMap[(int) $u->id])) {
                        continue;
                    }
                    $uNorm = $this->normalizeCompareValue((string) $u->name);
                    $uFold = $this->foldTurkishValue((string) $u->name);
                    if ($uNorm !== '') {
                        $allowedUsersByField[$fId][$uNorm] = true;
                    }
                    if ($uFold !== '') {
                        $allowedUsersFoldByField[$fId][$uFold] = true;
                    }
                }
            }
        }

        $errors = [];
        $rowCount = count($rows);
        $rowNum = 0;

        foreach ($rows as $rawRow) {
            $rowNum++;
            $rowValues = is_array($rawRow) && isset($rawRow['values']) && is_array($rawRow['values'])
                ? $rawRow['values']
                : (is_array($rawRow) ? $rawRow : []);

            // Satır tamamen boşsa ve birden fazla satır varsa atla
            $hasVal = false;
            foreach ($rowValues as $val) {
                if ($val !== null && trim((string) $val) !== '') {
                    $hasVal = true;
                    break;
                }
            }
            if (!$hasVal && $rowCount > 1) {
                continue;
            }

            foreach ($fields as $field) {
                $fId = (int) $field->id;
                $fType = $field->type ?? null;
                $preDisabled = $disabledConditionMap[$fId] ?? null;
                $preRequired = $requiredConditionMap[$fId] ?? null;
                $preCalc = $calcConditionMap[$fId] ?? null;

                if ($this->isFieldDisabledForRow($field, $rowValues, $partitionValue, $effectivePartitionFieldId, $preDisabled, $preRequired)) {
                    continue;
                }

                if ($this->isFieldCalculatedForRow($field, $rowValues, $preCalc)) {
                    continue;
                }

                $val = $this->resolveRowFieldValue($fId, $rowValues, $partitionValue, $effectivePartitionFieldId);
                $valTrimmed = $val !== null ? trim((string) $val) : '';

                // Alan doluysa izin verilen liste / format kontrolü (zorunlu olsun ya da olmasın)
                if ($fType === 'year' && $valTrimmed !== '' && !empty($allowedYearsByField[$fId])) {
                    if (!isset($allowedYearsByField[$fId][$valTrimmed])) {
                        $errors[] = "{$prefix}Satır {$rowNum}: [{$field->label}] alanında geçersiz yıl ({$valTrimmed}) bulunmaktadır. İzin verilen yıllar: {$allowedYearsDisplay[$fId]}.";
                        continue;
                    }
                } elseif ($fType === 'select' && $valTrimmed !== '' && !empty($allowedSelectByField[$fId])) {
                    $valNorm = $this->normalizeCompareValue($valTrimmed);
                    if (!isset($allowedSelectByField[$fId][$valNorm])) {
                        $errors[] = "{$prefix}Satır {$rowNum}: [{$field->label}] alanında geçersiz seçenek ({$valTrimmed}) bulunmaktadır.";
                        continue;
                    }
                } elseif ($fType === 'master_data' && !empty($field->master_data_type_id) && $valTrimmed !== '') {
                    $tId = (int) $field->master_data_type_id;
                    $masterType = $field->masterDataType;
                    if ($masterType && !empty($masterType->parent_id)) {
                        $parentTypeId = (int) $masterType->parent_id;
                        $parentField = $masterFieldByTypeId[$parentTypeId] ?? null;

                        if ($parentField) {
                            $parentVal = $this->resolveRowFieldValue((int) $parentField->id, $rowValues, $partitionValue, $effectivePartitionFieldId);
                            $parentTrimmed = $parentVal !== null ? trim((string) $parentVal) : '';

                            if ($parentTrimmed === '') {
                                $errors[] = "{$prefix}Satır {$rowNum}: [{$field->label}] alanı için önce [{$parentField->label}] seçilmelidir.";
                                continue;
                            }

                            $parentNorm = $this->normalizeCompareValue($parentTrimmed);
                            $parentFold = $this->foldTurkishValue($parentTrimmed);
                            $selectedParentItem = $parentLookup[$parentTypeId][$parentNorm]
                                ?? ($parentFoldLookup[$parentTypeId][$parentFold] ?? null);

                            if (!$selectedParentItem) {
                                $errors[] = "{$prefix}Satır {$rowNum}: [{$parentField->label}] alanında geçersiz değer ({$parentTrimmed}) bulunmaktadır.";
                                continue;
                            }

                            $valNorm = $this->normalizeCompareValue($valTrimmed);
                            $valFold = $this->foldTurkishValue($valTrimmed);
                            if (empty($childLookup[$tId][$selectedParentItem['id']][$valNorm])
                                && empty($childFoldLookup[$tId][$selectedParentItem['id']][$valFold])) {
                                $errors[] = "{$prefix}Satır {$rowNum}: [{$field->label}] değeri ({$valTrimmed}), seçili [{$parentField->label}] ({$selectedParentItem['name']}) ile eşleşmemektedir.";
                                continue;
                            }
                        }
                    } elseif (!empty($typeHasItems[$tId])) {
                        $valNorm = $this->normalizeCompareValue($valTrimmed);
                        $valFold = $this->foldTurkishValue($valTrimmed);
                        if (!isset($parentLookup[$tId][$valNorm]) && !isset($parentFoldLookup[$tId][$valFold])) {
                            $errors[] = "{$prefix}Satır {$rowNum}: [{$field->label}] alanında tanımlı olmayan değer ({$valTrimmed}) bulunmaktadır.";
                            continue;
                        }
                    }
                } elseif ($fType === 'user_list' && $valTrimmed !== '') {
                    $valNorm = $this->normalizeCompareValue($valTrimmed);
                    $valFold = $this->foldTurkishValue($valTrimmed);
                    if (empty($allowedUsersByField[$fId][$valNorm]) && empty($allowedUsersFoldByField[$fId][$valFold])) {
                        $errors[] = "{$prefix}Satır {$rowNum}: [{$field->label}] alanında geçersiz veya hariç tutulmuş kullanıcı ({$valTrimmed}) bulunmaktadır.";
                        continue;
                    }
                } elseif ($fType === 'number' && $valTrimmed !== '' && $valTrimmed !== '-') {
                    if ($this->normalizeNumericString($valTrimmed) === null) {
                        $errors[] = "{$prefix}Satır {$rowNum}: [{$field->label}] alanında geçersiz sayısal değer ({$valTrimmed}) bulunmaktadır.";
                        continue;
                    }
                } elseif ($fType === 'date' && $valTrimmed !== '') {
                    if ($this->normalizeDateValue($valTrimmed, false) === null) {
                        $errors[] = "{$prefix}Satır {$rowNum}: [{$field->label}] alanında geçersiz tarih ({$valTrimmed}) bulunmaktadır.";
                        continue;
                    }
                }

                if ($this->isMasterDataDisabledForRowFast($field, $masterFieldByTypeId, $rowValues, $partitionValue, $effectivePartitionFieldId, $typeHasItems, $parentLookup, $hasChildrenByParent, $parentFoldLookup)) {
                    continue;
                }

                if (!$this->isFieldRequiredForRow($field, $rowValues, $partitionValue, $effectivePartitionFieldId, $preRequired)) {
                    continue;
                }

                if ($valTrimmed === '' || ($fType === 'number' && $valTrimmed === '-')) {
                    $errors[] = "{$prefix}Satır {$rowNum}: [{$field->label}] alanı zorunludur ve boş bırakılamaz.";
                }
            }
        }

        return $errors;
    }

    /**
     * Doğrulama hata listesini kullanıcıya gösterilecek okunabilir formata dönüştürür.
     *
     * @param string[] $errors
     * @return string[]
     */
    public function formatValidationErrorsForFlash(array $errors, bool $isConsolidated = false): array
    {
        $maxErrors = 15;
        $total = count($errors);
        $displayErrors = array_slice($errors, 0, $maxErrors);

        if ($total > $maxErrors) {
            $remaining = $total - $maxErrors;
            $displayErrors[] = "...ve {$remaining} adet daha eksik veya hatalı alan bulunmaktadır.";
        }

        $displayErrors[] = $isConsolidated
            ? "Onaya göndermeden önce ilgili parçaları açıp 'Düzenle' butonunu kullanarak eksik veya hatalı alanları düzeltiniz."
            : "Onaya göndermeden önce 'Düzenle' butonunu kullanarak eksik veya hatalı alanları düzeltiniz.";

        return $displayErrors;
    }

    public function isFieldDisabledForRowPublic(
        $field,
        array $rowValues,
        ?string $partitionValue,
        ?int $partitionFieldId,
        ?array $precomputedDisabledMap = null,
        ?array $precomputedRequiredMap = null
    ): bool {
        return $this->isFieldDisabledForRow($field, $rowValues, $partitionValue, $partitionFieldId, $precomputedDisabledMap, $precomputedRequiredMap);
    }

    private function isFieldDisabledForRow(
        $field,
        array $rowValues,
        ?string $partitionValue,
        ?int $partitionFieldId,
        ?array $precomputedDisabledMap = null,
        ?array $precomputedRequiredMap = null
    ): bool {
        if (!empty($field->is_disabled)) {
            return true;
        }

        if (empty($field->is_disabled_on_condition) || empty($field->condition_field_id)) {
            return false;
        }

        $targetVal = $this->resolveRowFieldValue((int) $field->condition_field_id, $rowValues, $partitionValue, $partitionFieldId);
        if ($targetVal === null || trim((string) $targetVal) === '') {
            return false;
        }

        $targetValStr = $this->normalizeCompareValue((string) $targetVal);

        if (!empty($field->disabled_condition_value)) {
            if ($precomputedDisabledMap !== null) {
                return isset($precomputedDisabledMap[$targetValStr]);
            }
            $disabledList = array_map(
                fn($s) => $this->normalizeCompareValue((string) $s),
                explode(',', (string) $field->disabled_condition_value)
            );
            return in_array($targetValStr, $disabledList, true);
        }

        if (!empty($field->condition_value)) {
            if ($precomputedRequiredMap !== null) {
                return !isset($precomputedRequiredMap[$targetValStr]);
            }
            $conditionList = array_map(
                fn($s) => $this->normalizeCompareValue((string) $s),
                explode(',', (string) $field->condition_value)
            );
            return !in_array($targetValStr, $conditionList, true);
        }

        return false;
    }

    private function isFieldCalculatedForRow($field, array $rowValues, ?array $precomputedCalcMap = null): bool
    {
        if (empty($field->is_calculated)) {
            return false;
        }

        if (!empty($field->calc_condition_field_id) && !empty($field->calc_condition_value)) {
            $val = $rowValues[$field->calc_condition_field_id] ?? null;
            if ($val === null || trim((string) $val) === '') {
                return false;
            }
            $valStr = $this->normalizeCompareValue((string) $val);
            if ($precomputedCalcMap !== null) {
                return isset($precomputedCalcMap[$valStr]);
            }
            $calcList = array_map(
                fn($s) => $this->normalizeCompareValue((string) $s),
                explode(',', (string) $field->calc_condition_value)
            );
            return in_array($valStr, $calcList, true);
        }

        return true;
    }

    private function isFieldRequiredForRow(
        $field,
        array $rowValues,
        ?string $partitionValue,
        ?int $partitionFieldId,
        ?array $precomputedRequiredMap = null
    ): bool {
        if (!empty($field->is_required)) {
            return true;
        }

        if (!empty($field->condition_field_id) && !empty($field->condition_value)) {
            $targetVal = $this->resolveRowFieldValue((int) $field->condition_field_id, $rowValues, $partitionValue, $partitionFieldId);
            if ($targetVal !== null && trim((string) $targetVal) !== '') {
                $targetValStr = $this->normalizeCompareValue((string) $targetVal);
                if ($precomputedRequiredMap !== null) {
                    return isset($precomputedRequiredMap[$targetValStr]);
                }
                $conditionList = array_map(
                    fn($s) => $this->normalizeCompareValue((string) $s),
                    explode(',', (string) $field->condition_value)
                );
                return in_array($targetValStr, $conditionList, true);
            }
        }

        return false;
    }

    private function isMasterDataDisabledForRow($field, $allFields, array $rowValues, ?string $partitionValue, ?int $partitionFieldId, $itemsByType): bool
    {
        if (($field->type ?? null) !== 'master_data' || empty($field->master_data_type_id)) {
            return false;
        }

        $masterType = $field->masterDataType;
        if (!$masterType) {
            return true;
        }

        $typeItems = $itemsByType->get($field->master_data_type_id, collect());

        if (!empty($masterType->parent_id)) {
            $parentField = $allFields->first(
                fn($f) => ($f->type ?? null) === 'master_data' && (int) $f->master_data_type_id === (int) $masterType->parent_id
            );

            if ($parentField) {
                $selectedParentName = $this->resolveRowFieldValue((int) $parentField->id, $rowValues, $partitionValue, $partitionFieldId);
                if ($selectedParentName === null || trim((string) $selectedParentName) === '') {
                    return true;
                }

                $parentLower = $this->normalizeCompareValue((string) $selectedParentName);
                $parentItems = $itemsByType->get($masterType->parent_id, collect());
                $selectedParentItem = $parentItems->first(
                    fn($i) => $this->normalizeCompareValue((string) $i->name) === $parentLower
                );
                if (!$selectedParentItem) {
                    return true;
                }

                return $typeItems->where('parent_id', $selectedParentItem->id)->isEmpty();
            }
        }

        return $typeItems->isEmpty();
    }

    private function isMasterDataDisabledForRowFast(
        $field,
        array $masterFieldByTypeId,
        array $rowValues,
        ?string $partitionValue,
        ?int $partitionFieldId,
        array $typeHasItems,
        array $parentLookup,
        array $hasChildrenByParent,
        array $parentFoldLookup = []
    ): bool {
        if (($field->type ?? null) !== 'master_data' || empty($field->master_data_type_id)) {
            return false;
        }

        $masterType = $field->masterDataType;
        if (!$masterType) {
            return true;
        }

        $typeId = (int) $field->master_data_type_id;

        if (!empty($masterType->parent_id)) {
            $parentTypeId = (int) $masterType->parent_id;
            $parentField = $masterFieldByTypeId[$parentTypeId] ?? null;

            if ($parentField) {
                $selectedParentName = $this->resolveRowFieldValue((int) $parentField->id, $rowValues, $partitionValue, $partitionFieldId);
                if ($selectedParentName === null || trim((string) $selectedParentName) === '') {
                    return true;
                }

                $parentNorm = $this->normalizeCompareValue((string) $selectedParentName);
                $parentFold = $this->foldTurkishValue((string) $selectedParentName);
                $selectedParentItem = $parentLookup[$parentTypeId][$parentNorm]
                    ?? ($parentFoldLookup[$parentTypeId][$parentFold] ?? null);
                if (!$selectedParentItem) {
                    return true;
                }

                return empty($hasChildrenByParent[$typeId][$selectedParentItem['id']]);
            }
        }

        return empty($typeHasItems[$typeId]);
    }

    private function resolveRowFieldValue(int $fieldId, array $rowValues, ?string $partitionValue, ?int $partitionFieldId): mixed
    {
        if ($partitionFieldId && $fieldId === (int) $partitionFieldId && !empty($partitionValue)) {
            return $partitionValue;
        }

        return $rowValues[$fieldId] ?? null;
    }

    public function normalizeCompareValue(?string $value): string
    {
        if ($value === null) {
            return '';
        }
        $clean = str_replace(["\u{00A0}", "\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}"], ' ', $value);
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean));
        if ($clean === '') {
            return '';
        }
        if (class_exists(\Normalizer::class)) {
            $norm = \Normalizer::normalize($clean, \Normalizer::FORM_C);
            if ($norm !== false) {
                $clean = $norm;
            }
        }
        $clean = str_replace(['İ', 'I'], ['i', 'ı'], $clean);
        return mb_strtolower($clean, 'UTF-8');
    }

    public function foldTurkishValue(?string $value): string
    {
        $norm = $this->normalizeCompareValue($value);
        if ($norm === '') {
            return '';
        }
        return strtr($norm, [
            'ı' => 'i',
            'ğ' => 'g',
            'ü' => 'u',
            'ş' => 's',
            'ö' => 'o',
            'ç' => 'c',
        ]);
    }

    /**
     * @return string[]
     */
    public function resolveAllowedYears($field, ?int $currentYear = null): array
    {
        $opts = $field->options ?? [];
        if (is_string($opts)) {
            $decoded = json_decode($opts, true);
            $opts = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($opts)) {
            $opts = [];
        }

        $years = [];
        if (($opts['year_mode'] ?? '') === 'custom' && !empty($opts['year_custom_list'])) {
            foreach (explode(',', (string) $opts['year_custom_list']) as $token) {
                $trimmed = trim($token);
                if ($trimmed !== '' && is_numeric($trimmed)) {
                    $y = (int) $trimmed;
                    if ($y >= 1900 && $y <= 2200) {
                        $years[] = $y;
                    }
                }
            }
        } else {
            $cur = $currentYear ?? (int) date('Y');
            $past = isset($opts['year_past']) ? (int) $opts['year_past'] : 1;
            $future = isset($opts['year_future']) ? (int) $opts['year_future'] : 2;
            for ($y = $cur - $past; $y <= $cur + $future; $y++) {
                $years[] = $y;
            }
        }

        $years = array_values(array_unique($years));
        sort($years);
        return array_map('strval', $years);
    }

    /**
     * @return string[]
     */
    public function resolveAllowedSelectOptions($field): array
    {
        $opts = $field->options ?? [];
        if (is_string($opts)) {
            $decoded = json_decode($opts, true);
            $opts = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($opts) || empty($opts)) {
            return [];
        }

        $result = [];
        if (array_is_list($opts)) {
            foreach ($opts as $item) {
                if (is_array($item)) {
                    $candidate = (string) ($item['value'] ?? $item['name'] ?? $item['id'] ?? '');
                } else {
                    $candidate = (string) $item;
                }
                $trimmed = trim($candidate);
                if ($trimmed !== '') {
                    $result[] = $trimmed;
                }
            }
        } else {
            foreach ($opts as $k => $v) {
                $kTrim = trim((string) $k);
                if ($kTrim !== '') {
                    $result[] = $kTrim;
                }
                if (is_scalar($v)) {
                    $vTrim = trim((string) $v);
                    if ($vTrim !== '') {
                        $result[] = $vTrim;
                    }
                }
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * @return int[]
     */
    public function resolveExcludedUserIds($field): array
    {
        $opts = $field->options ?? [];
        if (is_string($opts)) {
            $decoded = json_decode($opts, true);
            $opts = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($opts) || empty($opts['excluded_user_ids']) || !is_array($opts['excluded_user_ids'])) {
            return [];
        }
        return array_values(array_unique(array_map('intval', $opts['excluded_user_ids'])));
    }

    public function normalizeDateValue(mixed $raw, bool $allowExcelSerial = true): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if (is_int($raw) || is_float($raw)) {
            if (!$allowExcelSerial) {
                return null;
            }
            $num = (float) $raw;
            if ($num >= 25569 && $num <= 73050) {
                try {
                    return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($num)->format('Y-m-d');
                } catch (\Throwable $e) {
                    return null;
                }
            }
            return null;
        }

        $clean = str_replace(["\u{00A0}", "\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}"], ' ', (string) $raw);
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean));
        if ($clean === '') {
            return null;
        }

        if (is_numeric($clean)) {
            if (!$allowExcelSerial) {
                return null;
            }
            $num = (float) $clean;
            if ($num >= 25569 && $num <= 73050) {
                try {
                    return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($num)->format('Y-m-d');
                } catch (\Throwable $e) {
                    return null;
                }
            }
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $clean, $m)) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];
            return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
        }

        if (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/', $clean, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
        }

        return null;
    }

    public function normalizeNumericString(mixed $raw): ?string
    {
        if ($raw === null) {
            return '';
        }
        if (is_int($raw) || is_float($raw)) {
            $num = (float) $raw;
            if (is_nan($num) || is_infinite($num)) {
                return null;
            }
            return abs($num - round($num)) < 0.00001 ? (string) round($num) : (string) round($num, 2);
        }

        $clean = str_replace(["\u{00A0}", "\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}"], ' ', (string) $raw);
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean));
        if ($clean === '' || $clean === '-') {
            return '';
        }

        $compact = str_replace(' ', '', $clean);
        $numStr = null;

        if (preg_match('/^-?\d{1,3}(\.\d{3})*,\d+$/', $compact)) {
            // Türkçe format: nokta binlik, virgül ondalık (örn. 3.125,47)
            $numStr = str_replace(['.', ','], ['', '.'], $compact);
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $compact)) {
            // Türkçe binlik tam sayı (örn. 3.125 veya 1.000.000)
            $numStr = str_replace('.', '', $compact);
        } elseif (preg_match('/^-?\d+,\d+$/', $compact)) {
            // Yalnızca virgüllü ondalık (örn. 12,5)
            $numStr = str_replace(',', '.', $compact);
        } elseif (preg_match('/^-?\d{1,3}(,\d{3})*\.\d+$/', $compact)) {
            // US formatı: virgül binlik, nokta ondalık (örn. 1,250.50)
            $numStr = str_replace(',', '', $compact);
        } elseif (preg_match('/^-?\d+(\.\d+)?$/', $compact)) {
            // Standart sayısal string (örn. 622641.51 veya 1250)
            $numStr = $compact;
        }

        if ($numStr === null || !is_numeric($numStr)) {
            return null;
        }

        $num = (float) $numStr;
        if (is_nan($num) || is_infinite($num)) {
            return null;
        }
        return abs($num - round($num)) < 0.00001 ? (string) round($num) : (string) round($num, 2);
    }
}
