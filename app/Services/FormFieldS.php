<?php

namespace App\Services;

use App\Models\FormFieldM;
use App\Models\FormTemplateM;
use Illuminate\Support\Facades\DB;

class FormFieldS
{
    /**
     * Şablona yeni alan(lar) ekler veya günceller
     */
    public function syncFields(FormTemplateM $template, array $fieldsData): array
    {
        return DB::transaction(function () use ($template, $fieldsData) {
            $incomingIds = [];
            $sortOrder = 0;
            
            foreach ($fieldsData as $fieldData) {
                $fieldId = $fieldData['id'] ?? null;
                $options = null;
                if (isset($fieldData['options']) && $fieldData['options'] !== '') {
                    $options = is_array($fieldData['options']) ? $fieldData['options'] : json_decode($fieldData['options'], true);
                }
                
                $dataToSave = [
                    'label' => $fieldData['label'],
                    'field_key' => str()->slug($fieldData['label']),
                    'type' => $fieldData['type'],
                    'value_type' => $fieldData['value_type'],
                    'options' => $options,
                    'master_data_type_id' => isset($fieldData['master_data_type_id']) && $fieldData['type'] === 'master_data' ? $fieldData['master_data_type_id'] : null,
                    'is_required' => $fieldData['is_required'] ?? false,
                    'is_disabled' => $fieldData['is_disabled'] ?? false,
                    'is_summable' => $fieldData['is_summable'] ?? false,
                    'is_calculated' => $fieldData['is_calculated'] ?? false,
                    'condition_field_id' => $fieldData['condition_field_id'] ?? null,
                    'condition_value' => $this->normalizeConditionValue($fieldData['condition_value'] ?? null),
                    'is_disabled_on_condition' => $fieldData['is_disabled_on_condition'] ?? false,
                    'disabled_condition_value' => $this->normalizeConditionValue($fieldData['disabled_condition_value'] ?? null),
                    'calculation_formula' => $fieldData['calculation_formula'] ?? null,
                    'calc_condition_field_id' => $fieldData['calc_condition_field_id'] ?? null,
                    'calc_condition_value' => $this->normalizeConditionValue($fieldData['calc_condition_value'] ?? null),
                    'filter_by_user_group' => $fieldData['filter_by_user_group'] ?? false,
                    'sort_order' => $sortOrder++
                ];

                if ($fieldId) {
                    // Mevcut alanı güncelle
                    $template->fields()->where('id', $fieldId)->update($dataToSave);
                    $incomingIds[] = (int)$fieldId;
                } else {
                    // Yeni alan ekle
                    $newField = $template->fields()->create($dataToSave);
                    $incomingIds[] = $newField->id;
                }
            }
            
            // Silinen alanları tespit et
            $fieldsToDelete = $template->fields()->whereNotIn('id', $incomingIds)->get();
            
            foreach ($fieldsToDelete as $field) {
                try {
                    $field->delete();
                } catch (\Illuminate\Database\QueryException $e) {
                    if ($e->getCode() == 23000) { // Foreign Key Constraint Violation
                        throw new \Exception("'" . $field->label . "' alanı daha önce doldurulmuş formlarda kullanıldığı için silinemez. Silmek yerine form girişlerini iptal etmeniz veya bu alanın adını değiştirmeniz gerekir.");
                    }
                    throw $e;
                }
            }

            return $incomingIds;
        });
    }

    /**
     * Koşul değer listesini (dizi veya virgüllü metin) trim + tekilleştirerek normalize eder.
     */
    private function normalizeConditionValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $items = is_array($value) ? $value : explode(',', (string) $value);
        $cleaned = [];
        $seen = [];

        foreach ($items as $item) {
            $trimmed = trim((string) $item);
            if ($trimmed === '') {
                continue;
            }
            $key = mb_strtolower($trimmed, 'UTF-8');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $cleaned[] = $trimmed;
        }

        return count($cleaned) > 0 ? implode(',', $cleaned) : null;
    }

    /**
     * Bir Master Data öğesinin adı değiştiğinde, ilgili kategoriye bağlı tüm şablon alanlarının
     * condition_value, disabled_condition_value ve calc_condition_value değerlerini senkronize eder.
     */
    public function syncMasterDataItemRename(int $masterDataTypeId, string $oldName, string $newName): int
    {
        $oldTrimmed = trim($oldName);
        $newTrimmed = trim($newName);
        if ($oldTrimmed === '' || $newTrimmed === '' || $oldTrimmed === $newTrimmed) {
            return 0;
        }

        $sourceFieldIds = FormFieldM::where('type', 'master_data')
            ->where('master_data_type_id', $masterDataTypeId)
            ->pluck('id')
            ->all();

        if (empty($sourceFieldIds)) {
            return 0;
        }

        $dependentFields = FormFieldM::where(function ($q) use ($sourceFieldIds) {
            $q->whereIn('condition_field_id', $sourceFieldIds)
                ->orWhereIn('calc_condition_field_id', $sourceFieldIds);
        })->get();

        $oldLower = mb_strtolower($oldTrimmed, 'UTF-8');
        $updatedCount = 0;

        foreach ($dependentFields as $field) {
            $updates = [];

            if (in_array((int) $field->condition_field_id, $sourceFieldIds, true)) {
                foreach (['condition_value', 'disabled_condition_value'] as $col) {
                    $replaced = $this->replaceTokenInCsv($field->{$col}, $oldLower, $newTrimmed);
                    if ($replaced !== $field->{$col}) {
                        $updates[$col] = $replaced;
                    }
                }
            }

            if (in_array((int) $field->calc_condition_field_id, $sourceFieldIds, true)) {
                $replaced = $this->replaceTokenInCsv($field->calc_condition_value, $oldLower, $newTrimmed);
                if ($replaced !== $field->calc_condition_value) {
                    $updates['calc_condition_value'] = $replaced;
                }
            }

            if (!empty($updates)) {
                $field->update($updates);
                $updatedCount++;
            }
        }

        return $updatedCount;
    }

    private function replaceTokenInCsv(?string $csv, string $oldLower, string $newName): ?string
    {
        if ($csv === null || trim($csv) === '') {
            return $csv;
        }

        $parts = explode(',', $csv);
        $changed = false;
        $out = [];
        $seen = [];

        foreach ($parts as $part) {
            $trimmed = trim($part);
            if ($trimmed === '') {
                continue;
            }
            if (mb_strtolower($trimmed, 'UTF-8') === $oldLower) {
                $trimmed = $newName;
                $changed = true;
            }
            $dedupKey = mb_strtolower($trimmed, 'UTF-8');
            if (!isset($seen[$dedupKey])) {
                $seen[$dedupKey] = true;
                $out[] = $trimmed;
            } else {
                $changed = true;
            }
        }

        return $changed ? implode(',', $out) : $csv;
    }
}
