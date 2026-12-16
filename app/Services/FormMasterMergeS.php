<?php

namespace App\Services;

use App\Models\FormEntryM;
use App\Models\FormTemplateM;
use App\Models\UserM;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FormMasterMergeS
{
    public const STATUS_LABELS = [
        'draft' => 'Taslak',
        'submitted' => 'Onay Bekliyor',
        'approved' => 'Onaylandı',
        'rejected' => 'Reddedildi',
        'manual' => 'Manuel Eklendi',
    ];

    /**
     * Hibrit Ana Veri Formu birleştirmesine dahil edilebilecek kaynak kayıtları getirir.
     * Çift sayımı önlemek için yalnızca yaprak kayıtlar (veya alt parçası olmayan kayıtlar) seçilir.
     */
    public function getEligibleSourceEntries(FormTemplateM $template, array $filters = []): Collection
    {
        $query = FormEntryM::with(['user.group', 'template'])
            ->withCount('rows')
            ->where('form_template_id', $template->id)
            ->where('is_master_merge', false)
            ->where(function ($q) {
                $q->where('is_consolidated', false)
                    ->orWhereDoesntHave('children');
            });

        $statuses = array_values(array_intersect(
            array_map('strval', (array) ($filters['statuses'] ?? [])),
            ['draft', 'submitted', 'approved', 'rejected']
        ));
        if (!empty($statuses)) {
            $query->whereIn('status', $statuses);
        }

        if (!empty($filters['target_year'])) {
            $year = (int) $filters['target_year'];
            $query->whereRaw('COALESCE(target_year, YEAR(entry_date)) = ?', [$year]);
        }

        if (empty($filters['include_archived'])) {
            $query->where('is_archived', false);
        }

        if (!empty($filters['user_ids']) && is_array($filters['user_ids'])) {
            $query->whereIn('user_id', array_map('intval', $filters['user_ids']));
        }

        if (!empty($filters['entry_ids']) && is_array($filters['entry_ids'])) {
            $query->whereIn('id', array_map('intval', $filters['entry_ids']));
        }

        return $query
            ->orderBy('user_id', 'asc')
            ->orderBy('entry_date', 'desc')
            ->orderBy('id', 'asc')
            ->get();
    }

    /**
     * Seçilen kaynak kayıtları bağımsız tek bir Ana Veri Formu kopyası olarak birleştirir.
     * Kaynak kullanıcıların orijinal formlarına dokunulmaz.
     */
    public function createMasterMerge(FormTemplateM $template, UserM $performedBy, array $options): FormEntryM
    {
        @set_time_limit(180);
        $template->loadMissing('fields');

        $filters = [
            'statuses' => $options['statuses'] ?? ['draft', 'submitted', 'approved'],
            'target_year' => !empty($options['target_year']) ? (int) $options['target_year'] : null,
            'include_archived' => !empty($options['include_archived']),
            'user_ids' => $options['user_ids'] ?? null,
            'entry_ids' => $options['entry_ids'] ?? null,
        ];

        $sources = $this->getEligibleSourceEntries($template, $filters);

        if ($sources->isEmpty()) {
            throw new \Exception('Seçilen kriterlere uygun birleştirilecek form verisi bulunamadı.');
        }

        $includeStatusTag = !empty($options['include_status_tag']);
        $statusesUsed = $sources->pluck('status')->unique()->values()->all();
        $sourceIds = $sources->pluck('id')->map(fn($id) => (int) $id)->all();
        $resolvedYear = !empty($options['target_year'])
            ? (int) $options['target_year']
            : (int) ($sources->pluck('target_year')->filter()->countBy()->sortDesc()->keys()->first() ?? now()->year);

        $title = trim((string) ($options['title'] ?? ''));
        if ($title === '') {
            $title = "{$template->name} - Ana Veri Formu ({$resolvedYear})";
        }

        return DB::transaction(function () use (
            $template,
            $performedBy,
            $sources,
            $sourceIds,
            $statusesUsed,
            $includeStatusTag,
            $resolvedYear,
            $title
        ) {
            $masterEntry = FormEntryM::create([
                'form_template_id' => $template->id,
                'user_id' => $performedBy->id,
                'entry_date' => now()->format('Y-m-d'),
                'target_year' => $resolvedYear,
                'status' => 'draft',
                'title' => $title,
                'is_consolidated' => false,
                'is_master_merge' => true,
                'is_archived' => false,
                'template_snapshot' => $template->fields->toArray(),
                'master_merge_meta' => [
                    'include_status_tag' => $includeStatusTag,
                    'statuses' => $statusesUsed,
                    'source_entry_ids' => $sourceIds,
                    'source_count' => count($sourceIds),
                    'merged_by' => $performedBy->id,
                    'merged_by_name' => $performedBy->name,
                    'merged_at' => now()->toDateTimeString(),
                ],
            ]);

            $sourceMap = $sources->keyBy('id');

            // 1. Tek sorguda tüm kaynak satırları çek
            $sourceRows = DB::table('form_entry_rows')
                ->whereIn('form_entry_id', $sourceIds)
                ->orderBy('form_entry_id')
                ->orderBy('row_order')
                ->get(['id', 'form_entry_id']);

            if ($sourceRows->isEmpty()) {
                return $masterEntry;
            }

            // 2. Kaynak hücre değerlerini küçük gruplar halinde çek (MySQL paket limiti dostu)
            $valuesByOldRowId = [];
            foreach (array_chunk($sourceIds, 5) as $idChunk) {
                $rawValues = DB::table('form_entry_values as v')
                    ->join('form_entry_rows as r', 'r.id', '=', 'v.form_entry_row_id')
                    ->whereIn('r.form_entry_id', $idChunk)
                    ->get(['v.form_entry_row_id', 'v.form_field_id', 'v.value']);

                foreach ($rawValues as $rv) {
                    $valuesByOldRowId[(int) $rv->form_entry_row_id][(int) $rv->form_field_id] = $rv->value;
                }
            }

            $now = now();
            $rowInserts = [];
            $rowOrder = 0;

            foreach ($sourceRows as $sr) {
                $srcEntry = $sourceMap->get((int) $sr->form_entry_id);
                $rowInserts[] = [
                    'form_entry_id' => $masterEntry->id,
                    'row_order' => $rowOrder++,
                    'source_entry_id' => (int) $sr->form_entry_id,
                    'source_status' => $srcEntry ? (string) $srcEntry->status : null,
                    'source_user_name' => $srcEntry?->user?->name ?? 'Bilinmiyor',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rowInserts, 250) as $chunk) {
                DB::table('form_entry_rows')->insert($chunk);
            }

            $newRowIdsByOrder = DB::table('form_entry_rows')
                ->where('form_entry_id', $masterEntry->id)
                ->orderBy('row_order')
                ->pluck('id', 'row_order')
                ->all();

            $valueBatch = [];
            $batchBytes = 0;
            $snapshotRows = [];
            $idx = 0;

            foreach ($sourceRows as $sr) {
                $newRowId = $newRowIdsByOrder[$idx] ?? null;
                $rowVals = $valuesByOldRowId[(int) $sr->id] ?? [];

                $snapshotRows[] = [
                    'row_order' => $idx,
                    'values' => $rowVals,
                ];

                if ($newRowId) {
                    foreach ($rowVals as $fieldId => $val) {
                        $this->pushValueAndFlush($valueBatch, $batchBytes, [
                            'form_entry_row_id' => (int) $newRowId,
                            'form_field_id' => (int) $fieldId,
                            'value' => $val,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
                $idx++;
            }

            if (!empty($valueBatch)) {
                DB::table('form_entry_values')->insert($valueBatch);
            }

            if (!empty($snapshotRows)) {
                app(FormEntryS::class)->createVersionSnapshot($masterEntry, $performedBy, 'draft', $snapshotRows, 'master_merge');
            }

            return $masterEntry;
        });
    }

    /**
     * Ana Veri Formu üzerinde yapılan değişiklikleri normal kaydeder veya yeni bir ana form olarak Farklı Kaydeder.
     */
    public function saveMasterMerge(
        FormEntryM $sourceMaster,
        UserM $performedBy,
        string $entryDate,
        array $rowsData,
        ?string $title = null,
        bool $saveAs = false,
        array $rowMetaList = []
    ): FormEntryM {
        @set_time_limit(180);
        $sourceMaster->loadMissing('template.fields');
        $template = $sourceMaster->template;
        $formEntryS = app(FormEntryS::class);
        $archiveS = app(FormArchiveS::class);

        return DB::transaction(function () use (
            $sourceMaster,
            $template,
            $performedBy,
            $entryDate,
            $rowsData,
            $title,
            $saveAs,
            $rowMetaList,
            $formEntryS,
            $archiveS
        ) {
            if ($saveAs) {
                $targetTitle = trim((string) $title);
                if ($targetTitle === '') {
                    $targetTitle = ($sourceMaster->title ?: $template->name) . ' (Kopya)';
                }
                $meta = is_array($sourceMaster->master_merge_meta) ? $sourceMaster->master_merge_meta : [];
                $meta['saved_from_id'] = $sourceMaster->id;
                $meta['saved_as_at'] = now()->toDateTimeString();
                $meta['saved_as_by'] = $performedBy->id;
                $meta['saved_as_by_name'] = $performedBy->name;

                $targetEntry = FormEntryM::create([
                    'form_template_id' => $sourceMaster->form_template_id,
                    'user_id' => $performedBy->id,
                    'entry_date' => $entryDate,
                    'target_year' => $sourceMaster->target_year,
                    'status' => 'draft',
                    'title' => $targetTitle,
                    'is_consolidated' => false,
                    'is_master_merge' => true,
                    'is_archived' => false,
                    'template_snapshot' => $sourceMaster->template_snapshot ?: $template->fields->toArray(),
                    'master_merge_meta' => $meta,
                ]);
            } else {
                $targetEntry = $sourceMaster;
                $targetEntry->entry_date = $entryDate;
                if ($title !== null && trim($title) !== '') {
                    $targetEntry->title = trim($title);
                }
                $targetEntry->save();
                $targetEntry->rows()->delete();
            }

            $fieldTypes = $template->fields->pluck('type', 'id');

            $disabledConditionMap = [];
            $requiredConditionMap = [];
            foreach ($template->fields as $fItem) {
                $fId = (int) $fItem->id;
                if (!empty($fItem->disabled_condition_value)) {
                    $keys = array_filter(array_map(
                        fn($s) => $formEntryS->normalizeCompareValue((string) $s),
                        explode(',', (string) $fItem->disabled_condition_value)
                    ), fn($s) => $s !== '');
                    if (!empty($keys)) {
                        $disabledConditionMap[$fId] = array_flip($keys);
                    }
                }
                if (!empty($fItem->condition_value)) {
                    $keys = array_filter(array_map(
                        fn($s) => $formEntryS->normalizeCompareValue((string) $s),
                        explode(',', (string) $fItem->condition_value)
                    ), fn($s) => $s !== '');
                    if (!empty($keys)) {
                        $requiredConditionMap[$fId] = array_flip($keys);
                    }
                }
            }

            $preparedRows = [];
            $snapshotRows = [];
            $rowOrder = 0;

            foreach ($rowsData as $idx => $rowData) {
                if (!is_array($rowData)) {
                    continue;
                }

                // Tamamen boş satırı atla
                $hasAnyInput = false;
                foreach ($rowData as $fVal) {
                    if ($fVal !== null && $fVal !== '' && trim((string) $fVal) !== '') {
                        $hasAnyInput = true;
                        break;
                    }
                }
                if (!$hasAnyInput) {
                    continue;
                }

                // Koşullu pasif alanları temizle
                foreach ($template->fields as $tField) {
                    $tfId = (int) $tField->id;
                    if ($formEntryS->isFieldDisabledForRowPublic(
                        $tField,
                        $rowData,
                        null,
                        null,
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
                        } elseif (($normNum = $formEntryS->normalizeNumericString($trimmed)) !== null) {
                            $value = $normNum;
                        }
                    } elseif ($fType === 'date' && is_string($value) && trim($value) !== '') {
                        if (($normDate = $formEntryS->normalizeDateValue($value)) !== null) {
                            $value = $normDate;
                        }
                    }
                    $normalizedValues[(int) $fieldId] = is_array($value) ? json_encode($value) : $value;
                }

                $metaRow = is_array($rowMetaList[$idx] ?? null) ? $rowMetaList[$idx] : [];
                $srcEntryId = !empty($metaRow['source_entry_id']) ? (int) $metaRow['source_entry_id'] : null;
                $srcStatus = !empty($metaRow['source_status']) ? (string) $metaRow['source_status'] : 'manual';
                $srcUserName = !empty($metaRow['source_user_name']) ? (string) $metaRow['source_user_name'] : $performedBy->name;

                $currentOrder = $rowOrder++;
                $preparedRows[] = [
                    'row_order' => $currentOrder,
                    'source_entry_id' => $srcEntryId,
                    'source_status' => mb_substr($srcStatus, 0, 32),
                    'source_user_name' => mb_substr($srcUserName, 0, 150),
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
                        'form_entry_id' => $targetEntry->id,
                        'row_order' => $pRow['row_order'],
                        'source_entry_id' => $pRow['source_entry_id'],
                        'source_status' => $pRow['source_status'],
                        'source_user_name' => $pRow['source_user_name'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                foreach (array_chunk($rowInsertRecords, 250) as $chunk) {
                    DB::table('form_entry_rows')->insert($chunk);
                }

                $rowIdByOrder = DB::table('form_entry_rows')
                    ->where('form_entry_id', $targetEntry->id)
                    ->orderBy('row_order')
                    ->pluck('id', 'row_order')
                    ->all();

                $valueBatch = [];
                $batchBytes = 0;
                foreach ($preparedRows as $pRow) {
                    $rowId = $rowIdByOrder[$pRow['row_order']] ?? null;
                    if (!$rowId) {
                        continue;
                    }
                    foreach ($pRow['values'] as $fieldId => $storedVal) {
                        $this->pushValueAndFlush($valueBatch, $batchBytes, [
                            'form_entry_row_id' => (int) $rowId,
                            'form_field_id' => (int) $fieldId,
                            'value' => $storedVal,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
                if (!empty($valueBatch)) {
                    DB::table('form_entry_values')->insert($valueBatch);
                }
            }

            $targetEntry->target_year = $archiveS->resolveTargetYearFromRows($template, $rowsData, $entryDate);
            $targetEntry->save();

            if (!empty($snapshotRows)) {
                $formEntryS->createVersionSnapshot(
                    $targetEntry,
                    $performedBy,
                    'draft',
                    $snapshotRows,
                    $saveAs ? 'master_merge_save_as' : 'master_merge_update'
                );
            }

            return $targetEntry;
        });
    }

    /**
     * MySQL max_allowed_packet sınırını aşmamak için satır değerlerini hem adet hem byte eşiğine göre böler.
     */
    private function pushValueAndFlush(array &$batch, int &$batchBytes, array $item): void
    {
        $batch[] = $item;
        $batchBytes += 64 + strlen((string) ($item['value'] ?? ''));

        if (count($batch) >= 300 || $batchBytes >= 262144) {
            DB::table('form_entry_values')->insert($batch);
            $batch = [];
            $batchBytes = 0;
        }
    }
}
