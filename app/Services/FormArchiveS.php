<?php

namespace App\Services;

use App\Models\FormEntryM;
use App\Models\FormTemplateM;
use App\Models\UserM;
use Illuminate\Support\Facades\DB;

class FormArchiveS
{
    /**
     * Form kaydının hedef yılını belirler.
     * Öncelik 1: Formun `type = 'year'` alanlarındaki en sık geçen geçerli 4 haneli yıl.
     * Öncelik 2: entry_date yılı (veya güncel yıl).
     */
    public function resolveTargetYear(FormEntryM $entry): int
    {
        $entry->loadMissing('template.fields');
        $yearFieldIds = $entry->template?->fields
            ?->where('type', 'year')
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all() ?? [];

        if (!empty($yearFieldIds)) {
            $topYearRow = DB::table('form_entry_values as v')
                ->join('form_entry_rows as r', 'r.id', '=', 'v.form_entry_row_id')
                ->where('r.form_entry_id', $entry->id)
                ->whereIn('v.form_field_id', $yearFieldIds)
                ->whereNotNull('v.value')
                ->where('v.value', '!=', '')
                ->select('v.value', DB::raw('COUNT(*) as cnt'))
                ->groupBy('v.value')
                ->orderByDesc('cnt')
                ->first();

            if ($topYearRow && preg_match('/^(\d{4})$/', trim((string) $topYearRow->value), $m)) {
                $y = (int) $m[1];
                if ($y >= 1900 && $y <= 2200) {
                    return $y;
                }
            }
        }

        return $entry->entry_date?->year ?? (int) now()->year;
    }

    /**
     * Bellek içi satır dizisinden ekstra SQL sorgusu atmadan hedef yılı çözer.
     */
    public function resolveTargetYearFromRows(FormTemplateM $template, array $rowsData, string $entryDate): int
    {
        $template->loadMissing('fields');
        $yearFieldIds = $template->fields
            ->where('type', 'year')
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        if (!empty($yearFieldIds)) {
            $counts = [];
            foreach ($rowsData as $rawRow) {
                $rowValues = is_array($rawRow) && isset($rawRow['values']) && is_array($rawRow['values'])
                    ? $rawRow['values']
                    : (is_array($rawRow) ? $rawRow : []);

                foreach ($yearFieldIds as $yfId) {
                    $valTrim = trim((string) ($rowValues[$yfId] ?? ''));
                    if (preg_match('/^(\d{4})$/', $valTrim, $m)) {
                        $y = (int) $m[1];
                        if ($y >= 1900 && $y <= 2200) {
                            $counts[$y] = ($counts[$y] ?? 0) + 1;
                        }
                    }
                }
            }

            if (!empty($counts)) {
                arsort($counts);
                return (int) array_key_first($counts);
            }
        }

        return !empty($entryDate) ? (int) date('Y', strtotime($entryDate)) : (int) now()->year;
    }

    /**
     * Seçilen form kayıtlarını (konsolideyse alt parçalarıyla birlikte) arşivler ve kilitler.
     */
    public function archiveEntries(array $entryIds, UserM $performedBy, ?int $overrideYear = null): array
    {
        return DB::transaction(function () use ($entryIds, $performedBy, $overrideYear) {
            $entries = FormEntryM::with(['template.fields', 'children.template.fields'])
                ->whereIn('id', $entryIds)
                ->get();

            $now = now();
            $archivedCount = 0;

            foreach ($entries as $entry) {
                $year = $overrideYear ?: ($entry->target_year ?: $this->resolveTargetYear($entry));
                $entry->is_archived = true;
                $entry->archived_at = $now;
                $entry->archived_by = $performedBy->id;
                $entry->target_year = $year;
                $entry->save();
                $archivedCount++;

                if ($entry->is_consolidated && $entry->children->isNotEmpty()) {
                    foreach ($entry->children as $child) {
                        $childYear = $overrideYear ?: ($child->target_year ?: $year);
                        $child->is_archived = true;
                        $child->archived_at = $now;
                        $child->archived_by = $performedBy->id;
                        $child->target_year = $childYear;
                        $child->save();
                    }
                }
            }

            return [
                'count' => $archivedCount,
                'entries' => $entries,
            ];
        });
    }

    /**
     * Seçilen form kayıtlarını arşivden çıkarır ve yeniden işlem yapılabilir hale getirir.
     */
    public function unarchiveEntries(array $entryIds, UserM $performedBy): array
    {
        return DB::transaction(function () use ($entryIds) {
            $entries = FormEntryM::with('children')
                ->whereIn('id', $entryIds)
                ->get();

            $count = 0;
            foreach ($entries as $entry) {
                $entry->is_archived = false;
                $entry->archived_at = null;
                $entry->archived_by = null;
                $entry->save();
                $count++;

                if ($entry->is_consolidated && $entry->children->isNotEmpty()) {
                    foreach ($entry->children as $child) {
                        $child->is_archived = false;
                        $child->archived_at = null;
                        $child->archived_by = null;
                        $child->save();
                    }
                }
            }

            return [
                'count' => $count,
                'entries' => $entries,
            ];
        });
    }

    /**
     * Kullanıcının görebildiği temel sorgu üzerinden tek hafif GROUP BY ile
     * Yıl → Durum klasör ağacı sayaçlarını oluşturur.
     */
    public function buildFolderSummary($baseQuery, bool $canSeeMasterMerge = true): array
    {
        $rows = (clone $baseQuery)
            ->whereNull('parent_id')
            ->selectRaw('COALESCE(target_year, YEAR(entry_date)) as folder_year, status, is_archived, is_master_merge, COUNT(*) as cnt')
            ->groupBy('folder_year', 'status', 'is_archived', 'is_master_merge')
            ->orderByDesc('folder_year')
            ->get();

        $yearsData = [];

        foreach ($rows as $row) {
            $y = (int) ($row->folder_year ?: now()->year);
            $cnt = (int) $row->cnt;
            $isArchived = (bool) $row->is_archived;
            $isMaster = (bool) $row->is_master_merge;
            $status = (string) $row->status;

            if (!isset($yearsData[$y])) {
                $yearsData[$y] = [
                    'year' => $y,
                    'total' => 0,
                    'active_total' => 0,
                    'archived_total' => 0,
                    'folders' => $this->emptyFoldersForYear($y, $canSeeMasterMerge),
                ];
            }

            $yearsData[$y]['total'] += $cnt;

            if ($isArchived) {
                $yearsData[$y]['archived_total'] += $cnt;
                $yearsData[$y]['folders']['archived']['count'] += $cnt;
            } else {
                $yearsData[$y]['active_total'] += $cnt;
                if ($isMaster) {
                    if ($canSeeMasterMerge && isset($yearsData[$y]['folders']['master_merge'])) {
                        $yearsData[$y]['folders']['master_merge']['count'] += $cnt;
                    }
                } elseif (isset($yearsData[$y]['folders'][$status])) {
                    $yearsData[$y]['folders'][$status]['count'] += $cnt;
                }
            }
        }

        krsort($yearsData);
        return $yearsData;
    }

    private function emptyFoldersForYear(int $year, bool $canSeeMasterMerge): array
    {
        $folders = [
            'approved' => [
                'key' => 'approved',
                'label' => "{$year} Onaylananlar",
                'short' => 'Onaylananlar',
                'color' => 'emerald',
                'count' => 0,
            ],
            'submitted' => [
                'key' => 'submitted',
                'label' => "{$year} Onay Bekleyenler",
                'short' => 'Onay Bekleyenler',
                'color' => 'amber',
                'count' => 0,
            ],
            'draft' => [
                'key' => 'draft',
                'label' => "{$year} Taslaklar",
                'short' => 'Taslaklar',
                'color' => 'slate',
                'count' => 0,
            ],
            'rejected' => [
                'key' => 'rejected',
                'label' => "{$year} Reddedilenler",
                'short' => 'Reddedilenler',
                'color' => 'rose',
                'count' => 0,
            ],
        ];

        if ($canSeeMasterMerge) {
            $folders['master_merge'] = [
                'key' => 'master_merge',
                'label' => "{$year} Birleştirilmiş Ana Formlar",
                'short' => 'Ana Formlar',
                'color' => 'indigo',
                'count' => 0,
            ];
        }

        $folders['archived'] = [
            'key' => 'archived',
            'label' => "{$year} Arşivlenenler",
            'short' => 'Arşivlenenler',
            'color' => 'zinc',
            'count' => 0,
        ];

        return $folders;
    }
}
