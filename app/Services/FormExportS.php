<?php

namespace App\Services;

use App\Models\FormEntryM;
use App\Models\FormTemplateM;
use App\Models\MasterDataTypeM;
use App\Models\MasterDataItemM;
use App\Models\UserM;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class FormExportS
{
    /**
     * Form girişini Excel olarak dışa aktarır.
     * Eğer storage/app/templates/{template_id}.xlsx varsa şablon olarak kullanır.
     * Yoksa sıfırdan dinamik bir Excel tablosu oluşturur.
     */
    public function exportToExcel(FormEntryM $formEntry, array $filters = [])
    {
        $formEntry->loadMissing(['template.fields', 'user']);
        $templateId = $formEntry->template->id;

        $templatePath = storage_path("app/templates/template_{$templateId}.xlsx");
        $hasTemplate = file_exists($templatePath);

        // Snapshot veya canlı şablon alanları
        $fieldsToExport = $formEntry->template_snapshot
            ? json_decode(json_encode($formEntry->template_snapshot))
            : $formEntry->template->fields;

        $fieldsList = [];
        foreach ($fieldsToExport as $field) {
            $fieldsList[] = is_array($field) ? (object) $field : $field;
        }

        $includeMasterStatusCols = $formEntry->isMasterMerge() && $formEntry->hasStatusTag();

        if ($hasTemplate) {
            // Şablona göre dışa aktar
            $spreadsheet = IOFactory::load($templatePath);
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->freezePane('B6');
        } else {
            // Şablon yoksa sıfırdan oluştur
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle(substr($formEntry->template->name, 0, 30));

            // Sütun Başlıkları 1. satır (Sıra No olmadan doğrudan A sütunundan başlar)
            $colIndex = 1;
            foreach ($fieldsList as $fieldObj) {
                $sheet->setCellValue([$colIndex++, 1], $fieldObj->label);
            }
            if ($includeMasterStatusCols) {
                $sheet->setCellValue([$colIndex++, 1], 'KAYNAK DURUM');
                $sheet->setCellValue([$colIndex++, 1], 'KAYNAK KULLANICI');
            }

            // Başlık Stili (Mavi Arkaplan, Beyaz Yazı, Daha Büyük Boyut)
            $headerRange = 'A1:' . $sheet->getHighestColumn() . '1';
            $sheet->getStyle($headerRange)->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle($headerRange)->getFont()->setSize(13);
            $sheet->getStyle($headerRange)->getFill()->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FF1E3A8A'); // Koyu Mavi (Tailwind indigo-900 civarı)

            // Başlık Satırını dondur
            $sheet->freezePane('A2');
        }

        if ($hasTemplate && $includeMasterStatusCols) {
            $extraCol1 = count($fieldsList) + 1;
            $extraCol2 = count($fieldsList) + 2;
            $sheet->setCellValue([$extraCol1, 5], 'KAYNAK DURUM');
            $sheet->setCellValue([$extraCol2, 5], 'KAYNAK KULLANICI');
            $extraRange = Coordinate::stringFromColumnIndex($extraCol1) . '5:' . Coordinate::stringFromColumnIndex($extraCol2) . '5';
            $sheet->getStyle($extraRange)->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle($extraRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF312E81');
        }

        // Verileri Eloquent hidrasyonu olmadan hafif sorguda O(1) erişimli haritaya çek
        $rowMetaRecords = DB::table('form_entry_rows')
            ->where('form_entry_id', $formEntry->id)
            ->orderBy('row_order')
            ->get(['id', 'source_status', 'source_user_name']);

        $rowIds = [];
        $rowSourceMeta = [];
        foreach ($rowMetaRecords as $rm) {
            $rowIds[] = (int) $rm->id;
            $rowSourceMeta[(int) $rm->id] = [
                'status' => $rm->source_status,
                'user_name' => $rm->source_user_name,
            ];
        }

        $valuesByRow = [];
        if (!empty($rowIds)) {
            $rawValues = DB::table('form_entry_values as v')
                ->join('form_entry_rows as r', 'r.id', '=', 'v.form_entry_row_id')
                ->where('r.form_entry_id', $formEntry->id)
                ->get(['v.form_entry_row_id', 'v.form_field_id', 'v.value']);

            foreach ($rawValues as $rv) {
                $valuesByRow[$rv->form_entry_row_id][$rv->form_field_id] = $rv->value;
            }
        }

        // Aktif filtreleri O(1) lookup ile süz
        $activeFilters = [];
        foreach ($filters as $fieldId => $allowedValues) {
            if (!empty($allowedValues) && is_array($allowedValues)) {
                $activeFilters[$fieldId] = array_flip(array_map('strval', $allowedValues));
            }
        }

        $filteredRowIds = [];
        if (empty($activeFilters)) {
            $filteredRowIds = $rowIds;
        } else {
            foreach ($rowIds as $rId) {
                $rowMap = $valuesByRow[$rId] ?? [];
                $matched = true;
                foreach ($activeFilters as $fieldId => $allowedFlip) {
                    $val = trim((string) ($rowMap[$fieldId] ?? ''));
                    if (!isset($allowedFlip[$val])) {
                        $matched = false;
                        break;
                    }
                }
                if ($matched) {
                    $filteredRowIds[] = $rId;
                }
            }
        }

        $startRow = $hasTemplate ? 6 : 2; // Dinamikse 2. satırdan başlar
        $colCount = count($fieldsList);
        $colLetters = [];
        $colMaxLens = [];
        $numericColLetters = [];
        for ($i = 0; $i < $colCount; $i++) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $colLetters[$i] = $letter;
            $colMaxLens[$i] = mb_strlen((string) ($fieldsList[$i]->label ?? ''), 'UTF-8');
            if (($fieldsList[$i]->type ?? null) === 'number') {
                $numericColLetters[$letter] = true;
            }
        }

        // Tüm veri satırlarını tek 2B matriste hazırla + pasif dikey aralıkları grupla
        $matrix = [];
        $passiveRanges = []; // colLetter => [[startRow, endRow], ...]
        $passiveOpenStart = []; // colLetter => int|null

        foreach ($filteredRowIds as $rowIndex => $rId) {
            $currentRow = $startRow + $rowIndex;
            $rowMap = $valuesByRow[$rId] ?? [];
            $rowCells = [];

            for ($i = 0; $i < $colCount; $i++) {
                $fieldObj = $fieldsList[$i];
                $colLetter = $colLetters[$i];
                $val = $rowMap[$fieldObj->id] ?? '';

                $isPassive = false;
                if (!empty($fieldObj->condition_field_id)) {
                    $condVal = $rowMap[$fieldObj->condition_field_id] ?? null;
                    $isPassive = $this->isFieldPassiveForValue($fieldObj, $condVal !== null ? (string) $condVal : null);
                }

                if ($isPassive) {
                    $rowCells[] = '-';
                    if (!isset($passiveOpenStart[$colLetter])) {
                        $passiveOpenStart[$colLetter] = $currentRow;
                    }
                } else {
                    if (isset($passiveOpenStart[$colLetter])) {
                        $passiveRanges[$colLetter][] = [$passiveOpenStart[$colLetter], $currentRow - 1];
                        unset($passiveOpenStart[$colLetter]);
                    }

                    $numericVal = ($fieldObj->type ?? null) === 'number' ? $this->parseNumericValue($val) : null;
                    if ($numericVal !== null) {
                        $rowCells[] = $numericVal;
                        $len = strlen(number_format($numericVal, 2, ',', '.'));
                    } else {
                        $strVal = (string) $val;
                        $rowCells[] = $strVal;
                        $len = mb_strlen($strVal, 'UTF-8');
                    }

                    if ($len > $colMaxLens[$i]) {
                        $colMaxLens[$i] = $len;
                    }
                }
            }

            if ($includeMasterStatusCols) {
                $srcMeta = $rowSourceMeta[$rId] ?? [];
                $rawSt = (string) ($srcMeta['status'] ?? '');
                $statusLabel = FormMasterMergeS::STATUS_LABELS[$rawSt] ?? ($rawSt ?: '-');
                $userNameLabel = (string) ($srcMeta['user_name'] ?? '-');
                $rowCells[] = $statusLabel;
                $rowCells[] = $userNameLabel;
            }

            $matrix[] = $rowCells;
        }

        $exportRowCount = count($filteredRowIds);
        $endDataRow = $startRow + $exportRowCount - 1;
        foreach ($passiveOpenStart as $colLetter => $openStart) {
            $passiveRanges[$colLetter][] = [$openStart, $endDataRow];
        }

        if (!empty($matrix)) {
            $sheet->fromArray($matrix, null, 'A' . $startRow, true);

            // Sayısal sütun formatını hücre başına değil, tüm sütun aralığına tek seferde uygula
            foreach ($numericColLetters as $colLetter => $_) {
                $sheet->getStyle("{$colLetter}{$startRow}:{$colLetter}{$endDataRow}")
                    ->getNumberFormat()
                    ->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
            }

            // Pasif hücre stillerini yalnızca özel şablon yoksa bitişik dikey aralıklar üzerinden uygula
            if (!$hasTemplate && !empty($passiveRanges)) {
                $passiveStyle = [
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFF1F5F9'],
                    ],
                    'font' => [
                        'color' => ['argb' => 'FF94A3B8'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                    ],
                ];
                foreach ($passiveRanges as $colLetter => $ranges) {
                    foreach ($ranges as [$rStart, $rEnd]) {
                        $coordRange = $rStart === $rEnd
                            ? "{$colLetter}{$rStart}"
                            : "{$colLetter}{$rStart}:{$colLetter}{$rEnd}";
                        $sheet->getStyle($coordRange)->applyFromArray($passiveStyle);
                    }
                }
            }
        }

        $lastDataRow = $startRow + $exportRowCount;

        // Alt Toplam (Eğer açıksa ve sıfırdan oluşturulmuşsa)
        if (!$hasTemplate && $formEntry->template->show_row_totals) {
            $firstFieldObj = $fieldsList[0] ?? null;
            $firstFieldIsSummable = $firstFieldObj && !empty($firstFieldObj->is_summable) && ($firstFieldObj->type ?? null) === 'number';
            if (!$firstFieldIsSummable) {
                $sheet->setCellValue('A' . $lastDataRow, 'TOPLAM:');
                $sheet->getStyle('A' . $lastDataRow)->getFont()->setBold(true);
            }

            $colIndex = 1;
            foreach ($fieldsList as $fieldObj) {
                if (!empty($fieldObj->is_summable) && ($fieldObj->type ?? null) === 'number') {
                    $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                    $formula = $exportRowCount > 0
                        ? '=SUM(' . $colLetter . $startRow . ':' . $colLetter . ($lastDataRow - 1) . ')'
                        : 0;
                    $sheet->setCellValue($colLetter . $lastDataRow, $formula);
                    $sheet->getStyle($colLetter . $lastDataRow)->getFont()->setBold(true);
                    $sheet->getStyle($colLetter . $lastDataRow)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                }
                $colIndex++;
            }
            $lastDataRow++; // Meta bilgiler için 1 satır daha aşağı kaydır
        }

        // Genel Bilgiler (Meta data) en alta ekleniyor
        if (!$hasTemplate) {
            $metaRow = $lastDataRow + 1;

            $sheet->setCellValue('A' . $metaRow, 'Form Adı:');
            $sheet->setCellValue('B' . $metaRow, $formEntry->template->name);

            $sheet->setCellValue('A' . ($metaRow + 1), 'Kullanıcı:');
            $sheet->setCellValue('B' . ($metaRow + 1), $formEntry->user->name);

            $sheet->setCellValue('A' . ($metaRow + 2), 'Tarih:');
            $sheet->setCellValue('B' . ($metaRow + 2), $formEntry->entry_date->format('d.m.Y'));

            $statusText = $formEntry->status === 'draft' ? 'TASLAK' : strtoupper($formEntry->status);
            $sheet->setCellValue('A' . ($metaRow + 3), 'Durum:');
            $sheet->setCellValue('B' . ($metaRow + 3), $statusText);

            $sheet->getStyle("A{$metaRow}:A" . ($metaRow + 3))->getFont()->setBold(true);

            // setAutoSize yerine hesaplanan maksimum karakter uzunluğuyla hızlı sütun genişliği (0ms)
            for ($i = 0; $i < $colCount; $i++) {
                $width = min(max((int) $colMaxLens[$i] + 4, 14), 48);
                $sheet->getColumnDimension($colLetters[$i])->setWidth($width);
            }
            if ($includeMasterStatusCols) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($colCount + 1))->setWidth(20);
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($colCount + 2))->setWidth(28);
            }
        } elseif ($includeMasterStatusCols) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($colCount + 1))->setWidth(20);
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($colCount + 2))->setWidth(28);
        }

        // Dosyayı oluştur ve indir
        $writer = new Xlsx($spreadsheet);
        $fileName = 'Form_' . $formEntry->id . '_' . date('Ymd_His') . '.xlsx';
        $tempPath = sys_get_temp_dir() . '/' . $fileName;
        $writer->save($tempPath);

        return response()->download($tempPath, $fileName)->deleteFileAfterSend(true);
    }

    /**
     * Sadece form şablonunun başlıklarını içeren boş bir Excel dosyası oluşturur.
     * Parçalı form ise ilgili kriter hücresini kilitler (Data Validation) ve pasif sütunları biçimlendirir.
     * Tüm dropdown (master_data, select, year, user_list) alanlarını Excel Veri Doğrulama listesi olarak ekler.
     */
    public function exportEmptyTemplate(FormTemplateM $formTemplate, ?string $partitionValue = null, ?UserM $downloadingUser = null)
    {
        $downloadingUser = $downloadingUser ?? auth()->user();
        $templateId = $formTemplate->id;
        $templatePath = storage_path("app/templates/template_{$templateId}.xlsx");
        
        $fieldsToExport = $formTemplate->fields;
        $partitionField = $formTemplate->partition_field_id ? $formTemplate->fields->firstWhere('id', $formTemplate->partition_field_id) : null;

        if (file_exists($templatePath)) {
            // Var olan tasarım şablonunu doğrudan indir
            $spreadsheet = IOFactory::load($templatePath);
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->freezePane('A6');
        } else {
            // Şablon yoksa sıfırdan başlıkları oluştur (Sıra No sütunu olmadan A sütunundan başlar)
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle(substr($formTemplate->name, 0, 30));

            // Sütun Başlıkları 1. satır
            $colIndex = 1;
            $columnMeta = []; // colIndex => ['is_partition' => bool, 'field' => field]

            foreach ($fieldsToExport as $field) {
                $isPartitionCol = ($partitionField && $field->id == $partitionField->id && !empty($partitionValue));

                $sheet->setCellValue([$colIndex, 1], $field->label);
                $columnMeta[$colIndex] = [
                    'is_partition' => $isPartitionCol,
                    'field' => $field,
                ];

                $colIndex++;
            }
            
            // Başlık Stili
            $headerRange = 'A1:' . $sheet->getHighestColumn() . '1';
            $sheet->getStyle($headerRange)->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle($headerRange)->getFont()->setSize(12);
            $sheet->getStyle($headerRange)->getFill()->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FF1E3A8A');

            // Parçalı form ise sadece parçalama kriteri sütununun başlığını vurgula; pasif alanlar normal açık iner
            foreach ($columnMeta as $cIdx => $meta) {
                $colLetter = Coordinate::stringFromColumnIndex($cIdx);
                if ($meta['is_partition']) {
                    // Parçalama başlığı (Amber/Sarı Vurgulu)
                    $sheet->getStyle($colLetter . '1')->getFill()->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setARGB('FFD97706'); // amber-600
                }
            }

            // Parçalı form ise kilitli kriter sütununa (2..50 arası) varsayılan değeri yaz
            $hasPartitionCol = collect($columnMeta)->contains(fn($m) => $m['is_partition']);
            if ($hasPartitionCol) {
                for ($r = 2; $r <= 50; $r++) {
                    foreach ($columnMeta as $cIdx => $meta) {
                        if ($meta['is_partition']) {
                            $cellCoordinate = [$cIdx, $r];
                            $cellLetter = Coordinate::stringFromColumnIndex($cIdx);
                            $sheet->setCellValue($cellCoordinate, $partitionValue);
                            $sheet->getStyle($cellLetter . $r)->getFill()->setFillType(Fill::FILL_SOLID)
                                ->getStartColor()->setARGB('FFFEF3C7'); // amber-100
                            $sheet->getStyle($cellLetter . $r)->getFont()->getColor()->setARGB('FF92400E'); // amber-800
                            $sheet->getStyle($cellLetter . $r)->getFont()->setBold(true);
                        }
                    }
                }
            }

            // Master data ve kullanıcı listelerini hazırla
            $masterDataTree = MasterDataTypeM::with('items')->get()->keyBy('id');
            $usersList = UserM::where('is_active', true)->orderBy('name', 'asc')->get();

            $helperSheet = null;
            $helperColIdx = 1;
            $maxValidationRow = 10000; // Kullanıcı satır eklese dahi tüm sütun boyunca kural geçerli olsun

            // Şablon içerisindeki master_data sütunlarını indeksle (Kademeli bağımlılıklar için, örn: Şehir -> Ülke)
            $masterDataColByTypeId = [];
            foreach ($columnMeta as $cIdx => $meta) {
                $f = $meta['field'];
                if ($f->type === 'master_data' && $f->master_data_type_id) {
                    $masterDataColByTypeId[$f->master_data_type_id] = [
                        'col_index' => $cIdx,
                        'col_letter' => Coordinate::stringFromColumnIndex($cIdx),
                        'field' => $f,
                        'is_partition' => $meta['is_partition'],
                    ];
                }
            }

            foreach ($columnMeta as $cIdx => $meta) {
                $colLetter = Coordinate::stringFromColumnIndex($cIdx);
                $field = $meta['field'];

                if ($meta['is_partition']) {
                    // Tüm sütun boyunca (2..10000) sadece bu işyeri girilebilecek şekilde kilitle
                    $validation = new DataValidation();
                    $validation->setType(DataValidation::TYPE_LIST);
                    $validation->setErrorStyle(DataValidation::STYLE_STOP);
                    $validation->setAllowBlank(false);
                    $validation->setShowInputMessage(true);
                    $validation->setShowErrorMessage(true);
                    $validation->setShowDropDown(true);
                    $validation->setErrorTitle('Kilitli Alan');
                    $validation->setError("Bu form sadece '{$partitionValue}' girişi için kilitlenmiştir. Bu değer değiştirilemez.");
                    $validation->setPromptTitle('Kilitli Kriter Değeri');
                    $validation->setPrompt("Bu form sadece '{$partitionValue}' için geçerlidir.");
                    $validation->setFormula1('"' . $partitionValue . '"');
                    $sheet->setDataValidation("{$colLetter}2:{$colLetter}{$maxValidationRow}", $validation);
                    continue;
                }

                // 1. Kademeli Master Data Bağımlılığı Kontrolü (Örn: Şehir alanı Ülke alanına bağlıysa)
                if ($field->type === 'master_data' && $field->master_data_type_id) {
                    $mType = $masterDataTree[$field->master_data_type_id] ?? null;
                    if ($mType && $mType->parent_id && isset($masterDataColByTypeId[$mType->parent_id])) {
                        $parentColInfo = $masterDataColByTypeId[$mType->parent_id];
                        
                        // Eğer üst kategori parçalama alanı DEĞİLSE (yani tabloda satır bazında seçilen bir kolonsa, örn: Ülke):
                        if (!$parentColInfo['is_partition']) {
                            $parentType = $masterDataTree[$mType->parent_id] ?? null;
                            if ($parentType) {
                                $parentItemsMap = $parentType->items->keyBy('id');
                                
                                // Alt verileri üst kategori ismine göre grupla
                                $grouped = [];
                                foreach ($mType->items as $childItem) {
                                    if ($childItem->parent_id && isset($parentItemsMap[$childItem->parent_id])) {
                                        $pName = trim((string)$parentItemsMap[$childItem->parent_id]->name);
                                        $grouped[$pName][] = trim((string)$childItem->name);
                                    }
                                }
                                ksort($grouped);

                                $pairRows = [];
                                foreach ($grouped as $pName => $children) {
                                    if ($mType->sort_mode !== 'custom') {
                                        sort($children);
                                    }
                                    foreach ($children as $cName) {
                                        $pairRows[] = [$pName, $cName];
                                    }
                                }

                                if (!empty($pairRows)) {
                                    if (!$helperSheet) {
                                        $helperSheet = $spreadsheet->createSheet();
                                        $helperSheet->setTitle('_LISTELER');
                                    }

                                    $pColLetter = Coordinate::stringFromColumnIndex($helperColIdx);
                                    $cColLetter = Coordinate::stringFromColumnIndex($helperColIdx + 1);
                                    $helperColIdx += 2;

                                    $helperSheet->setCellValue("{$pColLetter}1", "EŞLEŞME_" . ($parentType->name ?? 'UST'));
                                    $helperSheet->setCellValue("{$cColLetter}1", "EŞLEŞME_" . ($mType->name ?? 'ALT'));

                                    $helperSheet->fromArray($pairRows, null, "{$pColLetter}2");
                                    $lastPairRow = count($pairRows) + 1;

                                    $parentLetter = $parentColInfo['col_letter'];
                                    // Dinamik formül: Üst hücreye göre eşleşen satır aralığını kaydırarak listele
                                    $formula = "=OFFSET('_LISTELER'!\${$cColLetter}\$1, MATCH({$parentLetter}2, '_LISTELER'!\${$pColLetter}\$2:\${$pColLetter}\${$lastPairRow}, 0), 0, COUNTIF('_LISTELER'!\${$pColLetter}\$2:\${$pColLetter}\${$lastPairRow}, {$parentLetter}2), 1)";

                                    $validation = new DataValidation();
                                    $validation->setType(DataValidation::TYPE_LIST);
                                    $validation->setErrorStyle(DataValidation::STYLE_STOP);
                                    $validation->setAllowBlank(true);
                                    $validation->setShowDropDown(true);
                                    $validation->setShowErrorMessage(true);
                                    $validation->setErrorTitle('Geçersiz ' . $field->label);
                                    $validation->setError("Lütfen seçilen {$parentColInfo['field']->label} için geçerli bir {$field->label} seçiniz.");
                                    $validation->setFormula1($formula);
                                    $sheet->setDataValidation("{$colLetter}2:{$colLetter}{$maxValidationRow}", $validation);
                                    continue;
                                }
                            }
                        }
                    }
                }

                // 2. Standart / Bağımsız Dropdown Seçeneklerini Hesapla
                $options = $this->resolveFieldDropdownOptions($field, $partitionValue, $partitionField, $masterDataTree, $usersList, $downloadingUser);

                if (!empty($options)) {
                    if (!$helperSheet) {
                        $helperSheet = $spreadsheet->createSheet();
                        $helperSheet->setTitle('_LISTELER');
                    }

                    $listColLetter = Coordinate::stringFromColumnIndex($helperColIdx);
                    $helperSheet->setCellValue("{$listColLetter}1", $field->label);
                    
                    $optRows = array_map(fn($v) => [$v], $options);
                    $helperSheet->fromArray($optRows, null, "{$listColLetter}2");
                    $lastOptRow = count($optRows) + 1;

                    $validation = new DataValidation();
                    $validation->setType(DataValidation::TYPE_LIST);
                    $validation->setErrorStyle(DataValidation::STYLE_STOP);
                    $validation->setAllowBlank(true);
                    $validation->setShowDropDown(true);
                    $validation->setShowErrorMessage(true);
                    $validation->setErrorTitle('Geçersiz ' . $field->label);
                    $validation->setError("Lütfen listedeki tanımlı {$field->label} değerlerinden birini seçiniz.");
                    $validation->setFormula1("='_LISTELER'!\${$listColLetter}\$2:\${$listColLetter}\${$lastOptRow}");
                    $sheet->setDataValidation("{$colLetter}2:{$colLetter}{$maxValidationRow}", $validation);

                    $helperColIdx++;
                }
            }

            // Autofit Tüm Sütunlar (Tüm sütunlar görünür ve açık halde iner)
            foreach ($columnMeta as $cIdx => $meta) {
                $colLetter = Coordinate::stringFromColumnIndex($cIdx);
                $sheet->getColumnDimension($colLetter)->setVisible(true);
                $sheet->getColumnDimension($colLetter)->setAutoSize(true);
            }

            // Yalnızca Başlık Satırını (Satır 1) üstte sabitle (Freeze Panes)
            $sheet->freezePane('A2');

            // Helper sheet'i gizle ve aktif sekmeyi ana sayfa yap
            if ($helperSheet) {
                $helperSheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
            }
            $spreadsheet->setActiveSheetIndex(0);
        }

        $cleanPart = !empty($partitionValue) ? '_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $partitionValue) : '';
        $fileName = 'Bos_Sablon_' . $formTemplate->id . $cleanPart . '.xlsx';
        $tempPath = sys_get_temp_dir() . '/' . $fileName;

        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return response()->download($tempPath, $fileName)->deleteFileAfterSend(true);
    }

    /**
     * Alanın tipine ve parçalama kriterine göre geçerli dropdown seçeneklerini döndürür.
     */
    private function resolveFieldDropdownOptions($field, ?string $partitionValue, $partitionField, $masterDataTree, $usersList, ?UserM $downloadingUser = null): array
    {
        $options = [];

        if (!empty($field->filter_by_user_group) && $downloadingUser) {
            $downloadingUser->loadMissing('role');
            $permissionS = app(PermissionS::class);
            $canSeeFullList = $downloadingUser->id === 1
                || ($downloadingUser->role && $downloadingUser->role->slug === 'sistem_yoneticisi')
                || $permissionS->hasPermission($downloadingUser, 'form_entries.approve')
                || $permissionS->hasPermission($downloadingUser, 'form_entries.approve_group')
                || $permissionS->hasPermission($downloadingUser, 'form_entries.view_all');

            if (!$canSeeFullList) {
                $selfName = trim((string) $downloadingUser->name);
                return $selfName !== '' ? [$selfName] : [];
            }
        }

        if ($field->type === 'master_data' && $field->master_data_type_id) {
            $mType = $masterDataTree[$field->master_data_type_id] ?? null;
            if ($mType) {
                // Eğer bu master_data tipinin üst kategorisi parçalama alanına bağlıysa ve partitionValue varsa:
                if ($partitionField && $mType->parent_id && $mType->parent_id == $partitionField->master_data_type_id) {
                    if (!empty($partitionValue)) {
                        $partType = $masterDataTree[$partitionField->master_data_type_id] ?? null;
                        $partItem = $partType ? $partType->items->first(function($item) use ($partitionValue) {
                            return mb_strtolower(trim($item->name), 'UTF-8') === mb_strtolower(trim($partitionValue), 'UTF-8');
                        }) : null;

                        if ($partItem) {
                            $options = $mType->items->where('parent_id', $partItem->id)->pluck('name')->values()->toArray();
                        } else {
                            $options = [];
                        }
                    } else {
                        $options = $mType->items->pluck('name')->values()->toArray();
                    }
                } else {
                    // Parçalama alanına bağlı olmayan bağımsız master data (Örn: Aylar, Belge Türü, Ülke vb.)
                    $options = $mType->items->pluck('name')->values()->toArray();
                }
            }
        } elseif ($field->type === 'select') {
            $opts = is_string($field->options) ? json_decode($field->options, true) : ($field->options ?? []);
            if (is_array($opts)) {
                foreach ($opts as $opt) {
                    $options[] = is_array($opt) ? ($opt['value'] ?? $opt['label'] ?? '') : (string)$opt;
                }
            }
        } elseif ($field->type === 'year') {
            $currentYear = (int)date('Y');
            $opts = is_string($field->options) ? json_decode($field->options, true) : ($field->options ?? []);
            $past = isset($opts['year_past']) ? (int)$opts['year_past'] : 1;
            $future = isset($opts['year_future']) ? (int)$opts['year_future'] : 2;
            if (($opts['year_mode'] ?? '') === 'custom' && !empty($opts['year_custom_list'])) {
                $options = array_filter(array_map('trim', explode(',', $opts['year_custom_list'])));
            } else {
                for ($y = $currentYear - $past; $y <= $currentYear + $future; $y++) {
                    $options[] = (string)$y;
                }
            }
        } elseif ($field->type === 'user_list') {
            $opts = is_string($field->options) ? json_decode($field->options, true) : ($field->options ?? []);
            $excluded = $opts['excluded_user_ids'] ?? [];
            $options = $usersList->whereNotIn('id', $excluded)->pluck('name')->values()->toArray();
        }

        // Boş olmayan ve tekil değerler
        return array_values(array_unique(array_filter($options, fn($v) => trim((string)$v) !== '')));
    }

    /**
     * Bir alanın verilen kriter değerine göre pasif olup olmadığını denetler
     */
    public function isFieldPassiveForValue($field, ?string $val): bool
    {
        $fieldObj = is_array($field) ? (object)$field : $field;
        if (!$val || empty($fieldObj->is_disabled_on_condition) || empty($fieldObj->condition_field_id)) {
            return false;
        }

        $valStr = mb_strtolower(trim($val), 'UTF-8');

        if (!empty($fieldObj->disabled_condition_value)) {
            $disabledList = array_map(fn($s) => mb_strtolower(trim($s), 'UTF-8'), explode(',', (string)$fieldObj->disabled_condition_value));
            return in_array($valStr, $disabledList, true);
        }

        if (!empty($fieldObj->condition_value)) {
            $reqList = array_map(fn($s) => mb_strtolower(trim($s), 'UTF-8'), explode(',', (string)$fieldObj->condition_value));
            return !in_array($valStr, $reqList, true);
        }

        return false;
    }

    /**
     * Ham sayısal metni (örn. "961920", "10.1", "961.920,00") float değere dönüştürür.
     */
    private function parseNumericValue(mixed $val): ?float
    {
        if ($val === null || $val === '') {
            return null;
        }

        if (is_int($val) || is_float($val)) {
            return (float) $val;
        }

        $trimmed = trim(str_replace(' ', '', (string) $val));
        if ($trimmed === '') {
            return null;
        }

        if (is_numeric($trimmed)) {
            return (float) $trimmed;
        }

        // TR biçimi (örn. "961.920,00" veya "10,1")
        if (str_contains($trimmed, ',')) {
            $normalized = str_replace(',', '.', str_replace('.', '', $trimmed));
            return is_numeric($normalized) ? (float) $normalized : null;
        }

        // Çoklu nokta binlik ayracı (örn. "1.234.567")
        if (substr_count($trimmed, '.') > 1) {
            $normalized = str_replace('.', '', $trimmed);
            return is_numeric($normalized) ? (float) $normalized : null;
        }

        return null;
    }
}
