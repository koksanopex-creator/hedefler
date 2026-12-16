@section('title', 'Ana Veri Formları (Hibrit)')
<x-app-layout>
    <div x-data="{
        openMasterMergeModal: false,
        openArchiveModal: false,
        archiveTargetIds: [],
        archiveTargetYear: {{ (int) ($selectedYear ?? now()->year) }},
        isArchiving: false,
        deleteTargetId: null,
        deleteTargetTitle: '',
        openDeleteModal: false,
        isDeleting: false,
        mergeForm: {
            templateId: @js((string) ($mergeTemplates->first()?->id ?? '')),
            title: '',
            statuses: ['draft', 'submitted', 'approved'],
            targetYear: @js((string) ($selectedYear ?? now()->year)),
            includeArchived: false,
            includeStatusTag: true,
            selectedEntryIds: [],
            loadingPreview: false,
            previewEntries: [],
            totalRows: 0,
            submitting: false,
            errorMsg: ''
        },
        openArchiveFor(id, defaultYear) {
            this.archiveTargetIds = [id];
            this.archiveTargetYear = parseInt(defaultYear) || {{ (int) now()->year }};
            this.openArchiveModal = true;
        },
        confirmDelete(id, title) {
            this.deleteTargetId = id;
            this.deleteTargetTitle = title;
            this.openDeleteModal = true;
        },
        onMergeStatusToggle() {
            if (this.mergeForm.statuses.length > 1) {
                this.mergeForm.includeStatusTag = true;
            }
            this.loadMergePreview();
        },
        async loadMergePreview() {
            if (!this.mergeForm.templateId) {
                this.mergeForm.previewEntries = [];
                this.mergeForm.selectedEntryIds = [];
                this.mergeForm.totalRows = 0;
                return;
            }
            this.mergeForm.loadingPreview = true;
            this.mergeForm.errorMsg = '';
            try {
                const params = new URLSearchParams();
                params.append('form_template_id', this.mergeForm.templateId);
                this.mergeForm.statuses.forEach(s => params.append('statuses[]', s));
                if (this.mergeForm.targetYear) params.append('target_year', this.mergeForm.targetYear);
                if (this.mergeForm.includeArchived) params.append('include_archived', '1');
                const resp = await fetch('{{ route('form-entries.master-merge.preview') }}?' + params.toString(), {
                    headers: { 'Accept': 'application/json' }
                });
                const data = await resp.json();
                if (data && data.success) {
                    this.mergeForm.previewEntries = data.entries || [];
                    this.mergeForm.selectedEntryIds = this.mergeForm.previewEntries.map(e => e.id);
                    this.mergeForm.totalRows = data.total_rows || 0;
                } else {
                    this.mergeForm.errorMsg = (data && data.message) || 'Önizleme yüklenemedi.';
                }
            } catch (e) {
                this.mergeForm.errorMsg = 'Önizleme alınırken bağlantı hatası oluştu.';
            } finally {
                this.mergeForm.loadingPreview = false;
            }
        }
    }" @open-master-merge-modal.window="openMasterMergeModal = true; loadMergePreview();">

        <x-slot name="header">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-black uppercase tracking-wider bg-purple-700 text-white shadow-2xs">
                            {{ __('SİSTEM YÖNETİCİSİNE ÖZEL') }}
                        </span>
                        <h2 class="font-extrabold text-2xl text-gray-900 tracking-tight">
                            {{ __('Ana Veri Formları (Hibrit)') }}
                        </h2>
                    </div>
                    <p class="text-sm text-gray-500 mt-1">
                        {{ __('Yalnızca sistem yöneticisinin görebildiği özerk çalışma alanıdır. Buradaki birleştirilmiş kopyalar Veri Girişleri listesini, KPI hedeflerini ve Raporları etkilemez.') }}
                    </p>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <a href="{{ route('form-entries.index') }}"
                        x-data="{ going: false }"
                        @pageshow.window="going = false"
                        @click="if(going) { $event.preventDefault(); return false; } going = true;"
                        :class="going ? 'opacity-60 pointer-events-none cursor-not-allowed' : ''"
                        class="inline-flex items-center justify-center gap-1.5 py-2.5 px-4 border border-slate-200 text-xs font-bold rounded-xl text-slate-700 bg-white hover:bg-slate-50 shadow-2xs transition select-none">
                        <svg x-show="going" style="display: none;" class="animate-spin h-3.5 w-3.5 text-slate-700" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span x-text="going ? '{{ __('Yönlendiriliyor...') }}' : '← {{ __('Veri Girişlerine Dön') }}'">← {{ __('Veri Girişlerine Dön') }}</span>
                    </a>
                    <button type="button"
                        onclick="window.dispatchEvent(new CustomEvent('open-master-merge-modal'))"
                        class="inline-flex items-center justify-center py-2.5 px-5 border border-transparent text-sm font-bold rounded-xl text-white bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-700 hover:to-indigo-700 shadow-md hover:shadow-lg transition-all cursor-pointer">
                        <svg class="w-4 h-4 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>{{ __('Yeni Ana Veri Birleştir (Hibrit)') }}</span>
                    </button>
                </div>
            </div>
        </x-slot>

        <div class="py-8">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

                @if(session('success'))
                    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-2xl text-sm font-semibold shadow-2xs flex items-center gap-2">
                        <span>✓</span>
                        <span>{{ session('success') }}</span>
                    </div>
                @endif

                @if(session('error'))
                    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-sm font-semibold shadow-2xs flex items-center gap-2">
                        <span>⚠️</span>
                        <span>{{ session('error') }}</span>
                    </div>
                @endif

                @if(isset($errors) && $errors->any())
                    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-xs font-semibold shadow-2xs space-y-1">
                        @foreach($errors->all() as $err)
                            <div>• {{ $err }}</div>
                        @endforeach
                    </div>
                @endif

                <!-- Üst Filtre ve Sekme Barı -->
                <div class="bg-white rounded-3xl border border-slate-200 shadow-sm p-5 space-y-4">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <!-- Aktif / Arşiv Sekmeleri -->
                        <div class="flex items-center gap-2 flex-wrap">
                            <a href="{{ route('master-forms.index', array_filter(['tab' => 'active', 'year' => $selectedYear, 'template_id' => $selectedTemplateId, 'search' => $search])) }}"
                                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-extrabold border transition {{ $tab === 'active' ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
                                <span>🔀 {{ __('Aktif Ana Formlar') }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[11px] {{ $tab === 'active' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700' }}">{{ $activeCount }}</span>
                            </a>
                            <a href="{{ route('master-forms.index', array_filter(['tab' => 'archived', 'year' => $selectedYear, 'template_id' => $selectedTemplateId, 'search' => $search])) }}"
                                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-extrabold border transition {{ $tab === 'archived' ? 'bg-slate-800 text-white border-slate-800 shadow-xs' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
                                <span>📦 {{ __('Arşivlenen Ana Formlar') }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[11px] {{ $tab === 'archived' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700' }}">{{ $archivedCount }}</span>
                            </a>
                        </div>

                        <!-- Yıl Hapları -->
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="text-[11px] font-bold text-slate-500 uppercase mr-1">{{ __('Yıl:') }}</span>
                            <a href="{{ route('master-forms.index', array_filter(['tab' => $tab, 'template_id' => $selectedTemplateId, 'search' => $search])) }}"
                                class="px-3 py-1 rounded-lg text-xs font-bold border transition {{ !$selectedYear ? 'bg-purple-600 text-white border-purple-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' }}">
                                {{ __('Tümü') }}
                            </a>
                            @foreach($yearCounts as $yr => $yrCnt)
                                <a href="{{ route('master-forms.index', array_filter(['tab' => $tab, 'year' => $yr, 'template_id' => $selectedTemplateId, 'search' => $search])) }}"
                                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold border transition {{ (int) $selectedYear === (int) $yr ? 'bg-purple-600 text-white border-purple-600' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
                                    <span>{{ $yr }}</span>
                                    <span class="text-[10px] opacity-80">({{ $yrCnt }})</span>
                                </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Şablon ve Başlık Arama Formu -->
                    <form action="{{ route('master-forms.index') }}" method="GET"
                        x-data="{ filtering: false }"
                        @submit="if(filtering) { $event.preventDefault(); return false; } filtering = true;"
                        class="grid grid-cols-1 sm:grid-cols-4 gap-3 pt-3 border-t border-slate-100">
                        <input type="hidden" name="tab" value="{{ $tab }}">
                        @if($selectedYear)
                            <input type="hidden" name="year" value="{{ $selectedYear }}">
                        @endif
                        <div>
                            <select name="template_id"
                                class="w-full rounded-xl border-slate-200 text-xs font-semibold focus:ring-indigo-500 focus:border-indigo-500">
                                <option value="">{{ __('Tüm Şablonlar') }}</option>
                                @foreach($mergeTemplates as $mt)
                                    <option value="{{ $mt->id }}" {{ (int) $selectedTemplateId === (int) $mt->id ? 'selected' : '' }}>{{ $mt->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <input type="text" name="search" value="{{ $search }}"
                                placeholder="{{ __('Ana veri formu başlığında ara...') }}"
                                class="w-full rounded-xl border-slate-200 text-xs font-semibold focus:ring-indigo-500 focus:border-indigo-500">
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="submit" :disabled="filtering"
                                :class="filtering ? 'opacity-60 pointer-events-none cursor-not-allowed' : ''"
                                class="flex-1 py-2 px-4 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold transition cursor-pointer inline-flex items-center justify-center gap-1.5 select-none">
                                <svg x-show="filtering" style="display: none;" class="animate-spin h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span x-text="filtering ? '{{ __('Filtreleniyor...') }}' : '{{ __('Filtrele') }}'">{{ __('Filtrele') }}</span>
                            </button>
                            @if($selectedYear || $selectedTemplateId || $search !== '')
                                <a href="{{ route('master-forms.index', ['tab' => $tab]) }}"
                                    class="py-2 px-3 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-600">
                                    {{ __('Sıfırla') }}
                                </a>
                            @endif
                        </div>
                    </form>
                </div>

                <!-- Ana Veri Formları Tablosu -->
                <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
                    @if($masterEntries->count() === 0)
                        <div class="p-12 text-center space-y-4">
                            <div class="w-16 h-16 mx-auto rounded-2xl bg-purple-50 text-purple-600 flex items-center justify-center border border-purple-100">
                                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h10m-10 6h16" />
                                </svg>
                            </div>
                            <div class="space-y-1">
                                <h3 class="text-base font-black text-slate-900">
                                    {{ $tab === 'archived' ? __('Arşivlenmiş Ana Veri Formu Bulunmuyor') : __('Henüz Hibrit Ana Veri Formu Oluşturulmamış') }}
                                </h3>
                                <p class="text-xs text-slate-500 max-w-md mx-auto">
                                    {{ __('Kullanıcıların taslak, onay bekleyen, onaylı veya reddedilmiş formlarını istediğiniz kombinasyonda birleştirerek kendi özerk çalışma kopyalarınızı oluşturabilirsiniz.') }}
                                </p>
                            </div>
                            @if($tab === 'active')
                                <button type="button"
                                    onclick="window.dispatchEvent(new CustomEvent('open-master-merge-modal'))"
                                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-black shadow-md cursor-pointer transition">
                                    <span>+ {{ __('Yeni Ana Veri Formu Birleştir') }}</span>
                                </button>
                            @endif
                        </div>
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-200 text-xs">
                                <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider text-[11px] font-black">
                                    <tr>
                                        <th class="px-5 py-3.5 text-left">{{ __('Ana Veri Formu & Kaynak Kapsamı') }}</th>
                                        <th class="px-4 py-3.5 text-left">{{ __('Şablon') }}</th>
                                        <th class="px-4 py-3.5 text-center">{{ __('Satır / Sürüm') }}</th>
                                        <th class="px-4 py-3.5 text-left">{{ __('Oluşturan / Güncelleme') }}</th>
                                        <th class="px-5 py-3.5 text-right">{{ __('İşlemler') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    @foreach($masterEntries as $entry)
                                        @php
                                            $meta = is_array($entry->master_merge_meta) ? $entry->master_merge_meta : [];
                                            $srcCount = $meta['source_count'] ?? (isset($meta['source_entry_ids']) && is_array($meta['source_entry_ids']) ? count($meta['source_entry_ids']) : 0);
                                            $incStatuses = is_array($meta['statuses'] ?? null) ? $meta['statuses'] : [];
                                            $statusLabels = collect($incStatuses)->map(fn($s) => \App\Services\FormMasterMergeS::STATUS_LABELS[$s] ?? $s)->implode(', ');
                                            $entryYear = (int) ($entry->target_year ?: ($entry->entry_date?->year ?? now()->year));
                                            $verCount = $entry->versions ? $entry->versions->count() : 0;
                                        @endphp
                                        <tr class="hover:bg-indigo-50/30 transition">
                                            <td class="px-5 py-4 align-top">
                                                <div class="space-y-1.5">
                                                    <div class="flex items-center gap-1.5 flex-wrap">
                                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-purple-100 text-purple-800 border border-purple-200">
                                                            🔀 ANA VERİ #{{ $entry->id }}
                                                        </span>
                                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                            {{ $entryYear }}
                                                        </span>
                                                        @if($entry->hasStatusTag())
                                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                                Durum Etiketli
                                                            </span>
                                                        @endif
                                                        @if($entry->isArchived())
                                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-slate-800 text-amber-300">
                                                                📦 ARŞİVLENDİ
                                                            </span>
                                                        @endif
                                                    </div>
                                                    <div class="text-sm font-extrabold text-slate-900">
                                                        <a href="{{ route('form-entries.show', $entry) }}" class="hover:text-indigo-700 transition">
                                                            {{ $entry->formatted_title }}
                                                        </a>
                                                    </div>
                                                    <div class="text-[11px] text-slate-500 flex items-center gap-2 flex-wrap">
                                                        <span>{{ $srcCount }} kaynak form birleştirildi</span>
                                                        @if($statusLabels)
                                                            <span>&bull; Kapsam: <strong>{{ $statusLabels }}</strong></span>
                                                        @endif
                                                        @if(!empty($meta['saved_from_id']))
                                                            <span class="text-indigo-600 font-semibold">&bull; #{{ $meta['saved_from_id'] }} üzerinden Farklı Kaydedildi</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-4 py-4 align-top font-bold text-slate-700">
                                                {{ $entry->template?->name ?? '-' }}
                                            </td>
                                            <td class="px-4 py-4 align-top text-center">
                                                <div class="inline-flex flex-col items-center gap-1">
                                                    <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-800 font-black text-[11px]">
                                                        {{ number_format((int) $entry->rows_count) }} Satır
                                                    </span>
                                                    @if($verCount > 0)
                                                        <span class="text-[10px] text-slate-500 font-semibold">v{{ $verCount }} sürüm</span>
                                                    @endif
                                                </div>
                                            </td>
                                            <td class="px-4 py-4 align-top">
                                                <div class="font-bold text-slate-800">{{ $entry->user?->name ?? 'Sistem Yöneticisi' }}</div>
                                                <div class="text-[11px] text-slate-500 mt-0.5">
                                                    Son işlem: {{ $entry->updated_at?->format('d.m.Y H:i') }}
                                                </div>
                                                @if($entry->isArchived() && $entry->archived_at)
                                                    <div class="text-[10px] text-amber-700 font-semibold mt-0.5">
                                                        Arşiv: {{ $entry->archived_at->format('d.m.Y H:i') }}
                                                        @if($entry->archivedBy) ({{ $entry->archivedBy->name }}) @endif
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="px-5 py-4 align-top text-right">
                                                <div class="inline-flex items-center justify-end gap-1.5 flex-wrap">
                                                    <a href="{{ route('form-entries.show', $entry) }}"
                                                        x-data="{ going: false }"
                                                        @pageshow.window="going = false"
                                                        @click="if(going) { $event.preventDefault(); return false; } going = true;"
                                                        :class="going ? 'opacity-60 pointer-events-none cursor-not-allowed' : ''"
                                                        class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-[11px] transition inline-flex items-center gap-1 select-none">
                                                        <svg x-show="going" style="display: none;" class="animate-spin h-3 w-3 text-slate-700" fill="none" viewBox="0 0 24 24">
                                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                        </svg>
                                                        <span x-text="going ? 'Açılıyor...' : 'Önizle'">Önizle</span>
                                                    </a>
                                                    @if(!$entry->isArchived())
                                                        <a href="{{ route('form-entries.edit', $entry) }}"
                                                            x-data="{ going: false }"
                                                            @pageshow.window="going = false"
                                                            @click="if(going) { $event.preventDefault(); return false; } going = true;"
                                                            :class="going ? 'opacity-60 pointer-events-none cursor-not-allowed' : ''"
                                                            class="px-2.5 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-[11px] transition inline-flex items-center gap-1 select-none">
                                                            <svg x-show="going" style="display: none;" class="animate-spin h-3 w-3 text-white" fill="none" viewBox="0 0 24 24">
                                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                            </svg>
                                                            <span x-text="going ? 'Açılıyor...' : 'Düzenle / Farklı Kaydet'">Düzenle / Farklı Kaydet</span>
                                                        </a>
                                                    @endif
                                                    <a href="{{ route('form-entries.export', $entry) }}"
                                                        x-data="{ downloading: false }"
                                                        @click="if(downloading) { $event.preventDefault(); return false; } downloading = true; setTimeout(() => { downloading = false; }, 6000);"
                                                        :class="downloading ? 'opacity-60 pointer-events-none cursor-not-allowed' : ''"
                                                        class="px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-bold text-[11px] transition inline-flex items-center gap-1 select-none">
                                                        <svg x-show="downloading" style="display: none;" class="animate-spin h-3 w-3 text-emerald-700" fill="none" viewBox="0 0 24 24">
                                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                        </svg>
                                                        <span x-text="downloading ? 'İndiriliyor...' : 'Excel'">Excel</span>
                                                    </a>
                                                    @if($canArchive)
                                                        @if($entry->isArchived())
                                                            <form action="{{ route('form-entries.unarchive') }}" method="POST" class="inline"
                                                                x-data="{ sub: false }"
                                                                @submit="if(sub) { $event.preventDefault(); return false; } sub = true;">
                                                                @csrf
                                                                <input type="hidden" name="entry_ids[]" value="{{ $entry->id }}">
                                                                <button type="submit" :disabled="sub"
                                                                    :class="sub ? 'opacity-60 pointer-events-none cursor-not-allowed' : ''"
                                                                    class="px-2.5 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-white font-bold text-[11px] transition cursor-pointer inline-flex items-center gap-1 select-none">
                                                                    <svg x-show="sub" style="display: none;" class="animate-spin h-3 w-3 text-white" fill="none" viewBox="0 0 24 24">
                                                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                                    </svg>
                                                                    <span x-text="sub ? 'Çıkarılıyor...' : 'Arşivden Çıkar'">Arşivden Çıkar</span>
                                                                </button>
                                                            </form>
                                                        @else
                                                            <button type="button" @click="openArchiveFor({{ $entry->id }}, {{ $entryYear }})"
                                                                class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-amber-300 font-bold text-[11px] transition cursor-pointer">
                                                                Arşivle
                                                            </button>
                                                        @endif
                                                    @endif
                                                    @if($canDelete && !$entry->isArchived())
                                                        <button type="button" @click="confirmDelete({{ $entry->id }}, @js($entry->formatted_title))"
                                                            class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] transition cursor-pointer">
                                                            Sil
                                                        </button>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if($masterEntries->hasPages())
                            <div class="px-5 py-4 border-t border-slate-100">
                                {{ $masterEntries->links() }}
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>

        <!-- Hibrit Ana Veri Formu Birleştirme Modalı -->
        <div x-show="openMasterMergeModal" style="display: none;"
            class="fixed inset-0 z-50 overflow-y-auto whitespace-normal" role="dialog" aria-modal="true">
            <div class="flex items-center justify-center min-h-screen px-4 py-8">
                <div x-show="openMasterMergeModal" @click="if(!mergeForm.submitting) openMasterMergeModal = false"
                    class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>

                <div x-show="openMasterMergeModal"
                    class="relative z-10 bg-white rounded-3xl shadow-2xl border border-slate-100 w-full max-w-3xl overflow-hidden text-left">
                    <form action="{{ route('form-entries.master-merge.store') }}" method="POST"
                        @submit="if(mergeForm.submitting || mergeForm.selectedEntryIds.length === 0) { $event.preventDefault(); return false; } mergeForm.submitting = true;">
                        @csrf
                        <div class="px-6 py-4 bg-gradient-to-r from-indigo-700 to-purple-700 text-white flex items-center justify-between">
                            <div>
                                <h3 class="text-base font-black">🔀 Hibrit Ana Veri Formu Birleştir</h3>
                                <p class="text-xs text-indigo-100 mt-0.5">Farklı durumlardaki formları tek bağımsız çalışma kopyasında toplayın, düzenleyin, farklı kaydedin.</p>
                            </div>
                            <button type="button" @click="if(!mergeForm.submitting) openMasterMergeModal = false"
                                class="text-white/80 hover:text-white text-xl font-bold leading-none cursor-pointer">&times;</button>
                        </div>

                        <div class="p-6 space-y-4 max-h-[75vh] overflow-y-auto">
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Form Şablonu</label>
                                    <select name="form_template_id" x-model="mergeForm.templateId" @change="loadMergePreview()"
                                        class="w-full rounded-xl border-slate-300 text-xs font-semibold focus:ring-indigo-500 focus:border-indigo-500">
                                        @foreach($mergeTemplates as $mt)
                                            <option value="{{ $mt->id }}">{{ $mt->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Hedef Yıl</label>
                                    <select name="target_year" x-model="mergeForm.targetYear" @change="loadMergePreview()"
                                        class="w-full rounded-xl border-slate-300 text-xs font-semibold focus:ring-indigo-500 focus:border-indigo-500">
                                        <option value="">Tüm Yıllar</option>
                                        @foreach($availableYears as $ay)
                                            <option value="{{ $ay }}">{{ $ay }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Ana Form Başlığı</label>
                                <input type="text" name="title" x-model="mergeForm.title" required
                                    placeholder="Örn: 2027 Genel Satış Hedefleri - Hibrit Ana Veri"
                                    class="w-full rounded-xl border-slate-300 text-xs font-semibold focus:ring-indigo-500 focus:border-indigo-500">
                            </div>

                            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-2.5">
                                <div class="flex items-center justify-between flex-wrap gap-2">
                                    <span class="text-xs font-extrabold text-slate-800">Dahil Edilecek Durumlar (Hibrit Seçim):</span>
                                    <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 cursor-pointer">
                                        <input type="checkbox" name="include_archived" value="1"
                                            x-model="mergeForm.includeArchived" @change="loadMergePreview()"
                                            class="rounded border-slate-300 text-indigo-600">
                                        <span>Arşivlenenleri de dahil et</span>
                                    </label>
                                </div>
                                <div class="flex flex-wrap gap-3 text-xs">
                                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 font-bold text-slate-700 cursor-pointer">
                                        <input type="checkbox" name="statuses[]" value="approved" x-model="mergeForm.statuses" @change="onMergeStatusToggle()" class="rounded text-emerald-600">
                                        <span>✅ Onaylananlar</span>
                                    </label>
                                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 font-bold text-amber-800 cursor-pointer">
                                        <input type="checkbox" name="statuses[]" value="submitted" x-model="mergeForm.statuses" @change="onMergeStatusToggle()" class="rounded text-amber-600">
                                        <span>⏳ Onay Bekleyenler</span>
                                    </label>
                                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 font-bold text-slate-700 cursor-pointer">
                                        <input type="checkbox" name="statuses[]" value="draft" x-model="mergeForm.statuses" @change="onMergeStatusToggle()" class="rounded text-slate-600">
                                        <span>📝 Taslaklar</span>
                                    </label>
                                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 font-bold text-rose-700 cursor-pointer">
                                        <input type="checkbox" name="statuses[]" value="rejected" x-model="mergeForm.statuses" @change="onMergeStatusToggle()" class="rounded text-rose-600">
                                        <span>❌ Reddedilenler</span>
                                    </label>
                                </div>
                                <label class="inline-flex items-center gap-2 pt-1 text-xs font-bold text-indigo-900 cursor-pointer">
                                    <input type="checkbox" name="include_status_tag" value="1" x-model="mergeForm.includeStatusTag" class="rounded border-indigo-300 text-indigo-600">
                                    <span>Satırlara kaynak durum etiketi ve kaynak kullanıcı bilgisini ekle (Onaylandı / Taslak / Onay Bekliyor)</span>
                                </label>
                            </div>

                            <div class="space-y-2">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-extrabold text-slate-800">
                                        Eşleşen Kaynak Formlar (<span x-text="mergeForm.selectedEntryIds.length"></span> / <span x-text="mergeForm.previewEntries.length"></span> seçili)
                                    </span>
                                    <div class="flex items-center gap-2">
                                        <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 font-bold"
                                            x-text="'Toplam ~' + mergeForm.totalRows + ' satır'"></span>
                                        <button type="button" @click="mergeForm.selectedEntryIds = mergeForm.previewEntries.map(e => e.id)"
                                            class="text-indigo-600 hover:underline font-bold cursor-pointer">Tümünü Seç</button>
                                        <button type="button" @click="mergeForm.selectedEntryIds = []"
                                            class="text-slate-500 hover:underline font-semibold cursor-pointer">Temizle</button>
                                    </div>
                                </div>

                                <div x-show="mergeForm.errorMsg" class="p-3 rounded-xl bg-rose-50 text-rose-700 text-xs font-semibold" x-text="mergeForm.errorMsg"></div>

                                <div class="max-h-56 overflow-y-auto border border-slate-200 rounded-2xl divide-y divide-slate-100 bg-white">
                                    <div x-show="mergeForm.loadingPreview" class="p-6 text-center text-xs text-slate-500 font-semibold">Yükleniyor...</div>
                                    <div x-show="!mergeForm.loadingPreview && mergeForm.previewEntries.length === 0" class="p-6 text-center text-xs text-slate-500">
                                        Bu kriterlere uygun birleştirilebilir form kaydı bulunamadı.
                                    </div>
                                    <template x-for="item in mergeForm.previewEntries" :key="item.id">
                                        <label class="flex items-center justify-between px-3.5 py-2.5 hover:bg-indigo-50/40 cursor-pointer text-xs gap-2">
                                            <div class="flex items-center gap-2.5 min-w-0">
                                                <input type="checkbox" name="entry_ids[]" :value="item.id"
                                                    x-model.number="mergeForm.selectedEntryIds"
                                                    class="rounded border-slate-300 text-indigo-600">
                                                <div class="min-w-0">
                                                    <div class="font-bold text-slate-900 truncate">
                                                        #<span x-text="item.id"></span> · <span x-text="item.user_name"></span>
                                                        <span x-show="item.partition_value" class="ml-1 px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px]" x-text="item.partition_value"></span>
                                                    </div>
                                                    <div class="text-[11px] text-slate-500" x-text="item.group_name + ' · ' + item.entry_date + ' · Yıl: ' + item.target_year"></div>
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-2 shrink-0">
                                                <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 font-bold text-[10px]" x-text="item.rows_count + ' satır'"></span>
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                                    :class="item.status === 'approved' ? 'bg-emerald-100 text-emerald-800' : (item.status === 'submitted' ? 'bg-amber-100 text-amber-800' : (item.status === 'rejected' ? 'bg-rose-100 text-rose-800' : 'bg-slate-200 text-slate-700'))"
                                                    x-text="item.status_label"></span>
                                            </div>
                                        </label>
                                    </template>
                                </div>
                                <p class="text-[11px] text-slate-500">
                                    💡 Ana Veri Formu bağımsız kopya olarak oluşturulur; kaynak formlar değiştirilmez ve KPI/Raporlarda çift sayım yapılmaz.
                                </p>
                            </div>
                        </div>

                        <div class="bg-slate-50 px-6 py-4 border-t border-slate-100 flex items-center justify-end gap-2">
                            <button type="button" @click="if(!mergeForm.submitting) openMasterMergeModal = false" :disabled="mergeForm.submitting"
                                class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-100 cursor-pointer disabled:opacity-50">
                                İptal
                            </button>
                            <button type="submit" :disabled="mergeForm.submitting || mergeForm.selectedEntryIds.length === 0"
                                :class="(mergeForm.submitting || mergeForm.selectedEntryIds.length === 0) ? 'opacity-60 pointer-events-none cursor-not-allowed' : ''"
                                class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black shadow-md cursor-pointer">
                                <svg x-show="mergeForm.submitting" style="display: none;" class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                                <span x-text="mergeForm.submitting ? 'Birleştiriliyor...' : 'Birleştir ve Düzenle (' + mergeForm.selectedEntryIds.length + ' Form)'">Birleştir ve Düzenle</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @if($canArchive)
            <!-- Arşivleme Onay Modalı -->
            <div x-show="openArchiveModal" style="display: none;"
                class="fixed inset-0 z-50 overflow-y-auto whitespace-normal" role="dialog" aria-modal="true">
                <div class="flex items-center justify-center min-h-screen px-4 py-8">
                    <div x-show="openArchiveModal" @click="if(!isArchiving) openArchiveModal = false"
                        class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>

                    <div x-show="openArchiveModal"
                        class="relative z-10 bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-md overflow-hidden text-left">
                        <form action="{{ route('form-entries.archive') }}" method="POST"
                            @submit="if(isArchiving) { $event.preventDefault(); return false; } isArchiving = true;">
                            @csrf
                            <template x-for="id in archiveTargetIds" :key="'arch_' + id">
                                <input type="hidden" name="entry_ids[]" :value="id">
                            </template>
                            <div class="p-5 space-y-3">
                                <h3 class="text-base font-black text-slate-900">📦 Ana Veri Formunu Arşivle</h3>
                                <p class="text-xs text-slate-600 leading-relaxed">
                                    Arşivlenen Ana Veri Formu arşiv sekmesine alınır ve düzenleme/silme işlemlerine karşı kilitlenir.
                                </p>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Hedef Arşiv Yılı</label>
                                    <input type="number" name="target_year" x-model.number="archiveTargetYear" min="2000" max="2100" required
                                        class="w-full rounded-xl border-slate-300 text-xs font-bold focus:ring-indigo-500 focus:border-indigo-500">
                                </div>
                            </div>
                            <div class="bg-slate-50 px-5 py-3 border-t border-slate-100 flex items-center justify-end gap-2">
                                <button type="button" @click="if(!isArchiving) openArchiveModal = false" :disabled="isArchiving"
                                    class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-100 cursor-pointer disabled:opacity-50">
                                    Vazgeç
                                </button>
                                <button type="submit" :disabled="isArchiving"
                                    :class="isArchiving ? 'opacity-60 pointer-events-none cursor-not-allowed' : ''"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold cursor-pointer select-none">
                                    <svg x-show="isArchiving" style="display: none;" class="animate-spin h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    <span x-text="isArchiving ? 'Arşivleniyor...' : 'Evet, Arşivle'">Evet, Arşivle</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        @if($canDelete)
            <!-- Silme Onay Modalı -->
            <div x-show="openDeleteModal" style="display: none;"
                class="fixed inset-0 z-50 overflow-y-auto whitespace-normal" role="dialog" aria-modal="true">
                <div class="flex items-center justify-center min-h-screen px-4 py-8">
                    <div x-show="openDeleteModal" @click="if(!isDeleting) openDeleteModal = false"
                        class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>

                    <div x-show="openDeleteModal"
                        class="relative z-10 bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-md overflow-hidden text-left">
                        <form :action="deleteTargetId ? ('{{ url('/form-entries') }}/' + deleteTargetId) : '#'" method="POST"
                            @submit="if(isDeleting || !deleteTargetId) { $event.preventDefault(); return false; } isDeleting = true;">
                            @csrf
                            @method('DELETE')
                            <div class="p-5 space-y-2.5">
                                <h3 class="text-base font-black text-rose-700">🗑️ Ana Veri Formunu Sil</h3>
                                <p class="text-xs text-slate-600 leading-relaxed">
                                    <strong class="text-slate-900" x-text="deleteTargetTitle"></strong> başlıklı birleştirilmiş çalışma kopyası kalıcı olarak silinecektir. Kaynak kullanıcı formları etkilenmez.
                                </p>
                            </div>
                            <div class="bg-slate-50 px-5 py-3 border-t border-slate-100 flex items-center justify-end gap-2">
                                <button type="button" @click="if(!isDeleting) openDeleteModal = false" :disabled="isDeleting"
                                    class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-100 cursor-pointer disabled:opacity-50">
                                    Vazgeç
                                </button>
                                <button type="submit" :disabled="isDeleting"
                                    :class="isDeleting ? 'opacity-60 pointer-events-none cursor-not-allowed' : ''"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer select-none">
                                    <svg x-show="isDeleting" style="display: none;" class="animate-spin h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    <span x-text="isDeleting ? 'Siliniyor...' : 'Evet, Sil'">Evet, Sil</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
