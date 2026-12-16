@section('title', 'Veri Girişi')
<x-app-layout>
    <style>
        body.cursor-wait,
        body.cursor-wait * {
            cursor: wait !important;
        }

        .btn-loading {
            pointer-events: none !important;
            opacity: 0.70 !important;
            cursor: wait !important;
        }

        tr.fast-row {
            height: 53px;
        }

        .fill-handle-dot {
            width: 8px;
            height: 8px;
            background-color: #4f46e5;
            position: absolute;
            bottom: 3px;
            right: 3px;
            border-radius: 1px;
            cursor: crosshair;
            border: 1px solid #fff;
        }

        .fill-handle-dot:hover {
            background-color: #312e81;
            transform: scale(1.35);
        }

        /* Tablo Yatay ve Dikey Scrollbar - Her zaman belirgin, sabit ve kolay tutulabilir */
        .table-scroll-container {
            scrollbar-width: auto;
            scrollbar-color: #4f46e5 #e2e8f0;
            overflow-x: scroll !important;
            overflow-y: auto !important;
        }

        .table-scroll-container::-webkit-scrollbar {
            height: 16px !important;
            width: 12px !important;
            display: block !important;
        }

        .table-scroll-container::-webkit-scrollbar-track {
            background: #f1f5f9 !important;
            border-top: 2px solid #cbd5e1 !important;
            border-bottom: 1px solid #e2e8f0 !important;
        }

        .table-scroll-container::-webkit-scrollbar-thumb {
            background: #4f46e5 !important;
            border-radius: 8px !important;
            border: 2px solid #f1f5f9 !important;
        }

        .table-scroll-container::-webkit-scrollbar-thumb:hover {
            background: #3730a3 !important;
        }

        /* Veri girişi ekranında üst başlık ve padding optimizasyonu: Tablo maksimum dikey alanı kullansın */
        header.bg-white.shadow {
            padding-top: 0.5rem !important;
            padding-bottom: 0.5rem !important;
        }

        header.bg-white.shadow .py-6 {
            padding-top: 0.25rem !important;
            padding-bottom: 0.25rem !important;
        }
    </style>
    @php
        $isMasterMerge = isset($existingEntry) && $existingEntry && $existingEntry->isMasterMerge();
        $showStatusTag = $isMasterMerge && $existingEntry->hasStatusTag();
    @endphp
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-1.5">
            <div class="flex items-center gap-2 flex-wrap">
                @if($isMasterMerge)
                    <a href="{{ route('master-forms.index') }}" x-data="{ going: false }" @pageshow.window="going = false"
                        @click="if(going) { $event.preventDefault(); return false; } going = true;"
                        :class="going ? 'opacity-60 pointer-events-none cursor-not-allowed' : ''"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-bold transition select-none">
                        <svg x-show="going" style="display: none;" class="animate-spin h-3.5 w-3.5 text-indigo-700"
                            fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4">
                            </circle>
                            <path class="opacity-75" fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                            </path>
                        </svg>
                        <span x-text="going ? '{{ __('Yönlendiriliyor...') }}' : '← {{ __('Ana Veri Formları') }}'">←
                            {{ __('Ana Veri Formları') }}</span>
                    </a>
                    <span
                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-black uppercase tracking-wider bg-indigo-600 text-white shadow-2xs">
                        {{ __('ANA VERİ FORMU') }}
                    </span>
                @endif
                <h2 class="font-extrabold text-lg sm:text-xl text-gray-900 tracking-tight">
                    @if($isMasterMerge)
                        {{ $existingEntry->formatted_title }}
                    @else
                        {{ __($formTemplate->name) }} - {{ __('Veri Girişi') }}
                    @endif
                </h2>
            </div>
            <div class="text-xs text-gray-500 flex flex-wrap items-center gap-2 sm:gap-3">
                <span>{{ __('Tarih') }}: {{ $date ?? now()->format('Y-m-d') }}</span>
                @if($isMasterMerge)
                    <span class="text-indigo-700 font-bold">
                        {{ __('Hibrit Birleştirme Kopyası') }} &bull; {{ __('Son Kayıt') }}:
                        {{ $existingEntry->updated_at->format('d.m.Y H:i') }}
                    </span>
                @elseif(isset($existingEntry) && $existingEntry->status === 'draft')
                    <span class="text-indigo-600 font-semibold">
                        {{ __('Son Kayıt') }}: {{ $existingEntry->updated_at->format('d.m.Y H:i') }} ({{ __('Taslak') }})
                    </span>
                @endif
            </div>
        </div>
    </x-slot>

    @php
        $fieldsToRender = ($existingEntry && !empty($existingEntry->template_snapshot))
            ? $existingEntry->template_snapshot
            : $formTemplate->fields->toArray();

        // Geriye dönük uyumluluk: Eski taslaklarda yeni eklenen "Koşullu Hesaplama" alanları eksik olabilir.
        if ($existingEntry && !empty($existingEntry->template_snapshot)) {
            $liveFields = $formTemplate->fields->keyBy('id');
            $updatedSnapshot = [];
            foreach ($fieldsToRender as $fieldData) {
                if (isset($fieldData['id']) && isset($liveFields[$fieldData['id']])) {
                    $liveField = $liveFields[$fieldData['id']];

                    // Eksik olan formül ve şart alanlarını canlı şablondan tamamla
                    $keysToCheck = ['is_calculated', 'calculation_formula', 'calc_condition_field_id', 'calc_condition_value', 'filter_by_user_group', 'is_disabled_on_condition', 'disabled_condition_value', 'condition_field_id', 'condition_value'];
                    foreach ($keysToCheck as $key) {
                        if (!isset($fieldData[$key])) {
                            $fieldData[$key] = $liveField->$key;
                        }
                    }
                }
                $updatedSnapshot[] = $fieldData;
            }
            $fieldsToRender = $updatedSnapshot;
        }

        // Çoklu dil desteği: Tablo başlıklarının ve alan isimlerinin yerelleştirilmesi
        foreach ($fieldsToRender as &$fItem) {
            if (isset($fItem['label'])) {
                $fItem['label'] = __($fItem['label']);
            }
        }
        unset($fItem);

        $initialRowsForJs = [];
        if ($existingEntry && isset($existingRowsData) && is_array($existingRowsData) && count($existingRowsData) > 0) {
            $initialRowsForJs = $existingRowsData;
        } elseif ($existingEntry && $existingEntry->rows->count() > 0) {
            $initialRowsForJs = $existingEntry->rows->map(function ($row) {
                $values = [];
                foreach ($row->values as $val) {
                    $values[$val->form_field_id] = $val->value;
                }
                return [
                    'id' => $row->id,
                    'values' => (object) $values,
                    'source_entry_id' => $row->source_entry_id,
                    'source_status' => $row->source_status,
                    'source_user_name' => $row->source_user_name,
                ];
            })->values()->all();
        } elseif (old('rows_json') || old('rows')) {
            $oldRowsData = old('rows_json') ? json_decode(old('rows_json'), true) : old('rows');
            if (is_array($oldRowsData)) {
                $rowCounter = 1;
                foreach ($oldRowsData as $r) {
                    $initialRowsForJs[] = [
                        'id' => $rowCounter++,
                        'values' => (object) $r,
                    ];
                }
            }
        }

        $createBootstrapData = [
            'fields' => array_values($fieldsToRender),
            'showTotals' => (bool) $formTemplate->show_row_totals,
            'masterDataTree' => $masterDataTree ?? [],
            'currentUserScope' => $currentUserScope ?? ['is_admin' => true, 'is_manager' => true, 'allowed_user_ids' => [], 'allowed_user_names' => []],
            'usersList' => $usersList ?? [],
            'formTemplateId' => (int) $formTemplate->id,
            'pinnedColumns' => $pinnedColumns ?? ['left' => [], 'right' => []],
            'partitionFieldId' => $partitionField ? (int) $partitionField->id : null,
            'partitionValue' => $partitionValue ?? null,
            'initialRows' => $initialRowsForJs,
        ];
    @endphp

    <script type="application/json"
        id="form-entry-bootstrap-data">@json($createBootstrapData, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)</script>

    <div class="py-1.5 sm:py-2" x-data="formEntryApp()">
        <div :class="isWide ? 'w-full px-2 sm:px-4' : 'max-w-full mx-auto px-4 sm:px-6 lg:px-8'"
            class="transition-all duration-200">

            @if(session('success'))
                <div class="bg-green-50 text-green-800 p-3 rounded-lg mb-2 shadow-xs border border-green-200 flex items-center text-xs sm:text-sm"
                    role="alert">
                    <svg class="w-5 h-5 mr-2 text-green-600 flex-shrink-0" fill="none" stroke="currentColor"
                        viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <div>
                        <p class="font-semibold">{{ session('success') }}</p>
                    </div>
                </div>
            @endif

            @if(session('error'))
                <div class="bg-red-50 text-red-800 p-3 rounded-lg mb-2 shadow-xs border border-red-200 flex items-center text-xs sm:text-sm"
                    role="alert">
                    <svg class="w-5 h-5 mr-2 text-red-600 flex-shrink-0" fill="none" stroke="currentColor"
                        viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z">
                        </path>
                    </svg>
                    <div>
                        <p class="font-semibold">{{ session('error') }}</p>
                    </div>
                </div>
            @endif

            @if(isset($errors) && $errors->any())
                <div class="bg-red-50 text-red-800 p-3 rounded-lg mb-2 shadow-xs border border-red-200 text-xs sm:text-sm"
                    role="alert">
                    <div class="flex items-center mb-1 font-semibold text-red-700">
                        <svg class="w-4 h-4 mr-1.5 text-red-600 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd"
                                d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z"
                                clip-rule="evenodd"></path>
                        </svg>
                        {{ __('Lütfen aşağıdaki hataları kontrol ediniz:') }}
                    </div>
                    <ul class="list-disc list-inside space-y-0.5 text-xs text-red-700 ml-2">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($existingEntry || !empty($partitionValue))
                @php
                    $statusMap = [
                        'draft' => __('Taslak'),
                        'submitted' => __('Onay Bekliyor'),
                        'approved' => __('Onaylandı'),
                        'rejected' => __('Reddedildi'),
                        'revised' => __('Revize Edildi'),
                    ];
                    $entryStatusLabel = $existingEntry ? ($statusMap[strtolower($existingEntry->status)] ?? $existingEntry->status) : null;
                @endphp
                <div
                    class="mb-1.5 px-3 py-1 bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 text-white rounded-lg shadow-2xs flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2 flex-wrap">
                        @if(!empty($partitionValue))
                            <span
                                class="inline-flex items-center gap-1 text-[10px] font-black uppercase tracking-wider bg-amber-400 text-slate-950 px-2 py-0.5 rounded shadow-xs">
                                <span>⚡ {{ __('PARÇALI GİRİŞ') }}</span>
                            </span>
                            <span class="text-indigo-200 text-xs">{{ __($partitionField->label ?? 'Kriter') }}:</span>
                            <strong
                                class="text-xs font-black text-amber-300 bg-amber-400/20 border border-amber-300/40 px-2 py-0.5 rounded">{{ __($partitionValue) }}</strong>
                        @endif

                        @if($existingEntry)
                            @if(!empty($partitionValue))
                                <span class="text-slate-500 font-bold">&bull;</span>
                            @endif
                            <span class="text-slate-300 text-xs">{{ __('Düzenleme Modu:') }}</span>
                            <span
                                class="px-2 py-0.5 rounded text-[11px] font-extrabold {{ $existingEntry->status === 'draft' ? 'bg-amber-400/20 text-amber-300 border border-amber-400/40' : 'bg-blue-400/20 text-blue-200 border border-blue-400/40' }}">
                                {{ $entryStatusLabel }}
                            </span>
                        @endif
                    </div>

                    @if(!$existingEntry && $formTemplate->isPartitioned())
                        <a href="{{ route('form-entries.create', $formTemplate) }}"
                            class="text-[11px] font-bold text-indigo-200 hover:text-white underline shrink-0">
                            ← {{ __('Bölüm Değiştir') }}
                        </a>
                    @endif
                </div>
            @endif

            <form id="entry-form"
                action="{{ $existingEntry ? route('form-entries.update', $existingEntry) : route('form-entries.store', $formTemplate) }}"
                method="POST" novalidate @submit.prevent @keydown.window.escape="handleEscapeKey()">
                @csrf
                @if($existingEntry)
                    @method('PUT')
                @endif
                <input type="hidden" name="entry_date" value="{{ $date }}">
                <input type="hidden" name="action" id="form_action_input" value="draft">
                <input type="hidden" name="entry_id" id="form_entry_id_input" :value="entryId || ''">
                <input type="hidden" name="rows_json" id="form_rows_json_input" value="">
                <input type="hidden" name="row_meta_json" id="form_row_meta_json_input" value="">
                <input type="hidden" name="title" :value="masterTitle">
                <input type="hidden" name="partition_value"
                    value="{{ $partitionValue ?? ($existingEntry->partition_value ?? '') }}">

                <div x-ref="mainCardContainer"
                    :class="isFullscreen ? 'fixed inset-0 z-[999999] bg-white flex flex-col w-screen h-screen overflow-hidden m-0 p-0' : 'bg-white shadow-xl sm:rounded-lg border border-gray-200 flex flex-col overflow-hidden transition-all'"
                    :style="isFullscreen ? 'position: fixed !important; top: 0 !important; left: 0 !important; right: 0 !important; bottom: 0 !important; width: 100vw !important; height: 100vh !important; z-index: 9999999 !important; margin: 0 !important; padding: 0 !important;' : 'height: ' + normalCardHeight + '; max-height: ' + normalCardHeight + '; min-height: 180px;'">

                    <!-- Üst Eylem & Hızlı Satır Çubuğu (Top Action Bar - Konumu Asla Aşağı Kaymaz) -->
                    <div class="px-4 py-2.5 flex flex-wrap items-center justify-between gap-3 flex-shrink-0 transition-colors"
                        :class="isFullscreen ? 'bg-slate-900 text-white border-b border-slate-800 shadow-md' : 'bg-slate-50 border-b border-gray-200 sm:rounded-t-lg'">
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <span class="text-xs font-bold" :class="isFullscreen ? 'text-white' : 'text-gray-800'">
                                {{ __($formTemplate->name) }}
                            </span>
                            @if($isMasterMerge)
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-black uppercase bg-indigo-600 text-white">
                                    {{ __('ANA VERİ') }}
                                </span>
                                <input type="text" x-model="masterTitle" @input="hasUnsavedChanges = true"
                                    placeholder="{{ __('Ana Veri Formu Başlığı') }}"
                                    class="text-xs font-bold px-2.5 py-1 rounded-lg border focus:ring-2 focus:ring-indigo-500 min-w-[200px] sm:min-w-[260px]"
                                    :class="isFullscreen ? 'bg-slate-800 border-slate-700 text-white placeholder-slate-400' : 'bg-white border-indigo-200 text-gray-800 placeholder-gray-400'">
                            @endif
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-extrabold"
                                :class="isFullscreen ? 'bg-indigo-500/30 text-indigo-200 border border-indigo-400/30' : 'bg-indigo-100 text-indigo-800 border border-indigo-200'"
                                x-text="rows.length + ' ' + '{{ __('Satır') }}'"></span>
                            <span x-show="isFullscreen" class="text-xs text-slate-400 hidden sm:inline">&bull;
                                {{ $date ?? now()->format('d.m.Y') }}</span>
                            @if(isset($existingEntry) && $existingEntry->status === 'draft')
                                <span x-show="isFullscreen"
                                    class="text-xs text-amber-400 font-semibold hidden md:inline">&bull;
                                    {{ __('Taslak Modu') }}</span>
                            @endif

                            <!-- Otomatik Taslak Kayıt Rozeti -->
                            <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold border transition-all"
                                :class="{
                                     'bg-emerald-500/20 text-emerald-200 border-emerald-400/30': isFullscreen && autoSaveStatus === 'saved',
                                     'bg-emerald-50 text-emerald-700 border-emerald-200': !isFullscreen && autoSaveStatus === 'saved',
                                     'bg-amber-500/20 text-amber-200 border-amber-400/30': isFullscreen && autoSaveStatus === 'saving',
                                     'bg-amber-50 text-amber-700 border-amber-200': !isFullscreen && autoSaveStatus === 'saving',
                                     'bg-rose-500/20 text-rose-200 border-rose-400/30': isFullscreen && autoSaveStatus === 'error',
                                     'bg-rose-50 text-rose-700 border-rose-200': !isFullscreen && autoSaveStatus === 'error',
                                     'bg-slate-800 text-slate-400 border-slate-700': isFullscreen && autoSaveStatus === 'idle' && !hasUnsavedChanges,
                                     'bg-slate-100 text-slate-600 border-slate-200': !isFullscreen && autoSaveStatus === 'idle' && !hasUnsavedChanges,
                                     'bg-blue-500/20 text-blue-200 border-blue-400/30': isFullscreen && autoSaveStatus === 'idle' && hasUnsavedChanges,
                                     'bg-blue-50 text-blue-700 border-blue-200': !isFullscreen && autoSaveStatus === 'idle' && hasUnsavedChanges
                                 }"
                                :title="autoSaveLastTime ? '{{ __('Son kayıt:') }} ' + autoSaveLastTime : '{{ __('Otomatik taslak kaydetme koruması aktif') }}'">
                                <template x-if="autoSaveStatus === 'saving'">
                                    <span class="flex items-center gap-1.5">
                                        <svg class="animate-spin w-3 h-3 text-amber-500" fill="none"
                                            viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z">
                                            </path>
                                        </svg>
                                        <span class="hidden sm:inline">{{ __('Taslak Kaydediliyor...') }}</span>
                                    </span>
                                </template>
                                <template x-if="autoSaveStatus === 'saved'">
                                    <span class="flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5 text-emerald-500" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M5 13l4 4L19 7"></path>
                                        </svg>
                                        <span
                                            x-text="'{{ __('Taslak Kaydedildi') }} (' + autoSaveLastTime + ')'"></span>
                                    </span>
                                </template>
                                <template x-if="autoSaveStatus === 'error'">
                                    <span class="flex items-center gap-1.5 text-rose-500">
                                        <span>⚠️</span>
                                        <span class="hidden sm:inline">{{ __('Kayıt Başarısız') }}</span>
                                    </span>
                                </template>
                                <template x-if="autoSaveStatus === 'idle'">
                                    <span class="flex items-center gap-1.5">
                                        <span class="w-1.5 h-1.5 rounded-full"
                                            :class="hasUnsavedChanges ? 'bg-amber-400 animate-pulse' : 'bg-slate-400'"></span>
                                        <span
                                            x-text="hasUnsavedChanges ? '{{ __('Kaydedilmemiş Değişiklik') }}' : (autoSaveLastTime ? '{{ __('Taslak Kaydedildi') }} (' + autoSaveLastTime + ')' : '{{ __('Otomatik Taslak Aktif') }}')"></span>
                                    </span>
                                </template>
                            </div>

                            <!-- İçe Aktarma / Yapıştırma Doğrulama Uyarıları Butonu -->
                            <template
                                x-if="importValidationData && (importValidationData.partitionMismatches.length > 0 || importValidationData.unmatchedDropdowns.length > 0)">
                                <button type="button" @click="showImportValidationModal = true"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold bg-amber-500/15 hover:bg-amber-500/25 text-amber-700 border border-amber-300 transition shadow-xs cursor-pointer select-none"
                                    :class="isFullscreen ? 'bg-amber-900/60 text-amber-200 border-amber-600' : ''"
                                    title="{{ __('Yapıştırma veya içe aktarmadaki doğrulama uyarılarını görüntüle') }}">
                                    <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                    <span>{{ __('Aktarım Uyarıları') }} (<span
                                            x-text="importValidationData.partitionMismatches.length + importValidationData.unmatchedDropdowns.length"></span>)</span>
                                </button>
                            </template>
                        </div>

                        <div class="flex items-center gap-2">
                            <!-- Seri Satır Ekle (Üst bar - mouse pozisyonu sabit kalır) -->
                            <div class="inline-flex rounded-lg shadow-xs select-none">
                                <button type="button" @mousedown.prevent @click="addRow(1)"
                                    class="bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 text-white font-bold py-1.5 px-3 rounded-l-lg text-xs shadow-xs transition flex items-center gap-1 select-none !cursor-pointer"
                                    title="{{ __('1 Satır Ekle') }}">
                                    <svg class="w-4 h-4 pointer-events-none" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                                    </svg>
                                    <span class="pointer-events-none">+ {{ __('Satır Ekle') }}</span>
                                </button>
                                <button type="button" @mousedown.prevent @click="addRow(5)"
                                    class="bg-indigo-700 hover:bg-indigo-800 active:bg-indigo-900 text-indigo-100 font-bold py-1.5 px-2 border-l border-indigo-500 text-xs transition select-none !cursor-pointer"
                                    title="{{ __('Hızlıca 5 Satır Ekle') }}">
                                    +5
                                </button>
                                <button type="button" @mousedown.prevent @click="addRow(10)"
                                    class="bg-indigo-700 hover:bg-indigo-800 active:bg-indigo-900 text-indigo-100 font-bold py-1.5 px-2 rounded-r-lg border-l border-indigo-500 text-xs transition select-none !cursor-pointer"
                                    title="{{ __('Hızlıca 10 Satır Ekle') }}">
                                    +10
                                </button>
                            </div>

                            <!-- Geri Al Butonu (Üst Bar) -->
                            <button type="button" @mousedown.prevent @click="undo()" x-show="historyCount > 0"
                                class="py-1.5 px-2.5 rounded-lg text-xs font-bold transition flex items-center gap-1 border select-none !cursor-pointer"
                                :class="isFullscreen ? 'bg-slate-800 hover:bg-slate-700 text-orange-400 border-slate-700' : 'bg-white hover:bg-orange-50 text-orange-600 border-orange-200'"
                                style="display: none;"
                                :title="'{{ __('Geri Al (Kayıtlı:') }} ' + historyCount + ' {{ __('işlem, Maksimum 50 işlem saklanır)') }}'">
                                <svg class="w-3.5 h-3.5 pointer-events-none" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"></path>
                                </svg>
                                <span class="pointer-events-none"
                                    x-text="'{{ __('Geri Al') }} (' + historyCount + ')'"></span>
                            </button>

                            <div class="h-5 border-l mx-1"
                                :class="isFullscreen ? 'border-slate-700' : 'border-gray-300'"></div>

                            <!-- Sütunları Göster / Gizle Menüsü -->
                            <div class="relative" x-data="{ colManageOpen: false }">
                                <button type="button" @click.stop="colManageOpen = !colManageOpen"
                                    @click.away="colManageOpen = false"
                                    class="py-1.5 px-2.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 shadow-xs border cursor-pointer select-none"
                                    :class="hiddenColumns.length > 0 
                                        ? 'bg-amber-100 text-amber-900 border-amber-300 ring-1 ring-amber-400/50' 
                                        : (isFullscreen ? 'bg-slate-800 hover:bg-slate-700 text-slate-300 border-slate-700' : 'bg-white hover:bg-gray-100 text-gray-700 border-gray-300')"
                                    title="{{ __('Tablodaki sütunları göster veya gizle') }}">
                                    <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    <span class="hidden sm:inline">{{ __('Sütunlar') }}</span>
                                    <span x-show="hiddenColumns.length > 0"
                                        class="px-1.5 py-0.2 bg-amber-500 text-white rounded-full text-[10px] font-black"
                                        x-text="hiddenColumns.length + ' ' + '{{ __('Gizli') }}'"></span>
                                </button>

                                <!-- Dropdown Popover -->
                                <div x-show="colManageOpen" x-transition.opacity @click.stop
                                    class="absolute right-0 mt-2 w-72 rounded-xl shadow-2xl bg-white border border-gray-200 z-50 p-3 text-left"
                                    style="display: none; max-height: 420px;">
                                    <div class="flex items-center justify-between pb-2 border-b border-gray-100">
                                        <span
                                            class="text-xs font-black text-gray-800 uppercase tracking-wide">{{ __('Sütun Görünürlüğü') }}</span>
                                        <button type="button" @click="showAllColumns()"
                                            x-show="hiddenColumns.length > 0"
                                            class="text-[11px] font-bold text-indigo-600 hover:text-indigo-800 cursor-pointer">
                                            {{ __('Tümünü Göster') }}
                                        </button>
                                    </div>
                                    <div class="max-h-64 overflow-y-auto py-2 space-y-1">
                                        <template x-for="f in fields" :key="f.id">
                                            <label
                                                class="flex items-center justify-between p-1.5 rounded-lg hover:bg-gray-50 cursor-pointer transition select-none">
                                                <div class="flex items-center gap-2 truncate">
                                                    <input type="checkbox" :checked="!isColumnHidden(f.id)"
                                                        @change="toggleColumn(f.id)"
                                                        class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 h-4 w-4">
                                                    <span class="text-xs font-medium text-gray-700 truncate"
                                                        x-text="f.label || f.name"></span>
                                                </div>
                                                <span x-show="f.is_disabled"
                                                    class="text-[9px] font-bold text-rose-700 bg-rose-50 border border-rose-200 px-1.5 py-0.2 rounded shrink-0">{{ __('Pasif') }}</span>
                                            </label>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            <!-- Geniş Ekran Geçiş Butonu -->
                            <button type="button" @click="toggleWide()"
                                class="py-1.5 px-2.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 shadow-xs border cursor-pointer select-none"
                                :class="isWide ? 'bg-indigo-100 text-indigo-800 border-indigo-300 ring-1 ring-indigo-400/40' : (isFullscreen ? 'bg-slate-800 hover:bg-slate-700 text-slate-300 border-slate-700' : 'bg-white hover:bg-gray-100 text-gray-700 border-gray-300')"
                                :title="isWide ? '{{ __('Standart Genişliğe Dön') }}' : '{{ __('Geniş Ekran Modu (Tam Genişlik)') }}'">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
                                </svg>
                                <span class="hidden sm:inline"
                                    x-text="isWide ? '{{ __('Normal Ekran') }}' : '{{ __('Geniş Ekran') }}'"></span>
                            </button>

                            <!-- Tam Ekran Geçiş Butonu -->
                            <button type="button" @click="toggleFullscreen()"
                                class="py-1.5 px-3 rounded-lg text-xs font-bold transition flex items-center gap-1.5 shadow-xs border cursor-pointer select-none"
                                :class="isFullscreen ? 'bg-rose-600 hover:bg-rose-700 text-white border-rose-500 ring-2 ring-rose-400/40' : 'bg-white hover:bg-gray-100 text-gray-700 border-gray-300'"
                                :title="isFullscreen ? '{{ __('Tam Ekrandan Çık (ESC tuşuna da basabilirsiniz)') }}' : '{{ __('Tam Ekran Veri Giriş Modu') }}'">
                                <template x-if="!isFullscreen">
                                    <span class="flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4">
                                            </path>
                                        </svg>
                                        <span>{{ __('Tam Ekran') }}</span>
                                    </span>
                                </template>
                                <template x-if="isFullscreen">
                                    <span class="flex items-center gap-1.5 text-white">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M6 18L18 6M6 6l12 12"></path>
                                        </svg>
                                        <span>{{ __('Tam Ekrandan Çık') }} (ESC)</span>
                                    </span>
                                </template>
                            </button>

                            <!-- Tam Ekrandayken Hızlı Kaydet & Gönder Butonları (Üst Bar) -->
                            <div x-show="isFullscreen"
                                class="flex items-center gap-1.5 pl-1.5 border-l border-slate-700">
                                @if($isMasterMerge && isset($existingEntry))
                                    <button type="button"
                                        @click="if(isSubmitting || isAutoSaving || isSavingAs || isExportingMaster) return; saveDraftAjax(false)"
                                        :disabled="isSubmitting || isAutoSaving || isSavingAs || isExportingMaster"
                                        :class="(isSubmitting || isAutoSaving || isSavingAs || isExportingMaster) ? 'opacity-60 cursor-not-allowed pointer-events-none' : ''"
                                        class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-3 rounded-lg text-xs shadow-xs transition flex items-center gap-1 cursor-pointer select-none"
                                        title="{{ __('Ana Veri Formunu Kaydet') }}">
                                        <svg x-show="isAutoSaving || (isSubmitting && submittingAction === 'draft')"
                                            style="display: none;" class="animate-spin -ml-0.5 mr-1 h-3.5 w-3.5 text-white"
                                            xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                            </path>
                                        </svg>
                                        <span
                                            x-text="(isAutoSaving || (isSubmitting && submittingAction === 'draft')) ? '{{ __('Kaydediliyor...') }}' : '{{ __('Kaydet') }}'"></span>
                                    </button>
                                    <button type="button"
                                        @click="if(isSubmitting || isAutoSaving || isSavingAs || isExportingMaster) return; if(!saveAsTitle) saveAsTitle = (masterTitle || '') + ' (Kopya)'; openSaveAsModal = true"
                                        :disabled="isSubmitting || isAutoSaving || isSavingAs || isExportingMaster"
                                        :class="(isSubmitting || isAutoSaving || isSavingAs || isExportingMaster) ? 'opacity-60 cursor-not-allowed pointer-events-none' : ''"
                                        class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-1.5 px-3 rounded-lg text-xs shadow-xs transition flex items-center gap-1 cursor-pointer select-none"
                                        title="{{ __('Yeni Bir Kopya Olarak Farklı Kaydet') }}">
                                        <svg x-show="isSavingAs" style="display: none;"
                                            class="animate-spin -ml-0.5 mr-1 h-3.5 w-3.5 text-white" fill="none"
                                            viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                            </path>
                                        </svg>
                                        <span
                                            x-text="isSavingAs ? '{{ __('Kaydediliyor...') }}' : '{{ __('Farklı Kaydet') }}'"></span>
                                    </button>
                                @else
                                    <button type="button"
                                        @click="if(isSubmitting || isAutoSaving) return; saveDraftAjax(false)"
                                        :disabled="isSubmitting || isAutoSaving"
                                        :class="{'opacity-50 cursor-wait pointer-events-none': isSubmitting || isAutoSaving}"
                                        class="bg-slate-800 hover:bg-slate-700 text-slate-200 hover:text-white font-bold py-1.5 px-2.5 rounded-lg text-xs shadow-xs transition flex items-center gap-1 cursor-pointer border border-slate-700"
                                        title="{{ __('Taslak Olarak Kaydet') }}">
                                        <svg x-show="isAutoSaving"
                                            class="animate-spin -ml-0.5 mr-1 h-3.5 w-3.5 text-amber-400"
                                            xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                            </path>
                                        </svg>
                                        <svg x-show="!isAutoSaving" class="w-3.5 h-3.5 text-amber-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4">
                                            </path>
                                        </svg>
                                        <span class="hidden md:inline"
                                            x-text="isAutoSaving ? '{{ __('Taslak Kaydediliyor...') }}' : '{{ __('Taslak Kaydet') }}'"></span>
                                    </button>
                                    <button type="button" @click="if(isSubmitting) return; submitForm('submit')"
                                        :disabled="isSubmitting"
                                        :class="{'opacity-50 cursor-wait pointer-events-none': isSubmitting}"
                                        class="bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white font-bold py-1.5 px-3 rounded-lg text-xs shadow-xs transition flex items-center gap-1 cursor-pointer"
                                        title="{{ __('Onaya Gönder') }}">
                                        <svg x-show="isSubmitting" class="animate-spin -ml-0.5 mr-1 h-3.5 w-3.5 text-white"
                                            xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                            </path>
                                        </svg>
                                        <svg x-show="!isSubmitting" class="w-3.5 h-3.5" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <span
                                            x-text="isSubmitting ? '{{ __('Lütfen bekleyin...') }}' : '{{ __('Onaya Gönder') }}'"></span>
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div x-ref="tableContainer" @scroll.passive="onTableScroll($event)"
                        :class="isFullscreen ? 'flex-1 overflow-auto w-full bg-white relative table-scroll-container' : 'flex-1 min-h-0 overflow-auto w-full bg-white relative table-scroll-container'">
                        <div
                            :style="'padding-top:' + virtualPadTop + 'px; padding-bottom:' + virtualPadBottom + 'px; min-width: max-content;'">
                            <table class="min-w-full divide-y divide-gray-200 border-separate border-spacing-0">
                                <thead class="bg-gray-800 sticky top-0 z-20 shadow-md">
                                    <tr>
                                        <th
                                            class="w-12 px-2 py-3 text-center text-xs font-medium text-white uppercase tracking-wider bg-gray-800 sticky left-0 z-30 border-r border-gray-700 shadow-[2px_0_5px_-2px_rgba(0,0,0,0.3)]">
                                            #</th>
                                        @if($showStatusTag)
                                            <th
                                                class="px-3 py-3 text-left text-[10px] sm:text-xs font-medium text-indigo-200 uppercase tracking-wider bg-gray-800 whitespace-nowrap border-r border-gray-700">
                                                {{ __('KAYNAK DURUM') }}
                                            </th>
                                        @endif

                                        <template x-for="field in fields" :key="field.id">
                                            <th :id="'th-field-' + field.id" :style="getColumnStickyStyle(field.id)"
                                                :class="getColumnStickyClass(field.id, 'th')"
                                                class="px-2 sm:px-4 py-3 text-left text-[10px] sm:text-xs font-medium text-white uppercase tracking-wider group relative bg-gray-800 min-w-[160px]">
                                                <div class="flex flex-col space-y-1">
                                                    <div class="flex items-center justify-between gap-1">
                                                        <div class="flex items-center gap-1.5 cursor-pointer select-none truncate hover:text-indigo-200 transition-colors"
                                                            @click="sortColumn(field.id)"
                                                            :title="field.type === 'number' ? 'Sıralamak için tıklayın (Küçükten Büyüğe / Büyükten Küçüğe)' : 'Sıralamak için tıklayın (A\'dan Z\'ye / Z\'den A\'ya)'">
                                                            <span class="truncate"
                                                                x-html="field.label + (field.is_required ? ' <span class=\'text-red-400\'>*</span>' : '')"></span>
                                                            <span class="inline-flex items-center shrink-0">
                                                                <template
                                                                    x-if="sortFieldId === field.id && sortDirection === 'asc'">
                                                                    <span
                                                                        class="text-[9px] font-black px-1.5 py-0.2 rounded bg-indigo-500 text-white shadow-2xs inline-flex items-center"
                                                                        x-text="field.type === 'number' ? '▲ 1-9' : '▲ A-Z'"></span>
                                                                </template>
                                                                <template
                                                                    x-if="sortFieldId === field.id && sortDirection === 'desc'">
                                                                    <span
                                                                        class="text-[9px] font-black px-1.5 py-0.2 rounded bg-amber-500 text-white shadow-2xs inline-flex items-center"
                                                                        x-text="field.type === 'number' ? '▼ 9-1' : '▼ Z-A'"></span>
                                                                </template>
                                                                <template
                                                                    x-if="sortFieldId !== field.id || !sortDirection">
                                                                    <span
                                                                        class="text-gray-400 hover:text-white transition-opacity text-[10px] ml-0.5 opacity-60 hover:opacity-100 font-bold"
                                                                        title="Sıralamak için tıklayın (A-Z / 1-9)">⇅</span>
                                                                </template>
                                                            </span>
                                                            <span x-show="field.is_disabled"
                                                                class="text-[8px] font-black px-1 py-0.2 rounded bg-rose-900/90 text-rose-200 border border-rose-500/50 shrink-0 tracking-wider"
                                                                title="{{ __('Bu alan şablonda pasif (girişe kapalı) olarak tanımlanmıştır') }}">{{ __('PASİF') }}</span>
                                                        </div>
                                                        <div class="flex items-center space-x-1 shrink-0">
                                                            <!-- Sütun İşlemleri Menüsü (Sabitle / Sırala / Gizle) -->
                                                            <div class="relative" x-data="{ pinOpen: false }">
                                                                <button type="button" @click.stop="pinOpen = !pinOpen"
                                                                    @click.away="pinOpen = false"
                                                                    class="flex items-center space-x-0.5 p-1 rounded transition-all cursor-pointer text-xs"
                                                                    :class="isColumnPinnedLeft(field.id)
                                                                    ? 'text-amber-400 hover:text-amber-300 bg-gray-700/90 shadow-xs ring-1 ring-amber-400/50'
                                                                    : (isColumnPinnedRight(field.id)
                                                                        ? 'text-emerald-400 hover:text-emerald-300 bg-gray-700/90 shadow-xs ring-1 ring-emerald-400/50'
                                                                        : 'text-gray-400 hover:text-indigo-200 hover:bg-gray-700/60 opacity-0 group-hover:opacity-100')"
                                                                    :title="isColumnPinnedLeft(field.id) 
                                                                    ? '{{ __('Sola Sabitlendi (Sütun işlemleri için tıklayın)') }}' 
                                                                    : (isColumnPinnedRight(field.id) 
                                                                        ? '{{ __('Sağa Sabitlendi (Sütun işlemleri için tıklayın)') }}' 
                                                                        : '{{ __('Sütun Seçenekleri (Sabitle / Sırala / Gizle)') }}')">
                                                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24"
                                                                        fill="none" stroke="currentColor">
                                                                        <path stroke-linecap="round"
                                                                            stroke-linejoin="round" stroke-width="2"
                                                                            d="M16 12l2-2a2.828 2.828 0 10-4-4l-2 2m-4 4l-4 4m6-6l-4-4m10 6l-6 6M5 19l4-4" />
                                                                    </svg>
                                                                    <span x-show="isColumnPinnedLeft(field.id)"
                                                                        class="text-[9px] font-bold leading-none">←</span>
                                                                    <span x-show="isColumnPinnedRight(field.id)"
                                                                        class="text-[9px] font-bold leading-none">→</span>
                                                                </button>

                                                                <!-- Sütun İşlemleri Açılır Menüsü -->
                                                                <div x-show="pinOpen" x-transition.opacity @click.stop
                                                                    class="absolute z-50 mt-1 right-0 rounded-xl shadow-2xl bg-gray-900 border border-gray-700 py-1.5 text-xs text-left"
                                                                    style="display: none; min-width: 175px;">
                                                                    <!-- Sabitleme Seçenekleri -->
                                                                    <div
                                                                        class="px-2.5 py-1 text-[10px] font-bold text-gray-400 uppercase tracking-wider">
                                                                        {{ __('Sabitleme') }}
                                                                    </div>
                                                                    <button type="button"
                                                                        @click="setColumnPin(field.id, 'left'); pinOpen = false"
                                                                        class="w-full flex items-center px-3 py-1.5 transition-colors cursor-pointer"
                                                                        :class="isColumnPinnedLeft(field.id) ? 'bg-amber-500/20 text-amber-300 font-semibold' : 'text-gray-200 hover:bg-gray-800 hover:text-white'">
                                                                        <span class="mr-2 text-sm font-bold">←</span>
                                                                        <span>{{ __('Sola Sabitle') }}</span>
                                                                        <span x-show="isColumnPinnedLeft(field.id)"
                                                                            class="ml-auto text-amber-400 text-xs">✓</span>
                                                                    </button>
                                                                    <button type="button"
                                                                        @click="setColumnPin(field.id, 'right'); pinOpen = false"
                                                                        class="w-full flex items-center px-3 py-1.5 transition-colors cursor-pointer"
                                                                        :class="isColumnPinnedRight(field.id) ? 'bg-emerald-500/20 text-emerald-300 font-semibold' : 'text-gray-200 hover:bg-gray-800 hover:text-white'">
                                                                        <span class="mr-2 text-sm font-bold">→</span>
                                                                        <span>{{ __('Sağa Sabitle') }}</span>
                                                                        <span x-show="isColumnPinnedRight(field.id)"
                                                                            class="ml-auto text-emerald-400 text-xs">✓</span>
                                                                    </button>
                                                                    <template x-if="isColumnPinned(field.id)">
                                                                        <button type="button"
                                                                            @click="setColumnPin(field.id, 'none'); pinOpen = false"
                                                                            class="w-full flex items-center px-3 py-1.5 text-red-300 hover:bg-red-500/20 hover:text-red-200 transition-colors cursor-pointer">
                                                                            <span
                                                                                class="mr-2 text-xs font-bold">✕</span>
                                                                            <span>{{ __('Sabitlemeyi Kaldır') }}</span>
                                                                        </button>
                                                                    </template>

                                                                    <div class="border-t border-gray-700/80 my-1"></div>
                                                                    <!-- Sıralama Seçenekleri -->
                                                                    <div
                                                                        class="px-2.5 py-1 text-[10px] font-bold text-gray-400 uppercase tracking-wider">
                                                                        {{ __('Sıralama') }}
                                                                    </div>
                                                                    <button type="button"
                                                                        @click="setSortDirection(field.id, 'asc'); pinOpen = false"
                                                                        class="w-full flex items-center px-3 py-1.5 text-gray-200 hover:bg-gray-800 hover:text-white transition-colors cursor-pointer"
                                                                        :class="sortFieldId === field.id && sortDirection === 'asc' ? 'bg-indigo-600/30 text-indigo-300 font-semibold' : ''">
                                                                        <span class="mr-2 text-xs font-bold">▲</span>
                                                                        <span
                                                                            x-text="field.type === 'number' ? i18n.sortAscNum : i18n.sortAscText"></span>
                                                                        <span
                                                                            x-show="sortFieldId === field.id && sortDirection === 'asc'"
                                                                            class="ml-auto text-indigo-400 text-xs">✓</span>
                                                                    </button>
                                                                    <button type="button"
                                                                        @click="setSortDirection(field.id, 'desc'); pinOpen = false"
                                                                        class="w-full flex items-center px-3 py-1.5 text-gray-200 hover:bg-gray-800 hover:text-white transition-colors cursor-pointer"
                                                                        :class="sortFieldId === field.id && sortDirection === 'desc' ? 'bg-indigo-600/30 text-indigo-300 font-semibold' : ''">
                                                                        <span class="mr-2 text-xs font-bold">▼</span>
                                                                        <span
                                                                            x-text="field.type === 'number' ? i18n.sortDescNum : i18n.sortDescText"></span>
                                                                        <span
                                                                            x-show="sortFieldId === field.id && sortDirection === 'desc'"
                                                                            class="ml-auto text-indigo-400 text-xs">✓</span>
                                                                    </button>
                                                                    <template
                                                                        x-if="sortFieldId === field.id && sortDirection">
                                                                        <button type="button"
                                                                            @click="clearSort(); pinOpen = false"
                                                                            class="w-full flex items-center px-3 py-1.5 text-amber-300 hover:bg-amber-500/20 hover:text-amber-200 transition-colors cursor-pointer">
                                                                            <span
                                                                                class="mr-2 text-xs font-bold">↺</span>
                                                                            <span>{{ __('Sıralamayı Sıfırla') }}</span>
                                                                        </button>
                                                                    </template>

                                                                    <div class="border-t border-gray-700/80 my-1"></div>
                                                                    <!-- Sütunu Gizle -->
                                                                    <button type="button"
                                                                        @click="hideColumn(field.id); pinOpen = false"
                                                                        class="w-full flex items-center px-3 py-1.5 text-gray-300 hover:bg-gray-800 hover:text-white transition-colors cursor-pointer">
                                                                        <span class="mr-2 text-xs">👁️</span>
                                                                        <span>{{ __('Bu Sütunu Gizle') }}</span>
                                                                    </button>
                                                                </div>
                                                            </div>

                                                            <!-- Filter Dropdown Button -->
                                                            <div class="relative" x-data="{ open: false }">
                                                                <button type="button"
                                                                    @click.stop="open = !open; if(open) calcUniqueValues(field.id)"
                                                                    @click.away="open = false"
                                                                    class="flex items-center text-gray-400 hover:text-white transition-colors p-1"
                                                                    :class="{ 'text-indigo-300': filters[field.id] && filters[field.id].length > 0 }">
                                                                    <svg class="w-3.5 h-3.5" fill="none"
                                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                                        <path stroke-linecap="round"
                                                                            stroke-linejoin="round" stroke-width="2"
                                                                            d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z">
                                                                        </path>
                                                                    </svg>
                                                                    <span
                                                                        x-show="filters[field.id] && filters[field.id].length > 0"
                                                                        class="ml-1 text-[9px] font-bold bg-indigo-500 text-white rounded-full px-1.5 py-0.5"
                                                                        x-text="filters[field.id].length"></span>
                                                                </button>

                                                                <!-- Dropdown Menu -->
                                                                <div x-show="open" x-transition.opacity
                                                                    class="absolute z-50 mt-2 w-52 rounded-xl shadow-2xl bg-white border border-gray-200 ring-1 ring-black/5 divide-y divide-gray-100"
                                                                    style="display: none; min-width: 210px;">
                                                                    <!-- Excel Tarzı Hızlı Sıralama -->
                                                                    <div
                                                                        class="p-1.5 bg-gray-50/70 rounded-t-xl text-xs space-y-0.5">
                                                                        <div
                                                                            class="px-2 py-0.5 text-[10px] font-black text-gray-400 uppercase tracking-wider">
                                                                            {{ __('Sıralama (Excel)') }}
                                                                        </div>
                                                                        <button type="button"
                                                                            @click="setSortDirection(field.id, 'asc'); open = false;"
                                                                            class="w-full flex items-center justify-between px-2.5 py-1.5 text-xs rounded-lg transition-colors cursor-pointer"
                                                                            :class="sortFieldId === Number(field.id) && sortDirection === 'asc' ? 'bg-indigo-50 text-indigo-700 font-bold' : 'text-gray-700 hover:bg-gray-100'">
                                                                            <span class="flex items-center gap-1.5">
                                                                                <span
                                                                                    class="text-xs font-bold text-indigo-600">▲</span>
                                                                                <span
                                                                                    x-text="field.type === 'number' ? i18n.sortAscNum : i18n.sortAscText"></span>
                                                                            </span>
                                                                            <span
                                                                                x-show="sortFieldId === Number(field.id) && sortDirection === 'asc'"
                                                                                class="text-indigo-600 text-xs font-black">✓</span>
                                                                        </button>
                                                                        <button type="button"
                                                                            @click="setSortDirection(field.id, 'desc'); open = false;"
                                                                            class="w-full flex items-center justify-between px-2.5 py-1.5 text-xs rounded-lg transition-colors cursor-pointer"
                                                                            :class="sortFieldId === Number(field.id) && sortDirection === 'desc' ? 'bg-indigo-50 text-indigo-700 font-bold' : 'text-gray-700 hover:bg-gray-100'">
                                                                            <span class="flex items-center gap-1.5">
                                                                                <span
                                                                                    class="text-xs font-bold text-indigo-600">▼</span>
                                                                                <span
                                                                                    x-text="field.type === 'number' ? i18n.sortDescNum : i18n.sortDescText"></span>
                                                                            </span>
                                                                            <span
                                                                                x-show="sortFieldId === Number(field.id) && sortDirection === 'desc'"
                                                                                class="text-indigo-600 text-xs font-black">✓</span>
                                                                        </button>
                                                                        <template
                                                                            x-if="sortFieldId === Number(field.id) && sortDirection">
                                                                            <button type="button"
                                                                                @click="clearSort(); open = false;"
                                                                                class="w-full flex items-center gap-1.5 px-2.5 py-1 text-[11px] text-amber-700 hover:bg-amber-50 rounded-lg font-semibold transition-colors cursor-pointer">
                                                                                <span>↺</span>
                                                                                <span>{{ __('Sıralamayı Sıfırla') }}</span>
                                                                            </button>
                                                                        </template>
                                                                    </div>

                                                                    <div
                                                                        class="p-2 border-b border-gray-100 flex justify-between gap-2 bg-white">
                                                                        <span
                                                                            class="text-[10px] font-black text-gray-400 uppercase tracking-wider self-center">{{ __('Filtre') }}</span>
                                                                        <div class="flex items-center gap-2">
                                                                            <button type="button"
                                                                                @click="selectAllFilters(field.id)"
                                                                                class="text-[10px] font-semibold text-indigo-600 hover:text-indigo-800 cursor-pointer">{{ __('Tümünü Seç') }}</button>
                                                                            <span class="text-gray-300">|</span>
                                                                            <button type="button"
                                                                                @click="clearFilter(field.id)"
                                                                                class="text-[10px] font-semibold text-red-600 hover:text-red-800 cursor-pointer">{{ __('Temizle') }}</button>
                                                                        </div>
                                                                    </div>
                                                                    <div
                                                                        class="max-h-56 overflow-y-auto p-2 space-y-0.5 bg-white rounded-b-xl">
                                                                        <template
                                                                            x-for="val in uniqueValues[field.id] || []"
                                                                            :key="val">
                                                                            <label
                                                                                class="flex items-center space-x-2 p-1 hover:bg-gray-50 rounded cursor-pointer">
                                                                                <input type="checkbox" :value="val"
                                                                                    x-model="filters[field.id]"
                                                                                    @change="resetVirtualScroll(); calculateTotals()"
                                                                                    class="rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                                                                <span
                                                                                    class="text-xs text-gray-700 truncate"
                                                                                    x-text="val === '' ? '{{ __('(Boş)') }}' : val"
                                                                                    :title="val === '' ? '{{ __('(Boş)') }}' : val"></span>
                                                                            </label>
                                                                        </template>
                                                                        <div x-show="!(uniqueValues[field.id] && uniqueValues[field.id].length > 0)"
                                                                            class="text-xs text-gray-400 text-center p-2">
                                                                            {{ __('Veri yok') }}
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>

                                                            <template
                                                                x-if="field.type !== 'auto_user' && !field.is_calculated">
                                                                <div class="flex items-center space-x-0.5">
                                                                    <!-- İlk Satırdaki Değeri Tüm Sütuna Yay (Aşağı Doldur) -->
                                                                    <button type="button"
                                                                        @click.stop="promptFillColumnFromFirstRow(field.id)"
                                                                        class="opacity-0 group-hover:opacity-100 text-gray-400 hover:text-indigo-300 hover:bg-gray-700/70 transition-all p-1 rounded"
                                                                        title="{{ __('İlk Satırdaki Değeri Tüm Sütuna Yay (Onaylı)') }}">
                                                                        <svg class="w-3.5 h-3.5" fill="none"
                                                                            stroke="currentColor" viewBox="0 0 24 24">
                                                                            <path stroke-linecap="round"
                                                                                stroke-linejoin="round"
                                                                                stroke-width="2.5"
                                                                                d="M19 14l-7 7m0 0l-7-7m7 7V3"></path>
                                                                        </svg>
                                                                    </button>

                                                                    <!-- Bu Sütunu Temizle (Modal Onaylı) -->
                                                                    <button type="button"
                                                                        @click.stop="promptClearColumn(field.id)"
                                                                        class="opacity-0 group-hover:opacity-100 text-gray-400 hover:text-red-400 hover:bg-gray-700/70 transition-all p-1 rounded cursor-pointer"
                                                                        title="{{ __('Bu Sütundaki Verileri Temizle') }}">
                                                                        <svg class="w-3.5 h-3.5" fill="none"
                                                                            stroke="currentColor" viewBox="0 0 24 24">
                                                                            <path stroke-linecap="round"
                                                                                stroke-linejoin="round" stroke-width="2"
                                                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                                                            </path>
                                                                        </svg>
                                                                    </button>
                                                                </div>
                                                            </template>
                                                        </div>
                                                    </div>
                                                </div>
                                            </th>
                                        </template>

                                        <th
                                            class="w-16 px-2 sm:px-4 py-3 text-center text-xs font-medium text-white uppercase tracking-wider bg-gray-800 sticky right-0 z-30 border-l border-gray-700 shadow-[-2px_0_5px_-2px_rgba(0,0,0,0.3)]">
                                            {{ __('SİL') }}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <template x-for="(row, slotIdx) in virtualRows()" :key="slotIdx">
                                        @include('form_entries.partials._entry_row')
                                    </template>
                                </tbody>

                                <template x-if="showTotals">
                                    <tfoot class="bg-gray-100 font-bold">
                                        <tr class="bg-indigo-50/50">
                                            <td class="sticky left-0 z-10 bg-indigo-50 px-4 py-3 font-bold text-right text-indigo-800 text-[11px] uppercase border-b border-indigo-100 border-r border-indigo-200 shadow-[2px_0_5px_-2px_rgba(0,0,0,0.06)]"
                                                colspan="1">{{ __('Görünen Toplam:') }}</td>
                                            @if($showStatusTag)
                                                <td
                                                    class="border-b border-indigo-100 border-r border-indigo-200 bg-indigo-50/40">
                                                </td>
                                            @endif
                                            @foreach ($fieldsToRender as $fieldItem)
                                                @php
                                                    $f = is_array($fieldItem) ? (object) $fieldItem : $fieldItem;
                                                    $isSummable = !empty($f->is_summable) && $f->type === 'number';
                                                @endphp
                                                <td :style="getColumnStickyStyle('{{ $f->id }}')"
                                                    :class="getColumnStickyClass('{{ $f->id }}', 'tfoot-sub')"
                                                    class="px-4 py-3 font-bold text-indigo-700 text-right whitespace-nowrap border-b border-indigo-100">
                                                    @if ($isSummable)
                                                        <span
                                                            x-text="formatTotalDisplay(filteredTotals['{{ $f->id }}'])"></span>
                                                    @endif
                                                </td>
                                            @endforeach
                                            <td
                                                class="w-16 sticky right-0 z-10 bg-indigo-50 border-b border-indigo-100 border-l border-indigo-200 shadow-[-2px_0_5px_-2px_rgba(0,0,0,0.06)]">
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="sticky left-0 z-10 bg-gray-100 px-4 py-3 font-bold text-right text-gray-500 text-[10px] uppercase border-r border-gray-200 shadow-[2px_0_5px_-2px_rgba(0,0,0,0.06)]"
                                                colspan="1">{{ __('Genel Toplam (Tümü):') }}</td>
                                            @if($showStatusTag)
                                                <td class="border-r border-gray-200 bg-gray-100"></td>
                                            @endif
                                            @foreach ($fieldsToRender as $fieldItem)
                                                @php
                                                    $f = is_array($fieldItem) ? (object) $fieldItem : $fieldItem;
                                                    $isSummable = !empty($f->is_summable) && $f->type === 'number';
                                                @endphp
                                                <td :style="getColumnStickyStyle('{{ $f->id }}')"
                                                    :class="getColumnStickyClass('{{ $f->id }}', 'tfoot-total')"
                                                    class="px-4 py-3 font-bold text-gray-500 text-right whitespace-nowrap">
                                                    @if ($isSummable)
                                                        <span x-text="formatTotalDisplay(totals['{{ $f->id }}'])"></span>
                                                    @endif
                                                </td>
                                            @endforeach
                                            <td
                                                class="w-16 sticky right-0 z-10 bg-gray-100 border-l border-gray-200 shadow-[-2px_0_5px_-2px_rgba(0,0,0,0.06)]">
                                            </td>
                                        </tr>
                                    </tfoot>
                                </template>
                            </table>
                        </div>
                    </div>

                    <!-- Bottom Toolbar (En altta her zaman sabit & hazır) -->
                    <div class="px-3 sm:px-4 py-1.5 sm:py-2 bg-gray-50 border-t border-gray-200 flex flex-row justify-between items-center gap-2 flex-shrink-0 z-10 shadow-[0_-4px_16px_rgba(0,0,0,0.06)]"
                        :class="isFullscreen ? 'shadow-lg bg-slate-100 border-slate-300' : 'sm:rounded-b-lg'">
                        <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap lg:flex-nowrap">
                            <!-- Seri Satır Ekle (Alt Bar) -->
                            <div class="inline-flex rounded-lg shadow-xs select-none">
                                <button type="button" @mousedown.prevent @click="addRow(1)"
                                    class="bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 text-white font-semibold py-1.5 px-3 rounded-l-lg shadow-xs transition flex items-center gap-1 select-none text-xs !cursor-pointer">
                                    <svg class="w-4 h-4 pointer-events-none" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                                    </svg>
                                    <span class="pointer-events-none">{{ __('Satır Ekle') }}</span>
                                </button>
                                <button type="button" @mousedown.prevent @click="addRow(5)"
                                    class="bg-indigo-700 hover:bg-indigo-800 active:bg-indigo-900 text-indigo-100 font-bold py-1.5 px-2 border-l border-indigo-500 text-xs transition select-none !cursor-pointer"
                                    title="{{ __('5 Satır Ekle') }}">
                                    +5
                                </button>
                                <button type="button" @mousedown.prevent @click="addRow(10)"
                                    class="bg-indigo-700 hover:bg-indigo-800 active:bg-indigo-900 text-indigo-100 font-bold py-1.5 px-2 rounded-r-lg border-l border-indigo-500 text-xs transition select-none !cursor-pointer"
                                    title="{{ __('10 Satır Ekle') }}">
                                    +10
                                </button>
                            </div>

                            <button type="button" @click.stop="promptClearAll()"
                                class="bg-white hover:bg-red-50 text-red-600 font-semibold py-1.5 px-3 border border-red-200 rounded-lg shadow-xs transition flex items-center text-xs cursor-pointer select-none">
                                {{ __('Tümünü Temizle') }}
                            </button>

                            <button type="button" @mousedown.prevent @click="undo()" x-show="historyCount > 0"
                                class="bg-white hover:bg-orange-50 text-orange-600 font-semibold py-1.5 px-2.5 border border-orange-200 rounded-lg shadow-xs transition flex items-center gap-1 text-xs select-none !cursor-pointer"
                                style="display: none;"
                                :title="'{{ __('Geri Al') }} ({{ __('Kayıtlı:') }} ' + historyCount + ' {{ __('işlem, Maksimum 50 işlem saklanır') }})'">
                                <svg class="w-4 h-4 pointer-events-none" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"></path>
                                </svg>
                                <span class="pointer-events-none"
                                    x-text="'{{ __('Geri Al') }} (' + historyCount + ')'"></span>
                            </button>

                            <div class="h-5 border-l border-gray-300 mx-0.5 hidden xl:block"></div>

                            <button type="button"
                                @click="if(isDownloadingTemplate) return; isDownloadingTemplate = true; downloadEmptyTemplate(); setTimeout(() => { isDownloadingTemplate = false; }, 6000);"
                                :disabled="isDownloadingTemplate"
                                :class="isDownloadingTemplate ? 'opacity-60 pointer-events-none cursor-not-allowed' : ''"
                                class="bg-white hover:bg-green-50 text-green-700 font-semibold py-1.5 px-3 border border-green-200 rounded-lg shadow-xs transition flex items-center gap-1 text-xs cursor-pointer select-none"
                                :title="partitionValue ? (partitionValue + ' {{ __('için kilitli şablon indir') }}') : '{{ __('Boş form şablonu indir') }}'">
                                <svg x-show="isDownloadingTemplate" style="display: none;"
                                    class="animate-spin h-4 w-4 text-green-700" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                        stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor"
                                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                    </path>
                                </svg>
                                <svg x-show="!isDownloadingTemplate" class="w-4 h-4" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                                </svg>
                                <span
                                    x-text="isDownloadingTemplate ? '{{ __('İndiriliyor...') }}' : '{{ __('Şablon İndir') }}'">{{ __('Şablon İndir') }}</span>
                            </button>

                            <button type="button" @click="$refs.excelInput.click()" :disabled="isUploading"
                                class="bg-white hover:bg-indigo-50 text-indigo-700 font-semibold py-1.5 px-3 border border-indigo-200 rounded-lg shadow-xs transition flex items-center gap-1 text-xs cursor-pointer">
                                <svg class="w-4 h-4 group-hover:scale-110 transition-transform" fill="none"
                                    stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path>
                                </svg>
                                {{ __('Excel\'den Yükle') }}
                            </button>
                            <input type="file" x-ref="excelInput" @change="handleExcelUpload" accept=".xlsx,.xls"
                                class="hidden">

                            <!-- Tam Ekran Butonu (Alt Bar) -->
                            <button type="button" @click="toggleFullscreen()"
                                class="bg-white hover:bg-gray-100 text-gray-700 font-semibold py-1.5 px-3 border border-gray-300 rounded-lg shadow-xs transition flex items-center gap-1.5 cursor-pointer text-xs"
                                :title="isFullscreen ? '{{ __('Tam Ekrandan Çık (ESC)') }}' : '{{ __('Tam Ekran Modu (ESC)') }}'">
                                <template x-if="!isFullscreen">
                                    <span class="flex items-center gap-1.5 text-xs font-bold">
                                        <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4">
                                            </path>
                                        </svg>
                                        {{ __('Tam Ekran') }}
                                    </span>
                                </template>
                                <template x-if="isFullscreen">
                                    <span class="flex items-center gap-1.5 text-xs text-rose-600 font-bold">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M6 18L18 6M6 6l12 12"></path>
                                        </svg>
                                        {{ __('Tam Ekrandan Çık (ESC)') }}
                                    </span>
                                </template>
                            </button>
                        </div>

                        <div class="flex items-center space-x-2 flex-shrink-0">
                            @if($isMasterMerge && isset($existingEntry))
                                <a href="{{ route('form-entries.export', $existingEntry) }}"
                                    @click="if(isExportingMaster || isSubmitting || isAutoSaving || isSavingAs) { $event.preventDefault(); return false; } isExportingMaster = true; setTimeout(() => { isExportingMaster = false; }, 6000);"
                                    :class="(isExportingMaster || isSubmitting || isAutoSaving || isSavingAs) ? 'opacity-60 pointer-events-none cursor-not-allowed' : ''"
                                    class="bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-bold py-1.5 px-3 border border-emerald-200 rounded-lg shadow-xs transition-colors inline-flex items-center justify-center text-xs gap-1.5 select-none">
                                    <svg x-show="isExportingMaster" style="display: none;"
                                        class="animate-spin h-3.5 w-3.5 text-emerald-700" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                            stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor"
                                            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                        </path>
                                    </svg>
                                    <span
                                        x-text="isExportingMaster ? '{{ __('İndiriliyor...') }}' : '{{ __('Excel İndir') }}'">{{ __('Excel İndir') }}</span>
                                </a>
                                <button type="button"
                                    @click="if(isSubmitting || isAutoSaving || isSavingAs || isExportingMaster) return; submitForm('draft')"
                                    :disabled="isSubmitting || isAutoSaving || isSavingAs || isExportingMaster"
                                    :class="(isSubmitting || isAutoSaving || isSavingAs || isExportingMaster) ? 'opacity-60 cursor-not-allowed pointer-events-none' : ''"
                                    class="bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 text-white font-bold py-1.5 px-4 rounded-lg shadow-xs transition-colors cursor-pointer select-none inline-flex items-center justify-center text-xs"
                                    title="{{ __('Değişiklikleri bu ana veri formu üzerine kaydeder') }}">
                                    <span x-show="isAutoSaving || (isSubmitting && submittingAction === 'draft')"
                                        class="inline-flex items-center">
                                        <svg class="animate-spin -ml-1 mr-1.5 h-3.5 w-3.5 text-white"
                                            xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                            </path>
                                        </svg>
                                        <span>{{ __('Kaydediliyor...') }}</span>
                                    </span>
                                    <span
                                        x-show="!isAutoSaving && (!isSubmitting || submittingAction !== 'draft')">{{ __('Kaydet') }}</span>
                                </button>
                                <button type="button"
                                    @click="if(isSubmitting || isAutoSaving || isSavingAs || isExportingMaster) return; if(!saveAsTitle) saveAsTitle = (masterTitle || '') + ' (Kopya)'; openSaveAsModal = true"
                                    :disabled="isSubmitting || isAutoSaving || isSavingAs || isExportingMaster"
                                    :class="(isSubmitting || isAutoSaving || isSavingAs || isExportingMaster) ? 'opacity-60 cursor-not-allowed pointer-events-none' : ''"
                                    class="bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white font-bold py-1.5 px-4 rounded-lg shadow-xs transition-colors cursor-pointer select-none inline-flex items-center justify-center gap-1.5 text-xs"
                                    title="{{ __('Mevcut kopyayı koruyarak yeni bir bağımsız ana veri formu olarak kaydeder') }}">
                                    <svg x-show="isSavingAs" style="display: none;"
                                        class="animate-spin h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                            stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor"
                                            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                        </path>
                                    </svg>
                                    <span
                                        x-text="isSavingAs ? '{{ __('Oluşturuluyor...') }}' : '{{ __('Farklı Kaydet') }}'"></span>
                                </button>
                            @else
                                <button type="button" @click="if(isSubmitting || isAutoSaving) return; saveDraftAjax(false)"
                                    :disabled="isSubmitting || isAutoSaving"
                                    :class="{'opacity-50 cursor-wait pointer-events-none': isSubmitting || isAutoSaving}"
                                    class="bg-white hover:bg-gray-100 active:bg-gray-200 text-gray-700 font-semibold py-1.5 px-3.5 border border-gray-300 rounded-lg shadow-xs transition-colors cursor-pointer select-none inline-flex items-center justify-center text-xs"
                                    title="{{ __('Formu zorunlu alan kontrolü olmadan taslak olarak kaydeder (Daha sonra devam edebilirsiniz)') }}">
                                    <span x-show="isAutoSaving || (isSubmitting && submittingAction === 'draft')"
                                        class="inline-flex items-center">
                                        <svg class="animate-spin -ml-1 mr-1.5 h-3.5 w-3.5 text-gray-700"
                                            xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                            </path>
                                        </svg>
                                        <span>{{ __('Taslak Kaydediliyor...') }}</span>
                                    </span>
                                    <span
                                        x-show="!isAutoSaving && (!isSubmitting || submittingAction !== 'draft')">{{ __('Taslak Olarak Kaydet') }}</span>
                                </button>
                                <button type="button" @click="if(isSubmitting) return; submitForm('submit')"
                                    :disabled="isSubmitting"
                                    :class="{'opacity-50 cursor-wait pointer-events-none': isSubmitting}"
                                    class="bg-green-600 hover:bg-green-700 active:bg-green-800 text-white font-bold py-1.5 px-4 rounded-lg shadow-xs transition-colors cursor-pointer select-none inline-flex items-center justify-center text-xs"
                                    title="{{ __('Formu doğrular ve onaya gönderir') }}">
                                    <span x-show="isSubmitting && submittingAction === 'submit'"
                                        class="inline-flex items-center">
                                        <svg class="animate-spin -ml-1 mr-1.5 h-3.5 w-3.5 text-white"
                                            xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                            </path>
                                        </svg>
                                        <span>{{ __('Kaydediliyor...') }}</span>
                                    </span>
                                    <span x-show="!isSubmitting || submittingAction !== 'submit'">
                                        @if($existingEntry && $existingEntry->status === 'approved')
                                            {{ __('Onaylı Formu Güncelle') }}
                                        @else
                                            {{ __('Onaya Gönder') }}
                                        @endif
                                    </span>
                                </button>
                            @endif
                        </div>
                    </div>

                    <!-- Excel Yükleme İlerleme Modalı (Upload Progress Modal) -->
                    <div x-show="showUploadModal" x-transition:enter="transition ease-out duration-300"
                        x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                        x-transition:leave="transition ease-in duration-200" x-transition:leave-start="opacity-100"
                        x-transition:leave-end="opacity-0"
                        class="fixed inset-0 z-[99999999] flex items-center justify-center p-4 bg-slate-900/70"
                        style="display: none; z-index: 99999999 !important;">

                        <div
                            class="bg-white rounded-2xl shadow-2xl border border-gray-100 p-6 sm:p-8 w-full max-w-md transform transition-all text-center">
                            <!-- İkon / Animasyon -->
                            <div
                                class="mx-auto flex items-center justify-center h-16 w-16 rounded-2xl bg-indigo-50 text-indigo-600 mb-4 ring-8 ring-indigo-50/50">
                                <template x-if="uploadStep < 4">
                                    <svg class="w-8 h-8 animate-spin text-indigo-600" xmlns="http://www.w3.org/2000/svg"
                                        fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                            stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                    </svg>
                                </template>
                                <template x-if="uploadStep === 4">
                                    <svg class="w-8 h-8 text-emerald-600 animate-bounce" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                            d="M5 13l4 4L19 7"></path>
                                    </svg>
                                </template>
                            </div>

                            <h3 class="text-lg font-bold text-gray-900 mb-1"
                                x-text="uploadModalTitle || '{{ __('Excel Dosyası İçe Aktarılıyor') }}'">
                            </h3>
                            <p class="text-xs text-gray-500 mb-4"
                                x-text="uploadModalSubtitle || '{{ __('Büyük veri setleri optimize edilerek tabloya aktarılmaktadır.') }}'">
                            </p>

                            <!-- Büyük Veri Seti Bilgilendirme Kartı -->
                            <div x-show="isLargeDataset" x-transition:enter="transition ease-out duration-200"
                                x-transition:enter-start="opacity-0 -translate-y-2"
                                x-transition:enter-end="opacity-100 translate-y-0"
                                class="mb-4 p-3.5 bg-amber-50/95 border border-amber-300 rounded-xl text-left shadow-sm">
                                <div class="flex items-start gap-2.5">
                                    <span class="text-xl shrink-0 mt-0.5">⚠️</span>
                                    <div class="text-[12px] text-amber-950 leading-relaxed flex-1">
                                        <p class="font-bold text-amber-900">
                                            {{ __('Yüksek Hacimli Veri Seti') }} (<span x-text="totalImportRows"></span>
                                            {{ __('Satır') }})
                                        </p>
                                        <p class="mt-0.5 text-amber-800 text-[11px]">
                                            {{ __('Tarayıcınızın donmaması ve bellek güvenliği için veriler parçalı olarak optimize edilerek aktarılmaktadır.') }}
                                        </p>
                                        <div
                                            class="mt-2 pt-1.5 border-t border-amber-200/80 flex flex-wrap items-center justify-between text-[11px] font-semibold text-amber-900 gap-2">
                                            <div class="flex items-center gap-2">
                                                <span>⏱️ {{ __('Geçen Süre:') }} <strong
                                                        class="text-indigo-800 font-bold"
                                                        x-text="liveTimerText"></strong></span>
                                                <span>•</span>
                                                <span>{{ __('Tahmini Kalan:') }} <strong
                                                        class="text-emerald-700 font-bold"
                                                        x-text="estimatedRemainingText"></strong></span>
                                            </div>
                                            <span
                                                class="text-red-600 font-medium animate-pulse">{{ __('Sayfayı kapatmayın') }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- İlerleme Çubuğu ve Yüzde -->
                            <div class="space-y-2 mb-4">
                                <div class="flex justify-between items-center text-xs font-semibold">
                                    <span class="text-gray-600" x-text="uploadStatusText"></span>
                                    <span class="text-indigo-600 font-bold" x-text="uploadProgress + '%'"></span>
                                </div>
                                <div
                                    class="w-full bg-gray-100 rounded-full h-3 overflow-hidden p-0.5 border border-gray-200">
                                    <div class="bg-gradient-to-r from-indigo-500 via-indigo-600 to-emerald-500 h-full rounded-full transition-all duration-300 ease-out"
                                        :style="'width: ' + uploadProgress + '%'"></div>
                                </div>
                            </div>

                            <!-- Aşamalar Göstergesi -->
                            <div
                                class="grid grid-cols-3 gap-2 pt-3 border-t border-gray-100 text-[11px] font-medium text-gray-400">
                                <div class="flex flex-col items-center gap-1"
                                    :class="uploadStep >= 1 ? 'text-indigo-600 font-bold' : ''">
                                    <span class="w-2 h-2 rounded-full"
                                        :class="uploadStep >= 1 ? 'bg-indigo-600 ring-2 ring-indigo-200' : 'bg-gray-300'"></span>
                                    <span x-text="uploadStepNames[0] || '{{ __('1. Yükleme') }}'"></span>
                                </div>
                                <div class="flex flex-col items-center gap-1"
                                    :class="uploadStep >= 2 ? 'text-indigo-600 font-bold' : ''">
                                    <span class="w-2 h-2 rounded-full"
                                        :class="uploadStep >= 2 ? 'bg-indigo-600 ring-2 ring-indigo-200' : 'bg-gray-300'"></span>
                                    <span x-text="uploadStepNames[1] || '{{ __('2. Ayrıştırma') }}'"></span>
                                </div>
                                <div class="flex flex-col items-center gap-1"
                                    :class="uploadStep >= 3 ? 'text-emerald-600 font-bold' : ''">
                                    <span class="w-2 h-2 rounded-full"
                                        :class="uploadStep >= 3 ? 'bg-emerald-600 ring-2 ring-emerald-200' : 'bg-gray-300'"></span>
                                    <span x-text="uploadStepNames[2] || '{{ __('3. Tablo') }}'"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Hızlı Doldurma Onay Modalı (Fill Confirmation Modal) -->
                    <div x-show="showFillConfirmModal" x-transition:enter="transition ease-out duration-200"
                        x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                        x-transition:leave="transition ease-in duration-150"
                        x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
                        class="fixed inset-0 z-[99999999] flex items-center justify-center p-4 bg-slate-900/60"
                        style="display: none; z-index: 99999999 !important;"
                        @click.self="if (!isFillingColumn) showFillConfirmModal = false"
                        @keydown.escape.window="if (!isFillingColumn) showFillConfirmModal = false">

                        <div class="bg-white rounded-2xl shadow-2xl border border-gray-100 p-6 max-w-md w-full">
                            <div class="flex items-start gap-4">
                                <div
                                    class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0 border border-amber-200">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z">
                                        </path>
                                    </svg>
                                </div>
                                <div class="flex-1">
                                    <h4 class="text-base font-bold text-gray-900 mb-1"
                                        x-text="fillConfirmData.type === 'fillDown' ? '{{ __('Aşağı Boşlukları Doldurma Onayı') }}' : '{{ __('Tüm Sütunu Doldurma Onayı') }}'">
                                    </h4>
                                    <p class="text-xs text-gray-600 leading-relaxed mb-3">
                                        <span class="font-semibold text-indigo-700"
                                            x-text="'[' + fillConfirmData.fieldLabel + ']'"></span>
                                        {{ __('sütunundaki') }}
                                        <strong
                                            class="font-mono bg-indigo-50 text-indigo-900 px-1.5 py-0.5 rounded border border-indigo-200 text-[11px]"
                                            x-text="fillConfirmData.valToCopy || '({{ __('Boş Değer') }})'"></strong>
                                        {{ __('değeri yayılacaktır:') }}
                                    </p>

                                    <!-- Satır Aralığı Seçim Kartı -->
                                    <div
                                        class="bg-slate-50 border border-slate-200 rounded-xl p-3 text-xs text-gray-700 space-y-2.5 mb-3 shadow-2xs">
                                        <div class="flex items-center justify-between">
                                            <span class="text-gray-600 font-medium">{{ __('Başlangıç Satırı:') }}</span>
                                            <span
                                                class="font-bold text-gray-800 bg-white px-2.5 py-1 rounded-md border border-gray-300 text-xs shadow-2xs"
                                                x-text="'{{ __('Satır') }} ' + fillConfirmData.startRowNumber"></span>
                                        </div>

                                        <div class="flex items-center justify-between">
                                            <label for="fillEndRowInput"
                                                class="text-gray-700 font-semibold flex items-center gap-1 cursor-pointer">
                                                {{ __('Bitiş Satırı:') }}
                                                <span
                                                    class="text-[10px] text-indigo-600 font-normal">({{ __('Değiştirilebilir') }})</span>
                                            </label>
                                            <div class="flex items-center gap-1.5">
                                                <span class="text-xs text-gray-500 font-medium">{{ __('Satır') }}</span>
                                                <input id="fillEndRowInput" type="number"
                                                    :min="fillConfirmData.startRowNumber" :max="rows.length"
                                                    :disabled="isFillingColumn"
                                                    x-model.number="fillConfirmData.endRowNumber"
                                                    @input="updateFillConfirmCounts()"
                                                    @keydown.enter.prevent="if (!isFillingColumn && !isFillInvalid()) executeFillConfirm()"
                                                    class="w-20 text-center font-bold text-indigo-900 bg-white border border-indigo-300 rounded-lg px-2 py-1 text-xs shadow-2xs focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 disabled:bg-gray-100 disabled:cursor-not-allowed">
                                                <span class="text-[11px] text-gray-400 font-medium"
                                                    x-text="'/ ' + rows.length"></span>
                                            </div>
                                        </div>

                                        <div class="flex items-center justify-between pt-1.5 border-t border-slate-200">
                                            <span
                                                class="text-gray-600 font-medium">{{ __('Etkilenecek Satır:') }}</span>
                                            <span
                                                class="font-bold text-indigo-700 text-xs bg-indigo-50 px-2.5 py-0.5 rounded-full border border-indigo-200"
                                                x-text="fillConfirmData.targetRowCount + ' {{ __('Satır') }}'"></span>
                                        </div>

                                        <!-- Hata / Geçersiz Giriş Uyarısı -->
                                        <template x-if="isFillInvalid()">
                                            <div
                                                class="text-[11px] text-red-600 font-semibold bg-red-50 p-2 rounded-lg border border-red-200 space-y-0.5">
                                                <p
                                                    x-show="fillConfirmData.endRowNumber < fillConfirmData.startRowNumber">
                                                    ⚠️ {{ __('Bitiş satırı, başlangıç satırından') }} ({{ __('Satır') }}
                                                    <span x-text="fillConfirmData.startRowNumber"></span>)
                                                    {{ __('küçük olamaz.') }}
                                                </p>
                                                <p x-show="fillConfirmData.endRowNumber > rows.length">⚠️
                                                    {{ __('Bitiş satırı, tablodaki toplam satır sayısını') }} (<span
                                                        x-text="rows.length"></span>) {{ __('aşamaz.') }}
                                                </p>
                                                <p
                                                    x-show="!fillConfirmData.endRowNumber || fillConfirmData.targetRowCount <= 0">
                                                    ⚠️ {{ __('Geçerli bir bitiş satırı numarası giriniz.') }}</p>
                                            </div>
                                        </template>

                                        <p class="text-[10px] text-amber-700 font-medium pt-1 border-t border-slate-200"
                                            x-show="fillConfirmData.type === 'fillDown'">
                                            ℹ️
                                            {{ __('Not: Varsayılan olarak ilk dolu hücreye kadar olan boşluklar seçilmiştir. İsteğe bağlı olarak bitiş satırını değiştirebilirsiniz.') }}
                                        </p>
                                        <p class="text-[10px] text-slate-500 font-medium pt-1 border-t border-slate-200"
                                            x-show="!isFillingColumn">
                                            💡
                                            {{ __('İpucu: Bu işlemi onayladıktan sonra gerekirse alttaki "Geri Al" butonu ile önceki durumuna döndürebilirsiniz.') }}
                                        </p>
                                    </div>

                                    <!-- Dinamik İlerleme Çubuğu (Doldurma Esnasında Görünür) -->
                                    <div x-show="isFillingColumn" x-transition:enter="transition ease-out duration-200"
                                        x-transition:enter-start="opacity-0 -translate-y-1"
                                        x-transition:enter-end="opacity-100 translate-y-0"
                                        class="mb-3.5 p-3 bg-indigo-50/90 border border-indigo-200 rounded-xl space-y-2">
                                        <div class="flex justify-between items-center text-xs font-semibold">
                                            <span class="text-indigo-900 flex items-center gap-1.5">
                                                <svg class="animate-spin w-3.5 h-3.5 text-indigo-600 shrink-0"
                                                    fill="none" viewBox="0 0 24 24">
                                                    <circle class="opacity-25" cx="12" cy="12" r="10"
                                                        stroke="currentColor" stroke-width="4"></circle>
                                                    <path class="opacity-75" fill="currentColor"
                                                        d="M4 12a8 8 0 018-8v8H4z"></path>
                                                </svg>
                                                <span x-text="fillProgressText"></span>
                                            </span>
                                            <span class="text-indigo-700 font-bold"
                                                x-text="fillProgressPct + '%'"></span>
                                        </div>
                                        <div
                                            class="w-full bg-indigo-100 rounded-full h-2.5 overflow-hidden p-0.5 border border-indigo-200">
                                            <div class="bg-gradient-to-r from-indigo-500 to-emerald-500 h-full rounded-full transition-all duration-150 ease-out"
                                                :style="'width: ' + fillProgressPct + '%'"></div>
                                        </div>
                                    </div>

                                    <div class="flex justify-end gap-2.5">
                                        <button type="button"
                                            @click="if (!isFillingColumn) showFillConfirmModal = false"
                                            :disabled="isFillingColumn"
                                            class="px-4 py-2 text-xs font-semibold text-gray-700 bg-white hover:bg-gray-100 border border-gray-300 rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed">
                                            {{ __('Vazgeç') }}
                                        </button>
                                        <button type="button" @click="executeFillConfirm()"
                                            :disabled="isFillingColumn || isFillInvalid()"
                                            class="px-4 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg shadow-sm transition flex items-center gap-1.5 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                                            <template x-if="!isFillingColumn">
                                                <span class="flex items-center gap-1.5">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                        viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2" d="M5 13l4 4L19 7"></path>
                                                    </svg>
                                                    <span>{{ __('Evet, Sütunu Doldur') }}</span>
                                                </span>
                                            </template>
                                            <template x-if="isFillingColumn">
                                                <span class="flex items-center gap-1.5">
                                                    <svg class="animate-spin w-4 h-4 text-white" fill="none"
                                                        viewBox="0 0 24 24">
                                                        <circle class="opacity-25" cx="12" cy="12" r="10"
                                                            stroke="currentColor" stroke-width="4"></circle>
                                                        <path class="opacity-75" fill="currentColor"
                                                            d="M4 12a8 8 0 018-8v8H4z"></path>
                                                    </svg>
                                                    <span>{{ __('Dolduruluyor...') }}</span>
                                                </span>
                                            </template>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Evrensel Veri Temizleme & Silme Onay Modalı (Custom Confirmation Modal) -->
                    <div x-show="showConfirmModal" x-transition:enter="transition ease-out duration-200"
                        x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                        x-transition:leave="transition ease-in duration-150"
                        x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
                        class="fixed inset-0 z-[99999999] flex items-center justify-center p-4 bg-slate-900/60"
                        style="display: none; z-index: 99999999 !important;" @click.self="showConfirmModal = false"
                        @keydown.escape.window="showConfirmModal = false">

                        <div class="bg-white rounded-2xl shadow-2xl border border-gray-100 p-6 max-w-md w-full">
                            <div class="flex items-start gap-4">
                                <div
                                    class="w-12 h-12 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center flex-shrink-0">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <h3 class="text-base font-bold text-gray-900" x-text="confirmModalData.title"></h3>
                                    <p class="text-xs text-gray-500 mt-0.5" x-text="confirmModalData.subtitle"></p>

                                    <div class="mt-4 p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-900 leading-relaxed"
                                        x-html="confirmModalData.message">
                                    </div>

                                    <!-- Bilgi Rozetleri -->
                                    <div class="mt-3 flex flex-wrap items-center gap-2">
                                        <template
                                            x-if="confirmModalData.filledCount !== undefined && confirmModalData.filledCount !== null">
                                            <span
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                                <svg class="w-3.5 h-3.5 text-amber-600" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                                    </path>
                                                </svg>
                                                <span
                                                    x-text="'{{ __('Dolu Hücre:') }} ' + confirmModalData.filledCount + ' {{ __('Adet') }}'"></span>
                                            </span>
                                        </template>
                                        <template
                                            x-if="confirmModalData.rowCount !== undefined && confirmModalData.rowCount !== null">
                                            <span
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-blue-100 text-blue-800 border border-blue-200">
                                                <span
                                                    x-text="'{{ __('Satır Sayısı:') }} ' + confirmModalData.rowCount"></span>
                                            </span>
                                        </template>
                                        <span
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-medium text-gray-500 bg-gray-100">
                                            ↩ {{ __('Geri alınabilir (50 işlem)') }}
                                        </span>
                                    </div>

                                    <div class="mt-6 flex justify-end gap-2.5">
                                        <button type="button" @click="showConfirmModal = false"
                                            class="px-4 py-2 text-xs font-semibold text-gray-700 bg-white hover:bg-gray-100 border border-gray-300 rounded-lg transition cursor-pointer">
                                            {{ __('Vazgeç') }}
                                        </button>
                                        <button type="button" @click="executeConfirm()"
                                            class="px-4 py-2 text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 active:bg-rose-800 rounded-lg shadow-sm transition flex items-center gap-1.5 cursor-pointer">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                            <span x-text="confirmModalData.confirmBtnText"></span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- İçe Aktarma & Yapıştırma Doğrulama Modalı (Import & Paste Validation Modal) -->
                    <div x-show="showImportValidationModal" x-transition:enter="transition ease-out duration-250"
                        x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                        x-transition:leave="transition ease-in duration-150"
                        x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
                        class="fixed inset-0 z-[99999999] flex items-center justify-center p-4 bg-slate-900/60"
                        style="display: none; z-index: 99999999 !important;"
                        @click.self="showImportValidationModal = false"
                        @keydown.escape.window="showImportValidationModal = false">

                        <div
                            class="bg-white rounded-2xl shadow-2xl border border-gray-100 p-6 max-w-2xl w-full max-h-[85vh] flex flex-col">
                            <!-- Modal Başlık -->
                            <div class="flex items-start justify-between gap-4 pb-4 border-b border-gray-100 shrink-0">
                                <div class="flex items-center gap-3">
                                    <div
                                        class="w-10 h-10 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center shrink-0">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                        </svg>
                                    </div>
                                    <div>
                                        <h3 class="text-base font-bold text-gray-900">
                                            {{ __('İçe Aktarma / Yapıştırma Doğrulama Bildirimi') }}
                                        </h3>
                                        <p class="text-xs text-gray-500 mt-0.5">
                                            {{ __('Veriler aktarılırken form kuralına uymayan kriterler veya eşleşmeyen seçenekler tespit edildi.') }}
                                        </p>
                                    </div>
                                </div>
                                <button type="button" @click="showImportValidationModal = false"
                                    class="text-gray-400 hover:text-gray-600 p-1 rounded-lg hover:bg-gray-100 transition cursor-pointer">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            <!-- Modal İçeriği (Kaydırılabilir) -->
                            <div class="flex-1 overflow-y-auto py-4 space-y-4 pr-1">
                                <!-- 1. Kilitli Kriter (İşyeri) Uyuşmazlığı Bölümü -->
                                <div x-show="importValidationData.partitionMismatches && importValidationData.partitionMismatches.length > 0"
                                    class="p-4 bg-amber-50/90 border border-amber-300 rounded-xl space-y-2.5">
                                    <div class="flex items-center gap-2 text-amber-900 font-bold text-xs">
                                        <span>🔒</span>
                                        <span>{{ __('Kilitli Kriter') }} (<span
                                                x-text="partitionFieldId ? (fields.find(f => f.id == partitionFieldId)?.label || '{{ __('Kriter') }}') : '{{ __('Kriter') }}'"></span>)
                                            {{ __('Uyarısı') }}</span>
                                    </div>
                                    <p class="text-xs text-amber-900 leading-relaxed">
                                        {{ __('Bu form') }} <strong class="text-amber-950 font-bold underline"
                                            x-text="partitionValue"></strong>
                                        {{ __('kriteri için açılmıştır. Yapıştırdığınız / aktardığınız verilerde farklı kriter değerleri tespit edilmiş olup, form bütünlüğünü korumak adına bu alanlar otomatik olarak kilitli kriter olan') }}
                                        <strong class="text-amber-950 font-bold" x-text="partitionValue"></strong>
                                        {{ __('değerine dönüştürülmüştür.') }}
                                    </p>

                                    <!-- Özet Listesi -->
                                    <div class="mt-2 pt-2 border-t border-amber-200/80 space-y-1.5">
                                        <template x-for="(item, idx) in getPartitionMismatchSummary()" :key="idx">
                                            <div
                                                class="flex items-center justify-between text-xs bg-white/80 px-3 py-1.5 rounded-lg border border-amber-200">
                                                <div class="flex items-center gap-2">
                                                    <span class="text-amber-600 font-bold">•</span>
                                                    <span
                                                        class="text-gray-700">{{ __('Excel / Panoda Tespit Edilen:') }}
                                                        <strong class="text-amber-900 font-mono font-bold"
                                                            x-text="item.val"></strong></span>
                                                </div>
                                                <span class="text-xs font-semibold text-amber-800"
                                                    x-text="item.count + ' {{ __('satırda ➔') }} ' + partitionValue + ' {{ __('yapıldı') }}'"></span>
                                            </div>
                                        </template>
                                    </div>
                                </div>

                                <!-- 2. Eşleşmeyen Açılır Kutu (Dropdown / Master Data) Değerleri Bölümü -->
                                <div x-show="importValidationData.unmatchedDropdowns && importValidationData.unmatchedDropdowns.length > 0"
                                    class="space-y-2.5">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-2 text-rose-800 font-bold text-xs">
                                            <span>⚠️</span>
                                            <span>{{ __('Tanımlı Seçeneklerde Bulunamayan Değerler') }} (<span
                                                    x-text="importValidationData.unmatchedDropdowns.length"></span>
                                                {{ __('Adet') }})</span>
                                        </div>
                                        <span
                                            class="text-[11px] text-gray-500 font-medium">{{ __('Bu hücreler \'Seçiniz...\' olarak ayarlanmıştır') }}</span>
                                    </div>
                                    <p class="text-xs text-gray-600">
                                        {{ __('Aşağıdaki satırlarda kopyalanan / yüklenen veriler form şablonunda tanımlı seçenekler arasında bulunamadığı için boş bırakılmıştır. Lütfen kontrol edip geçerli bir seçenek seçiniz:') }}
                                    </p>

                                    <div
                                        class="overflow-hidden rounded-xl border border-gray-200 max-h-56 overflow-y-auto">
                                        <table class="w-full text-left text-xs">
                                            <thead
                                                class="bg-gray-50 text-gray-700 font-bold sticky top-0 border-b border-gray-200">
                                                <tr>
                                                    <th class="py-2 px-3 w-16">{{ __('Satır') }}</th>
                                                    <th class="py-2 px-3">{{ __('Sütun / Alan') }}</th>
                                                    <th class="py-2 px-3">{{ __('Excel / Panodan Gelen') }}</th>
                                                    <th class="py-2 px-3 text-right">{{ __('Durum') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-gray-100 bg-white">
                                                <template x-for="(item, idx) in importValidationData.unmatchedDropdowns"
                                                    :key="idx">
                                                    <tr class="hover:bg-amber-50/40 transition">
                                                        <td class="py-2 px-3 font-semibold text-gray-600"
                                                            x-text="'{{ __('Satır') }} ' + item.rowNum"></td>
                                                        <td class="py-2 px-3 font-bold text-gray-900"
                                                            x-text="item.fieldLabel"></td>
                                                        <td class="py-2 px-3">
                                                            <span
                                                                class="inline-block px-2 py-0.5 rounded bg-rose-50 text-rose-700 font-mono text-[11px] border border-rose-200 font-semibold"
                                                                x-text="item.pastedVal"></span>
                                                        </td>
                                                        <td class="py-2 px-3 text-right">
                                                            <span
                                                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                                                :class="item.reason ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-gray-100 text-gray-600 border-gray-200'"
                                                                x-text="item.reason || '{{ __('Seçiniz... (Boş)') }}'">
                                                            </span>
                                                        </td>
                                                    </tr>
                                                </template>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- Modal Alt Aksiyon Butonları -->
                            <div class="mt-4 pt-3 border-t border-gray-100 flex items-center justify-between shrink-0">
                                <button type="button" @click="clearValidationWarnings()"
                                    class="px-3 py-1.5 text-xs font-semibold text-gray-500 hover:text-gray-700 hover:bg-gray-100 rounded-lg transition cursor-pointer">
                                    {{ __('Uyarıları Temizle') }}
                                </button>
                                <button type="button" @click="showImportValidationModal = false"
                                    class="px-5 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 rounded-xl shadow-sm transition flex items-center gap-1.5 cursor-pointer">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M5 13l4 4L19 7" />
                                    </svg>
                                    <span>{{ __('Anladım, Tabloyu Düzenlemeye Devam Et') }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Excel Fill Toast Notification -->
                    <style>
                        @keyframes salesWarnBlink {

                            0%,
                            100% {
                                box-shadow: 0 0 0 0 rgba(250, 204, 21, 0.85), 0 20px 30px -10px rgba(180, 83, 9, 0.55);
                                border-color: #fde047;
                                transform: scale(1);
                            }

                            50% {
                                box-shadow: 0 0 0 8px rgba(250, 204, 21, 0.15), 0 25px 40px -10px rgba(245, 158, 11, 0.85);
                                border-color: #ffffff;
                                transform: scale(1.02);
                            }
                        }
                    </style>
                    <div x-show="toastMessage" x-transition:enter="transition ease-out duration-250"
                        x-transition:enter-start="opacity-0 translate-y-3"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-200"
                        x-transition:leave-start="opacity-100 translate-y-0"
                        x-transition:leave-end="opacity-0 translate-y-3"
                        class="fixed bottom-6 right-6 z-[99999999] bg-slate-900/95 text-white px-4 py-2.5 rounded-xl shadow-2xl flex items-center gap-2.5 text-xs font-semibold border border-slate-700/60"
                        :style="toastVariant === 'warning'
                     ? 'display: flex; z-index: 99999999 !important; background-color: #b45309; border: 2px solid #fde047; color: #ffffff; font-size: 15px; line-height: 1.45; padding: 16px 22px; max-width: 560px; border-radius: 16px; animation: salesWarnBlink 0.9s ease-in-out infinite;'
                     : 'z-index: 99999999 !important;'" style="display: none; z-index: 99999999 !important;">
                        <span class="flex h-2.5 w-2.5 relative shrink-0">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full opacity-75"
                                :style="toastVariant === 'warning' ? 'background-color: #fde047;' : 'background-color: #34d399;'"></span>
                            <span class="relative inline-flex rounded-full h-2.5 w-2.5"
                                :style="toastVariant === 'warning' ? 'background-color: #fef08a;' : 'background-color: #10b981;'"></span>
                        </span>
                        <span x-text="toastMessage" class="flex-1"></span>
                        <button type="button" x-show="toastVariant === 'warning'"
                            @click="toastMessage = ''; toastVariant = 'default'; if (toastTimeout) clearTimeout(toastTimeout);"
                            class="ml-2 shrink-0 rounded-lg px-2 py-0.5 text-white/90 hover:text-white cursor-pointer"
                            style="background-color: rgba(0,0,0,0.22); font-size: 16px; line-height: 1;"
                            title="Kapat">&times;</button>
                    </div>

                    <!-- Global Arama Kutulu Dropdown Popover (Tüm Tablo İçin Tekil, Yüksek Performanslı) -->
                    <div x-show="activeDropdown.isOpen" x-cloak @click.away="closeSearchableDropdown()"
                        :style="dropdownPopoverStyle"
                        class="fixed z-[99999999] bg-white rounded-xl shadow-2xl border border-indigo-200 overflow-hidden flex flex-col transition-all duration-150 animate-in fade-in zoom-in-95"
                        style="display: none; width: 340px; max-width: 90vw;">

                        <!-- Arama Kutusu Başlığı / Input -->
                        <div class="p-2.5 bg-slate-50/90 border-b border-gray-100 flex items-center gap-2">
                            <div class="relative flex-1">
                                <span
                                    class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none text-gray-400">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                    </svg>
                                </span>
                                <input type="text" x-ref="searchableDropdownInput" x-model="activeDropdown.search"
                                    @input="activeDropdown.highlightedIndex = 0"
                                    @keydown.arrow-down.prevent="navigateDropdownHighlight(1)"
                                    @keydown.arrow-up.prevent="navigateDropdownHighlight(-1)"
                                    @keydown.enter.prevent="selectHighlightedDropdownOption()"
                                    placeholder="{{ __('🔍 Listede anlık ara...') }}"
                                    class="w-full pl-8 pr-7 py-1.5 text-xs bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-shadow">
                                <button type="button" x-show="activeDropdown.search"
                                    @click="activeDropdown.search = ''; $refs.searchableDropdownInput.focus()"
                                    class="absolute inset-y-0 right-0 pr-2 flex items-center text-gray-400 hover:text-gray-600 cursor-pointer">
                                    <span class="text-sm font-bold">&times;</span>
                                </button>
                            </div>
                            <!-- Liste Sayacı -->
                            <span
                                class="text-[10px] font-semibold px-2 py-1 bg-indigo-50 text-indigo-700 rounded-full shrink-0"
                                x-text="filteredDropdownOptions.length + ' / ' + getActiveDropdownRawOptions().length">
                            </span>
                        </div>

                        <!-- Seçenekler Listesi (Kaydırılabilir) -->
                        <div x-ref="dropdownItemsList"
                            class="max-h-60 overflow-y-auto divide-y divide-gray-50 py-1 text-xs select-none">

                            <!-- Boş Durum (Eğer değer atanmışsa temizleme seçeneği) -->
                            <div @click="clearActiveDropdownSelection()"
                                class="px-3 py-2 text-rose-600 hover:bg-rose-50 cursor-pointer flex items-center gap-2 font-medium transition-colors border-b border-gray-100">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                    </path>
                                </svg>
                                <span>{{ __('Seçimi Temizle (Boş Bırak)') }}</span>
                            </div>

                            <!-- Filtrelenmiş Seçenekler -->
                            <template x-for="(opt, idx) in visibleDropdownOptions" :key="opt.id || idx">
                                <div @click="selectDropdownOption(opt)"
                                    @mouseenter="activeDropdown.highlightedIndex = idx" :id="'dropdown_opt_' + idx"
                                    :class="{
                                 'bg-indigo-600 text-white font-medium': activeDropdown.highlightedIndex === idx,
                                 'bg-indigo-50/70 text-indigo-900 font-semibold': isDropdownOptionSelected(opt) && activeDropdown.highlightedIndex !== idx,
                                 'text-gray-700 hover:bg-gray-100': !isDropdownOptionSelected(opt) && activeDropdown.highlightedIndex !== idx
                             }" class="px-3 py-2 cursor-pointer flex items-center justify-between transition-colors">
                                    <span class="truncate flex-1" x-text="getDropdownOptionLabel(opt)"></span>
                                    <span x-show="isDropdownOptionSelected(opt)" class="shrink-0 ml-2"
                                        :class="activeDropdown.highlightedIndex === idx ? 'text-white' : 'text-indigo-600'">
                                        <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd"
                                                d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                                clip-rule="evenodd"></path>
                                        </svg>
                                    </span>
                                </div>
                            </template>

                            <!-- Fazla Sonuç Bilgisi -->
                            <div x-show="filteredDropdownOptions.length > 100"
                                class="px-3 py-1.5 text-center text-[11px] text-gray-400 bg-gray-50 border-t border-gray-100">
                                {{ __('İlk 100 sonuç gösteriliyor. Arama kutusuna yazarak daraltabilirsiniz.') }}
                            </div>

                            <!-- Hiç Sonuç Bulunamadı -->
                            <div x-show="filteredDropdownOptions.length === 0"
                                class="px-4 py-6 text-center text-gray-400">
                                <svg class="w-7 h-7 mx-auto text-gray-300 mb-1" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                        d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                    </path>
                                </svg>
                                <p class="text-xs font-medium text-gray-500">{{ __('Eşleşen sonuç bulunamadı') }}</p>
                                <p class="text-[11px] text-gray-400 mt-0.5"
                                    x-text="'\u0022' + activeDropdown.search + '\u0022 ' + i18n.searched"></p>
                            </div>
                        </div>

                        <!-- Alt Bilgi / Klavye Kısayolları -->
                        <div
                            class="px-3 py-1.5 bg-slate-50 border-t border-gray-100 flex items-center justify-between text-[10px] text-gray-400">
                            <span class="flex items-center gap-1">
                                <kbd
                                    class="px-1 py-0.5 bg-white border border-gray-200 rounded text-gray-500 font-mono">↑↓</kbd>
                                {{ __('Gezin') }}
                                <kbd
                                    class="px-1 py-0.5 bg-white border border-gray-200 rounded text-gray-500 font-mono ml-1">↵</kbd>
                                {{ __('Seç') }}
                            </span>
                            <span class="flex items-center gap-1">
                                <kbd
                                    class="px-1 py-0.5 bg-white border border-gray-200 rounded text-gray-500 font-mono">Esc</kbd>
                                {{ __('Kapat') }}
                            </span>
                        </div>
                    </div>
                </div>
            </form>

            @if($isMasterMerge && isset($existingEntry))
                <!-- Ana Veri Formu: Farklı Kaydet Modalı -->
                <div x-show="openSaveAsModal" x-cloak style="display: none;"
                    class="fixed inset-0 z-[99999999] overflow-y-auto" role="dialog" aria-modal="true">
                    <div class="flex items-center justify-center min-h-screen px-4 py-6">
                        <div x-show="openSaveAsModal" @click="if(!isSavingAs) openSaveAsModal = false"
                            class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs"></div>
                        <div x-show="openSaveAsModal" x-transition
                            class="relative bg-white rounded-2xl shadow-2xl max-w-md w-full border border-slate-200 overflow-hidden z-10">
                            <form id="master-save-as-form"
                                action="{{ route('form-entries.master-merge.save-as', $existingEntry) }}" method="POST"
                                @submit.prevent="submitSaveAsForm()">
                                @csrf
                                <input type="hidden" name="entry_date" value="{{ $date }}">
                                <input type="hidden" name="rows_json" id="save_as_rows_json" value="">
                                <input type="hidden" name="row_meta_json" id="save_as_row_meta_json" value="">
                                <div class="p-6 space-y-4">
                                    <div class="flex items-start justify-between gap-3">
                                        <div>
                                            <h3 class="text-base font-black text-slate-900">
                                                {{ __('Ana Veri Formunu Farklı Kaydet') }}
                                            </h3>
                                            <p class="text-xs text-slate-500 mt-1">
                                                {{ __('Mevcut Ana Veri Formu korunur; yaptığınız değişikliklerle yeni bağımsız bir kopya oluşturulur.') }}
                                            </p>
                                        </div>
                                        <button type="button" @click="if(!isSavingAs) openSaveAsModal = false"
                                            class="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer">✕</button>
                                    </div>
                                    <div>
                                        <label for="save_as_title_input"
                                            class="block text-xs font-bold text-slate-700 mb-1.5">{{ __('Yeni Form Başlığı') }}</label>
                                        <input id="save_as_title_input" type="text" name="new_title" x-model="saveAsTitle"
                                            required maxlength="255"
                                            class="w-full rounded-xl border-slate-300 text-sm font-semibold focus:border-indigo-500 focus:ring-indigo-500"
                                            placeholder="{{ __('Örn: 2027 Hedefler Ana Veri - Revize 1') }}">
                                    </div>
                                </div>
                                <div
                                    class="bg-slate-50 px-6 py-3.5 border-t border-slate-100 flex items-center justify-end gap-2">
                                    <button type="button" @click="if(!isSavingAs) openSaveAsModal = false"
                                        :disabled="isSavingAs"
                                        class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-100 cursor-pointer disabled:opacity-50">
                                        {{ __('Vazgeç') }}
                                    </button>
                                    <button type="submit" :disabled="isSavingAs || !saveAsTitle.trim()"
                                        :class="(isSavingAs || !saveAsTitle.trim()) ? 'opacity-60 cursor-not-allowed pointer-events-none' : 'hover:bg-emerald-700'"
                                        class="px-4 py-2 rounded-xl bg-emerald-600 text-white text-xs font-black shadow-xs inline-flex items-center gap-1.5 cursor-pointer">
                                        <svg x-show="isSavingAs" class="animate-spin h-3.5 w-3.5 text-white" fill="none"
                                            viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                            </path>
                                        </svg>
                                        <span
                                            x-text="isSavingAs ? '{{ __('Oluşturuluyor...') }}' : '{{ __('Farklı Kaydet') }}'"></span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            @endif


        </div>
    </div>

    <!-- AlpineJS Grid Logic -->
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('formEntryApp', () => {
                const bootEl = document.getElementById('form-entry-bootstrap-data');
                let boot = {};
                try {
                    boot = bootEl ? JSON.parse(bootEl.textContent || '{}') : {};
                } catch (e) {
                    boot = {};
                }

                // Master Data ağacını Alpine Proxy dışına alarak 8.000+ öğede başlatma maliyetini sıfırla
                const rawMasterDataTree = boot.masterDataTree || {};
                Object.values(rawMasterDataTree).forEach(typeObj => {
                    if (typeObj && Array.isArray(typeObj.items)) {
                        if (typeObj.sort_mode === 'custom') {
                            typeObj.items.sort((a, b) => ((a.sort_order || 0) - (b.sort_order || 0)) || ((a.id || 0) - (b.id || 0)));
                        } else {
                            typeObj.items.sort((a, b) => (a.name || '').localeCompare(b.name || '', 'tr', { sensitivity: 'base' }));
                        }
                        typeObj._sorted = true;
                        Object.freeze(typeObj.items);
                        Object.freeze(typeObj);
                    }
                });
                Object.freeze(rawMasterDataTree);

                const resolvedTemplateId = boot.formTemplateId || {{ $formTemplate->id }};
                const initialPinnedColumnIds = boot.pinnedColumns || { left: [], right: [] };
                const parsedFields = Array.isArray(boot.fields) ? boot.fields : [];

                // Alpine Proxy dışı (non-reactive) önbellekler — binlerce satırda reaktivite fırtınasını önler
                const masterDataOptionsCache = new Map();
                const masterDataLowerSetCache = new Map();
                const cascadingLookupCache = new Map();
                const parentFieldByMasterType = new Map();
                const formulaDepsCache = new Map();
                let totalsDebounceTimer = null;
                let rawHistoryStack = [];

                parsedFields.forEach(pf => {
                    if (pf && pf.type === 'master_data' && pf.master_data_type_id) {
                        parentFieldByMasterType.set(String(pf.master_data_type_id), pf);
                    }
                    if (pf && pf.is_calculated && pf.calculation_formula) {
                        const deps = [];
                        const seen = new Set();
                        const matches = String(pf.calculation_formula).matchAll(/#\{(\d+)\}#/g);
                        for (const m of matches) {
                            const depId = m[1];
                            if (!seen.has(depId)) {
                                seen.add(depId);
                                deps.push({ fieldId: depId, placeholder: '#{' + depId + '}#' });
                            }
                        }
                        formulaDepsCache.set(String(pf.id), deps);
                    }
                });

                return {
                    i18n: {
                        sortAscNum: @json(__('Küçükten Büyüğe (1 → 9)')),
                        sortAscText: @json(__("A'dan Z'ye Sırala")),
                        sortDescNum: @json(__('Büyükten Küçüğe (9 → 1)')),
                        sortDescText: @json(__("Z'den A'ya Sırala")),
                        searched: @json(__('arandı')),
                        invalidYear: @json(__('Geçersiz - Değiştirin')),
                    },
                    fields: parsedFields,
                    showTotals: !!boot.showTotals,
                    get masterDataTree() {
                        return rawMasterDataTree;
                    },
                    currentUserScope: boot.currentUserScope || { is_admin: true, is_manager: true, allowed_user_ids: [], allowed_user_names: [] },
                    usersList: Array.isArray(boot.usersList) ? boot.usersList : [],
                    formTemplateId: resolvedTemplateId,
                    partitionFieldId: boot.partitionFieldId ?? null,
                    partitionValue: boot.partitionValue ?? null,
                    initialRowsFromBoot: Array.isArray(boot.initialRows) ? boot.initialRows : [],
                    windowStart: 0,
                    windowSize: 34,
                    virtualViewportHeight: 650,
                    virtualRowHeight: 53,
                    _virtualScrollRaf: null,
                    _virtualHeightMeasured: false,
                    _suppressVirtualScrollUntil: 0,
                    _lastScrollTop: 0,
                    pinnedColumns: (() => {
                        let norm = { left: [], right: [] };
                        if (Array.isArray(initialPinnedColumnIds)) {
                            norm.left = initialPinnedColumnIds.map(Number);
                        } else if (initialPinnedColumnIds && typeof initialPinnedColumnIds === 'object') {
                            norm.left = Array.isArray(initialPinnedColumnIds.left) ? initialPinnedColumnIds.left.map(Number) : [];
                            norm.right = Array.isArray(initialPinnedColumnIds.right) ? initialPinnedColumnIds.right.map(Number) : [];
                        }
                        return norm;
                    })(),
                    pinnedLeftOffsets: {},
                    pinnedRightOffsets: {},
                    hiddenColumns: (() => {
                        try {
                            let stored = localStorage.getItem(`hidden_columns_template_${resolvedTemplateId}`);
                            if (stored) return JSON.parse(stored).map(Number);
                        } catch (e) { }
                        return [];
                    })(),
                    sortFieldId: null,
                    sortDirection: null, // 'asc' | 'desc' | null
                    rows: [],
                    rowNumberMap: new Map(),
                    rowIndexMap: new Map(),
                    totals: {},
                    filteredTotals: {},
                    historyCount: 0,
                    isWide: false,
                    isFullscreen: false,
                    normalCardHeight: 'calc(100vh - 180px)',

                    // Arama Kutulu Dinamik Dropdown Durumu
                    activeDropdown: {
                        isOpen: false,
                        rowIndex: null,
                        row: null,
                        field: null,
                        search: '',
                        highlightedIndex: 0,
                        top: 0,
                        left: 0,
                        width: 320,
                        openUpward: false,
                        triggerEl: null
                    },

                    get dropdownPopoverStyle() {
                        if (!this.activeDropdown.isOpen) return 'display: none;';
                        const top = this.activeDropdown.top;
                        const left = this.activeDropdown.left;
                        const width = Math.max(300, this.activeDropdown.width);
                        if (this.activeDropdown.openUpward) {
                            return `bottom: ${Math.max(8, window.innerHeight - top + 4)}px; left: ${left}px; width: ${width}px; z-index: 99999999;`;
                        }
                        return `top: ${top + 4}px; left: ${left}px; width: ${width}px; z-index: 99999999;`;
                    },

                    getActiveDropdownRawOptions() {
                        if (!this.activeDropdown.isOpen || !this.activeDropdown.field) return [];
                        const field = this.activeDropdown.field;
                        const row = this.activeDropdown.row;
                        if (field.type === 'master_data') {
                            return this.getMasterDataOptions(row, field) || [];
                        } else if (field.type === 'user_list') {
                            return this.getUserListOptions(row, field) || [];
                        } else if (field.type === 'select') {
                            return this.getSelectOptions(field) || [];
                        }
                        return [];
                    },

                    get filteredDropdownOptions() {
                        const raw = this.getActiveDropdownRawOptions();
                        const rawQ = (this.activeDropdown.search || '').trim();
                        if (!rawQ) return raw;

                        const q = rawQ.toLocaleLowerCase('tr');
                        const qNorm = this.normalizeSearch(rawQ);
                        const qIsNum = this.isDecimalNumeric(rawQ);
                        const qNum = qIsNum ? parseFloat(rawQ.replace(',', '.')) : null;

                        return raw.filter(opt => {
                            const val = typeof opt === 'object' && opt !== null ? (opt.name ?? opt.value ?? '') : String(opt);
                            const valStr = String(val).trim();
                            const valLower = valStr.toLocaleLowerCase('tr');
                            const valNorm = this.normalizeSearch(valStr);

                            // 1. Standart metin araması (Türkçe karakter duyarlı & duyarsız)
                            if (valLower.includes(q) || valNorm.includes(qNorm)) return true;

                            // 2. Nokta / virgül esnekliği (örn: "1.3" arandığında "1,3" veya tersi)
                            const valDot = valLower.replace(',', '.');
                            const qDot = q.replace(',', '.');
                            if (valDot.includes(qDot)) return true;

                            // 3. Sayısal eşleşme (örn: arama "1,3" veya "1.3", listede "1,30" veya "1,300")
                            if (qIsNum && this.isDecimalNumeric(valStr)) {
                                const valNum = parseFloat(valStr.replace(',', '.'));
                                if (!isNaN(valNum)) {
                                    // Sayısal değer eşitliği (1.3 == 1.30)
                                    if (Math.abs(qNum - valNum) < 0.00001) return true;

                                    // Ondalık basamak başlangıcı kontrolü (örn: arama 1.3, değer 1.35)
                                    const qClean = String(qNum);
                                    const vClean = String(valNum);
                                    if (vClean.startsWith(qClean) || qClean.startsWith(vClean)) return true;
                                }
                            }

                            return false;
                        });
                    },

                    get visibleDropdownOptions() {
                        return this.filteredDropdownOptions.slice(0, 100);
                    },
                    autoSaveStatus: 'idle', // 'idle' | 'saving' | 'saved' | 'error'
                    autoSaveLastTime: @json(isset($existingEntry) && $existingEntry->status === 'draft' ? $existingEntry->updated_at->format('H:i') : null),
                    hasUnsavedChanges: false,
                    isAutoSaving: false,
                    entryId: {{ $existingEntry ? $existingEntry->id : 'null' }},
                    saveUrl: '{{ $existingEntry ? route('form-entries.update', $existingEntry) : route('form-entries.store', $formTemplate) }}',
                    isEditMode: {{ $existingEntry ? 'true' : 'false' }},
                    isMasterMerge: @json($isMasterMerge),
                    masterTitle: @json($existingEntry?->title ?? ''),
                    openSaveAsModal: false,
                    saveAsTitle: @json($existingEntry?->title ? ($existingEntry->title . ' (Kopya)') : ''),
                    isSavingAs: false,
                    isExportingMaster: false,
                    isDownloadingTemplate: false,
                    getSourceStatusLabel(st) {
                        const map = {
                            draft: 'Taslak',
                            submitted: 'Onay Bekliyor',
                            approved: 'Onaylandı',
                            rejected: 'Reddedildi',
                            manual: 'Manuel'
                        };
                        return map[st] || 'Manuel';
                    },
                    getSourceStatusClass(st) {
                        const map = {
                            draft: 'bg-slate-100 text-slate-700 border-slate-200',
                            submitted: 'bg-amber-100 text-amber-800 border-amber-200',
                            approved: 'bg-emerald-100 text-emerald-800 border-emerald-200',
                            rejected: 'bg-rose-100 text-rose-800 border-rose-200',
                            manual: 'bg-indigo-100 text-indigo-700 border-indigo-200'
                        };
                        return map[st] || 'bg-indigo-100 text-indigo-700 border-indigo-200';
                    },
                    serializeRowMeta() {
                        return (this.rows || []).map(r => ({
                            source_entry_id: r && r.source_entry_id ? r.source_entry_id : null,
                            source_status: r && r.source_status ? r.source_status : 'manual',
                            source_user_name: r && r.source_user_name ? r.source_user_name : ''
                        }));
                    },
                    submitSaveAsForm() {
                        if (this.isSavingAs) return;
                        if (!this.saveAsTitle || !this.saveAsTitle.trim()) {
                            this.showToast('Lütfen yeni form başlığını giriniz.', 'warning');
                            return;
                        }
                        this.isSavingAs = true;
                        document.body.classList.add('cursor-wait');
                        const rowsEl = document.getElementById('save_as_rows_json');
                        const metaEl = document.getElementById('save_as_row_meta_json');
                        if (rowsEl) rowsEl.value = JSON.stringify((this.rows || []).map(r => r.values));
                        if (metaEl) metaEl.value = JSON.stringify(this.serializeRowMeta());
                        const f = document.getElementById('master-save-as-form');
                        if (f) HTMLFormElement.prototype.submit.call(f);
                    },
                    autoSaveInterval: null,
                    showConfirmModal: false,
                    confirmModalData: {
                        type: '',
                        title: '',
                        subtitle: '',
                        message: '',
                        confirmBtnText: '{{ __('Evet, Temizle') }}',
                        fieldId: null,
                        fieldName: '',
                        filledCount: 0,
                        rowCount: 0,
                        rowIndex: null,
                        rowNumber: null
                    },
                    isUploading: false,
                    showUploadModal: false,
                    uploadModalTitle: '{{ __('Excel Dosyası İçe Aktarılıyor') }}',
                    uploadModalSubtitle: '{{ __('Büyük veri setleri optimize edilerek tabloya aktarılmaktadır.') }}',
                    uploadStepNames: ['{{ __('1. Yükleme') }}', '{{ __('2. Ayrıştırma') }}', '{{ __('3. Tablo') }}'],
                    uploadProgress: '0',
                    uploadStep: 1,
                    uploadStatusText: '',
                    totalImportRows: 0,
                    estimatedTimeText: '',
                    isLargeDataset: false,
                    liveTimerText: '0 {{ __('sn') }}',
                    estimatedRemainingText: '{{ __('Hesaplanıyor...') }}',
                    importStartTime: null,
                    elapsedTimerInterval: null,
                    isSubmitting: false,
                    submittingAction: null,
                    showFillConfirmModal: false,
                    isFillingColumn: false,
                    fillProgressPct: 0,
                    fillProgressText: '',
                    fillConfirmData: {
                        type: '',
                        fieldId: null,
                        fieldLabel: '',
                        sourceRow: null,
                        valToCopy: '',
                        targetRowCount: 0,
                        startRowNumber: 1,
                        endRowNumber: 1
                    },
                    cachedUserLists: {},
                    _allowedYearsCache: {},
                    _allowedSelectCache: {},
                    _allowedMdCache: {},
                    _allowedUserCache: {},
                    filters: {},
                    uniqueValues: {},
                    toastMessage: '',
                    toastVariant: 'default',
                    toastTimeout: null,
                    showImportValidationModal: false,
                    importValidationData: {
                        partitionMismatches: [],
                        unmatchedDropdowns: []
                    },

                    getPartitionMismatchSummary() {
                        let counts = {};
                        (this.importValidationData?.partitionMismatches || []).forEach(m => {
                            let val = m.foundVal || '(Boş)';
                            counts[val] = (counts[val] || 0) + 1;
                        });
                        return Object.entries(counts).map(([val, count]) => ({
                            val: val,
                            count: count
                        }));
                    },

                    clearValidationWarnings() {
                        this.importValidationData = {
                            partitionMismatches: [],
                            unmatchedDropdowns: []
                        };
                        this.showImportValidationModal = false;
                    },

                    updateRowMaps() {
                        this.rowNumberMap.clear();
                        this.rowIndexMap.clear();
                        for (let i = 0; i < this.rows.length; i++) {
                            const r = this.rows[i];
                            this.rowNumberMap.set(r.id, i + 1);
                            this.rowIndexMap.set(r.id, i);
                        }
                    },

                    getRowNumber(rowOrIndex) {
                        if (typeof rowOrIndex === 'object' && rowOrIndex !== null) {
                            return this.rowNumberMap.get(rowOrIndex.id) || (this.rows.indexOf(rowOrIndex) + 1);
                        }
                        return (parseInt(rowOrIndex) || 0) + 1;
                    },

                    getRowIndex(rowOrIndex) {
                        if (typeof rowOrIndex === 'object' && rowOrIndex !== null) {
                            if (this.rowIndexMap.has(rowOrIndex.id)) {
                                return this.rowIndexMap.get(rowOrIndex.id);
                            }
                            const idx = this.rows.indexOf(rowOrIndex);
                            return idx >= 0 ? idx : 0;
                        }
                        return parseInt(rowOrIndex) || 0;
                    },

                    get virtualPadTop() {
                        const total = this.visibleRows().length;
                        const start = Math.min(this.windowStart, Math.max(0, total - this.windowSize));
                        return start * (this.virtualRowHeight || 53);
                    },

                    get virtualPadBottom() {
                        const total = this.visibleRows().length;
                        const start = Math.min(this.windowStart, Math.max(0, total - this.windowSize));
                        const end = Math.min(total, start + this.windowSize);
                        return Math.max(0, (total - end) * (this.virtualRowHeight || 53));
                    },

                    virtualRows() {
                        const v = this.visibleRows();
                        const total = v.length;
                        if (total <= this.windowSize) return v;
                        const start = Math.min(this.windowStart, Math.max(0, total - this.windowSize));
                        return v.slice(start, start + this.windowSize);
                    },

                    onTableScroll(e) {
                        const sc = e && e.target;
                        if (!sc) return;
                        if (sc.scrollTop === this._lastScrollTop) return;
                        this._lastScrollTop = sc.scrollTop;
                        if (performance.now() < (this._suppressVirtualScrollUntil || 0)) return;
                        if (this._virtualScrollRaf) return;
                        this._virtualScrollRaf = requestAnimationFrame(() => {
                            this._virtualScrollRaf = null;
                            if (performance.now() < (this._suppressVirtualScrollUntil || 0)) return;
                            const total = this.visibleRows().length;
                            if (total <= this.windowSize) return;
                            const rh = this.virtualRowHeight || 53;
                            const vh = sc.clientHeight || this.virtualViewportHeight || 650;
                            const firstVis = Math.floor(sc.scrollTop / rh);
                            const visCount = Math.ceil(vh / rh);
                            const maxStart = Math.max(0, total - this.windowSize);
                            if ((this.windowStart > 0 && firstVis < this.windowStart + 4) ||
                                (this.windowStart < maxStart && firstVis + visCount > this.windowStart + this.windowSize - 4)) {
                                this.windowStart = Math.max(0, Math.min(maxStart, firstVis - 8));
                            }
                        });
                    },

                    syncVirtualMetrics() {
                        const sc = this.$refs.tableContainer;
                        if (!sc) return;
                        if (sc.clientHeight > 0) {
                            this.virtualViewportHeight = sc.clientHeight;
                        }
                        if (!this._virtualHeightMeasured) {
                            const firstTr = sc.querySelector('tbody tr.fast-row');
                            if (firstTr && firstTr.offsetHeight >= 32 && firstTr.offsetHeight <= 120) {
                                this.virtualRowHeight = firstTr.offsetHeight;
                                this._virtualHeightMeasured = true;
                            }
                        }
                    },

                    resetVirtualScroll() {
                        this.windowStart = 0;
                        this._lastScrollTop = 0;
                        if (this.$refs.tableContainer) {
                            this.$refs.tableContainer.scrollTop = 0;
                        }
                    },

                    scrollToRowIndex(rowIdx) {
                        this._suppressVirtualScrollUntil = performance.now() + 350;
                        const target = Math.max(0, parseInt(rowIdx) || 0);
                        const total = this.visibleRows().length;
                        const maxStart = Math.max(0, total - this.windowSize);
                        this.windowStart = Math.max(0, Math.min(maxStart, target - 8));
                        this.$nextTick(() => {
                            const sc = this.$refs.tableContainer;
                            if (sc) {
                                const rh = this.virtualRowHeight || 53;
                                this._suppressVirtualScrollUntil = performance.now() + 350;
                                sc.scrollTop = Math.max(0, (target - 3) * rh);
                                this._lastScrollTop = sc.scrollTop;
                            }
                        });
                    },

                    getNumberCellClass(row, field, isStaticRequired) {
                        if (this.isFieldDisabled(field, row)) {
                            return 'bg-slate-100 text-slate-400 border-dashed cursor-cell select-none opacity-80';
                        }
                        if (this.isFieldCalculated(field, row)) {
                            return 'bg-gray-100 cursor-cell text-gray-700 font-semibold border-gray-300';
                        }
                        if (this.getFieldValidationIssue(row, field)) {
                            return 'bg-rose-50 border-rose-500 text-rose-700 font-bold ring-1 ring-rose-400';
                        }
                        if (!isStaticRequired && this.isFieldRequired(field, row)) {
                            return 'border-l-4 border-l-red-500 border-gray-300';
                        }
                        return 'border-gray-300';
                    },

                    getSelectCellClass(row, field, isStaticRequired, isNativeSelect = false) {
                        if (this.isFieldDisabled(field, row)) {
                            return isNativeSelect
                                ? 'bg-slate-100 text-slate-400 border-dashed pointer-events-none select-none opacity-80'
                                : 'bg-slate-100 text-slate-400 border-dashed cursor-cell select-none opacity-80';
                        }
                        const hasVal = !!(row && row.values && row.values[field.id]);
                        let cls = '';
                        if (this.getFieldValidationIssue(row, field)) {
                            cls = isNativeSelect
                                ? 'bg-rose-50 border-rose-500 text-rose-700 font-bold ring-1 ring-rose-400'
                                : 'bg-rose-50 border-rose-500 text-rose-700 font-bold ring-1 ring-rose-400 cursor-pointer';
                        } else if (!hasVal && this.getClearedMismatch(row, field.id)) {
                            cls = isNativeSelect
                                ? 'bg-rose-50/70 border-rose-400 text-rose-700 ring-1 ring-rose-300'
                                : 'bg-rose-50/70 border-rose-400 text-rose-700 ring-1 ring-rose-300 cursor-pointer';
                        } else {
                            cls = hasVal
                                ? (isNativeSelect ? 'bg-indigo-50 border-indigo-300 text-indigo-700 font-bold' : 'bg-indigo-50 border-indigo-300 text-indigo-700 font-bold cursor-pointer')
                                : (isNativeSelect ? 'bg-white border-gray-300 text-gray-700' : 'bg-white border-gray-300 text-gray-700 hover:border-indigo-400 cursor-pointer');
                        }
                        if (!isStaticRequired && this.isFieldRequired(field, row)) {
                            cls += ' border-l-4 border-l-red-500';
                        }
                        return cls;
                    },

                    getMasterDataCellClass(row, field, isStaticRequired) {
                        if (this.isFieldDisabled(field, row)) {
                            return 'bg-slate-100 text-slate-400 border-dashed cursor-cell select-none opacity-80';
                        }
                        let cls = '';
                        if (this.getFieldValidationIssue(row, field)) {
                            cls = 'bg-rose-50 border-rose-500 text-rose-700 font-bold ring-1 ring-rose-400 cursor-pointer';
                        } else {
                            const mdDisabled = this.isMasterDataDisabled(row, field);
                            const val = row && row.values ? row.values[field.id] : '';
                            if (!val && this.getClearedMismatch(row, field.id) && !mdDisabled) {
                                cls = 'bg-rose-50/70 border-rose-400 text-rose-700 ring-1 ring-rose-300 cursor-pointer';
                            } else if (mdDisabled) {
                                cls = 'bg-gray-100 text-gray-400 border-gray-200 cursor-cell';
                            } else if (val) {
                                cls = 'bg-indigo-50 border-indigo-300 text-indigo-700 font-bold cursor-pointer';
                            } else {
                                cls = 'bg-white border-gray-300 text-gray-700 hover:border-indigo-400 cursor-pointer';
                            }
                        }
                        if (!isStaticRequired && this.isFieldRequired(field, row)) {
                            cls += ' border-l-4 border-l-red-500';
                        }
                        return cls;
                    },

                    getRowIndex(rowOrIndex) {
                        if (typeof rowOrIndex === 'object' && rowOrIndex !== null) {
                            const idx = this.rowIndexMap.get(rowOrIndex.id);
                            return idx !== undefined ? idx : this.rows.indexOf(rowOrIndex);
                        }
                        return parseInt(rowOrIndex) || 0;
                    },

                    getRow(rowOrIndex) {
                        if (typeof rowOrIndex === 'object' && rowOrIndex !== null) return rowOrIndex;
                        return this.rows[rowOrIndex];
                    },

                    showToast(msg, durationOrType = 3500, variant = 'default') {
                        const duration = typeof durationOrType === 'number' ? durationOrType : 3500;
                        this.toastVariant = variant !== 'default' ? variant : (durationOrType === 'warning' ? 'warning' : 'default');
                        this.toastMessage = msg;
                        if (this.toastTimeout) clearTimeout(this.toastTimeout);
                        this.toastTimeout = setTimeout(() => {
                            this.toastMessage = '';
                            this.toastVariant = 'default';
                        }, duration);
                    },

                    startLiveTimer(totalRows) {
                        this.importStartTime = Date.now();
                        this.liveTimerText = '0 sn';
                        if (this.elapsedTimerInterval) {
                            clearInterval(this.elapsedTimerInterval);
                            this.elapsedTimerInterval = null;
                        }

                        let initialEstSec = Math.max(1, Math.ceil((totalRows || 0) * 0.005));
                        this.estimatedRemainingText = initialEstSec >= 60
                            ? `~${Math.ceil(initialEstSec / 60)} dakika`
                            : `~${initialEstSec} sn`;

                        this.elapsedTimerInterval = setInterval(() => {
                            if (!this.showUploadModal) {
                                this.stopLiveTimer();
                                return;
                            }
                            const elapsedSec = Math.floor((Date.now() - this.importStartTime) / 1000);
                            this.liveTimerText = elapsedSec < 60
                                ? `${elapsedSec} sn`
                                : `${Math.floor(elapsedSec / 60)} dk ${elapsedSec % 60} sn`;
                        }, 500);
                    },

                    updateLiveRemainingTime(processed, totalRows) {
                        if (!this.importStartTime || processed <= 0) return;
                        const elapsedMs = Date.now() - this.importStartTime;
                        if (elapsedMs > 250) {
                            const msPerRow = elapsedMs / processed;
                            const remainingRows = totalRows - processed;
                            const remSec = Math.ceil((remainingRows * msPerRow) / 1000);
                            if (remSec > 0) {
                                this.estimatedRemainingText = remSec < 60
                                    ? `~${remSec} sn`
                                    : `~${Math.ceil(remSec / 60)} dk`;
                            } else {
                                this.estimatedRemainingText = 'Tamamlanıyor...';
                            }
                        }
                    },

                    stopLiveTimer() {
                        if (this.elapsedTimerInterval) {
                            clearInterval(this.elapsedTimerInterval);
                            this.elapsedTimerInterval = null;
                        }
                    },

                    isColumnPinned(fieldId) {
                        return this.isColumnPinnedLeft(fieldId) || this.isColumnPinnedRight(fieldId);
                    },

                    isColumnPinnedLeft(fieldId) {
                        if (!fieldId || !this.pinnedColumns || !Array.isArray(this.pinnedColumns.left)) return false;
                        const numId = Number(fieldId);
                        return this.pinnedColumns.left.some(id => Number(id) === numId);
                    },

                    isColumnPinnedRight(fieldId) {
                        if (!fieldId || !this.pinnedColumns || !Array.isArray(this.pinnedColumns.right)) return false;
                        const numId = Number(fieldId);
                        return this.pinnedColumns.right.some(id => Number(id) === numId);
                    },

                    getColumnPinState(fieldId) {
                        if (this.isColumnPinnedLeft(fieldId)) return 'left';
                        if (this.isColumnPinnedRight(fieldId)) return 'right';
                        return 'none';
                    },

                    isLastPinnedLeft(fieldId) {
                        const numId = Number(fieldId);
                        if (!this.isColumnPinnedLeft(numId)) return false;
                        for (let i = this.fields.length - 1; i >= 0; i--) {
                            if (this.isColumnPinnedLeft(this.fields[i].id)) {
                                return Number(this.fields[i].id) === numId;
                            }
                        }
                        return false;
                    },

                    isFirstPinnedRight(fieldId) {
                        const numId = Number(fieldId);
                        if (!this.isColumnPinnedRight(numId)) return false;
                        for (let i = 0; i < this.fields.length; i++) {
                            if (this.isColumnPinnedRight(this.fields[i].id)) {
                                return Number(this.fields[i].id) === numId;
                            }
                        }
                        return false;
                    },

                    getPinnedLeftOffset(fieldId) {
                        const idStr = String(fieldId);
                        if (!this.isColumnPinnedLeft(idStr)) return '';
                        return this.pinnedLeftOffsets[idStr] || '48px';
                    },

                    getPinnedRightOffset(fieldId) {
                        const idStr = String(fieldId);
                        if (!this.isColumnPinnedRight(idStr)) return '';
                        return this.pinnedRightOffsets[idStr] || '64px';
                    },

                    getColumnStickyStyle(fieldId) {
                        const idStr = String(fieldId);
                        if (this.isColumnHidden(idStr)) {
                            return { display: 'none' };
                        }
                        if (this.isColumnPinnedLeft(idStr)) {
                            return { left: this.getPinnedLeftOffset(idStr) };
                        }
                        if (this.isColumnPinnedRight(idStr)) {
                            return { right: this.getPinnedRightOffset(idStr) };
                        }
                        return {};
                    },

                    isColumnHidden(fieldId) {
                        if (!fieldId || !this.hiddenColumns) return false;
                        const numId = Number(fieldId);
                        return this.hiddenColumns.some(id => Number(id) === numId);
                    },

                    hideColumn(fieldId) {
                        const numId = Number(fieldId);
                        if (!this.isColumnHidden(numId)) {
                            this.hiddenColumns.push(numId);
                            this.saveHiddenColumns();
                            this.updatePinnedOffsets();
                            const f = this.fields.find(item => Number(item.id) === numId);
                            const name = f ? (f.label || f.name) : 'Sütun';
                            this.showToast(`👁️ [${name}] sütunu gizlendi.`);
                        }
                    },

                    showColumn(fieldId) {
                        const numId = Number(fieldId);
                        this.hiddenColumns = this.hiddenColumns.filter(id => Number(id) !== numId);
                        this.saveHiddenColumns();
                        this.updatePinnedOffsets();
                    },

                    toggleColumn(fieldId) {
                        if (this.isColumnHidden(fieldId)) {
                            this.showColumn(fieldId);
                        } else {
                            this.hideColumn(fieldId);
                        }
                    },

                    showAllColumns() {
                        this.hiddenColumns = [];
                        this.saveHiddenColumns();
                        this.updatePinnedOffsets();
                        this.showToast('✓ Tüm sütunlar görünür hale getirildi.');
                    },

                    saveHiddenColumns() {
                        try {
                            localStorage.setItem(`hidden_columns_template_${this.formTemplateId}`, JSON.stringify(this.hiddenColumns));
                        } catch (e) { }
                    },

                    sortColumn(fieldId) {
                        const numId = Number(fieldId);
                        const field = this.fields.find(f => Number(f.id) === numId);
                        if (!field) return;

                        if (this.sortFieldId === numId) {
                            if (this.sortDirection === 'asc') {
                                this.sortDirection = 'desc';
                            } else if (this.sortDirection === 'desc') {
                                this.sortDirection = null;
                                this.sortFieldId = null;
                            }
                        } else {
                            this.sortFieldId = numId;
                            this.sortDirection = 'asc';
                        }

                        this.applySort();
                    },

                    setSortDirection(fieldId, dir) {
                        this.sortFieldId = Number(fieldId);
                        this.sortDirection = dir;
                        this.applySort();
                    },

                    applySort() {
                        if (!this.sortDirection || !this.sortFieldId) {
                            this.rows.sort((a, b) => (a._origIndex ?? 0) - (b._origIndex ?? 0));
                            this.updateRowMaps();
                            return;
                        }

                        const field = this.fields.find(f => Number(f.id) === Number(this.sortFieldId));
                        if (!field) return;

                        const dir = this.sortDirection === 'asc' ? 1 : -1;
                        const isNum = field.type === 'number';

                        this.rows.sort((a, b) => {
                            let valA = a.values ? a.values[field.id] : '';
                            let valB = b.values ? b.values[field.id] : '';

                            let emptyA = valA === undefined || valA === null || String(valA).trim() === '' || String(valA).trim() === '-';
                            let emptyB = valB === undefined || valB === null || String(valB).trim() === '' || String(valB).trim() === '-';

                            if (emptyA && emptyB) return 0;
                            if (emptyA) return 1;
                            if (emptyB) return -1;

                            if (isNum) {
                                let numA = parseFloat(String(valA).replace(/\./g, '').replace(',', '.'));
                                let numB = parseFloat(String(valB).replace(/\./g, '').replace(',', '.'));
                                if (isNaN(numA)) numA = 0;
                                if (isNaN(numB)) numB = 0;
                                return (numA - numB) * dir;
                            } else {
                                return String(valA).localeCompare(String(valB), 'tr', { numeric: true, sensitivity: 'base' }) * dir;
                            }
                        });

                        this.updateRowMaps();
                    },

                    clearSort() {
                        this.sortFieldId = null;
                        this.sortDirection = null;
                        this.rows.sort((a, b) => (a._origIndex ?? 0) - (b._origIndex ?? 0));
                        this.updateRowMaps();
                        this.showToast('✓ Sıralama sıfırlandı, orijinal satır sırasına dönüldü.');
                    },

                    getColumnStickyClass(fieldId, type = 'td') {
                        const isLeft = this.isColumnPinnedLeft(fieldId);
                        const isRight = this.isColumnPinnedRight(fieldId);
                        if (!isLeft && !isRight) return '';

                        const isLastLeft = isLeft && this.isLastPinnedLeft(fieldId);
                        const isFirstRight = isRight && this.isFirstPinnedRight(fieldId);

                        if (type === 'th') {
                            let cls = 'sticky z-30 bg-gray-800 ';
                            if (isLastLeft) {
                                cls += 'border-r-2 border-indigo-400 shadow-[4px_0_8px_-2px_rgba(0,0,0,0.3)]';
                            } else if (isLeft) {
                                cls += 'border-r border-gray-700 shadow-[2px_0_5px_-2px_rgba(0,0,0,0.2)]';
                            } else if (isFirstRight) {
                                cls += 'border-l-2 border-indigo-400 shadow-[-4px_0_8px_-2px_rgba(0,0,0,0.3)]';
                            } else if (isRight) {
                                cls += 'border-l border-gray-700 shadow-[-2px_0_5px_-2px_rgba(0,0,0,0.2)]';
                            }
                            return cls;
                        }

                        if (type === 'td') {
                            let cls = 'sticky z-10 bg-white group-hover:bg-indigo-50 ';
                            if (isLastLeft) {
                                cls += 'border-r-2 border-indigo-400 shadow-[4px_0_8px_-2px_rgba(0,0,0,0.08)]';
                            } else if (isLeft) {
                                cls += 'border-r border-gray-200 shadow-[2px_0_5px_-2px_rgba(0,0,0,0.04)]';
                            } else if (isFirstRight) {
                                cls += 'border-l-2 border-indigo-400 shadow-[-4px_0_8px_-2px_rgba(0,0,0,0.08)]';
                            } else if (isRight) {
                                cls += 'border-l border-gray-200 shadow-[-2px_0_5px_-2px_rgba(0,0,0,0.04)]';
                            }
                            return cls;
                        }

                        if (type === 'tfoot-sub') {
                            let cls = 'sticky z-10 bg-indigo-50 ';
                            if (isLastLeft) {
                                cls += 'border-r-2 border-indigo-400 shadow-[4px_0_8px_-2px_rgba(0,0,0,0.08)]';
                            } else if (isLeft) {
                                cls += 'border-r border-indigo-100 shadow-[2px_0_5px_-2px_rgba(0,0,0,0.04)]';
                            } else if (isFirstRight) {
                                cls += 'border-l-2 border-indigo-400 shadow-[-4px_0_8px_-2px_rgba(0,0,0,0.08)]';
                            } else if (isRight) {
                                cls += 'border-l border-indigo-100 shadow-[-2px_0_5px_-2px_rgba(0,0,0,0.04)]';
                            }
                            return cls;
                        }

                        if (type === 'tfoot-total') {
                            let cls = 'sticky z-10 bg-gray-100 ';
                            if (isLastLeft) {
                                cls += 'border-r-2 border-indigo-400 shadow-[4px_0_8px_-2px_rgba(0,0,0,0.08)]';
                            } else if (isLeft) {
                                cls += 'border-r border-gray-200 shadow-[2px_0_5px_-2px_rgba(0,0,0,0.04)]';
                            } else if (isFirstRight) {
                                cls += 'border-l-2 border-indigo-400 shadow-[-4px_0_8px_-2px_rgba(0,0,0,0.08)]';
                            } else if (isRight) {
                                cls += 'border-l border-gray-200 shadow-[-2px_0_5px_-2px_rgba(0,0,0,0.04)]';
                            }
                            return cls;
                        }

                        return '';
                    },

                    updatePinnedOffsets() {
                        this.$nextTick(() => {
                            // 1. Sola sabitlenen sütunların ofsetlerini hesapla (soldan sağa)
                            let currentLeft = 48; // '#' sütunu w-12 = 48px
                            let leftOffsets = {};
                            for (let i = 0; i < this.fields.length; i++) {
                                const f = this.fields[i];
                                if (this.isColumnPinnedLeft(f.id) && !this.isColumnHidden(f.id)) {
                                    leftOffsets[String(f.id)] = currentLeft + 'px';
                                    const thEl = document.getElementById('th-field-' + f.id);
                                    const w = thEl ? thEl.offsetWidth : 160;
                                    currentLeft += w;
                                }
                            }
                            this.pinnedLeftOffsets = leftOffsets;

                            // 2. Sağa sabitlenen sütunların ofsetlerini hesapla (sağdan sola)
                            let currentRight = 64; // 'Sil' sütunu w-16 = 64px
                            let rightOffsets = {};
                            for (let i = this.fields.length - 1; i >= 0; i--) {
                                const f = this.fields[i];
                                if (this.isColumnPinnedRight(f.id) && !this.isColumnHidden(f.id)) {
                                    rightOffsets[String(f.id)] = currentRight + 'px';
                                    const thEl = document.getElementById('th-field-' + f.id);
                                    const w = thEl ? thEl.offsetWidth : 160;
                                    currentRight += w;
                                }
                            }
                            this.pinnedRightOffsets = rightOffsets;
                        });
                    },

                    updateCardHeight() {
                        if (this.isFullscreen) return;
                        this.$nextTick(() => {
                            const el = this.$refs.mainCardContainer;
                            if (!el) return;
                            const rect = el.getBoundingClientRect();
                            const vh = window.innerHeight || document.documentElement.clientHeight;
                            const topOffset = Math.max(rect.top, 0);
                            // Kartın üst noktasından pencere tabanına kadar olan net alan (12px alt güvenlik payı)
                            // Ekran çözünürlüğü düşük olduğunda ya da zoom yapıldığında kartın ve yatay scrollbar'ın ekrandan taşmasını ASLA engeller
                            const available = Math.floor(vh - topOffset - 12);
                            this.normalCardHeight = Math.max(available, 180) + 'px';
                            this.$nextTick(() => this.syncVirtualMetrics());
                        });
                    },

                    setColumnPin(fieldId, side) {
                        const numId = Number(fieldId);
                        if (!this.pinnedColumns || typeof this.pinnedColumns !== 'object') {
                            this.pinnedColumns = { left: [], right: [] };
                        }
                        this.pinnedColumns.left = (this.pinnedColumns.left || []).filter(id => Number(id) !== numId);
                        this.pinnedColumns.right = (this.pinnedColumns.right || []).filter(id => Number(id) !== numId);

                        const targetField = this.fields.find(f => Number(f.id) === numId);
                        const fieldLabel = targetField ? (targetField.label || targetField.name) : 'Sütun';

                        if (side === 'left') {
                            this.pinnedColumns.left.push(numId);
                            this.showToast(`📌 [${fieldLabel}] sütunu sola sabitlendi.`);
                        } else if (side === 'right') {
                            this.pinnedColumns.right.push(numId);
                            this.showToast(`📌 [${fieldLabel}] sütunu sağa sabitlendi.`);
                        } else {
                            this.showToast(`✓ [${fieldLabel}] sütununun sabitlemesi kaldırıldı.`);
                        }

                        this.updatePinnedOffsets();

                        try {
                            localStorage.setItem(`pinned_columns_template_${this.formTemplateId}`, JSON.stringify(this.pinnedColumns));
                        } catch (e) { }

                        this.savePinnedColumnsToServer();
                    },

                    togglePinColumn(fieldId) {
                        if (this.isColumnPinnedLeft(fieldId)) {
                            this.setColumnPin(fieldId, 'none');
                        } else {
                            this.setColumnPin(fieldId, 'left');
                        }
                    },

                    savePinnedColumnsToServer() {
                        fetch('{{ route('user-preferences.pinned-columns') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                            },
                            body: JSON.stringify({
                                template_id: this.formTemplateId,
                                pinned_columns: this.pinnedColumns
                            })
                        }).catch(err => {
                            console.warn('Sütun sabitleme tercihi kaydedilemedi:', err);
                        });
                    },

                    getFieldFormulaHumanText(field) {
                        if (!field || !field.calculation_formula) return '';
                        if (field._formulaHumanText !== undefined) return field._formulaHumanText;
                        let text = field.calculation_formula;
                        this.fields.forEach(f => {
                            text = text.replaceAll('#{' + f.id + '}#', '[' + (f.label || f.name) + ']');
                        });
                        field._formulaHumanText = text;
                        return text;
                    },

                    getCellDisabledReason(field, rowOrIndex) {
                        if (!field) return '';
                        let row = this.getRow(rowOrIndex);

                        // 0. Doğrudan Şablondan Pasif Alan
                        if (field.is_disabled) {
                            return '🔒 Bu alan şablon ayarlarında pasif (girişe kapalı) olarak tanımlanmıştır.';
                        }

                        // 0.1 Koşullu Pasif Alan
                        if (this.isFieldDisabled(field, row)) {
                            let condField = this.fields.find(f => f.id == field.condition_field_id);
                            let condLabel = condField ? (condField.label || condField.name) : 'Kriter';
                            let currentVal = (this.partitionFieldId && String(field.condition_field_id) === String(this.partitionFieldId) && this.partitionValue)
                                ? this.partitionValue
                                : (row && row.values ? row.values[field.condition_field_id] : '');
                            return '🔒 Bu alan [' + condLabel + ' = ' + currentVal + '] için girişe kapalıdır (Pasif).';
                        }

                        // 1. Otomatik Kullanıcı
                        if (field.type === 'auto_user') {
                            return '🔒 Bu alan sisteme giriş yapan kullanıcıyı ({{ Auth::user()->name }}) otomatik gösterir ve elle değiştirilemez.';
                        }

                        // 2. Formüllü / Koşullu Hesaplama
                        if (this.isFieldCalculated(field, row)) {
                            let formula = this.getFieldFormulaHumanText(field);
                            let reason = '🔒 Bu alan formül ile otomatik hesaplanmaktadır.\n• Formül: ' + formula;
                            if (field.calc_condition_field_id && field.calc_condition_value) {
                                let condField = this.fields.find(f => f.id == field.calc_condition_field_id);
                                let condLabel = condField ? (condField.label || condField.name) : 'Koşul Alanı';
                                reason += '\n• Koşul: [' + condLabel + '] = ' + field.calc_condition_value + ' seçildiğinde formül aktifleşir.';
                            }
                            return reason;
                        }

                        // 3. Master Data (Bağlı/Kademeli Alan)
                        if (field.type === 'master_data') {
                            let status = this.getMasterDataStatus(row, field);
                            if (status.hasParent && !status.isParentSelected) {
                                return '⚠️ Bu alanı seçebilmek için önce \'' + status.parentLabel + '\' seçilmelidir.';
                            }
                            if (status.optionsCount === 0) {
                                return '⚠️ Bu kategoriye ait tanımlı veri bulunmamaktadır.';
                            }
                        }

                        // 4. Kullanıcı Listesi
                        if (field.type === 'user_list') {
                            let opts = this.getUserListOptions(row, field);
                            if (!opts || opts.length === 0) {
                                return '⚠️ Grubunuza atanmış veya yetkili kullanıcı bulunamadı.';
                            }
                        }

                        return '';
                    },

                    promptFillDown(sourceRow, fieldId) {
                        const startIdx = this.getRowIndex(sourceRow);
                        if (startIdx < 0 || startIdx >= this.rows.length - 1) {
                            this.showToast('Aşağıda doldurulacak başka satır bulunamadı.');
                            return;
                        }
                        const valToCopy = sourceRow.values[fieldId];
                        if (valToCopy === undefined || valToCopy === null || String(valToCopy).trim() === '') {
                            this.showToast('Kopyalanacak hücre boş olduğu için doldurma yapılamaz.');
                            return;
                        }

                        const targetField = this.fields.find(f => f.id == fieldId);
                        const fieldLabel = targetField ? (targetField.label || targetField.name) : 'Sütun';

                        const isCellEmptyOrInvalid = (row) => {
                            let cellVal = row && row.values ? row.values[fieldId] : '';
                            if (cellVal === undefined || cellVal === null || String(cellVal).trim() === '') {
                                return true;
                            }
                            if (targetField && targetField.type === 'user_list') {
                                let opts = this.getUserListOptions(row, targetField);
                                if (opts && opts.length > 0) {
                                    let hasMatch = opts.some(o => o.name === cellVal || String(o.id) === String(cellVal));
                                    if (!hasMatch) return true; // UI'da 'Kullanıcı Seçiniz...' görünen geçersiz/artık değer
                                }
                            } else if (targetField && targetField.type === 'master_data') {
                                if (this.getMasterDataParentMismatch(row, targetField)) {
                                    return true;
                                }
                            } else if (targetField && targetField.type === 'select') {
                                if (targetField.options && Array.isArray(targetField.options) && targetField.options.length > 0) {
                                    let hasMatch = targetField.options.some(o => String(o) === String(cellVal) || (typeof o === 'object' && (o.value === cellVal || o.label === cellVal)));
                                    if (!hasMatch) return true;
                                }
                            }
                            return false;
                        };

                        const isCascadingChild = !!(targetField && targetField.type === 'master_data' && targetField.master_data_type_id && this.masterDataTree?.[targetField.master_data_type_id]?.parent_id);

                        // Sadece aralıktaki ardışık boş veya geçersiz hücreleri bul (bağlı alt alanda üst değer uyuşmuyorsa dur)
                        let emptyEndIdx = -1;
                        for (let i = startIdx + 1; i < this.rows.length; i++) {
                            if (isCascadingChild && !this.matchCascadingMasterDataValue(targetField, this.rows[i], valToCopy).matched) {
                                break;
                            }
                            if (isCellEmptyOrInvalid(this.rows[i])) {
                                emptyEndIdx = i;
                            } else {
                                // Dolu bir hücreye rastlandı, dur
                                break;
                            }
                        }

                        // Eğer hemen altında boş/geçersiz hücre bulunamazsa, tablonun sonuna kadar doldurmayı öner (Excel üzerine yazma davranışı)
                        let targetEndIdx = emptyEndIdx !== -1 ? emptyEndIdx : (this.rows.length - 1);
                        const targetCount = (targetEndIdx - startIdx);

                        this.isFillingColumn = false;
                        this.fillProgressPct = 0;
                        this.fillProgressText = '';
                        this.fillConfirmData = {
                            type: 'fillDown',
                            fieldId: fieldId,
                            fieldLabel: fieldLabel,
                            sourceRow: sourceRow,
                            valToCopy: valToCopy,
                            targetRowCount: targetCount,
                            startRowNumber: startIdx + 2,
                            endRowNumber: targetEndIdx + 1
                        };
                        this.showFillConfirmModal = true;
                    },

                    promptFillColumnFromFirstRow(fieldId) {
                        if (!this.rows || this.rows.length === 0) return;
                        if (this.rows.length === 1) {
                            this.showToast('Sütunda doldurulacak başka satır yok.');
                            return;
                        }
                        const firstRow = this.rows[0];
                        const valToCopy = firstRow.values[fieldId];
                        const targetField = this.fields.find(f => f.id == fieldId);
                        const fieldLabel = targetField ? (targetField.label || targetField.name) : 'Sütun';

                        this.isFillingColumn = false;
                        this.fillProgressPct = 0;
                        this.fillProgressText = '';
                        this.fillConfirmData = {
                            type: 'fillColumnFromFirstRow',
                            fieldId: fieldId,
                            fieldLabel: fieldLabel,
                            sourceRow: firstRow,
                            valToCopy: valToCopy,
                            targetRowCount: this.rows.length - 1,
                            startRowNumber: 2,
                            endRowNumber: this.rows.length
                        };
                        this.showFillConfirmModal = true;
                    },

                    updateFillConfirmCounts() {
                        let start = parseInt(this.fillConfirmData.startRowNumber) || 1;
                        let end = parseInt(this.fillConfirmData.endRowNumber);
                        if (isNaN(end) || end < start) {
                            this.fillConfirmData.targetRowCount = 0;
                            return;
                        }
                        if (end > this.rows.length) {
                            end = this.rows.length;
                        }
                        this.fillConfirmData.targetRowCount = (end - start + 1);
                    },

                    isFillInvalid() {
                        let start = parseInt(this.fillConfirmData.startRowNumber) || 1;
                        let end = parseInt(this.fillConfirmData.endRowNumber);
                        return isNaN(end) || end < start || end > this.rows.length || this.fillConfirmData.targetRowCount <= 0;
                    },

                    executeFillConfirm() {
                        if (this.isFillingColumn) return;
                        if (this.isFillInvalid()) return;

                        const { fieldId, valToCopy, startRowNumber, endRowNumber } = this.fillConfirmData;
                        if (!fieldId) {
                            this.showFillConfirmModal = false;
                            return;
                        }

                        const startIdx = parseInt(startRowNumber) - 1;
                        const endIdx = parseInt(endRowNumber) - 1;
                        const totalToFill = endIdx - startIdx + 1;

                        if (totalToFill <= 0 || startIdx < 0 || endIdx >= this.rows.length) {
                            this.showFillConfirmModal = false;
                            return;
                        }

                        this.isFillingColumn = true;
                        this.hasUnsavedChanges = true;
                        this.fillProgressPct = 0;
                        this.fillProgressText = 'İşlem başlatılıyor...';
                        this.saveHistory();

                        const targetField = this.fields.find(f => f.id == fieldId);
                        const isCascadingChild = !!(targetField && targetField.type === 'master_data' && targetField.master_data_type_id && this.masterDataTree?.[targetField.master_data_type_id]?.parent_id);

                        const applyFillValueToRow = (rowObj) => {
                            if (!rowObj || !rowObj.values) return 'skipped';
                            if (targetField && this.isFieldDisabled(targetField, rowObj)) {
                                return 'skipped';
                            }

                            if (isCascadingChild && String(valToCopy || '').trim() !== '') {
                                const check = this.matchCascadingMasterDataValue(targetField, rowObj, valToCopy);
                                if (!check.matched) {
                                    // Üst alanla uyuşmayan hedef satıra değeri YAZMA; varsa uyuşmazlığı da temizle
                                    if (this.getMasterDataParentMismatch(rowObj, targetField)) {
                                        rowObj.values[fieldId] = '';
                                    }
                                    this.setClearedMismatch(rowObj, fieldId, `"${valToCopy}" değeri (${check.reason || 'üst değerle eşleşmiyor'}) girilmedi, boş bırakıldı.`);
                                    return 'mismatch';
                                }
                                rowObj.values[fieldId] = check.matched;
                                this.clearClearedMismatch(rowObj, fieldId);
                                this.handleMasterDataChange(rowObj, fieldId);
                                return 'filled';
                            }

                            rowObj.values[fieldId] = valToCopy;
                            this.clearClearedMismatch(rowObj, fieldId);
                            this.handleMasterDataChange(rowObj, fieldId);
                            return 'filled';
                        };

                        // Küçük veri setleri (<= 25 satır) için doğrudan hızlı işlem
                        if (totalToFill <= 25) {
                            let filledCount = 0;
                            let skippedMismatchCount = 0;
                            for (let i = startIdx; i <= endIdx; i++) {
                                const res = applyFillValueToRow(this.rows[i]);
                                if (res === 'filled') filledCount++;
                                else if (res === 'mismatch') skippedMismatchCount++;
                                this.recalculateRow(this.rows[i]);
                            }
                            this.calculateTotalsOnly();
                            this.isFillingColumn = false;
                            this.showFillConfirmModal = false;
                            if (skippedMismatchCount > 0) {
                                this.showToast(`✓ "${valToCopy || '(Boş)'}" değeri ${filledCount} satıra dolduruldu (${skippedMismatchCount} satır üst alanla eşleşmediği için boş bırakıldı).`, 6500, 'warning');
                            } else {
                                this.showToast(`✓ "${valToCopy || '(Boş)'}" değeri ${filledCount} satıra başarıyla dolduruldu.`);
                            }
                            return;
                        }

                        // Büyük veri setleri (> 25 satır) için tarayıcı donmasını önleyen parçalı (chunked) işlem
                        const CHUNK_SIZE = 40;
                        let currentIdx = startIdx;
                        let filledCount = 0;
                        let skippedMismatchCount = 0;

                        const processFillChunk = () => {
                            let nextBatchEnd = Math.min(currentIdx + CHUNK_SIZE, endIdx + 1);
                            for (let i = currentIdx; i < nextBatchEnd; i++) {
                                const res = applyFillValueToRow(this.rows[i]);
                                if (res === 'filled') filledCount++;
                                else if (res === 'mismatch') skippedMismatchCount++;
                            }
                            currentIdx = nextBatchEnd;
                            let completedCount = currentIdx - startIdx;
                            let pct = Math.min(99, Math.round((completedCount / totalToFill) * 100));
                            this.fillProgressPct = pct;
                            this.fillProgressText = `${completedCount} / ${totalToFill} satır dolduruldu... (%${pct})`;

                            if (currentIdx <= endIdx) {
                                setTimeout(processFillChunk, 10);
                            } else {
                                this.fillProgressPct = 100;
                                this.fillProgressText = `Tamamlandı! ${filledCount} satır dolduruldu.`;
                                this.calculateTotals();
                                setTimeout(() => {
                                    this.isFillingColumn = false;
                                    this.showFillConfirmModal = false;
                                    if (skippedMismatchCount > 0) {
                                        this.showToast(`✓ "${valToCopy || '(Boş)'}" değeri ${filledCount} satıra dolduruldu (${skippedMismatchCount} satır üst alanla eşleşmediği için boş bırakıldı).`, 6500, 'warning');
                                    } else {
                                        this.showToast(`✓ "${valToCopy || '(Boş)'}" değeri ${filledCount} satıra başarıyla dolduruldu.`);
                                    }
                                }, 350);
                            }
                        };

                        setTimeout(processFillChunk, 20);
                    },

                    // Geriye dönük uyumluluk için alias
                    fillDown(sourceRow, fieldId) {
                        this.promptFillDown(sourceRow, fieldId);
                    },

                    fillColumnFromFirstRow(fieldId) {
                        this.promptFillColumnFromFirstRow(fieldId);
                    },

                    initFilters() {
                        this.fields.forEach(f => {
                            this.filters[f.id] = [];
                            this.uniqueValues[f.id] = [];
                        });
                    },

                    calcUniqueValues(fieldId) {
                        let values = new Set();
                        this.rows.forEach(r => {
                            let val = r.values[fieldId];
                            if (val === undefined || val === null) val = '';
                            values.add(String(val).trim());
                        });
                        this.uniqueValues[fieldId] = Array.from(values).sort();

                        if (this.filters[fieldId]) {
                            this.filters[fieldId] = this.filters[fieldId].filter(v => this.uniqueValues[fieldId].includes(v));
                        }
                    },

                    selectAllFilters(fieldId) {
                        this.calcUniqueValues(fieldId);
                        this.filters[fieldId] = [...this.uniqueValues[fieldId]];
                        this.resetVirtualScroll();
                        this.calculateTotals();
                    },

                    clearFilter(fieldId) {
                        this.filters[fieldId] = [];
                        this.resetVirtualScroll();
                        this.calculateTotals();
                    },

                    visibleRows() {
                        let hasFilter = false;
                        for (const fieldId in this.filters) {
                            if (this.filters[fieldId] && this.filters[fieldId].length > 0) {
                                hasFilter = true;
                                break;
                            }
                        }
                        if (!hasFilter) return this.rows;

                        return this.rows.filter(row => {
                            for (const fieldId in this.filters) {
                                if (this.filters[fieldId] && this.filters[fieldId].length > 0) {
                                    let val = String(row.values[fieldId] || '').trim();
                                    if (!this.filters[fieldId].includes(val)) {
                                        return false;
                                    }
                                }
                            }
                            return true;
                        });
                    },

                    clearColumn(fieldId) {
                        this.promptClearColumn(fieldId);
                    },

                    promptClearColumn(fieldId) {
                        const field = this.fields.find(f => f.id == fieldId);
                        const fieldName = field ? (field.label || field.name) : 'Sütun';

                        // Bu sütundaki dolu hücre sayısını hesapla
                        let filledCount = 0;
                        for (let i = 0; i < this.rows.length; i++) {
                            const val = this.rows[i].values ? this.rows[i].values[fieldId] : null;
                            if (val !== undefined && val !== null && String(val).trim() !== '') {
                                filledCount++;
                            }
                        }

                        this.confirmModalData = {
                            type: 'column',
                            title: 'Sütun Verilerini Temizle',
                            subtitle: `"${fieldName}" sütunu için temizleme onayı`,
                            fieldId: fieldId,
                            fieldName: fieldName,
                            filledCount: filledCount,
                            rowCount: this.rows.length,
                            message: filledCount > 0
                                ? `Bu sütunda <strong>${filledCount} adet</strong> hücrede veri girişi bulunmaktadır. Sütundaki tüm veriler silinecektir. Devam etmek istiyor musunuz?`
                                : `Bu sütunda henüz herhangi bir veri girişi bulunmamaktadır. Temizlemek istiyor musunuz?`,
                            confirmBtnText: 'Evet, Sütunu Temizle',
                            rowIndex: null,
                            rowNumber: null
                        };
                        this.showConfirmModal = true;
                    },

                    executeClearColumn(fieldId) {
                        this.saveHistory();
                        this.hasUnsavedChanges = true;
                        this.rows.forEach(r => {
                            if (r.values) r.values[fieldId] = '';
                        });
                        this.calculateTotals();
                        this.showConfirmModal = false;
                        this.showToast(`✓ "${this.confirmModalData.fieldName}" sütunu temizlendi.`);
                    },

                    sortMasterDataTypeItems(typeObj) {
                        if (!typeObj || !Array.isArray(typeObj.items) || typeObj._sorted) return;
                        if (typeObj.sort_mode === 'custom') {
                            typeObj.items.sort((a, b) => ((a.sort_order || 0) - (b.sort_order || 0)) || ((a.id || 0) - (b.id || 0)));
                        } else {
                            typeObj.items.sort((a, b) => (a.name || '').localeCompare(b.name || '', 'tr', { sensitivity: 'base' }));
                        }
                        typeObj._sorted = true;
                    },

                    init() {
                        // Master Data ağacındaki tüm listeleri kendi sıralama moduna göre (özel veya Türkçe A-Z) hazırla
                        if (this.masterDataTree) {
                            Object.values(this.masterDataTree).forEach(typeObj => {
                                this.sortMasterDataTypeItems(typeObj);
                            });
                        }

                        // Kullanıcı listesini de Türkçe alfabe (A-Z) sırasına göre sırala
                        if (this.usersList && Array.isArray(this.usersList) && !this.usersList._sorted) {
                            this.usersList.sort((a, b) => (a.name || '').localeCompare(b.name || '', 'tr', { sensitivity: 'base' }));
                            this.usersList._sorted = true;
                        }

                        // Dropdown açıkken pencere kaydırma / yeniden boyutlandırmada konum güncelleme
                        window.addEventListener('scroll', () => {
                            if (this.activeDropdown && this.activeDropdown.isOpen) {
                                this.updateActiveDropdownPosition();
                            }
                        }, true);

                        this.initFilters();

                        // LocalStorage kontrolü (veritabanında henüz kayıt yoksa veya yedek olarak)
                        const hasLeft = this.pinnedColumns && Array.isArray(this.pinnedColumns.left) && this.pinnedColumns.left.length > 0;
                        const hasRight = this.pinnedColumns && Array.isArray(this.pinnedColumns.right) && this.pinnedColumns.right.length > 0;
                        if (!hasLeft && !hasRight && this.formTemplateId) {
                            try {
                                const local = localStorage.getItem('pinned_columns_template_' + this.formTemplateId);
                                if (local) {
                                    const parsed = JSON.parse(local);
                                    if (Array.isArray(parsed) && parsed.length > 0) {
                                        this.pinnedColumns = { left: parsed.map(Number), right: [] };
                                    } else if (parsed && typeof parsed === 'object') {
                                        this.pinnedColumns = {
                                            left: Array.isArray(parsed.left) ? parsed.left.map(Number) : [],
                                            right: Array.isArray(parsed.right) ? parsed.right.map(Number) : []
                                        };
                                    }
                                }
                            } catch (e) { }
                        }

                        this.updatePinnedOffsets();
                        this.updateCardHeight();
                        window.addEventListener('resize', () => {
                            this.updatePinnedOffsets();
                            this.updateCardHeight();
                        });
                        if (window.visualViewport) {
                            window.visualViewport.addEventListener('resize', () => {
                                this.updatePinnedOffsets();
                                this.updateCardHeight();
                            });
                        }
                        window.addEventListener('scroll', () => {
                            this.updateCardHeight();
                        }, { passive: true });
                        setTimeout(() => this.updateCardHeight(), 50);
                        setTimeout(() => this.updateCardHeight(), 250);
                        setTimeout(() => this.updateCardHeight(), 600);

                        // Otomatik Taslak Kaydetme: Her 45 saniyede bir kaydedilmemiş değişiklik varsa arka planda sessizce kaydeder
                        this.autoSaveInterval = setInterval(() => {
                            if (this.hasUnsavedChanges && !this.isAutoSaving && !this.isSubmitting && !this.isUploading) {
                                this.saveDraftAjax(true);
                            }
                        }, 45000);

                        // Sayfadan ayrılma veya sekme kapatma koruması
                        window.addEventListener('beforeunload', (e) => {
                            if (this.hasUnsavedChanges && !this.isSubmitting) {
                                e.preventDefault();
                                e.returnValue = 'Kaydedilmemiş değişiklikleriniz bulunmaktadır. Ayrılmak istediğinize emin misiniz?';
                                return e.returnValue;
                            }
                        });

                        if (this.initialRowsFromBoot && this.initialRowsFromBoot.length > 0) {
                            let rawRows = this.initialRowsFromBoot;
                            this.initialRowsFromBoot = [];
                            rawRows.forEach((r, idx) => { if (r._origIndex === undefined) r._origIndex = idx; });
                            this.rows = rawRows;
                            this.updateRowMaps();
                            this.calculateTotals();
                        } else {
                            this.addRow();
                            this.calculateTotals();
                        }

                        if (this.partitionFieldId && this.partitionValue) {
                            this.rows.forEach(r => {
                                if (r && r.values) r.values[this.partitionFieldId] = this.partitionValue;
                            });
                        }
                        this.$nextTick(() => this.syncVirtualMetrics());
                    },

                    saveHistory() {
                        const rawRows = (typeof Alpine !== 'undefined' && Alpine.raw) ? Alpine.raw(this.rows) : this.rows;
                        const snap = rawRows.map(r => {
                            const rawRow = (typeof Alpine !== 'undefined' && Alpine.raw) ? Alpine.raw(r) : r;
                            const rawVals = (rawRow && rawRow.values && typeof Alpine !== 'undefined' && Alpine.raw)
                                ? Alpine.raw(rawRow.values)
                                : (rawRow ? rawRow.values : {});
                            return {
                                id: rawRow.id,
                                _origIndex: rawRow._origIndex,
                                source_entry_id: rawRow.source_entry_id || null,
                                source_status: rawRow.source_status || null,
                                source_user_name: rawRow.source_user_name || null,
                                values: Object.assign({}, rawVals)
                            };
                        });
                        if (rawHistoryStack.length >= 50) rawHistoryStack.shift();
                        rawHistoryStack.push(snap);
                        this.historyCount = rawHistoryStack.length;
                    },

                    undo() {
                        if (rawHistoryStack.length > 0) {
                            this.rows = rawHistoryStack.pop();
                            this.historyCount = rawHistoryStack.length;
                            this.updateRowMaps();
                            this.calculateTotals();
                            this.hasUnsavedChanges = true;
                            this.showToast('İşlem geri alındı. (Hafızada kalan: ' + this.historyCount + ' işlem)');
                        }
                    },

                    createEmptyRowObject() {
                        const newRow = {
                            id: Date.now() + Math.random().toString(36).substr(2, 9),
                            _origIndex: this.rows ? this.rows.length : 0,
                            source_entry_id: null,
                            source_status: 'manual',
                            source_user_name: @json(Auth::user()->name),
                            values: {}
                        };
                        this.fields.forEach(f => {
                            if (this.partitionFieldId && (f.id == this.partitionFieldId) && this.partitionValue) {
                                newRow.values[f.id] = this.partitionValue;
                            } else if (f.type === 'auto_user') {
                                newRow.values[f.id] = '{{ Auth::user()->name }}';
                            } else if ((f.type === 'user_list' || f.type === 'master_data') && f.filter_by_user_group && !this.currentUserScope.is_admin && this.currentUserScope.allowed_user_names && this.currentUserScope.allowed_user_names.length === 1) {
                                newRow.values[f.id] = this.currentUserScope.allowed_user_names[0];
                            } else if (f.type === 'year') {
                                newRow.values[f.id] = this.getDefaultYear(f);
                            } else {
                                newRow.values[f.id] = '';
                            }
                        });
                        return newRow;
                    },

                    addRow(count = 1) {
                        this.hasUnsavedChanges = true;
                        const numToAdd = Math.max(1, parseInt(count) || 1);
                        const newRows = [];
                        for (let i = 0; i < numToAdd; i++) {
                            newRows.push(this.createEmptyRowObject());
                        }
                        this.rows.push(...newRows);
                        this.updateRowMaps();
                        this.windowStart = Math.max(0, this.visibleRows().length - this.windowSize);

                        // Boş satır eklendiğinde genel toplamlar değişmez (boş değer 0'dır), bu yüzden formül döngüsünü çalıştırmaya gerek yoktur
                        if (this.$refs.tableContainer) {
                            this.$nextTick(() => {
                                if (this.$refs.tableContainer) {
                                    this.$refs.tableContainer.scrollTop = this.$refs.tableContainer.scrollHeight;
                                }
                            });
                        }
                    },

                    toggleWide() {
                        this.isWide = !this.isWide;
                        this.$nextTick(() => {
                            this.updatePinnedOffsets();
                            this.updateCardHeight();
                        });
                    },

                    toggleFullscreen() {
                        this.isFullscreen = !this.isFullscreen;
                        if (this.isFullscreen) {
                            document.body.classList.add('overflow-hidden');
                            try {
                                if (document.documentElement.requestFullscreen && !document.fullscreenElement) {
                                    document.documentElement.requestFullscreen().catch(() => { });
                                }
                            } catch (e) { }
                        } else {
                            document.body.classList.remove('overflow-hidden');
                            try {
                                if (document.exitFullscreen && document.fullscreenElement) {
                                    document.exitFullscreen().catch(() => { });
                                }
                            } catch (e) { }
                        }
                        this.$nextTick(() => {
                            this.updatePinnedOffsets();
                            this.updateCardHeight();
                        });
                    },

                    handleEscapeKey() {
                        if (this.activeDropdown && this.activeDropdown.isOpen) {
                            this.closeSearchableDropdown();
                            return;
                        }
                        if (this.showConfirmModal) {
                            this.showConfirmModal = false;
                            return;
                        }
                        if (this.showFillConfirmModal) {
                            if (!this.isFillingColumn) this.showFillConfirmModal = false;
                            return;
                        }
                        if (this.showUploadModal) {
                            this.showUploadModal = false;
                            return;
                        }
                        if (this.isFullscreen) {
                            this.toggleFullscreen();
                        }
                    },

                    removeRow(rowOrIndex) {
                        this.promptDeleteRow(rowOrIndex);
                    },

                    promptDeleteRow(rowOrIndex) {
                        let index = this.getRowIndex(rowOrIndex);
                        if (index < 0 || index >= this.rows.length) return;
                        const row = this.rows[index];

                        // Satırdaki dolu alan sayısını hesapla
                        let filledCount = 0;
                        const rowValues = row.values || {};
                        for (const fId in rowValues) {
                            const val = rowValues[fId];
                            if (val !== undefined && val !== null && String(val).trim() !== '') {
                                filledCount++;
                            }
                        }

                        if (filledCount === 0) {
                            // Satır tamamen boşsa doğrudan sil
                            this.executeDeleteRow(index);
                            this.showToast('Boş satır silindi.');
                            return;
                        }

                        this.confirmModalData = {
                            type: 'row',
                            title: 'Satırı Sil',
                            subtitle: `Satır #${index + 1} için silme onayı`,
                            rowIndex: index,
                            rowNumber: index + 1,
                            filledCount: filledCount,
                            rowCount: this.rows.length,
                            message: `Bu satırda <strong>${filledCount} adet</strong> alanda girilmiş veri bulunmaktadır. Satırı silmek istediğinize emin misiniz?`,
                            confirmBtnText: 'Evet, Satırı Sil',
                            fieldId: null,
                            fieldName: ''
                        };
                        this.showConfirmModal = true;
                    },

                    executeDeleteRow(index) {
                        if (index >= 0 && index < this.rows.length) {
                            this.saveHistory();
                            this.hasUnsavedChanges = true;
                            this.rows.splice(index, 1);
                            if (this.rows.length === 0) {
                                this.addRow(1);
                            }
                            this.updateRowMaps();
                            this.calculateTotals();
                        }
                        this.showConfirmModal = false;
                    },

                    clearAll() {
                        this.promptClearAll();
                    },

                    promptClearAll() {
                        let totalFilled = 0;
                        for (let i = 0; i < this.rows.length; i++) {
                            const rowValues = this.rows[i].values || {};
                            for (const fId in rowValues) {
                                const val = rowValues[fId];
                                if (val !== undefined && val !== null && String(val).trim() !== '') {
                                    totalFilled++;
                                }
                            }
                        }

                        this.confirmModalData = {
                            type: 'all',
                            title: 'Tüm Tabloyu Temizle',
                            subtitle: 'Tüm satır ve verilerin temizlenmesi',
                            fieldId: null,
                            fieldName: '',
                            filledCount: totalFilled,
                            rowCount: this.rows.length,
                            message: `Formdaki tüm satırlar silinecektir. Toplam <strong>${this.rows.length} satır</strong> ve <strong>${totalFilled} adet veri girişi</strong> temizlenecektir. Devam etmek istiyor musunuz?`,
                            confirmBtnText: 'Evet, Tümünü Temizle',
                            rowIndex: null,
                            rowNumber: null
                        };
                        this.showConfirmModal = true;
                    },

                    executeClearAll() {
                        this.saveHistory();
                        this.hasUnsavedChanges = true;
                        this.rows = [];
                        this.addRow(1);
                        this.calculateTotals();
                        this.showConfirmModal = false;
                        this.showToast('✓ Tüm satırlar temizlendi ve yeni bir satır açıldı.');
                    },

                    executeConfirm() {
                        if (this.confirmModalData.type === 'column') {
                            this.executeClearColumn(this.confirmModalData.fieldId);
                        } else if (this.confirmModalData.type === 'row') {
                            this.executeDeleteRow(this.confirmModalData.rowIndex);
                        } else if (this.confirmModalData.type === 'all') {
                            this.executeClearAll();
                        }
                    },

                    moveRowUp(rowOrIndex) {
                        let index = this.getRowIndex(rowOrIndex);
                        if (index > 0) {
                            this.saveHistory();
                            const row = this.rows.splice(index, 1)[0];
                            this.rows.splice(index - 1, 0, row);
                            this.updateRowMaps();
                        }
                    },

                    moveRowDown(rowOrIndex) {
                        let index = this.getRowIndex(rowOrIndex);
                        if (index < this.rows.length - 1) {
                            this.saveHistory();
                            const row = this.rows.splice(index, 1)[0];
                            this.rows.splice(index + 1, 0, row);
                            this.updateRowMaps();
                        }
                    },

                    moveRowTo(rowOrIndex, targetValue) {
                        let currentIndex = this.getRowIndex(rowOrIndex);
                        let targetIndex = parseInt(targetValue) - 1;
                        if (isNaN(targetIndex)) {
                            if (event && event.target) event.target.value = currentIndex + 1;
                            return;
                        }
                        if (targetIndex < 0) targetIndex = 0;
                        if (targetIndex >= this.rows.length) targetIndex = this.rows.length - 1;
                        if (targetIndex === currentIndex) {
                            if (event && event.target) event.target.value = currentIndex + 1;
                            return;
                        }
                        this.saveHistory();
                        const row = this.rows.splice(currentIndex, 1)[0];
                        this.rows.splice(targetIndex, 0, row);
                        this.updateRowMaps();
                    },

                    hasRealUserData() {
                        if (!this.rows || this.rows.length === 0) return false;
                        for (let r of this.rows) {
                            if (!r.values) continue;
                            for (let f of this.fields) {
                                if (f.type === 'auto_user') continue;
                                if (this.partitionFieldId && this.partitionValue && f.id == this.partitionFieldId) continue;
                                if (f.type === 'year') continue;
                                const v = r.values[f.id];
                                if (v !== null && v !== undefined && String(v).trim() !== '') {
                                    return true;
                                }
                            }
                        }
                        return false;
                    },

                    submitForm(actionType) {
                        if (this.isSubmitting) return;

                        // Kullanıcı hiçbir gerçek veri girmemişse (sadece boş şablon satırları varsa) engelle
                        if (!this.hasRealUserData()) {
                            this.isSubmitting = false;
                            this.submittingAction = null;
                            this.showToast('Lütfen kaydetmeden veya onaya göndermeden önce en az bir satır veri giriniz.', 'warning');
                            return;
                        }

                        // 1. Onaya Gönderiliyorsa (action === 'submit') bağlı master_data eşleşme ve zorunlu alan kontrolü yap:
                        if (actionType === 'submit') {
                            let firstMissing = null;
                            const rawRows = (typeof Alpine !== 'undefined' && Alpine.raw) ? Alpine.raw(this.rows) : this.rows;
                            const totalRowsCount = rawRows.length;
                            for (let rIdx = 0; rIdx < totalRowsCount; rIdx++) {
                                const row = (typeof Alpine !== 'undefined' && Alpine.raw) ? Alpine.raw(rawRows[rIdx]) : rawRows[rIdx];
                                const rowNum = rIdx + 1;

                                // Satır tamamen boşsa ve tabloda başka satırlar varsa bu satırı atla
                                const hasData = Object.values(row.values || {}).some(v => v !== null && v !== undefined && String(v).trim() !== '');
                                if (!hasData && totalRowsCount > 1) {
                                    continue;
                                }

                                for (let fIdx = 0; fIdx < this.fields.length; fIdx++) {
                                    const field = this.fields[fIdx];

                                    // Hesaplanmış alan veya pasif alan ise kullanıcı dolduramaz, atla
                                    if (this.isFieldCalculated(field, row) || this.isFieldDisabled(field, row)) {
                                        continue;
                                    }

                                    // İzin verilen liste / format / bağlı alan tutarlılık kontrolü (zorunlu olsun ya da olmasın)
                                    const issue = this.getFieldValidationIssue(row, field);
                                    if (issue) {
                                        firstMissing = {
                                            rIndex: rIdx,
                                            rowNum: rowNum,
                                            label: field.label || field.name,
                                            fieldId: field.id,
                                            message: `Satır ${rowNum}: ${issue.message}`
                                        };
                                        break;
                                    }

                                    // Bağlı master_data alanı seçili üst değere göre pasifse zorunlu kontrolünü atla
                                    if (field.type === 'master_data' && this.isMasterDataDisabled(row, field)) {
                                        continue;
                                    }

                                    // Bu alan bu satır için zorunlu mu?
                                    if (this.isFieldRequired(field, row)) {
                                        const val = row.values ? row.values[field.id] : null;
                                        const trimmedVal = (val !== null && val !== undefined) ? String(val).trim() : '';
                                        const isBlank = trimmedVal === '' || (field.type === 'number' && trimmedVal === '-');

                                        if (isBlank) {
                                            firstMissing = {
                                                rIndex: rIdx,
                                                rowNum: rowNum,
                                                label: field.label || field.name,
                                                fieldId: field.id,
                                                message: `Satır ${rowNum}: [${field.label || field.name}] alanı zorunludur ve boş bırakılamaz.`
                                            };
                                            break; // İlk eksiği bulduk
                                        }
                                    }
                                }

                                if (firstMissing) break; // İlk eksik satırı bulunca döngüden çık
                            }

                            if (firstMissing) {
                                this.isSubmitting = false;
                                this.submittingAction = null;

                                if (firstMissing.message) {
                                    this.showToast(firstMissing.message, 6000, 'warning');
                                }

                                // Eğer aktif filtre varsa ve hedef satır gizlenmiş olabilirse, filtreyi temizle
                                let hasActiveFilters = false;
                                for (const fId in this.filters) {
                                    if (this.filters[fId] && this.filters[fId].length > 0) {
                                        hasActiveFilters = true;
                                        break;
                                    }
                                }
                                if (hasActiveFilters) {
                                    this.filters = {};
                                }

                                this.scrollToRowIndex(firstMissing.rIndex);

                                this.$nextTick(() => {
                                    requestAnimationFrame(() => {
                                        const targetId = `cell_${firstMissing.rIndex}_${firstMissing.fieldId}`;
                                        const targetEl = document.getElementById(targetId);

                                        if (targetEl) {
                                            const sc = this.$refs.tableContainer;
                                            if (sc) {
                                                this._suppressVirtualScrollUntil = performance.now() + 450;
                                                const scRect = sc.getBoundingClientRect();
                                                const elRect = targetEl.getBoundingClientRect();
                                                sc.scrollLeft = Math.max(0, sc.scrollLeft + (elRect.left - scRect.left) - (scRect.width / 2) + (elRect.width / 2));
                                                sc.scrollTop = Math.max(0, sc.scrollTop + (elRect.top - scRect.top) - (scRect.height / 2) + (elRect.height / 2));
                                            } else {
                                                targetEl.scrollIntoView({ behavior: 'auto', block: 'center', inline: 'center' });
                                            }

                                            setTimeout(() => {
                                                try {
                                                    targetEl.focus({ preventScroll: true });
                                                } catch (e) {
                                                    targetEl.focus();
                                                }

                                                const isSelect = targetEl.tagName === 'SELECT';
                                                const validationMsg = firstMissing.message
                                                    || (isSelect
                                                        ? `Lütfen bu alanı seçiniz (${firstMissing.label})`
                                                        : `Lütfen bu alanı doldurunuz (${firstMissing.label})`);

                                                // Tarayıcının yerel doğrulama baloncuğunu göster (button üzerinde desteklenmezse hata verme)
                                                try {
                                                    if (typeof targetEl.setCustomValidity === 'function') {
                                                        targetEl.setCustomValidity(validationMsg);
                                                        targetEl.reportValidity();
                                                    }
                                                } catch (e) { }

                                                // Görsel dikkat çekici kırmızı ring ve sınır efekti
                                                targetEl.classList.add('ring-2', 'ring-red-500', 'border-red-500');

                                                const clearValidation = () => {
                                                    try {
                                                        if (typeof targetEl.setCustomValidity === 'function') {
                                                            targetEl.setCustomValidity('');
                                                        }
                                                    } catch (e) { }
                                                    targetEl.classList.remove('ring-2', 'ring-red-500', 'border-red-500');
                                                    targetEl.removeEventListener('input', clearValidation);
                                                    targetEl.removeEventListener('change', clearValidation);
                                                    targetEl.removeEventListener('blur', clearValidation);
                                                };

                                                targetEl.addEventListener('input', clearValidation);
                                                targetEl.addEventListener('change', clearValidation);
                                                targetEl.addEventListener('blur', clearValidation);
                                            }, 50);
                                        }
                                    });
                                });

                                return;
                            }
                        }

                        // 2. Taslak veya Onay için formu gönder
                        this.isSubmitting = true;
                        this.submittingAction = actionType;
                        document.body.classList.add('cursor-wait');

                        // Alpine'daki tüm satırların değerler objesini JSON olarak hazırla
                        const rowsData = this.rows.map(r => r.values);

                        const actionInput = document.getElementById('form_action_input');
                        const rowsJsonInput = document.getElementById('form_rows_json_input');
                        const rowMetaJsonInput = document.getElementById('form_row_meta_json_input');
                        const entryIdInput = document.getElementById('form_entry_id_input');
                        const form = document.getElementById('entry-form');

                        if (actionInput) actionInput.value = actionType;
                        if (rowsJsonInput) rowsJsonInput.value = JSON.stringify(rowsData);
                        if (rowMetaJsonInput) rowMetaJsonInput.value = this.isMasterMerge ? JSON.stringify(this.serializeRowMeta()) : '';
                        if (entryIdInput && this.entryId) entryIdInput.value = this.entryId;

                        // Eğer önceden otomatik kayıtla bir taslak oluştuysa, formun action ve methodunu PUT olarak güncelle
                        if (this.entryId && this.saveUrl && form) {
                            form.action = this.saveUrl;
                            let methodInput = form.querySelector('input[name="_method"]');
                            if (!methodInput) {
                                methodInput = document.createElement('input');
                                methodInput.type = 'hidden';
                                methodInput.name = '_method';
                                methodInput.value = 'PUT';
                                form.appendChild(methodInput);
                            }
                        }

                        if (form) {
                            HTMLFormElement.prototype.submit.call(form);
                        }
                    },

                    async saveDraftAjax(isSilent = true, callback = null) {
                        if (this.isAutoSaving || this.isSubmitting) {
                            if (typeof callback === 'function') callback(null, { skipped: true });
                            return;
                        }
                        if (this.isUploading) {
                            if (typeof callback === 'function') callback(null, { skipped: true });
                            return;
                        }
                        if (!this.rows || this.rows.length === 0) {
                            if (typeof callback === 'function') callback(null, { skipped: true });
                            return;
                        }

                        // Tabloda en az bir hücrede kullanıcının girdiği gerçek veri var mı kontrol et (kilitli bölüm ve otomatik alanlar hariç)
                        if (!this.hasRealUserData()) {
                            this.isAutoSaving = false;
                            if (!isSilent) {
                                this.showToast('Lütfen kaydetmeden önce en az bir satır veri giriniz.', 'warning');
                            }
                            if (typeof callback === 'function') callback(null, { skipped: true });
                            return;
                        }

                        if (!isSilent) {
                            document.body.classList.add('cursor-wait');
                        }
                        this.isAutoSaving = true;
                        this.autoSaveStatus = 'saving';

                        try {
                            const rowsData = this.rows.map(r => r.values);
                            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                            const payload = {
                                entry_date: '{{ $date }}',
                                action: 'draft',
                                rows_json: JSON.stringify(rowsData),
                                row_meta_json: this.isMasterMerge ? JSON.stringify(this.serializeRowMeta()) : '',
                                title: this.isMasterMerge ? this.masterTitle : '',
                                partition_value: this.partitionValue || '',
                                _token: token
                            };

                            const headers = {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': token
                            };

                            if (this.isEditMode && this.entryId) {
                                payload._method = 'PUT';
                                headers['X-HTTP-METHOD-OVERRIDE'] = 'PUT';
                            }

                            const response = await fetch(this.saveUrl, {
                                method: 'POST',
                                headers: headers,
                                body: JSON.stringify(payload)
                            });

                            const data = await response.json();

                            if (response.ok && data.success) {
                                this.autoSaveStatus = 'saved';
                                this.autoSaveLastTime = data.saved_at || new Date().toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' });
                                this.hasUnsavedChanges = false;

                                // Eğer create modundaysak sunucudan gelen entry_id ile edit moduna geç ve URL'yi güncelle
                                if (!this.isEditMode && data.entry_id) {
                                    this.entryId = data.entry_id;
                                    this.isEditMode = true;
                                    if (data.update_url) this.saveUrl = data.update_url;
                                    if (data.edit_url) {
                                        window.history.replaceState({ entry_id: data.entry_id }, '', data.edit_url);
                                    }

                                    // Form DOM elemanını da güncelle (Böylece kullanıcı Onaya Gönder'e bastığında yeni kopya değil, bu taslak güncellenir)
                                    const formEl = document.getElementById('entry-form');
                                    if (formEl) {
                                        if (data.update_url) formEl.action = data.update_url;
                                        let methodInput = formEl.querySelector('input[name="_method"]');
                                        if (!methodInput) {
                                            methodInput = document.createElement('input');
                                            methodInput.type = 'hidden';
                                            methodInput.name = '_method';
                                            methodInput.value = 'PUT';
                                            formEl.appendChild(methodInput);
                                        }
                                    }
                                    const idInput = document.getElementById('form_entry_id_input');
                                    if (idInput) idInput.value = data.entry_id;
                                }

                                if (!isSilent) {
                                    this.showToast('✓ ' + (data.message || 'Taslak başarıyla kaydedildi.'));
                                }
                                if (typeof callback === 'function') callback(null, data);
                            } else {
                                this.autoSaveStatus = 'error';
                                if (!isSilent) {
                                    this.showToast('⚠️ Taslak kaydedilemedi: ' + (data.message || 'Bilinmeyen hata'), 'error');
                                }
                                if (typeof callback === 'function') callback(new Error(data.message || 'Hata'));
                            }
                        } catch (err) {
                            console.error('AutoSave draft error:', err);
                            this.autoSaveStatus = 'error';
                            if (typeof callback === 'function') callback(err);
                        } finally {
                            this.isAutoSaving = false;
                            if (!isSilent) {
                                document.body.classList.remove('cursor-wait');
                            }
                            setTimeout(() => {
                                if (this.autoSaveStatus === 'saved' && !this.hasUnsavedChanges) {
                                    this.autoSaveStatus = 'idle';
                                }
                            }, 5000);
                        }
                    },

                    isFieldDisabled(field, rowOrIndex) {
                        if (!field) return false;
                        // 1. Şablondan doğrudan pasif/girişe kapalı yapılmış alan
                        if (field.is_disabled) return true;

                        // 2. Koşullu pasif alan
                        if (!field.is_disabled_on_condition) return false;
                        if (!field.condition_field_id) return false;

                        let row = this.getRow(rowOrIndex);
                        let targetVal = null;

                        // Parçalı formda kriter alanıysa ve partitionValue varsa
                        if (this.partitionFieldId && String(field.condition_field_id) === String(this.partitionFieldId) && this.partitionValue) {
                            targetVal = this.partitionValue;
                        } else if (row && row.values && row.values[field.condition_field_id] !== undefined && row.values[field.condition_field_id] !== null) {
                            targetVal = row.values[field.condition_field_id];
                        }

                        if (!targetVal || String(targetVal).trim() === '') return false;
                        let targetValStr = String(targetVal).trim().toLowerCase();

                        // Belirtilen pasif değerler listesi varsa
                        if (field.disabled_condition_value) {
                            if (!field._parsedDisabledConditions) {
                                field._parsedDisabledConditions = String(field.disabled_condition_value)
                                    .split(',')
                                    .map(s => s.trim().toLowerCase());
                            }
                            return field._parsedDisabledConditions.includes(targetValStr);
                        }

                        // Yedek (Fallback): disabled_condition_value boşsa ama is_disabled_on_condition açıksa,
                        // zorunlu olan condition_value dışındaki tüm değerlerde pasiftir
                        if (field.condition_value) {
                            if (!field._parsedConditions) {
                                field._parsedConditions = String(field.condition_value)
                                    .split(',')
                                    .map(s => s.trim().toLowerCase());
                            }
                            return !field._parsedConditions.includes(targetValStr);
                        }

                        return false;
                    },

                    isFieldRequired(field, rowOrIndex) {
                        if (this.isFieldDisabled(field, rowOrIndex)) {
                            return false;
                        }

                        if (field.type === 'master_data') {
                            let status = this.getMasterDataStatus(rowOrIndex, field);
                            if (status.isDisabled) {
                                return false;
                            }
                        }

                        if (field.is_required) return true;
                        if (field.condition_field_id && field.condition_value) {
                            if (!field._parsedConditions) {
                                field._parsedConditions = field.condition_value.split(',').map(s => s.trim().toLowerCase());
                            }
                            let row = this.getRow(rowOrIndex);
                            let targetVal = (this.partitionFieldId && String(field.condition_field_id) === String(this.partitionFieldId) && this.partitionValue)
                                ? this.partitionValue
                                : (row && row.values ? row.values[field.condition_field_id] : null);
                            if (targetVal) {
                                return field._parsedConditions.includes(String(targetVal).trim().toLowerCase());
                            }
                        }
                        return false;
                    },

                    isFieldCalculated(field, rowOrIndex) {
                        if (!field.is_calculated) return false;
                        if (field.calc_condition_field_id && field.calc_condition_value) {
                            if (!field._parsedCalcConditions) {
                                field._parsedCalcConditions = field.calc_condition_value.split(',').map(s => s.trim().toLowerCase());
                            }
                            let row = this.getRow(rowOrIndex);
                            let val = row && row.values ? row.values[field.calc_condition_field_id] : null;
                            if (val) {
                                return field._parsedCalcConditions.includes(String(val).toLowerCase());
                            }
                            return false;
                        }
                        return true;
                    },

                    getMasterDataOptions(rowOrIndex, field) {
                        if (!field.master_data_type_id) return [];
                        let typeId = field.master_data_type_id;
                        let typeObj = this.masterDataTree[typeId];
                        if (!typeObj) return [];

                        let row = this.getRow(rowOrIndex);
                        let parentKey = '';

                        // Cascading kontrolü: Bu tipin parent'ı var mı?
                        if (typeObj.parent_id) {
                            let parentField = parentFieldByMasterType.get(String(typeObj.parent_id)) || null;
                            if (parentField) {
                                parentKey = row && row.values ? (row.values[parentField.id] || '') : '';
                                if (!parentKey) return [];
                            }
                        }

                        let cacheKey = field.id + '_' + parentKey;
                        if (masterDataOptionsCache.has(cacheKey)) return masterDataOptionsCache.get(cacheKey);

                        // Listenin kategori moduna göre sıralı olduğundan emin ol
                        this.sortMasterDataTypeItems(typeObj);

                        let items = typeObj.items || [];

                        if (typeObj.parent_id && parentKey) {
                            let parentTypeObj = this.masterDataTree[typeObj.parent_id];
                            let selectedParentItem = parentTypeObj && parentTypeObj.items ? parentTypeObj.items.find(i => i.name === parentKey) : null;

                            if (selectedParentItem) {
                                items = items.filter(i => i.parent_id == selectedParentItem.id);
                            } else {
                                masterDataOptionsCache.set(cacheKey, []);
                                masterDataLowerSetCache.set(cacheKey, new Set());
                                return [];
                            }
                        }

                        // Kullanıcı / Grup Yetkisine Göre Filtreleme:
                        if (field.filter_by_user_group && !this.currentUserScope.is_admin) {
                            let allowedNames = (this.currentUserScope.allowed_user_names || []).map(n => (n || '').toLowerCase().trim());
                            let allowedIds = this.currentUserScope.allowed_user_ids || [];

                            items = items.filter(i => {
                                // 1. user_id eşleşmesi
                                if (i.user_id && allowedIds.includes(i.user_id)) {
                                    return true;
                                }
                                // 2. İsim eşleşmesi (büyük/küçük harf duyarsız)
                                let itemName = (i.name || '').toLowerCase().trim();
                                return allowedNames.some(allowedName => itemName === allowedName || itemName.includes(allowedName) || allowedName.includes(itemName));
                            });
                        }

                        masterDataOptionsCache.set(cacheKey, items);
                        const lowerSet = new Set();
                        for (let i = 0; i < items.length; i++) {
                            lowerSet.add(this.toLocaleLower(String(items[i].name || '').trim()));
                        }
                        masterDataLowerSetCache.set(cacheKey, lowerSet);
                        return items;
                    },

                    getMasterDataStatus(rowOrIndex, field) {
                        if (!field.master_data_type_id) {
                            return { hasParent: false, isParentSelected: false, parentLabel: '', optionsCount: 0, isDisabled: false, placeholder: 'Seçiniz...' };
                        }
                        let typeId = field.master_data_type_id;
                        let typeObj = this.masterDataTree ? this.masterDataTree[typeId] : null;
                        if (!typeObj) {
                            return { hasParent: false, isParentSelected: false, parentLabel: '', optionsCount: 0, isDisabled: true, placeholder: '-- Tanımlı Veri Yok --' };
                        }

                        let hasParent = !!typeObj.parent_id;
                        let isParentSelected = false;
                        let parentLabel = '';
                        let row = this.getRow(rowOrIndex);

                        if (hasParent) {
                            let parentField = parentFieldByMasterType.get(String(typeObj.parent_id)) || null;
                            if (parentField) {
                                parentLabel = parentField.label || '{{ __('Üst Kategori') }}';
                                let selectedParentName = row && row.values ? row.values[parentField.id] : '';
                                if (selectedParentName && String(selectedParentName).trim() !== '') {
                                    isParentSelected = true;
                                }
                            } else {
                                hasParent = false;
                            }
                        }

                        let isDisabled = false;
                        let placeholder = '{{ __('Seçiniz...') }}';

                        if (hasParent && !isParentSelected) {
                            isDisabled = true;
                            placeholder = '-- {{ __('Önce') }} ' + parentLabel + ' {{ __('Seçiniz') }} --';
                        } else {
                            let options = this.getMasterDataOptions(rowOrIndex, field);
                            let optionsCount = options ? options.length : 0;
                            if (optionsCount === 0) {
                                isDisabled = true;
                                placeholder = '{{ __('-- Tanımlı Veri Yok --') }}';
                            }
                        }

                        return {
                            hasParent: hasParent,
                            isParentSelected: isParentSelected,
                            parentLabel: parentLabel,
                            isDisabled: isDisabled,
                            placeholder: placeholder
                        };
                    },

                    isMasterDataDisabled(rowOrIndex, field) {
                        return this.getMasterDataStatus(rowOrIndex, field).isDisabled;
                    },

                    getMasterDataPlaceholder(rowOrIndex, field) {
                        return this.getMasterDataStatus(rowOrIndex, field).placeholder;
                    },

                    getMasterDataParentMismatch(rowOrIndex, field) {
                        if (!field || field.type !== 'master_data' || !field.master_data_type_id) return null;
                        if (this.isFieldDisabled(field, rowOrIndex) || this.isFieldCalculated(field, rowOrIndex)) return null;

                        const row = this.getRow(rowOrIndex);
                        const val = row && row.values ? row.values[field.id] : '';
                        const valStr = val !== undefined && val !== null ? String(val).trim() : '';
                        if (!valStr) return null;

                        const typeObj = this.masterDataTree ? this.masterDataTree[field.master_data_type_id] : null;
                        if (!typeObj || !typeObj.parent_id) return null;

                        const parentField = parentFieldByMasterType.get(String(typeObj.parent_id)) || null;
                        if (!parentField) return null;

                        let parentVal = row && row.values ? (row.values[parentField.id] || '') : '';
                        if (!parentVal && this.partitionFieldId && parentField.id == this.partitionFieldId && this.partitionValue) {
                            parentVal = this.partitionValue;
                        }
                        const parentStr = String(parentVal || '').trim();
                        if (!parentStr) {
                            return {
                                message: `[${field.label}] değeri (${valStr}) için önce [${parentField.label}] seçilmelidir.`
                            };
                        }

                        const cacheKey = field.id + '_' + parentStr;
                        if (!masterDataLowerSetCache.has(cacheKey)) {
                            this.getMasterDataOptions(rowOrIndex, field);
                        }
                        const lowerSet = masterDataLowerSetCache.get(cacheKey);
                        const valLower = this.toLocaleLower(valStr);
                        const isAllowed = lowerSet ? lowerSet.has(valLower) : false;
                        if (!isAllowed) {
                            return {
                                message: `[${field.label}] değeri (${valStr}), seçili [${parentField.label}] (${parentStr}) ile eşleşmemektedir.`
                            };
                        }
                        return null;
                    },

                    matchCascadingMasterDataValue(field, row, rawVal) {
                        const valStr = String(rawVal || '').trim();
                        if (!valStr) return { matched: '' };

                        const typeObj = this.masterDataTree ? this.masterDataTree[field.master_data_type_id] : null;
                        if (!typeObj || !typeObj.parent_id) return { matched: null, reason: 'Geçersiz tanım' };

                        const parentField = parentFieldByMasterType.get(String(typeObj.parent_id)) || null;
                        if (!parentField) return { matched: null, reason: 'Üst alan bulunamadı' };

                        let parentVal = row && row.values ? (row.values[parentField.id] || '') : '';
                        if (!parentVal && this.partitionFieldId && parentField.id == this.partitionFieldId && this.partitionValue) {
                            parentVal = this.partitionValue;
                        }
                        const parentStr = String(parentVal || '').trim();
                        if (!parentStr) {
                            return { matched: null, reason: `Önce [${parentField.label}] seçilmeli` };
                        }

                        const parentTypeObj = this.masterDataTree[typeObj.parent_id];
                        const parentLower = this.toLocaleLower(parentStr);
                        const parentItem = parentTypeObj && parentTypeObj.items
                            ? parentTypeObj.items.find(i => this.toLocaleLower(String(i.name || '').trim()) === parentLower)
                            : null;

                        if (!parentItem) {
                            return { matched: null, reason: `[${parentField.label}] değeri (${parentStr}) eşleşmedi` };
                        }

                        const cacheKey = `${field.id}_${parentItem.id}`;
                        let map = cascadingLookupCache.get(cacheKey);
                        if (!map) {
                            map = new Map();
                            (typeObj.items || []).forEach(item => {
                                if (item.parent_id != parentItem.id) return;
                                const itemName = String(item.name || '').trim();
                                map.set(this.toLocaleLower(itemName), itemName);
                                map.set(this.normalizeSearch(itemName), itemName);
                                if (itemName.includes(',')) {
                                    const dotName = itemName.replace(',', '.');
                                    map.set(this.toLocaleLower(dotName), itemName);
                                    map.set(this.normalizeSearch(dotName), itemName);
                                }
                                if (itemName.includes('.')) {
                                    const commaName = itemName.replace('.', ',');
                                    map.set(this.toLocaleLower(commaName), itemName);
                                    map.set(this.normalizeSearch(commaName), itemName);
                                }
                                this.registerNumericVariants(map, itemName, itemName);
                            });
                            cascadingLookupCache.set(cacheKey, map);
                        }

                        const matchedChild = this.matchPoolValue(map, valStr);
                        if (matchedChild !== null) return { matched: matchedChild };

                        return {
                            matched: null,
                            reason: `[${parentItem.name}] ile eşleşmiyor`
                        };
                    },

                    setClearedMismatch(rowOrIndex, fieldId, reason) {
                        const row = this.getRow(rowOrIndex);
                        if (!row || !fieldId) return;
                        if (!row._clearedMismatches) row._clearedMismatches = {};
                        row._clearedMismatches[String(fieldId)] = reason || 'Üst değerle eşleşmediği için boş bırakıldı.';
                    },

                    clearClearedMismatch(rowOrIndex, fieldId) {
                        const row = this.getRow(rowOrIndex);
                        if (!row || !row._clearedMismatches || !fieldId) return;
                        delete row._clearedMismatches[String(fieldId)];
                    },

                    getClearedMismatch(rowOrIndex, fieldId) {
                        const row = this.getRow(rowOrIndex);
                        if (!row || !row._clearedMismatches || !fieldId) return null;
                        return row._clearedMismatches[String(fieldId)] || null;
                    },

                    getUserListOptions(rowOrIndex, field) {
                        if (!this.cachedUserLists) this.cachedUserLists = {};
                        if (this.cachedUserLists[field.id]) return this.cachedUserLists[field.id];

                        let list = this.usersList || [];

                        // 1. Listeden muaf (hariç) tutulan kullanıcıları filtrele
                        let excludedIds = [];
                        if (field.options) {
                            try {
                                let opts = typeof field.options === 'string' ? JSON.parse(field.options) : field.options;
                                if (opts && opts.excluded_user_ids && Array.isArray(opts.excluded_user_ids)) {
                                    excludedIds = opts.excluded_user_ids.map(id => parseInt(id));
                                }
                            } catch (e) { }
                        }
                        if (excludedIds.length > 0) {
                            list = list.filter(u => !excludedIds.includes(parseInt(u.id)));
                        }

                        // 2. Kullanıcı / Grup Yetkisine Göre Filtreleme:
                        if (field.filter_by_user_group && !this.currentUserScope.is_admin) {
                            let allowedIds = (this.currentUserScope.allowed_user_ids || []).map(id => parseInt(id));
                            let allowedNames = (this.currentUserScope.allowed_user_names || []).map(n => this.toLocaleLower(n));

                            list = list.filter(u => {
                                if (u.id && allowedIds.includes(parseInt(u.id))) {
                                    return true;
                                }
                                let uName = this.toLocaleLower(u.name);
                                return allowedNames.some(a => uName === a || uName.includes(a) || a.includes(uName));
                            });
                        }

                        this.cachedUserLists[field.id] = list;
                        return list;
                    },

                    getYearOptions(field) {
                        const currentYear = new Date().getFullYear();
                        let opts = null;
                        if (field.options) {
                            try {
                                opts = typeof field.options === 'string' ? JSON.parse(field.options) : field.options;
                            } catch (e) { }
                        }
                        opts = opts || {};

                        let rawYears = [];
                        if (opts.year_mode === 'custom' && opts.year_custom_list) {
                            rawYears = opts.year_custom_list.split(',').map(y => parseInt(y.trim())).filter(y => !isNaN(y));
                        } else {
                            const past = parseInt(opts.year_past !== undefined ? opts.year_past : 1);
                            const future = parseInt(opts.year_future !== undefined ? opts.year_future : 2);
                            for (let y = currentYear - past; y <= currentYear + future; y++) {
                                rawYears.push(y);
                            }
                        }

                        // Sırala (Küçükten büyüğe)
                        rawYears = [...new Set(rawYears)].sort((a, b) => a - b);

                        return rawYears.map(y => {
                            let label = String(y);
                            if (y === currentYear + 1) {
                                label += ' (Hedef Yılı)';
                            } else if (y === currentYear) {
                                label += ' (Bu Yıl)';
                            }
                            return { value: String(y), label: label };
                        });
                    },

                    getDefaultYear(field) {
                        const currentYear = new Date().getFullYear();
                        let opts = null;
                        if (field.options) {
                            try {
                                opts = typeof field.options === 'string' ? JSON.parse(field.options) : field.options;
                            } catch (e) { }
                        }
                        opts = opts || {};

                        if (opts.year_default === 'empty') {
                            return '';
                        } else if (opts.year_default === 'current') {
                            return String(currentYear);
                        } else {
                            // Varsayılan: future_1 (Hedef Yılı: Mevcut Yıl + 1)
                            return String(currentYear + 1);
                        }
                    },

                    getAllowedYearInfo(field) {
                        if (!field || !field.id) return { set: new Set(), list: [] };
                        if (!this._allowedYearsCache) this._allowedYearsCache = {};
                        if (this._allowedYearsCache[field.id]) return this._allowedYearsCache[field.id];
                        const opts = this.getYearOptions(field) || [];
                        const list = opts.map(o => String(o.value));
                        const info = { set: new Set(list), list: list };
                        this._allowedYearsCache[field.id] = info;
                        return info;
                    },

                    matchYearValue(field, rawVal) {
                        const clean = this.cleanInvisibleChars(rawVal);
                        if (!clean) return '';
                        const m = clean.match(/^(\d{4})(?:\.0+)?(?:\s*\(.*\))?$/);
                        const cand = m ? m[1] : clean;
                        const info = this.getAllowedYearInfo(field);
                        if (info.list.length === 0) return cand;
                        return info.set.has(cand) ? cand : null;
                    },

                    normalizeDateValue(rawVal, allowExcelSerial = true) {
                        const clean = this.cleanInvisibleChars(rawVal);
                        if (!clean) return null;
                        if (/^\d{4,6}(\.\d+)?$/.test(clean)) {
                            if (!allowExcelSerial) return null;
                            const serial = parseFloat(clean);
                            if (serial >= 25569 && serial <= 73050) {
                                const utcDays = Math.floor(serial - 25569);
                                const dt = new Date(utcDays * 86400000);
                                if (!isNaN(dt.getTime())) {
                                    const y = dt.getUTCFullYear();
                                    const mo = String(dt.getUTCMonth() + 1).padStart(2, '0');
                                    const d = String(dt.getUTCDate()).padStart(2, '0');
                                    return `${y}-${mo}-${d}`;
                                }
                            }
                            return null;
                        }
                        let y = 0, mo = 0, d = 0;
                        let m = clean.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
                        if (m) {
                            y = parseInt(m[1], 10);
                            mo = parseInt(m[2], 10);
                            d = parseInt(m[3], 10);
                        } else {
                            m = clean.match(/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/);
                            if (!m) return null;
                            d = parseInt(m[1], 10);
                            mo = parseInt(m[2], 10);
                            y = parseInt(m[3], 10);
                        }
                        if (y < 1900 || y > 2200 || mo < 1 || mo > 12 || d < 1 || d > 31) return null;
                        const dt = new Date(y, mo - 1, d);
                        if (dt.getFullYear() !== y || dt.getMonth() !== mo - 1 || dt.getDate() !== d) return null;
                        return `${String(y).padStart(4, '0')}-${String(mo).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
                    },

                    getAllowedSelectLookup(field) {
                        if (!field || !field.id) return new Map();
                        if (!this._allowedSelectCache) this._allowedSelectCache = {};
                        if (this._allowedSelectCache[field.id]) return this._allowedSelectCache[field.id];
                        const map = new Map();
                        try {
                            const opts = typeof field.options === 'string' ? JSON.parse(field.options) : field.options;
                            if (Array.isArray(opts)) {
                                opts.forEach(o => {
                                    const raw = (typeof o === 'object' && o !== null) ? (o.value ?? o.name ?? o.id ?? '') : o;
                                    const oStr = this.cleanInvisibleChars(raw);
                                    if (oStr) {
                                        map.set(this.toLocaleLower(oStr), String(raw));
                                        map.set(this.normalizeSearch(oStr), String(raw));
                                        this.registerNumericVariants(map, oStr, String(raw));
                                    }
                                });
                            } else if (opts && typeof opts === 'object') {
                                for (const key in opts) {
                                    const keyStr = this.cleanInvisibleChars(key);
                                    const valStr = this.cleanInvisibleChars(opts[key]);
                                    if (valStr) {
                                        map.set(this.toLocaleLower(valStr), String(key));
                                        map.set(this.normalizeSearch(valStr), String(key));
                                        this.registerNumericVariants(map, valStr, String(key));
                                    }
                                    if (keyStr) {
                                        map.set(this.toLocaleLower(keyStr), String(key));
                                        map.set(this.normalizeSearch(keyStr), String(key));
                                        this.registerNumericVariants(map, keyStr, String(key));
                                    }
                                }
                            }
                        } catch (e) { }
                        this._allowedSelectCache[field.id] = map;
                        return map;
                    },

                    getAllowedMasterDataLookup(field) {
                        if (!field || !field.id || !field.master_data_type_id) return new Map();
                        if (!this._allowedMdCache) this._allowedMdCache = {};
                        if (this._allowedMdCache[field.id]) return this._allowedMdCache[field.id];
                        const map = new Map();
                        const typeObj = this.masterDataTree ? this.masterDataTree[field.master_data_type_id] : null;
                        if (typeObj && Array.isArray(typeObj.items)) {
                            typeObj.items.forEach(item => {
                                const itemName = String(item.name || '').trim();
                                if (!itemName) return;
                                map.set(this.toLocaleLower(itemName), itemName);
                                map.set(this.normalizeSearch(itemName), itemName);
                                if (itemName.includes(',')) {
                                    const dotName = itemName.replace(',', '.');
                                    map.set(this.toLocaleLower(dotName), itemName);
                                    map.set(this.normalizeSearch(dotName), itemName);
                                }
                                if (itemName.includes('.')) {
                                    const commaName = itemName.replace('.', ',');
                                    map.set(this.toLocaleLower(commaName), itemName);
                                    map.set(this.normalizeSearch(commaName), itemName);
                                }
                                this.registerNumericVariants(map, itemName, itemName);
                            });
                        }
                        this._allowedMdCache[field.id] = map;
                        return map;
                    },

                    getAllowedUserLookup(field) {
                        if (!field || !field.id) return new Map();
                        if (!this._allowedUserCache) this._allowedUserCache = {};
                        if (this._allowedUserCache[field.id]) return this._allowedUserCache[field.id];
                        const map = new Map();
                        const allowedList = this.getUserListOptions(null, field) || [];
                        allowedList.forEach(u => {
                            if (u && u.name) {
                                const cleanName = String(u.name).trim();
                                map.set(this.toLocaleLower(cleanName), cleanName);
                                map.set(this.normalizeSearch(cleanName), cleanName);
                                if (u.email) {
                                    const cleanMail = String(u.email).trim();
                                    map.set(this.toLocaleLower(cleanMail), cleanName);
                                    map.set(this.normalizeSearch(cleanMail), cleanName);
                                }
                            }
                        });
                        this._allowedUserCache[field.id] = map;
                        return map;
                    },

                    getFieldValidationIssue(rowOrIndex, field) {
                        if (!field) return null;
                        const row = this.getRow(rowOrIndex);
                        if (!row || !row.values) return null;
                        if (this.isFieldDisabled(field, row) || this.isFieldCalculated(field, row)) return null;

                        const rawVal = row.values[field.id];
                        if (rawVal === null || rawVal === undefined) return null;
                        const val = String(rawVal).trim();
                        if (val === '') return null;

                        const lbl = field.label || field.name || 'Alan';
                        if (field.type === 'year') {
                            const info = this.getAllowedYearInfo(field);
                            if (info.list.length > 0 && !info.set.has(val)) {
                                return {
                                    message: `[${lbl}] alanında geçersiz yıl (${val}) bulunmaktadır. İzin verilen yıllar: ${info.list.join(', ')}.`
                                };
                            }
                        } else if (field.type === 'select') {
                            const map = this.getAllowedSelectLookup(field);
                            if (map.size > 0 && this.matchPoolValue(map, val) === null) {
                                return {
                                    message: `[${lbl}] alanında geçersiz seçenek (${val}) bulunmaktadır.`
                                };
                            }
                        } else if (field.type === 'master_data' && field.master_data_type_id) {
                            const typeObj = this.masterDataTree ? this.masterDataTree[field.master_data_type_id] : null;
                            if (typeObj && typeObj.parent_id) {
                                return this.getMasterDataParentMismatch(row, field);
                            }
                            const map = this.getAllowedMasterDataLookup(field);
                            if (map.size > 0 && this.matchPoolValue(map, val) === null) {
                                return {
                                    message: `[${lbl}] alanında tanımlı olmayan değer (${val}) bulunmaktadır.`
                                };
                            }
                        } else if (field.type === 'user_list') {
                            const map = this.getAllowedUserLookup(field);
                            if (!map.has(this.toLocaleLower(val)) && !map.has(this.normalizeSearch(val))) {
                                return {
                                    message: `[${lbl}] alanında geçersiz veya hariç tutulmuş kullanıcı (${val}) bulunmaktadır.`
                                };
                            }
                        } else if (field.type === 'number') {
                            if (val !== '-') {
                                const compact = this.cleanInvisibleChars(val).replace(/\s+/g, '');
                                const validNumSyntax = /^-?(\d+(\.\d+)?|\d{1,3}(\.\d{3})+(,\d+)?|\d+,\d+|\d{1,3}(,\d{3})*\.\d+)$/.test(compact);
                                if (!validNumSyntax) {
                                    return {
                                        message: `[${lbl}] alanında geçersiz sayısal değer (${val}) bulunmaktadır.`
                                    };
                                }
                                const parsed = this.parseRawNumber(val);
                                if (!parsed || isNaN(parseFloat(parsed))) {
                                    return {
                                        message: `[${lbl}] alanında geçersiz sayısal değer (${val}) bulunmaktadır.`
                                    };
                                }
                            }
                        } else if (field.type === 'date') {
                            if (!this.normalizeDateValue(val, false)) {
                                return {
                                    message: `[${lbl}] alanında geçersiz tarih (${val}) bulunmaktadır.`
                                };
                            }
                        }

                        return null;
                    },

                    clearNewlyDisabledFields(rowOrIndex) {
                        const row = this.getRow(rowOrIndex);
                        if (!row || !row.values) return;
                        for (let i = 0; i < this.fields.length; i++) {
                            const f = this.fields[i];
                            if (f.is_disabled_on_condition && this.isFieldDisabled(f, row) && row.values[f.id] !== '') {
                                row.values[f.id] = '';
                                this.clearClearedMismatch(row, f.id);
                            }
                        }
                    },

                    handleMasterDataChange(rowOrIndex, fieldId) {
                        let changedField = this.fields.find(f => f.id == fieldId);
                        if (changedField && changedField.type === 'master_data') {
                            let typeId = changedField.master_data_type_id;
                            let childFields = this.fields.filter(f => f.type === 'master_data' && this.masterDataTree[f.master_data_type_id] && this.masterDataTree[f.master_data_type_id].parent_id == typeId);

                            let row = this.getRow(rowOrIndex);
                            childFields.forEach(cf => {
                                if (row && row.values) {
                                    row.values[cf.id] = '';
                                    this.handleMasterDataChange(row, cf.id);
                                }
                            });
                            this.clearNewlyDisabledFields(row);
                        }
                    },

                    clearSelect(rowOrIndex, fieldId, field) {
                        let row = this.getRow(rowOrIndex);
                        if (!row || !row.values) return;

                        row.values[fieldId] = '';
                        this.clearClearedMismatch(row, fieldId);
                        this.hasUnsavedChanges = true;

                        if (field && field.type === 'master_data') {
                            this.handleMasterDataChange(row, fieldId);
                        }
                        this.clearNewlyDisabledFields(row);

                        this.recalculateRow(row);
                        this.scheduleTotalsUpdate();
                    },

                    getSelectOptions(field) {
                        if (!field) return [];
                        let opts = field.options;
                        if (typeof opts === 'string') {
                            try { opts = JSON.parse(opts); } catch (e) { opts = []; }
                        }
                        if (!Array.isArray(opts)) return [];
                        return opts.map((opt, idx) => {
                            if (typeof opt === 'object' && opt !== null) {
                                return { id: opt.id || opt.value || opt.name || idx, name: opt.name || opt.label || opt.value || '' };
                            }
                            return { id: opt, name: String(opt) };
                        });
                    },

                    getDropdownOptionLabel(opt) {
                        if (typeof opt === 'object' && opt !== null) {
                            return opt.name ?? opt.label ?? opt.value ?? '';
                        }
                        return String(opt);
                    },

                    isDropdownOptionSelected(opt) {
                        if (!this.activeDropdown.row || !this.activeDropdown.field) return false;
                        const currentVal = this.activeDropdown.row.values ? this.activeDropdown.row.values[this.activeDropdown.field.id] : null;
                        const optVal = typeof opt === 'object' && opt !== null ? (opt.name ?? opt.value ?? '') : String(opt);
                        return String(currentVal || '') === String(optVal || '');
                    },

                    openSearchableDropdown(event, rowOrIndex, field, rowIndex) {
                        if (this.isFieldDisabled(field, rowOrIndex)) return;
                        if (field.type === 'master_data' && this.isMasterDataDisabled(rowOrIndex, field)) return;

                        const row = this.getRow(rowOrIndex);
                        const triggerEl = event.currentTarget || event.target;
                        const rect = triggerEl.getBoundingClientRect();

                        const spaceBelow = window.innerHeight - rect.bottom;
                        const openUpward = spaceBelow < 280 && rect.top > 280;

                        let targetLeft = rect.left;
                        const targetWidth = Math.max(300, rect.width);
                        if (targetLeft + targetWidth > window.innerWidth - 16) {
                            targetLeft = Math.max(16, window.innerWidth - targetWidth - 16);
                        }

                        this.activeDropdown.isOpen = true;
                        this.activeDropdown.rowIndex = rowIndex;
                        this.activeDropdown.row = row;
                        this.activeDropdown.field = field;
                        this.activeDropdown.search = '';
                        this.activeDropdown.highlightedIndex = 0;
                        this.activeDropdown.top = openUpward ? rect.top : rect.bottom;
                        this.activeDropdown.left = targetLeft;
                        this.activeDropdown.width = targetWidth;
                        this.activeDropdown.openUpward = openUpward;
                        this.activeDropdown.triggerEl = triggerEl;

                        const currentVal = row && row.values ? row.values[field.id] : null;
                        if (currentVal) {
                            const raw = this.getActiveDropdownRawOptions();
                            const foundIdx = raw.findIndex(opt => {
                                const v = typeof opt === 'object' && opt !== null ? (opt.name ?? opt.value ?? '') : String(opt);
                                return String(v) === String(currentVal);
                            });
                            if (foundIdx >= 0) {
                                this.activeDropdown.highlightedIndex = Math.min(foundIdx, 99);
                            }
                        }

                        this.$nextTick(() => {
                            if (this.$refs.searchableDropdownInput) {
                                this.$refs.searchableDropdownInput.focus();
                                this.$refs.searchableDropdownInput.select();
                            }
                            const itemEl = document.getElementById('dropdown_opt_' + this.activeDropdown.highlightedIndex);
                            if (itemEl && this.$refs.dropdownItemsList) {
                                itemEl.scrollIntoView({ block: 'nearest' });
                            }
                        });
                    },

                    closeSearchableDropdown() {
                        this.activeDropdown.isOpen = false;
                        this.activeDropdown.rowIndex = null;
                        this.activeDropdown.row = null;
                        this.activeDropdown.field = null;
                        this.activeDropdown.search = '';
                        this.activeDropdown.highlightedIndex = 0;
                        this.activeDropdown.triggerEl = null;
                    },

                    updateActiveDropdownPosition() {
                        if (!this.activeDropdown.isOpen || !this.activeDropdown.triggerEl) return;
                        const rect = this.activeDropdown.triggerEl.getBoundingClientRect();
                        if (rect.bottom < 0 || rect.top > window.innerHeight) {
                            this.closeSearchableDropdown();
                            return;
                        }
                        const spaceBelow = window.innerHeight - rect.bottom;
                        const openUpward = spaceBelow < 280 && rect.top > 280;
                        let targetLeft = rect.left;
                        const targetWidth = Math.max(300, rect.width);
                        if (targetLeft + targetWidth > window.innerWidth - 16) {
                            targetLeft = Math.max(16, window.innerWidth - targetWidth - 16);
                        }
                        this.activeDropdown.top = openUpward ? rect.top : rect.bottom;
                        this.activeDropdown.left = targetLeft;
                        this.activeDropdown.openUpward = openUpward;
                    },

                    selectDropdownOption(opt) {
                        if (!this.activeDropdown.isOpen || !this.activeDropdown.row || !this.activeDropdown.field) return;
                        const row = this.activeDropdown.row;
                        const field = this.activeDropdown.field;
                        const rowIndex = this.activeDropdown.rowIndex;
                        const val = typeof opt === 'object' && opt !== null ? (opt.name ?? opt.value ?? '') : String(opt);

                        row.values[field.id] = val;
                        this.clearClearedMismatch(row, field.id);
                        this.hasUnsavedChanges = true;

                        if (field.type === 'master_data') {
                            this.handleMasterDataChange(row, field.id);
                        }
                        this.clearNewlyDisabledFields(row);
                        this.recalculateRow(row);
                        this.scheduleTotalsUpdate();

                        const triggerId = 'cell_' + rowIndex + '_' + field.id;
                        this.closeSearchableDropdown();
                        this.$nextTick(() => {
                            const btn = document.getElementById(triggerId);
                            if (btn) btn.focus();
                        });
                    },

                    clearActiveDropdownSelection() {
                        if (!this.activeDropdown.isOpen || !this.activeDropdown.row || !this.activeDropdown.field) return;
                        const row = this.activeDropdown.row;
                        const field = this.activeDropdown.field;
                        const rowIndex = this.activeDropdown.rowIndex;

                        this.clearSelect(row, field.id, field);

                        const triggerId = 'cell_' + rowIndex + '_' + field.id;
                        this.closeSearchableDropdown();
                        this.$nextTick(() => {
                            const btn = document.getElementById(triggerId);
                            if (btn) btn.focus();
                        });
                    },

                    navigateDropdownHighlight(delta) {
                        const list = this.visibleDropdownOptions;
                        if (!list || list.length === 0) return;
                        let next = this.activeDropdown.highlightedIndex + delta;
                        if (next < 0) next = list.length - 1;
                        if (next >= list.length) next = 0;
                        this.activeDropdown.highlightedIndex = next;

                        this.$nextTick(() => {
                            const itemEl = document.getElementById('dropdown_opt_' + next);
                            if (itemEl && this.$refs.dropdownItemsList) {
                                itemEl.scrollIntoView({ block: 'nearest' });
                            }
                        });
                    },

                    selectHighlightedDropdownOption() {
                        const list = this.visibleDropdownOptions;
                        if (!list || list.length === 0) return;
                        const current = list[this.activeDropdown.highlightedIndex] || list[0];
                        if (current) {
                            this.selectDropdownOption(current);
                        }
                    },

                    applyFormulasToRow(r, calculatedFields) {
                        if (!r || !r.values || !calculatedFields || calculatedFields.length === 0) return;
                        for (let pass = 0; pass < 2; pass++) {
                            for (let fIndex = 0; fIndex < calculatedFields.length; fIndex++) {
                                const f = calculatedFields[fIndex];
                                if (this.isFieldCalculated(f, r)) {
                                    let formula = f.calculation_formula;
                                    let canCalculate = true;
                                    const deps = formulaDepsCache.get(String(f.id)) || [];

                                    for (let dIndex = 0; dIndex < deps.length; dIndex++) {
                                        const dep = deps[dIndex];
                                        const val = r.values[dep.fieldId];
                                        if (val === '' || val === null || val === undefined) {
                                            canCalculate = false;
                                            break;
                                        }
                                        const cleanVal = this.parseRawNumber(val);
                                        const numVal = parseFloat(cleanVal);
                                        if (isNaN(numVal)) {
                                            canCalculate = false;
                                            break;
                                        }
                                        formula = formula.replaceAll(dep.placeholder, numVal);
                                    }

                                    let nextVal = '';
                                    if (canCalculate) {
                                        try {
                                            const sanitized = formula.replace(/[^0-9+\-*\/().\s]/g, '');
                                            const res = Function('"use strict";return (' + sanitized + ')')();
                                            if (!isNaN(res) && isFinite(res)) {
                                                nextVal = Number.isInteger(res) ? res : parseFloat(res.toFixed(2));
                                            }
                                        } catch (e) {
                                            nextVal = '';
                                        }
                                    }

                                    if (r.values[f.id] !== nextVal) {
                                        r.values[f.id] = nextVal;
                                    }
                                }
                            }
                        }
                    },

                    recalculateRow(row) {
                        if (!row) return;
                        const calculatedFields = this.fields.filter(f => f.is_calculated && f.calculation_formula);
                        if (calculatedFields.length > 0) {
                            this.applyFormulasToRow(row, calculatedFields);
                        }
                    },

                    scheduleTotalsUpdate() {
                        if (!this.showTotals) return;
                        if (totalsDebounceTimer) clearTimeout(totalsDebounceTimer);
                        totalsDebounceTimer = setTimeout(() => {
                            totalsDebounceTimer = null;
                            this.calculateTotalsOnly();
                        }, 120);
                    },

                    calculateTotalsOnly() {
                        // 2. Alt toplamları hesapla
                        if (!this.showTotals) return;

                        const summableFields = this.fields.filter(f => f.is_summable && f.type === 'number');
                        if (summableFields.length === 0) return;

                        let newTotals = {};
                        let newFilteredTotals = {};

                        summableFields.forEach(f => {
                            newTotals[f.id] = 0;
                            newFilteredTotals[f.id] = 0;
                        });

                        // Genel Toplam (Tüm satırlar)
                        for (let i = 0; i < this.rows.length; i++) {
                            const r = this.rows[i];
                            for (let j = 0; j < summableFields.length; j++) {
                                const f = summableFields[j];
                                let raw = r.values[f.id];
                                if (raw !== undefined && raw !== null && raw !== '') {
                                    let val = parseFloat(this.parseRawNumber(raw));
                                    if (!isNaN(val)) {
                                        newTotals[f.id] += val;
                                    }
                                }
                            }
                        }

                        // Filtreli Toplam (Aktif filtre var mı kontrol et)
                        const hasActiveFilters = Object.values(this.filters).some(arr => arr && arr.length > 0);
                        if (hasActiveFilters) {
                            let vRows = this.visibleRows();
                            for (let i = 0; i < vRows.length; i++) {
                                const r = vRows[i];
                                for (let j = 0; j < summableFields.length; j++) {
                                    const f = summableFields[j];
                                    let raw = r.values[f.id];
                                    if (raw !== undefined && raw !== null && raw !== '') {
                                        let val = parseFloat(this.parseRawNumber(raw));
                                        if (!isNaN(val)) {
                                            newFilteredTotals[f.id] += val;
                                        }
                                    }
                                }
                            }
                        } else {
                            summableFields.forEach(f => {
                                newFilteredTotals[f.id] = newTotals[f.id];
                            });
                        }

                        summableFields.forEach(f => {
                            newTotals[f.id] = Number(newTotals[f.id] || 0).toFixed(2);
                            newFilteredTotals[f.id] = Number(newFilteredTotals[f.id] || 0).toFixed(2);
                        });

                        this.totals = newTotals;
                        this.filteredTotals = newFilteredTotals;
                    },

                    calculateTotals() {
                        if (totalsDebounceTimer) {
                            clearTimeout(totalsDebounceTimer);
                            totalsDebounceTimer = null;
                        }
                        // 1. Önce formülleri hesapla (Sadece formül içeren alan varsa çalıştır!)
                        const calculatedFields = this.fields.filter(f => f.is_calculated && f.calculation_formula);
                        if (calculatedFields.length > 0) {
                            for (let rIndex = 0; rIndex < this.rows.length; rIndex++) {
                                this.applyFormulasToRow(this.rows[rIndex], calculatedFields);
                            }
                        }

                        this.calculateTotalsOnly();
                    },

                    combineAndRound(isNegative, intPart, decPart) {
                        if (!decPart) return (isNegative ? '-' : '') + (intPart || '0');
                        if (decPart.length > 2) {
                            let num = parseFloat(intPart + '.' + decPart);
                            if (!isNaN(num)) {
                                let rounded = Math.round(num * 100) / 100;
                                let parts = rounded.toFixed(2).split('.');
                                return (isNegative ? '-' : '') + parts[0] + '.' + parts[1];
                            }
                        }
                        return (isNegative ? '-' : '') + (intPart || '0') + '.' + decPart;
                    },

                    parseRawNumber(val) {
                        if (val === undefined || val === null || val === '') return '';
                        let str = String(val).trim();
                        if (str === '' || str === '-') return '';

                        let isNegative = str.startsWith('-');
                        if (isNegative) str = str.substring(1).trim();

                        // 1. Hem virgül hem nokta varsa (Örn: 4.582.478,846985 veya 1,250.50)
                        if (str.includes(',') && str.includes('.')) {
                            let lastComma = str.lastIndexOf(',');
                            let lastDot = str.lastIndexOf('.');
                            if (lastComma > lastDot) {
                                // Türkçe format: nokta binlik, virgül ondalık
                                let intPart = str.substring(0, lastComma).replace(/\D/g, '') || '0';
                                let decPart = str.substring(lastComma + 1).replace(/\D/g, '');
                                return this.combineAndRound(isNegative, intPart, decPart);
                            } else {
                                // US format: virgül binlik, nokta ondalık
                                let intPart = str.substring(0, lastDot).replace(/\D/g, '') || '0';
                                let decPart = str.substring(lastDot + 1).replace(/\D/g, '');
                                return this.combineAndRound(isNegative, intPart, decPart);
                            }
                        }

                        // 2. Sadece virgül varsa (Örn: 1257870,685 veya 4582,5) -> Virgül KESİNLİKLE küsürattır!
                        if (str.includes(',')) {
                            let parts = str.split(',');
                            let intPart = parts[0].replace(/\D/g, '') || '0';
                            let decPart = parts.slice(1).join('').replace(/\D/g, '');
                            return this.combineAndRound(isNegative, intPart, decPart);
                        }

                        // 3. Sadece nokta varsa
                        if (str.includes('.')) {
                            let parts = str.split('.');
                            // Çoklu nokta (Örn: 4.582.478 veya 1.000.000) -> KESİNLİKLE BİNLİK AYIRICIDIR (TAM SAYI)!
                            if (parts.length > 2) {
                                let clean = str.replace(/\D/g, '');
                                return clean ? ((isNegative ? '-' : '') + clean) : '';
                            }
                            // Tek nokta ve tam 3 basamak (Örn: 4.582 veya 1.250) -> BİNLİK AYIRICI (TAM SAYI)!
                            if (parts[1].length === 3 && parts[0].length >= 1 && parts[0].length <= 3) {
                                let clean = parts[0].replace(/\D/g, '') + parts[1].replace(/\D/g, '');
                                return clean ? ((isNegative ? '-' : '') + clean) : '';
                            }
                            // Ham float (Örn: 622641.51 veya 336734.69 veya 16.5) -> ONDALIK NOKTASI
                            let intPart = parts[0].replace(/\D/g, '') || '0';
                            let decPart = parts[1].replace(/\D/g, '');
                            return this.combineAndRound(isNegative, intPart, decPart);
                        }

                        // 4. Nokta veya virgül yoksa (Düz tam sayı: 4582478 veya 4500000)
                        let clean = str.replace(/\D/g, '');
                        return clean ? ((isNegative ? '-' : '') + clean) : '';
                    },

                    formatInputDisplay(val) {
                        if (val === undefined || val === null || val === '') return '';
                        let str = String(val).trim();
                        if (str === '' || str === '-') return str;

                        let isNegative = str.startsWith('-');
                        if (isNegative) str = str.substring(1);

                        let intPart = '';
                        let decPart = null;

                        if (str.includes(',')) {
                            let parts = str.split(',');
                            intPart = parts[0].replace(/\D/g, '') || '0';
                            decPart = parts.length > 1 ? parts.slice(1).join('').replace(/\D/g, '') : '';
                        } else if (str.includes('.')) {
                            let parts = str.split('.');
                            if (parts.length > 2) {
                                intPart = str.replace(/\D/g, '') || '0';
                                decPart = null;
                            } else if (parts[1].length === 3 && parts[0].length >= 1 && parts[0].length <= 3 && !isNaN(parts[0])) {
                                intPart = parts[0].replace(/\D/g, '') + parts[1].replace(/\D/g, '');
                                decPart = null;
                            } else {
                                intPart = parts[0].replace(/\D/g, '') || '0';
                                decPart = parts[1].replace(/\D/g, '');
                            }
                        } else {
                            intPart = str.replace(/\D/g, '') || '0';
                            decPart = null;
                        }

                        if (intPart.length > 1 && intPart.startsWith('0')) {
                            intPart = intPart.replace(/^0+/, '') || '0';
                        }

                        let formattedInt = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ".");
                        let res = (isNegative ? '-' : '') + formattedInt;

                        if (decPart !== null) {
                            if (decPart.length > 2) {
                                let num = parseFloat(intPart + '.' + decPart);
                                if (!isNaN(num)) {
                                    let rounded = Math.round(num * 100) / 100;
                                    let rParts = rounded.toFixed(2).split('.');
                                    let rInt = rParts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ".");
                                    return (isNegative ? '-' : '') + rInt + ',' + rParts[1];
                                }
                            }
                            res += ',' + decPart;
                        } else if (String(val).endsWith(',')) {
                            res += ',';
                        }

                        return res;
                    },

                    handleNumberInput(e, rowOrIndex, fieldId) {
                        let input = e.target;
                        let raw = input.value;
                        let row = this.getRow(rowOrIndex);
                        this.hasUnsavedChanges = true;

                        if (!raw || !raw.trim()) {
                            if (row && row.values) row.values[fieldId] = '';
                            this.recalculateRow(row);
                            this.scheduleTotalsUpdate();
                            return;
                        }

                        // Numpad nokta tuşuna basıldığında ve henüz virgül yoksa virgüle dönüştür
                        if (raw.endsWith('.') && !raw.slice(0, -1).includes(',')) {
                            raw = raw.slice(0, -1) + ',';
                        }

                        let isNegative = raw.trim().startsWith('-');
                        let hasComma = raw.includes(',');
                        let intDigits = '';
                        let decDigits = null;

                        if (hasComma) {
                            let parts = raw.split(',');
                            intDigits = parts[0].replace(/\D/g, '');
                            decDigits = parts.slice(1).join('').replace(/\D/g, '');
                        } else {
                            // Virgül yoksa TÜM RAKAMLAR TAM SAYIDIR (noktalar binlik ayracıdır)
                            intDigits = raw.replace(/\D/g, '');
                            decDigits = null;
                        }

                        // Küsürat 2 basamaktan fazlaysa (yapıştırma durumunda) 3. basamağa göre yuvarla
                        if (decDigits && decDigits.length > 2) {
                            let rounded = this.combineAndRound(isNegative, intDigits, decDigits);
                            let rParts = rounded.split('.');
                            intDigits = rParts[0].replace(/\D/g, '');
                            decDigits = rParts.length > 1 ? rParts[1] : '';
                        }

                        if (intDigits.length > 1 && intDigits.startsWith('0')) {
                            intDigits = intDigits.replace(/^0+/, '') || '0';
                        }

                        let formattedInt = intDigits.replace(/\B(?=(\d{3})+(?!\d))/g, ".");
                        let formattedDisplay = (isNegative ? '-' : '') + formattedInt + (hasComma ? ',' + (decDigits !== null ? decDigits : '') : '');

                        // Model değerini güncelle (tam sayı ise tamsayı, ondalık varsa noktalı ondalık veya devam eden virgül)
                        let cleanStored = (isNegative ? '-' : '') + (intDigits || '') + (hasComma ? (decDigits !== null && decDigits !== '' ? '.' + decDigits : ',') : '');
                        if (row && row.values) row.values[fieldId] = cleanStored;

                        // İmleç pozisyonunu koru
                        let cursorPos = input.selectionStart || 0;
                        let rawBeforeCursor = raw.substring(0, cursorPos);
                        let digitsBeforeCursor = rawBeforeCursor.replace(/\D/g, '').length;
                        let cursorWasAfterComma = hasComma && cursorPos > raw.indexOf(',');
                        let decDigitsBeforeCursor = cursorWasAfterComma
                            ? rawBeforeCursor.substring(raw.indexOf(',') + 1).replace(/\D/g, '').length
                            : 0;

                        input.value = formattedDisplay;

                        let newPos = formattedDisplay.length;
                        if (cursorWasAfterComma) {
                            let commaIdx = formattedDisplay.indexOf(',');
                            if (commaIdx !== -1) {
                                newPos = commaIdx + 1 + decDigitsBeforeCursor;
                            }
                        } else {
                            let digitCount = 0;
                            for (let i = 0; i < formattedDisplay.length; i++) {
                                if (formattedDisplay[i] === ',') {
                                    newPos = i;
                                    break;
                                }
                                if (/\d/.test(formattedDisplay[i])) {
                                    digitCount++;
                                    if (digitCount === digitsBeforeCursor) {
                                        newPos = i + 1;
                                        break;
                                    }
                                }
                            }
                            if (digitsBeforeCursor === 0) {
                                newPos = (isNegative && formattedDisplay.startsWith('-')) ? 1 : 0;
                            }
                        }

                        if (newPos > formattedDisplay.length) newPos = formattedDisplay.length;
                        input.setSelectionRange(newPos, newPos);

                        this.recalculateRow(row);
                        this.scheduleTotalsUpdate();
                    },

                    handleNumberBlur(e, rowOrIndex, fieldId) {
                        let input = e.target;
                        let raw = input.value;
                        let row = this.getRow(rowOrIndex);
                        if (!raw || !raw.trim()) {
                            if (row && row.values) row.values[fieldId] = '';
                            input.value = '';
                            this.recalculateRow(row);
                            this.scheduleTotalsUpdate();
                            return;
                        }

                        let clean = this.parseRawNumber(raw);
                        if (row && row.values) row.values[fieldId] = clean;
                        input.value = this.formatInputDisplay(clean);
                        this.recalculateRow(row);
                        this.scheduleTotalsUpdate();
                    },

                    formatTotalDisplay(val) {
                        if (val === undefined || val === null || val === '') return '0,00';
                        let clean = this.parseRawNumber(val);
                        let num = parseFloat(clean);
                        if (isNaN(num)) return '0,00';
                        return num.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    },

                    cleanInvisibleChars(str) {
                        if (str === null || str === undefined) return '';
                        return String(str).replace(/[\u00A0\u200B-\u200D\uFEFF]/g, ' ').replace(/\s+/g, ' ').trim();
                    },

                    toLocaleLower(str) {
                        let clean = this.cleanInvisibleChars(str);
                        if (!clean) return '';
                        if (typeof clean.normalize === 'function') {
                            clean = clean.normalize('NFC');
                        }
                        return clean.toLocaleLowerCase('tr-TR').replace(/\u0307/g, '').trim();
                    },

                    normalizeSearch(str) {
                        const lower = this.toLocaleLower(str);
                        if (!lower) return '';
                        return lower
                            .replace(/ı/g, 'i')
                            .replace(/ğ/g, 'g')
                            .replace(/ü/g, 'u')
                            .replace(/ş/g, 's')
                            .replace(/ö/g, 'o')
                            .replace(/ç/g, 'c');
                    },

                    isDecimalNumeric(str) {
                        if (str === null || str === undefined) return false;
                        let s = this.cleanInvisibleChars(str);
                        if (!s) return false;
                        return /^-?\d+([.,]\d+)?$/.test(s);
                    },

                    getNumericKey(str) {
                        let s = this.cleanInvisibleChars(str);
                        if (!s) return null;
                        if (s.includes(',') && s.includes('.')) {
                            const lastComma = s.lastIndexOf(',');
                            const lastDot = s.lastIndexOf('.');
                            const normalized = lastComma > lastDot
                                ? s.replace(/\./g, '').replace(',', '.')
                                : s.replace(/,/g, '');
                            if (!/^-?\d+(\.\d+)?$/.test(normalized)) return null;
                            const num = parseFloat(normalized);
                            return isNaN(num) ? null : 'num:' + num;
                        }
                        if (/^-?\d{1,3}(\.\d{3})+$/.test(s)) {
                            return null;
                        }
                        if (!/^-?\d+([.,]\d+)?$/.test(s)) return null;
                        let clean = s.replace(',', '.');
                        let num = parseFloat(clean);
                        return isNaN(num) ? null : 'num:' + num;
                    },

                    matchPoolValue(map, rawVal) {
                        if (!map) return null;
                        const clean = this.cleanInvisibleChars(rawVal);
                        if (!clean) return null;

                        const candidates = [clean];
                        const unitStripped = clean.replace(/\s*(gr|g)\s*$/i, '').trim();
                        if (unitStripped && unitStripped !== clean) {
                            candidates.push(unitStripped);
                        }

                        for (let i = 0; i < candidates.length; i++) {
                            const cand = candidates[i];
                            const sVal = this.toLocaleLower(cand);
                            if (map.has(sVal)) return map.get(sVal);

                            const nVal = this.normalizeSearch(cand);
                            if (map.has(nVal)) return map.get(nVal);

                            if (/^-?\d{1,3}(\.\d{3})+$/.test(cand)) {
                                const mThousand = map.get('num:' + parseFloat(cand.replace(/\./g, '')));
                                const mDecimal = map.get('num:' + parseFloat(cand));
                                if (mThousand !== undefined && mDecimal === undefined) return mThousand;
                                if (mDecimal !== undefined && mThousand === undefined) return mDecimal;
                            } else {
                                const numKey = this.getNumericKey(cand);
                                if (numKey && map.has(numKey)) return map.get(numKey);
                            }
                        }

                        return null;
                    },

                    registerNumericVariants(map, rawStr, targetValue) {
                        const rawClean = this.cleanInvisibleChars(rawStr);
                        if (!map || !rawClean) return;
                        if (/^-?\d{1,3}(\.\d{3})+$/.test(rawClean)) {
                            const numT = parseFloat(rawClean.replace(/\./g, ''));
                            if (!isNaN(numT)) {
                                map.set('num:' + numT, targetValue);
                                map.set(String(numT), targetValue);
                            }
                            return;
                        }
                        if (!this.isDecimalNumeric(rawClean)) return;
                        let clean = rawClean.replace(',', '.');
                        let num = parseFloat(clean);
                        if (isNaN(num)) return;

                        // 1. Kanonik sayısal anahtar (Örn: num:1.3)
                        map.set('num:' + num, targetValue);

                        // 2. Doğrudan float string ve virgüllü varyantı
                        let numStr = String(num);
                        map.set(numStr, targetValue);
                        map.set(numStr.replace('.', ','), targetValue);

                        // 3. 0, 1, 2, 3, 4 basamaklı ondalık varyantlar (Örn: 1.3, 1.30, 1.300 ve 1,3, 1,30, 1,300)
                        for (let dec = 0; dec <= 4; dec++) {
                            let fixed = num.toFixed(dec);
                            map.set(fixed, targetValue);
                            map.set(fixed.replace('.', ','), targetValue);
                        }
                    },

                    getAutoSelfUserName(field) {
                        if (!field || !field.filter_by_user_group || !this.currentUserScope || this.currentUserScope.is_admin) {
                            return null;
                        }
                        const allowedNames = (this.currentUserScope.allowed_user_names || [])
                            .map(n => String(n || '').trim())
                            .filter(Boolean);
                        return allowedNames.length === 1 ? allowedNames[0] : null;
                    },

                    handlePaste(event, startRowIndex, startColIndex) {
                        let resolvedStartRowIndex = (typeof startRowIndex === 'object' && startRowIndex !== null)
                            ? this.getRowIndex(startRowIndex)
                            : (parseInt(startRowIndex) || 0);
                        let clipboardData = event.clipboardData || window.clipboardData;
                        if (!clipboardData) return;
                        let pastedText = clipboardData.getData('text');
                        if (!pastedText) return;

                        // Eğer tek bir değer varsa ve kullanıcı normal bir text input içindeyse, tarayıcı varsayılanına izin ver.
                        // Ancak buton (master_data, select vb.) üzerindeyse handlePaste tek hücreyi de işlesin.
                        const isFocusInTextInput = event.target && event.target.tagName === 'INPUT' && event.target.type === 'text' && !event.target.readOnly;
                        if (!pastedText.includes('\t') && !pastedText.includes('\n') && !pastedText.includes('\r') && isFocusInTextInput) {
                            return; // Aktif metin kutusunda standart yapıştırmaya izin ver
                        }

                        event.preventDefault();
                        this.saveHistory();

                        let rowsData = pastedText.split(/\r\n|\n|\r/);
                        if (rowsData.length > 0 && rowsData[rowsData.length - 1].trim() === '') {
                            rowsData.pop();
                        }
                        if (rowsData.length === 0) return;

                        // Çoklu veri yapıştırma için ilerleme modalını yapılandır ve aç
                        const totalPasteRows = rowsData.length;
                        this.totalImportRows = totalPasteRows;
                        this.isLargeDataset = totalPasteRows >= 50;
                        this.startLiveTimer(totalPasteRows);

                        this.uploadModalTitle = 'Panodan Veri Yapıştırılıyor';
                        this.uploadModalSubtitle = 'Kopyalanan veriler optimize edilerek tabloya aktarılmaktadır.';
                        this.uploadStepNames = ['1. Pano Okuma', '2. Haritalama', '3. Tablo & Hesaplama'];
                        this.showUploadModal = true;
                        this.uploadProgress = '20.0';
                        this.uploadStep = 1;
                        this.uploadStatusText = `${totalPasteRows} satır veri panodan okundu... %20`;

                        setTimeout(() => {
                            this.uploadProgress = '55.0';
                            this.uploadStep = 2;
                            this.uploadStatusText = 'Tablo satırları oluşturuluyor ve haritalanıyor... %55';

                            setTimeout(() => {
                                // 1. Düz (non-reactive) çalışma kopyası üzerinde çalışarak Alpine Proxy donmasını tamamen önle
                                const workingRows = this.rows.map(r => (typeof Alpine !== 'undefined' && typeof Alpine.raw === 'function') ? Alpine.raw(r) : r);
                                let requiredRowCount = resolvedStartRowIndex + totalPasteRows;
                                if (requiredRowCount > workingRows.length) {
                                    let missingCount = requiredRowCount - workingRows.length;
                                    const baseOrigIdx = workingRows.length;
                                    for (let k = 0; k < missingCount; k++) {
                                        const emptyRow = this.createEmptyRowObject();
                                        emptyRow._origIndex = baseOrigIdx + k;
                                        workingRows.push(emptyRow);
                                    }
                                }

                                // 2. Sütunlar için O(1) önbellekli arama haritaları hazırla
                                let selectLookupMaps = {};
                                let masterDataLookupMaps = {};
                                let userLookupMaps = {};

                                this.fields.forEach((field, fIdx) => {
                                    if (field.type === 'select' && field.options) {
                                        selectLookupMaps[fIdx] = this.getAllowedSelectLookup(field);
                                    } else if (field.type === 'master_data' && field.master_data_type_id) {
                                        masterDataLookupMaps[fIdx] = this.getAllowedMasterDataLookup(field);
                                    } else if (field.type === 'user_list') {
                                        userLookupMaps[fIdx] = this.getAllowedUserLookup(field);
                                    }
                                });

                                this.uploadStep = 3;

                                // 3. Verileri reaktif olmayan dizi üzerinde büyük parçalarla (CHUNK_SIZE = 200) işle
                                const CHUNK_SIZE = 200;
                                let currentBatchIndex = 0;
                                let partitionMismatches = [];
                                let unmatchedDropdowns = [];
                                let autoReplacedSalesCount = 0;
                                let autoReplacedTargetName = '';

                                const processPasteChunk = () => {
                                    let start = currentBatchIndex * CHUNK_SIZE;
                                    let end = Math.min(start + CHUNK_SIZE, totalPasteRows);

                                    for (let i = start; i < end; i++) {
                                        let currentRowIndex = resolvedStartRowIndex + i;
                                        let currentRow = workingRows[currentRowIndex];
                                        let colsData = rowsData[i].split('\t');

                                        for (let j = 0; j < colsData.length; j++) {
                                            let currentColIndex = startColIndex + j;
                                            if (currentColIndex < this.fields.length) {
                                                let targetField = this.fields[currentColIndex];

                                                if (targetField.type !== 'auto_user') {
                                                    let pastedVal = colsData[j] !== undefined && colsData[j] !== null ? this.cleanInvisibleChars(colsData[j]) : '';

                                                    // Bölümlenmiş formda kilitli alan kontrolü (Örn: İŞYERİ)
                                                    if (this.partitionFieldId && targetField.id == this.partitionFieldId && this.partitionValue) {
                                                        if (pastedVal !== '' && this.toLocaleLower(pastedVal) !== this.toLocaleLower(this.partitionValue)) {
                                                            partitionMismatches.push({
                                                                rowNum: currentRowIndex + 1,
                                                                fieldLabel: targetField.label || 'Kriter',
                                                                foundVal: pastedVal,
                                                                lockedVal: this.partitionValue
                                                            });
                                                        }
                                                        currentRow.values[targetField.id] = this.partitionValue;
                                                        continue;
                                                    }

                                                    if (targetField.is_disabled) {
                                                        currentRow.values[targetField.id] = '';
                                                        continue;
                                                    }

                                                    const autoSelfName = this.getAutoSelfUserName(targetField);
                                                    if (autoSelfName) {
                                                        if (pastedVal !== '' && this.toLocaleLower(pastedVal) !== this.toLocaleLower(autoSelfName)) {
                                                            autoReplacedSalesCount++;
                                                            autoReplacedTargetName = autoSelfName;
                                                        }
                                                        currentRow.values[targetField.id] = autoSelfName;
                                                        continue;
                                                    }

                                                    if (targetField.type === 'select') {
                                                        let map = selectLookupMaps[currentColIndex];
                                                        if (pastedVal !== '') {
                                                            const matchedSelect = this.matchPoolValue(map, pastedVal);
                                                            if (matchedSelect !== null) {
                                                                currentRow.values[targetField.id] = matchedSelect;
                                                                this.clearClearedMismatch(currentRow, targetField.id);
                                                            } else {
                                                                currentRow.values[targetField.id] = '';
                                                                this.setClearedMismatch(currentRow, targetField.id, `"${pastedVal}" tanımlı seçeneklerde yok — boş bırakıldı.`);
                                                                unmatchedDropdowns.push({
                                                                    rowNum: currentRowIndex + 1,
                                                                    fieldLabel: targetField.label || 'Açılır Liste',
                                                                    pastedVal: pastedVal,
                                                                    type: 'select'
                                                                });
                                                            }
                                                        } else {
                                                            currentRow.values[targetField.id] = '';
                                                        }
                                                    } else if (targetField.type === 'master_data') {
                                                        let map = masterDataLookupMaps[currentColIndex];
                                                        if (pastedVal !== '') {
                                                            const matchedMd = this.matchPoolValue(map, pastedVal);
                                                            if (matchedMd !== null) {
                                                                currentRow.values[targetField.id] = matchedMd;
                                                                this.clearClearedMismatch(currentRow, targetField.id);
                                                                this.handleMasterDataChange(currentRow, targetField.id);
                                                            } else {
                                                                currentRow.values[targetField.id] = '';
                                                                this.setClearedMismatch(currentRow, targetField.id, `"${pastedVal}" tanımlı seçeneklerde yok — boş bırakıldı.`);
                                                                unmatchedDropdowns.push({
                                                                    rowNum: currentRowIndex + 1,
                                                                    fieldLabel: targetField.label || 'Master Data',
                                                                    pastedVal: pastedVal,
                                                                    type: 'master_data'
                                                                });
                                                            }
                                                        } else {
                                                            currentRow.values[targetField.id] = '';
                                                        }
                                                    } else if (targetField.type === 'user_list') {
                                                        let uMap = userLookupMaps[currentColIndex];
                                                        if (pastedVal !== '') {
                                                            const matchedUser = uMap ? (uMap.get(this.toLocaleLower(pastedVal)) || uMap.get(this.normalizeSearch(pastedVal))) : null;
                                                            if (matchedUser) {
                                                                currentRow.values[targetField.id] = matchedUser;
                                                                this.clearClearedMismatch(currentRow, targetField.id);
                                                            } else {
                                                                currentRow.values[targetField.id] = '';
                                                                this.setClearedMismatch(currentRow, targetField.id, `"${pastedVal}" geçerli kullanıcı listesinde yok — boş bırakıldı.`);
                                                                unmatchedDropdowns.push({
                                                                    rowNum: currentRowIndex + 1,
                                                                    fieldLabel: targetField.label || 'Kullanıcı Listesi',
                                                                    pastedVal: pastedVal,
                                                                    type: 'user_list',
                                                                    reason: 'Geçersiz veya hariç tutulmuş kullanıcı'
                                                                });
                                                            }
                                                        } else {
                                                            currentRow.values[targetField.id] = '';
                                                        }
                                                    } else if (targetField.type === 'year') {
                                                        if (pastedVal !== '') {
                                                            const matchedYear = this.matchYearValue(targetField, pastedVal);
                                                            if (matchedYear) {
                                                                currentRow.values[targetField.id] = matchedYear;
                                                                this.clearClearedMismatch(currentRow, targetField.id);
                                                            } else {
                                                                currentRow.values[targetField.id] = '';
                                                                const yInfo = this.getAllowedYearInfo(targetField);
                                                                const reasonText = 'İzin verilen yıllar: ' + yInfo.list.join(', ');
                                                                this.setClearedMismatch(currentRow, targetField.id, `"${pastedVal}" (${reasonText}) — boş bırakıldı.`);
                                                                unmatchedDropdowns.push({
                                                                    rowNum: currentRowIndex + 1,
                                                                    fieldLabel: targetField.label || 'Yıl',
                                                                    pastedVal: pastedVal,
                                                                    type: 'year',
                                                                    reason: reasonText
                                                                });
                                                            }
                                                        } else {
                                                            currentRow.values[targetField.id] = '';
                                                        }
                                                    } else if (targetField.type === 'date') {
                                                        if (pastedVal !== '') {
                                                            const normDate = this.normalizeDateValue(pastedVal);
                                                            if (normDate) {
                                                                currentRow.values[targetField.id] = normDate;
                                                                this.clearClearedMismatch(currentRow, targetField.id);
                                                            } else {
                                                                currentRow.values[targetField.id] = '';
                                                                this.setClearedMismatch(currentRow, targetField.id, `"${pastedVal}" (Geçersiz tarih formatı) — boş bırakıldı.`);
                                                                unmatchedDropdowns.push({
                                                                    rowNum: currentRowIndex + 1,
                                                                    fieldLabel: targetField.label || 'Tarih',
                                                                    pastedVal: pastedVal,
                                                                    type: 'date',
                                                                    reason: 'Geçersiz tarih formatı'
                                                                });
                                                            }
                                                        } else {
                                                            currentRow.values[targetField.id] = '';
                                                        }
                                                    } else if (targetField.type === 'number') {
                                                        if (pastedVal === '' || pastedVal === '-') {
                                                            currentRow.values[targetField.id] = '';
                                                        } else {
                                                            const compact = pastedVal.replace(/\s+/g, '');
                                                            const validNumSyntax = /^-?(\d+(\.\d+)?|\d{1,3}(\.\d{3})+(,\d+)?|\d+,\d+|\d{1,3}(,\d{3})*\.\d+)$/.test(compact);
                                                            const parsedNum = validNumSyntax ? this.parseRawNumber(pastedVal) : '';
                                                            if (parsedNum !== '' && !isNaN(parseFloat(parsedNum))) {
                                                                currentRow.values[targetField.id] = parsedNum;
                                                                this.clearClearedMismatch(currentRow, targetField.id);
                                                            } else {
                                                                currentRow.values[targetField.id] = '';
                                                                this.setClearedMismatch(currentRow, targetField.id, `"${pastedVal}" (Geçersiz sayısal değer) — boş bırakıldı.`);
                                                                unmatchedDropdowns.push({
                                                                    rowNum: currentRowIndex + 1,
                                                                    fieldLabel: targetField.label || 'Sayı',
                                                                    pastedVal: pastedVal,
                                                                    type: 'number',
                                                                    reason: 'Geçersiz sayısal değer'
                                                                });
                                                            }
                                                        }
                                                    } else {
                                                        currentRow.values[targetField.id] = pastedVal;
                                                    }
                                                }
                                            }
                                        }

                                        // Satırın tüm hücreleri yapıştırıldıktan sonra koşullu pasif & hesaplanmış alanları temizle
                                        // (Not: Koşul sütunu pasif alandan sağda olabileceğinden temizleme satır sonunda yapılır)
                                        this.fields.forEach(tf => {
                                            if (this.isFieldCalculated(tf, currentRow) || this.isFieldDisabled(tf, currentRow)) {
                                                currentRow.values[tf.id] = '';
                                            }
                                        });

                                        // Yapıştırılan satırdaki bağlı (cascading) master_data alanlarını üst değerle (Örn: ÜLKE -> ŞEHİR) doğrula
                                        this.fields.forEach(cf => {
                                            if (cf.type !== 'master_data' || !cf.master_data_type_id) return;
                                            const cType = this.masterDataTree ? this.masterDataTree[cf.master_data_type_id] : null;
                                            if (!cType || !cType.parent_id) return;
                                            if (this.isFieldCalculated(cf, currentRow) || this.isFieldDisabled(cf, currentRow)) return;

                                            const rawChildVal = currentRow.values ? currentRow.values[cf.id] : '';
                                            const childTrimmed = rawChildVal !== undefined && rawChildVal !== null ? String(rawChildVal).trim() : '';
                                            if (!childTrimmed) return;

                                            const check = this.matchCascadingMasterDataValue(cf, currentRow, childTrimmed);
                                            if (check.matched) {
                                                currentRow.values[cf.id] = check.matched;
                                                this.clearClearedMismatch(currentRow, cf.id);
                                            } else {
                                                currentRow.values[cf.id] = '';
                                                const mismatchReason = check.reason || 'Üst değerle eşleşmiyor';
                                                this.setClearedMismatch(currentRow, cf.id, `"${childTrimmed}" (${mismatchReason}) — boş bırakıldı.`);
                                                unmatchedDropdowns.push({
                                                    rowNum: currentRowIndex + 1,
                                                    fieldLabel: cf.label || 'Master Data',
                                                    pastedVal: childTrimmed,
                                                    type: 'master_data',
                                                    reason: mismatchReason
                                                });
                                            }
                                        });
                                    }

                                    let processed = end;
                                    this.updateLiveRemainingTime(processed, totalPasteRows);
                                    let pct = (60.0 + ((processed / totalPasteRows) * 39.8)).toFixed(1);
                                    if (parseFloat(pct) > 99.8) pct = '99.8';
                                    this.uploadProgress = pct;
                                    this.uploadStatusText = `${processed} / ${totalPasteRows} satır aktarıldı (%${pct})...`;

                                    currentBatchIndex++;

                                    if (processed < totalPasteRows) {
                                        setTimeout(processPasteChunk, 5);
                                    } else {
                                        this.stopLiveTimer();

                                        // Bölümlenmiş kriter alanını (Örn: İŞYERİ) tüm yapıştırılan satırlar için kesinleştir
                                        if (this.partitionFieldId && this.partitionValue) {
                                            workingRows.forEach(r => {
                                                if (r && r.values) r.values[this.partitionFieldId] = this.partitionValue;
                                            });
                                        }

                                        // Kaydedilmemiş değişiklik durumunu aktifleştir
                                        this.hasUnsavedChanges = true;
                                        this.autoSaveStatus = 'unsaved';

                                        // 4. Tek hamlede reaktif diziye aktar (kademeli kalıcı yükleme ile kasma önlenir)
                                        this.rows = workingRows;
                                        this.updateRowMaps();
                                        this.calculateTotals();
                                        this.$nextTick(() => {
                                            this.syncVirtualMetrics();
                                            this.scrollToRowIndex(resolvedStartRowIndex);
                                        });

                                        this.uploadProgress = '100';
                                        this.uploadStep = 4;
                                        this.uploadStatusText = `Tamamlandı! ${totalPasteRows} satır başarıyla aktarıldı.`;

                                        setTimeout(() => {
                                            this.showUploadModal = false;
                                            this.isLargeDataset = false;
                                            if (autoReplacedSalesCount > 0) {
                                                this.showToast(`⚠️ ${autoReplacedSalesCount} satırda farklı satışçı adı '${autoReplacedTargetName}' olarak otomatik dönüştürüldü. Verileri kontrol ediniz, kendi satış verileriniz olmayabilir!`, 10000, 'warning');
                                            } else {
                                                this.showToast(`✓ ${totalPasteRows} satır veri başarıyla yapıştırıldı.`);
                                            }
                                            // Yapıştırılan verileri arka planda sessizce hemen taslağa kaydet
                                            this.saveDraftAjax(true);

                                            // Doğrulama uyuşmazlığı varsa uyarı modalını aç
                                            if (partitionMismatches.length > 0 || unmatchedDropdowns.length > 0) {
                                                this.importValidationData = {
                                                    partitionMismatches: partitionMismatches,
                                                    unmatchedDropdowns: unmatchedDropdowns
                                                };
                                                setTimeout(() => {
                                                    this.showImportValidationModal = true;
                                                }, 300);
                                            }
                                        }, 350);
                                    }
                                };

                                setTimeout(processPasteChunk, 10);
                            }, 20);
                        }, 20);
                    },

                    async handleSelectPaste(event, startRowIndex, startColIndex) {
                        try {
                            let text = await navigator.clipboard.readText();
                            this.handlePaste({
                                clipboardData: { getData: () => text },
                                preventDefault: () => { }
                            }, startRowIndex, startColIndex);
                        } catch (err) {
                            console.error('Panoya erişilemedi: ', err);
                            alert("Pano (Clipboard) okunamadı. Lütfen tarayıcınızın panoya erişim izni verdiğinden emin olun veya normal bir metin kutusuna tıklayıp yapıştırın.");
                        }
                    },

                    downloadEmptyTemplate() {
                        let url = '{{ route("form-templates.download-empty", $formTemplate) }}' + (this.partitionValue ? ('?partition_value=' + encodeURIComponent(this.partitionValue)) : '');
                        // Görünmez iframe ile indirerek sayfa yönlendirmesini ve beforeunload ("Siteden çıkılsın mı?") uyarısını engeller
                        let iframe = document.createElement('iframe');
                        iframe.style.display = 'none';
                        iframe.src = url;
                        document.body.appendChild(iframe);
                        setTimeout(() => {
                            if (iframe.parentNode) iframe.parentNode.removeChild(iframe);
                        }, 20000);
                    },

                    handleExcelUpload(event) {
                        const file = event.target.files[0];
                        if (!file) return;

                        this.isUploading = true;
                        this.uploadModalTitle = 'Excel Dosyası İçe Aktarılıyor';
                        this.uploadModalSubtitle = 'Büyük veri setleri optimize edilerek tabloya aktarılmaktadır.';
                        this.uploadStepNames = ['1. Yükleme', '2. Ayrıştırma', '3. Tablo'];
                        this.showUploadModal = true;
                        this.uploadProgress = 0;
                        this.uploadStep = 1;
                        this.uploadStatusText = 'Excel dosyası sunucuya yükleniyor... %0';
                        this.startLiveTimer(0);

                        const formData = new FormData();
                        formData.append('excel_file', file);
                        if (this.partitionValue) {
                            formData.append('partition_value', this.partitionValue);
                        }
                        formData.append('_token', document.querySelector('meta[name="csrf-token"]').getAttribute('content'));

                        const xhr = new XMLHttpRequest();
                        xhr.open('POST', `{{ route('form-templates.import-excel', $formTemplate) }}`, true);
                        xhr.setRequestHeader('Accept', 'application/json');

                        // Gerçek dosya yükleme yüzdesi takibi (%0 - %88)
                        xhr.upload.onprogress = (e) => {
                            if (e.lengthComputable) {
                                const percent = Math.min(88, Math.round((e.loaded / e.total) * 90));
                                this.uploadProgress = String(percent);
                                this.uploadStatusText = `Excel dosyası sunucuya yükleniyor... %${percent}`;
                            }
                        };

                        xhr.upload.onload = () => {
                            this.uploadProgress = '90.0';
                            this.uploadStep = 2;
                            this.uploadStatusText = 'Dosya yüklendi. Excel satırları ayrıştırılıyor ve doğrulanıyor...';
                        };

                        xhr.onload = () => {
                            if (xhr.status >= 200 && xhr.status < 300) {
                                try {
                                    const data = JSON.parse(xhr.responseText);
                                    if (data.success) {
                                        if (data.rows && data.rows.length > 0) {
                                            const totalRows = data.rows.length;
                                            this.totalImportRows = totalRows;
                                            this.isLargeDataset = totalRows >= 50;
                                            this.startLiveTimer(totalRows);

                                            this.uploadProgress = '92.0';
                                            this.uploadStep = 2;
                                            this.uploadStatusText = `${totalRows} satır doğrulandı, normalizasyon yapılıyor...`;

                                            // UI iş parçacığının aşama metnini ve uyarı kartını çizmesine fırsat ver (40ms)
                                            setTimeout(() => {
                                                this.saveHistory();

                                                // Normalizasyon için O(1) lookup haritalarını oluştur
                                                let selectLookupMaps = {};
                                                let masterDataLookupMaps = {};
                                                let userLookupMaps = {};

                                                this.fields.forEach((field) => {
                                                    if (field.type === 'select' && field.options) {
                                                        selectLookupMaps[field.id] = this.getAllowedSelectLookup(field);
                                                    } else if (field.type === 'master_data' && field.master_data_type_id) {
                                                        masterDataLookupMaps[field.id] = this.getAllowedMasterDataLookup(field);
                                                    } else if (field.type === 'user_list') {
                                                        userLookupMaps[field.id] = this.getAllowedUserLookup(field);
                                                    }
                                                });

                                                // Otomatik kullanıcı alanlarını ve eksik ID'leri güvenceye al
                                                const autoUserFields = this.fields.filter(f => f.type === 'auto_user');
                                                let partitionMismatches = [];
                                                let unmatchedDropdowns = Array.isArray(data.cascading_mismatches) ? [...data.cascading_mismatches] : [];

                                                unmatchedDropdowns.forEach(m => {
                                                    const targetRow = data.rows && m.rowNum ? data.rows[m.rowNum - 1] : null;
                                                    if (targetRow && m.fieldId) {
                                                        if (!targetRow._clearedMismatches) targetRow._clearedMismatches = {};
                                                        targetRow._clearedMismatches[String(m.fieldId)] = `"${m.pastedVal}" (${m.reason || 'üst değerle eşleşmiyor'}) — boş bırakıldı.`;
                                                    }
                                                });

                                                data.rows.forEach((r, rIdx) => {
                                                    if (!r.id) r.id = Date.now() + Math.random().toString(36).substr(2, 9);
                                                    if (!r.values) r.values = {};
                                                    if (autoUserFields.length > 0) {
                                                        autoUserFields.forEach(af => {
                                                            if (!r.values[af.id] || !String(r.values[af.id]).trim()) {
                                                                r.values[af.id] = '{{ Auth::user()->name }}';
                                                            }
                                                        });
                                                    }

                                                    // Değer normalizasyonu, kilitli kriter koruması ve formül kontrolü (Pass 1: Bağımsız alanlar, Pass 1b: Pasif temizliği, Pass 2: Bağlı master_data alanları)
                                                    const cascadingChildFields = [];
                                                    this.fields.forEach(f => {
                                                        // Bölümlenmiş kriter uyuşmazlığı kontrolü (Örn: İŞYERİ)
                                                        if (this.partitionFieldId && f.id == this.partitionFieldId && this.partitionValue) {
                                                            let currentVal = r.values && r.values[f.id] !== undefined && r.values[f.id] !== null ? String(r.values[f.id]).trim() : '';
                                                            if (currentVal !== '' && this.toLocaleLower(currentVal) !== this.toLocaleLower(this.partitionValue)) {
                                                                partitionMismatches.push({
                                                                    rowNum: rIdx + 1,
                                                                    fieldLabel: f.label || 'Kriter',
                                                                    foundVal: currentVal,
                                                                    lockedVal: this.partitionValue
                                                                });
                                                            }
                                                            r.values[f.id] = this.partitionValue;
                                                            return;
                                                        }

                                                        if (f.type === 'master_data' && f.master_data_type_id) {
                                                            const mType = this.masterDataTree ? this.masterDataTree[f.master_data_type_id] : null;
                                                            if (mType && mType.parent_id) {
                                                                cascadingChildFields.push(f);
                                                                return;
                                                            }
                                                        }

                                                        if (f.is_disabled) {
                                                            r.values[f.id] = '';
                                                            return;
                                                        }

                                                        if (this.getAutoSelfUserName(f)) {
                                                            r.values[f.id] = this.getAutoSelfUserName(f);
                                                        } else if (r.values[f.id] !== undefined && r.values[f.id] !== null && String(r.values[f.id]).trim() !== '') {
                                                            let val = String(r.values[f.id]).trim();
                                                            if (f.type === 'user_list') {
                                                                let uMap = userLookupMaps[f.id];
                                                                const matchedUser = uMap ? (uMap.get(this.toLocaleLower(val)) || uMap.get(this.normalizeSearch(val))) : null;
                                                                if (matchedUser) {
                                                                    r.values[f.id] = matchedUser;
                                                                } else {
                                                                    r.values[f.id] = '';
                                                                    if (!r._clearedMismatches) r._clearedMismatches = {};
                                                                    r._clearedMismatches[String(f.id)] = `"${val}" (Geçersiz veya hariç tutulmuş kullanıcı) — boş bırakıldı.`;
                                                                    unmatchedDropdowns.push({
                                                                        rowNum: rIdx + 1,
                                                                        fieldId: f.id,
                                                                        fieldLabel: f.label || 'Kullanıcı Listesi',
                                                                        pastedVal: val,
                                                                        type: 'user_list',
                                                                        reason: 'Geçersiz veya hariç tutulmuş kullanıcı'
                                                                    });
                                                                }
                                                            } else if (f.type === 'master_data' && masterDataLookupMaps[f.id]) {
                                                                const matchedMd = this.matchPoolValue(masterDataLookupMaps[f.id], val);
                                                                if (matchedMd !== null) {
                                                                    r.values[f.id] = matchedMd;
                                                                } else {
                                                                    r.values[f.id] = '';
                                                                    unmatchedDropdowns.push({
                                                                        rowNum: rIdx + 1,
                                                                        fieldLabel: f.label || 'Master Data',
                                                                        pastedVal: val,
                                                                        type: 'master_data'
                                                                    });
                                                                }
                                                            } else if (f.type === 'select' && selectLookupMaps[f.id]) {
                                                                const matchedSelect = this.matchPoolValue(selectLookupMaps[f.id], val);
                                                                if (matchedSelect !== null) {
                                                                    r.values[f.id] = matchedSelect;
                                                                } else {
                                                                    r.values[f.id] = '';
                                                                    unmatchedDropdowns.push({
                                                                        rowNum: rIdx + 1,
                                                                        fieldLabel: f.label || 'Açılır Liste',
                                                                        pastedVal: val,
                                                                        type: 'select'
                                                                    });
                                                                }
                                                            } else if (f.type === 'year') {
                                                                const matchedYear = this.matchYearValue(f, val);
                                                                if (matchedYear) {
                                                                    r.values[f.id] = matchedYear;
                                                                } else {
                                                                    r.values[f.id] = '';
                                                                    const yInfo = this.getAllowedYearInfo(f);
                                                                    const reasonText = 'İzin verilen yıllar: ' + yInfo.list.join(', ');
                                                                    if (!r._clearedMismatches) r._clearedMismatches = {};
                                                                    r._clearedMismatches[String(f.id)] = `"${val}" (${reasonText}) — boş bırakıldı.`;
                                                                    unmatchedDropdowns.push({
                                                                        rowNum: rIdx + 1,
                                                                        fieldId: f.id,
                                                                        fieldLabel: f.label || 'Yıl',
                                                                        pastedVal: val,
                                                                        type: 'year',
                                                                        reason: reasonText
                                                                    });
                                                                }
                                                            } else if (f.type === 'date') {
                                                                const normDate = this.normalizeDateValue(val);
                                                                if (normDate) {
                                                                    r.values[f.id] = normDate;
                                                                } else {
                                                                    r.values[f.id] = '';
                                                                    if (!r._clearedMismatches) r._clearedMismatches = {};
                                                                    r._clearedMismatches[String(f.id)] = `"${val}" (Geçersiz tarih formatı) — boş bırakıldı.`;
                                                                    unmatchedDropdowns.push({
                                                                        rowNum: rIdx + 1,
                                                                        fieldId: f.id,
                                                                        fieldLabel: f.label || 'Tarih',
                                                                        pastedVal: val,
                                                                        type: 'date',
                                                                        reason: 'Geçersiz tarih formatı'
                                                                    });
                                                                }
                                                            } else if (f.type === 'number') {
                                                                if (val === '-') {
                                                                    r.values[f.id] = '';
                                                                } else {
                                                                    let clean = this.parseRawNumber(val);
                                                                    let num = parseFloat(clean);
                                                                    if (!isNaN(num)) {
                                                                        r.values[f.id] = Math.abs(num - Math.round(num)) < 0.00001 ? String(Math.round(num)) : String(parseFloat(num.toFixed(2)));
                                                                    } else {
                                                                        r.values[f.id] = '';
                                                                        unmatchedDropdowns.push({
                                                                            rowNum: rIdx + 1,
                                                                            fieldId: f.id,
                                                                            fieldLabel: f.label || 'Sayı',
                                                                            pastedVal: val,
                                                                            type: 'number',
                                                                            reason: 'Geçersiz sayısal değer'
                                                                        });
                                                                    }
                                                                }
                                                            }
                                                        }
                                                    });

                                                    // Pass 1b: Koşul sütunları (Örn: İŞYERİ) kesinleştikten sonra koşullu pasif ve hesaplanmış alanları temizle
                                                    this.fields.forEach(f => {
                                                        if (this.isFieldCalculated(f, r) || this.isFieldDisabled(f, r)) {
                                                            r.values[f.id] = '';
                                                        }
                                                    });

                                                    // Pass 2: Bağlı (cascading) master_data alanlarını üst değerle (Örn: ÜLKE -> ŞEHİR) eşleştir
                                                    cascadingChildFields.forEach(f => {
                                                        if (this.isFieldCalculated(f, r) || this.isFieldDisabled(f, r)) {
                                                            r.values[f.id] = '';
                                                            return;
                                                        }
                                                        if (r.values[f.id] !== undefined && r.values[f.id] !== null && String(r.values[f.id]).trim() !== '') {
                                                            const val = String(r.values[f.id]).trim();
                                                            const check = this.matchCascadingMasterDataValue(f, r, val);
                                                            if (check.matched) {
                                                                r.values[f.id] = check.matched;
                                                                this.clearClearedMismatch(r, f.id);
                                                            } else {
                                                                r.values[f.id] = '';
                                                                const mismatchReason = check.reason || 'Üst değerle eşleşmiyor';
                                                                this.setClearedMismatch(r, f.id, `"${val}" (${mismatchReason}) — boş bırakıldı.`);
                                                                unmatchedDropdowns.push({
                                                                    rowNum: rIdx + 1,
                                                                    fieldLabel: f.label || 'Master Data',
                                                                    pastedVal: val,
                                                                    type: 'master_data',
                                                                    reason: mismatchReason
                                                                });
                                                            }
                                                        }
                                                    });
                                                });

                                                // Filtreleri sıfırla ve tek seferde bağla (DOM yalnızca görünen pencereyi çizer)
                                                this.initFilters();
                                                this.uploadStep = 3;
                                                data.rows.forEach((r, idx) => { r._origIndex = idx; });
                                                this.rows = data.rows;
                                                this.resetVirtualScroll();
                                                this.updateRowMaps();
                                                this.calculateTotals();
                                                this.$nextTick(() => this.syncVirtualMetrics());

                                                this.stopLiveTimer();
                                                this.uploadProgress = '100';
                                                this.uploadStep = 4;
                                                this.uploadStatusText = `Tamamlandı! ${totalRows} satır başarıyla aktarıldı.`;
                                                this.isUploading = false;

                                                setTimeout(() => {
                                                    this.showUploadModal = false;
                                                    this.isLargeDataset = false;

                                                    // Doğrulama uyuşmazlığı varsa uyarı modalını aç
                                                    if (partitionMismatches.length > 0 || unmatchedDropdowns.length > 0) {
                                                        this.importValidationData = {
                                                            partitionMismatches: partitionMismatches,
                                                            unmatchedDropdowns: unmatchedDropdowns
                                                        };
                                                        setTimeout(() => {
                                                            this.showImportValidationModal = true;
                                                        }, 300);
                                                    }
                                                }, 350);

                                                const replacedSalesCount = Number(data.auto_replaced_sales_count || 0);
                                                const replacedSalesName = data.auto_replaced_sales_name || '';

                                                this.hasUnsavedChanges = true;
                                                this.saveDraftAjax(true, (err, res) => {
                                                    if (replacedSalesCount > 0) {
                                                        this.showToast(`⚠️ ${replacedSalesCount} satırda farklı satışçı adı '${replacedSalesName}' olarak otomatik dönüştürüldü. Verileri kontrol ediniz, kendi satış verileriniz olmayabilir!`, 10000, 'warning');
                                                    } else if (!err) {
                                                        this.showToast(`✓ ${totalRows} satır içe aktarıldı ve taslak olarak kaydedildi.`);
                                                    } else {
                                                        this.showToast(`✓ ${totalRows} satır başarıyla içe aktarıldı.`);
                                                    }
                                                });
                                            }, 40);
                                        } else {
                                            this.stopLiveTimer();
                                            this.showUploadModal = false;
                                            this.isUploading = false;
                                            this.isLargeDataset = false;
                                            this.showToast('Uyarı: Excel dosyasında okunabilir veri bulunamadı.');
                                        }
                                    } else {
                                        this.stopLiveTimer();
                                        this.showUploadModal = false;
                                        this.isUploading = false;
                                        this.isLargeDataset = false;
                                        alert('Hata: ' + (data.message || 'Bilinmeyen bir hata oluştu.'));
                                    }
                                } catch (err) {
                                    this.stopLiveTimer();
                                    this.showUploadModal = false;
                                    this.isUploading = false;
                                    this.isLargeDataset = false;
                                    alert('Sunucu yanıtı işlenirken hata oluştu: ' + err.message);
                                }
                            } else {
                                this.stopLiveTimer();
                                this.showUploadModal = false;
                                this.isUploading = false;
                                this.isLargeDataset = false;
                                let msg = 'Yükleme başarısız oldu (HTTP ' + xhr.status + ')';
                                try {
                                    const errData = JSON.parse(xhr.responseText);
                                    if (errData.message) msg = errData.message;
                                } catch (e) { }
                                alert('Hata: ' + msg);
                            }
                        };

                        xhr.onerror = () => {
                            this.stopLiveTimer();
                            this.showUploadModal = false;
                            this.isUploading = false;
                            this.isLargeDataset = false;
                            alert('Ağ hatası: Excel yüklenemedi. Lütfen internet bağlantınızı ve sunucuyu kontrol edin.');
                        };

                        xhr.send(formData);
                        event.target.value = '';
                    }
                };

            });

            window.addEventListener('pageshow', () => {
                document.body.classList.remove('cursor-wait');
            });
        });
    </script>
</x-app-layout>